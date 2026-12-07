<?php

namespace App\Services;

use App\Exceptions\RegraDeNegocioException;
use App\Models\CodigoVerificacao;
use App\Models\Conta;
use App\Models\LogAuditoria;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;

class AuthService
{
    public const MENSAGEM_ABERTURA_PENDENTE = 'O acesso é liberado após a aprovação da conta. Consulte o e-mail informado no cadastro.';

    public function __construct(
        private AuditoriaService $auditoria,
        private Servico2FA $doisFatores,
    ) {}

    /**
     * @return array{precisa_2fa:bool, token?:string, expira_em?:string|null, token_temporario?:string, email_mascarado?:string, codigo_teste?:string|null}
     */
    public function login(string $email, string $senha, bool $comRenovacao = false): array
    {
        $user = User::where('email', $email)->first();

        if ($user && $user->bloqueadoParaLogin()) {
            throw new RegraDeNegocioException(
                'Muitas tentativas. Tente novamente em '.config('fluxo.login.bloqueio_minutos').' minutos.',
                423,
            );
        }

        if (! $user || ! Hash::check($senha, $user->password)) {
            $this->contarFalha($user);
            $this->auditoria->registrar(LogAuditoria::CATEGORIA_ACESSO, 'LOGIN_FALHOU', ['email' => $email]);

            throw new RegraDeNegocioException('Credenciais inválidas.', 401);
        }

        $this->exigirAberturaAprovada($user);

        $user->forceFill(['tentativas_login' => 0, 'bloqueado_ate' => null])->save();

        if ($user->dois_fatores_ativo) {
            [$temporario, $codigo] = DB::transaction(function () use ($user) {
                $temporario = $user->createToken('2fa-pendente', ['2fa:pendente'], now()->addMinutes(10));
                $codigo = $this->doisFatores->gerar($user, CodigoVerificacao::FINALIDADE_LOGIN, $temporario->accessToken);

                return [$temporario, $codigo];
            });

            $this->auditoria->registrar(
                LogAuditoria::CATEGORIA_ACESSO,
                'LOGIN_2FA_DESAFIO',
                ['email' => $email],
                usuarioId: $user->id,
            );

            return [
                'precisa_2fa' => true,
                'token_temporario' => $temporario->plainTextToken,
                'canal' => $codigo['canal'],
                'expira_em' => $codigo['expira_em'],
                'email_mascarado' => $codigo['email_mascarado'],
                'codigo_teste' => app()->environment('testing') ? $codigo['codigo'] : null,
            ];
        }

        $this->auditoria->registrar(LogAuditoria::CATEGORIA_ACESSO, 'LOGIN', ['email' => $email], usuarioId: $user->id);

        return ['precisa_2fa' => false] + $this->emitirToken($user, $comRenovacao);
    }

    public function validarSegundoFator(User $user, string $codigo, bool $comRenovacao = false): array
    {
        $this->exigirAberturaAprovada($user);
        $this->doisFatores->validar($user, $codigo, CodigoVerificacao::FINALIDADE_LOGIN, $this->tokenPendente($user));

        $this->auditoria->registrar(
            LogAuditoria::CATEGORIA_ACESSO,
            'LOGIN_2FA_SUCESSO',
            [],
            usuarioId: $user->id,
        );

        return $this->emitirToken($user, $comRenovacao);
    }

    public function reenviarSegundoFator(User $user): array
    {
        $this->exigirAberturaAprovada($user);

        return $this->doisFatores->gerar($user, CodigoVerificacao::FINALIDADE_LOGIN, $this->tokenPendente($user));
    }

    private function tokenPendente(User $user): PersonalAccessToken
    {
        $token = $user->currentAccessToken();
        if (! $token instanceof PersonalAccessToken || ! in_array('2fa:pendente', $token->abilities ?? [], true)) {
            throw new RegraDeNegocioException('Entre novamente para iniciar a verificação por e-mail.', 403);
        }

        return $token;
    }

    public function refresh(User $user): array
    {
        return DB::transaction(function () use ($user) {
            $sessao = $user->currentAccessToken();
            $travado = User::query()->lockForUpdate()->findOrFail($user->id);
            if (! $sessao instanceof PersonalAccessToken || ! $travado->tokens()->whereKey($sessao->id)->exists()) {
                throw new RegraDeNegocioException('A sessão já expirou ou foi renovada.', 401);
            }

            $this->exigirAberturaAprovada($travado);

            $this->revogarSessao($user);

            return $this->emitirToken($travado, true);
        });
    }

