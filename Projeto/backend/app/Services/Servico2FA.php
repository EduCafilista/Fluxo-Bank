<?php

namespace App\Services;

use App\Exceptions\RegraDeNegocioException;
use App\Models\CodigoVerificacao;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;

class Servico2FA
{
    public function __construct(private EntregaEmailService $email) {}

    public function entregaDisponivel(): bool
    {
        return config('fluxo.dois_fatores.canal') === 'EMAIL'
            && config('fluxo.dois_fatores.entrega_email_ativa')
            && $this->email->disponivel();
    }

    /**
     * @return array{codigo:string, canal:string, expira_em:string, email_mascarado:string}
     */
    public function gerar(User $user, string $finalidade, ?PersonalAccessToken $token = null): array
    {
        $validade = (int) config('fluxo.dois_fatores.validade_minutos');
        $enviar = $this->entregaDisponivel();
        if (! $enviar && ! app()->environment('testing')) {
            throw new RegraDeNegocioException('Entrega de códigos por e-mail indisponível.', 503);
        }

        $codigo = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $hash = Hash::driver('bcrypt')->make($codigo);
        return DB::transaction(function () use ($user, $finalidade, $codigo, $hash, $validade, $enviar, $token) {
            $titular = User::query()->lockForUpdate()->findOrFail($user->id);
            $this->exigirTokenVigente($titular, $finalidade, $token);
            if ($finalidade === CodigoVerificacao::FINALIDADE_ATIVACAO_2FA && $titular->dois_fatores_ativo) {
                throw new RegraDeNegocioException('A verificação em duas etapas já está ativa.', 409);
            }
            $titular->codigosVerificacao()->where('finalidade', $finalidade)
                ->where('token_login_id', $token?->id)
                ->whereNull('utilizado_em')->update(['utilizado_em' => now()]);

            $expiraEm = now()->addMinutes($validade);
            $registro = $titular->codigosVerificacao()->create([
                'canal' => 'EMAIL',
                'finalidade' => $finalidade,
                'token_login_id' => $token?->id,
                'codigo_hash' => $hash,
                'expira_em' => $token?->expires_at ? $expiraEm->min($token->expires_at) : $expiraEm,
                'max_tentativas' => (int) config('fluxo.dois_fatores.max_tentativas'),
            ]);

            // Um envio recusado deve preservar o código anterior, se ainda estiver vigente.
            if ($enviar) {
                $this->enviarCodigo($titular, $finalidade, $codigo);
            }

            [$local, $dominio] = explode('@', $titular->email, 2);

            return [
                'codigo' => $codigo,
                'canal' => $registro->canal,
                'expira_em' => $registro->expira_em->toIso8601String(),
                'email_mascarado' => Str::substr($local, 0, 1).'***@'.$dominio,
            ];
        });
    }

    private function enviarCodigo(User $user, string $finalidade, string $codigo): void
    {
        $acao = $finalidade === CodigoVerificacao::FINALIDADE_ATIVACAO_2FA
            ? 'ativar a verificação em duas etapas'
            : 'entrar no Fluxo Bank';

        try {
            $this->email->enviar($user->email, 'Fluxo Bank — código de segurança',
                "Seu código para {$acao} é {$codigo}. Use-o na tela que solicitou o envio. Nunca compartilhe este código.");
        } catch (\Exception $e) {
            Log::error('Falha no envio de 2FA', [
                'user_id' => $user->id,
                'excecao' => $e::class,
                'status' => $e->getCode(),
            ]);
            throw new RegraDeNegocioException('Não foi possível enviar o código de segurança. Tente novamente.', 503);
        }
    }

    public function validar(User $user, string $codigo, string $finalidade, ?PersonalAccessToken $token = null): CodigoVerificacao
    {
        // A transação confirma o contador de tentativas antes de retornar o erro.
        // Lançar a exceção dentro da transação faria rollback do incremento.
        $resultado = DB::transaction(function () use ($user, $codigo, $finalidade, $token) {
            $titular = User::query()->lockForUpdate()->findOrFail($user->id);
            $this->exigirTokenVigente($titular, $finalidade, $token);
            $registro = $titular->codigosVerificacao()
                ->where('finalidade', $finalidade)
                ->where('token_login_id', $token?->id)
                ->whereNull('utilizado_em')
                ->latest('id')->lockForUpdate()->first();

            if (! $registro) return ['erro' => 'Nenhum código pendente. Solicite um novo.', 'status' => 401];
            if ($finalidade === CodigoVerificacao::FINALIDADE_ATIVACAO_2FA && $titular->dois_fatores_ativo) {
                return ['erro' => 'A verificação em duas etapas já está ativa.', 'status' => 409];
            }
            if ($registro->expira_em->isPast()) return ['erro' => 'Código expirado. Solicite um novo.', 'status' => 401];
            if ($registro->tentativas >= $registro->max_tentativas) {
                return ['erro' => 'Número de tentativas excedido. Solicite um novo código.', 'status' => 429];
            }
            $correto = strlen($registro->codigo_hash) === 64
                ? hash_equals($registro->codigo_hash, hash('sha256', $codigo)) // desafios legados (expiram rapidamente)
                : Hash::driver('bcrypt')->check($codigo, $registro->codigo_hash);
            if (! $correto) {
                $registro->increment('tentativas');
                $registro->refresh();
                return [
                    'erro' => 'Código inválido. Tentativas restantes: '.
                        max(0, $registro->max_tentativas - $registro->tentativas).'.',
                    'status' => 401,
                ];
            }
            $registro->update(['utilizado_em' => now()]);
            if ($finalidade === CodigoVerificacao::FINALIDADE_ATIVACAO_2FA) {
                $titular->forceFill(['dois_fatores_ativo' => true, 'email_verified_at' => now()])->save();
                $titular->tokens()->delete();
            } elseif ($token) {
                if (! $titular->email_verified_at && $this->entregaDisponivel()) {
                    $titular->forceFill(['email_verified_at' => now()])->save();
                }
                $token->delete();
            }
            return ['registro' => $registro];
        });

        if (isset($resultado['erro'])) {
            throw new RegraDeNegocioException($resultado['erro'], $resultado['status']);
        }
        return $resultado['registro'];
    }

    private function exigirTokenVigente(User $titular, string $finalidade, ?PersonalAccessToken $token): void
    {
        if ($token && (! $titular->tokens()->whereKey($token->id)->exists()
            || $token->expires_at?->isPast()
            || ($finalidade === CodigoVerificacao::FINALIDADE_LOGIN && ! $titular->dois_fatores_ativo))) {
            throw new RegraDeNegocioException('A verificação expirou. Entre novamente para receber outro código.', 403);
        }
    }
}