    public function renovarComRefreshToken(string $segredo): array
    {
        $token = PersonalAccessToken::findToken($segredo);
        if (! $token || $token->tokenable_type !== (new User)->getMorphClass()
            || ! in_array('sessao:renovar', $token->abilities ?? [], true)) {
            throw new RegraDeNegocioException('Token de renovação inválido ou expirado.', 401);
        }

        return DB::transaction(function () use ($token) {
            $user = User::query()->lockForUpdate()->find($token->tokenable_id);
            $vigente = $user?->tokens()->lockForUpdate()->find($token->id);
            if (! $vigente || ! $vigente->expires_at || $vigente->expires_at->isPast()) {
                throw new RegraDeNegocioException('Token de renovação inválido ou expirado.', 401);
            }

            $this->exigirAberturaAprovada($user);

            $idAcesso = (int) substr($vigente->name, strlen('refresh:'));
            $user->tokens()->whereKey($idAcesso)->delete();
            $vigente->delete();

            return $this->emitirToken($user, true);
        });
    }

    public function logout(User $user): void
    {
        DB::transaction(function () use ($user) {
            User::query()->lockForUpdate()->findOrFail($user->id);
            $this->revogarSessao($user);
        });

        $this->auditoria->registrar(LogAuditoria::CATEGORIA_ACESSO, 'LOGOUT', [], usuarioId: $user->id);
    }

    public function aberturaPermiteAcesso(User $user): bool
    {
        return $user->perfil !== User::PERFIL_CLIENTE
            || $user->conta()->value('status_abertura') === Conta::ABERTURA_APROVADA;
    }

    public function exigirAberturaAprovada(User $user): void
    {
        if (! $this->aberturaPermiteAcesso($user)) {
            throw new RegraDeNegocioException(self::MENSAGEM_ABERTURA_PENDENTE, 403);
        }
    }

    public function solicitarAtivacaoDoisFatores(User $user): array
    {
        if ($user->dois_fatores_ativo) {
            throw new RegraDeNegocioException('A verificação em duas etapas já está ativa.', 409);
        }
        if (! $this->doisFatores->entregaDisponivel()) {
            throw new RegraDeNegocioException('Configure o envio de e-mail antes de ativar o 2FA.', 503);
        }

        return $this->doisFatores->gerar($user, CodigoVerificacao::FINALIDADE_ATIVACAO_2FA, $this->tokenAtivacao($user));
    }

    public function ativarDoisFatores(User $user, string $codigo): void
    {
        if ($user->dois_fatores_ativo) {
            throw new RegraDeNegocioException('A verificação em duas etapas já está ativa.', 409);
        }
        $this->doisFatores->validar($user, $codigo, CodigoVerificacao::FINALIDADE_ATIVACAO_2FA, $this->tokenAtivacao($user));
        $this->auditoria->registrar(LogAuditoria::CATEGORIA_ACESSO, '2FA_ATIVADO', [],
            'users', (string) $user->id, $user->id);
    }

    private function tokenAtivacao(User $user): PersonalAccessToken
    {
        $token = $user->currentAccessToken();
        if (! $token instanceof PersonalAccessToken) {
            throw new RegraDeNegocioException('Entre novamente para confirmar a posse do e-mail.', 403);
        }

        return $token;
    }

    public function desativarDoisFatores(User $user): void
    {
        $user->forceFill(['dois_fatores_ativo' => false])->save();
        $this->auditoria->registrar(LogAuditoria::CATEGORIA_ACESSO, '2FA_DESATIVADO', [],
            'users', (string) $user->id, $user->id);
    }

    private function emitirToken(User $user, bool $comRenovacao = false): array
    {
        $nome = 'app-'.Str::lower((string) Str::random(4));
        $token = $user->createToken($nome);
        $resultado = [
            'token' => $token->plainTextToken,
            'expira_em' => config('sanctum.expiration')
                ? now()->addMinutes((int) config('sanctum.expiration'))->toIso8601String()
                : null,
            'perfil' => $user->perfil,
        ];

        if ($comRenovacao) {
            $expiracao = now()->addDays(7);
            $renovacao = $user->createToken('refresh:'.$token->accessToken->id, ['sessao:renovar'], $expiracao);
            $resultado['refresh_token'] = $renovacao->plainTextToken;
            $resultado['refresh_expira_em'] = $expiracao->toIso8601String();
        }

        return $resultado;
    }

    private function revogarSessao(User $user): void
    {
        $sessao = $user->currentAccessToken();
        if ($sessao instanceof PersonalAccessToken) {
            $user->tokens()->where('name', 'refresh:'.$sessao->id)->delete();
            $sessao->delete();
        }
    }

    private function contarFalha(?User $user): void
    {
        if (! $user) {
            return;
        }

        $tentativas = $user->tentativas_login + 1;
        $limite = (int) config('fluxo.login.max_tentativas');

        $user->forceFill([
            'tentativas_login' => $tentativas,
            'bloqueado_ate' => $tentativas >= $limite
                ? now()->addMinutes((int) config('fluxo.login.bloqueio_minutos'))
                : null,
        ])->save();
    }
}
