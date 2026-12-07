<?php

namespace App\Services;

use App\Exceptions\RegraDeNegocioException;
use App\Models\Cartao;
use App\Models\ChamadoSuporte;
use App\Models\Cliente;
use App\Models\Conta;
use App\Models\LimitePix;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Solicitar não altera o cadastro. Aplicação e decisão pertencem à mesma transação. */
class SolicitacaoContaService
{
    public function __construct(
        private ContaService $contas,
        private GestaoUsuariosService $usuarios,
        private ConfiguracaoLimitePixService $configuracaoPix,
        private LimitePixService $limitesPix,
        private CartoesService $cartoes,
        private AuditoriaService $auditoria,
    ) {}

    public function solicitar(User $titular, string $tipo, array $dados = [], string $mensagem = ''): ChamadoSuporte
    {
        Validator::make(['tipo' => $tipo, 'mensagem' => $mensagem], [
            'tipo' => ['required', Rule::in(ChamadoSuporte::TIPOS_SOLICITACAO)],
            'mensagem' => 'nullable|string|max:2000',
        ])->validate();

        return DB::transaction(function () use ($titular, $tipo, $dados, $mensagem) {
            [$titular, $conta] = $this->titularBloqueado($titular);
            [$atuais, $propostos, $cartaoId] = $this->proposta($titular, $conta, $tipo, $dados);
            $emissao = $tipo === ChamadoSuporte::TIPO_EMISSAO_CARTAO;
            $pendente = ChamadoSuporte::query()->where('user_id', $titular->id)->where('tipo', $tipo)
                ->where('cartao_id', $cartaoId)->whereNull('decisao')
                ->whereIn('status', [ChamadoSuporte::STATUS_ABERTO, ChamadoSuporte::STATUS_EM_ATENDIMENTO])
                ->when($emissao, fn ($consulta) => $consulta->where('modalidade_emissao', $propostos['modalidade']))
                ->lockForUpdate()->first();
            if ($pendente) {
                if ($pendente->dados_solicitados === $propostos) {
                    return $pendente;
                }
                throw new RegraDeNegocioException("Já existe uma solicitação deste tipo em análise (#{$pendente->id}). Aguarde a decisão antes de enviar outra alteração.", 409);
            }

            $chamado = new ChamadoSuporte([
                'user_id' => $titular->id, 'conta_id' => $conta->id, 'cartao_id' => $cartaoId,
                'tipo' => $tipo, 'assunto' => ChamadoSuporte::rotulosTipos()[$tipo],
                'modalidade_emissao' => $emissao ? $propostos['modalidade'] : null,
                'mensagem' => trim($mensagem) ?: ($emissao
                    ? 'Solicito a emissão deste cartão.' : 'Solicito a análise desta alteração.'),
                'status' => ChamadoSuporte::STATUS_ABERTO, 'dados_atuais' => $atuais,
                'dados_solicitados' => $propostos,
            ]);
            $chamado->registrarHistorico('ABERTURA', $titular, $chamado->mensagem);
            $chamado->save();
            $this->registrar('SOLICITACAO_CRIADA', $chamado, $titular);

            return $chamado;
        }, 3);
    }

    public function emissoesPendentes(User $titular, Conta $conta): Collection
    {
        return $titular->chamados()->where('conta_id', $conta->id)
            ->where('tipo', ChamadoSuporte::TIPO_EMISSAO_CARTAO)->whereNull('decisao')
            ->whereIn('status', [ChamadoSuporte::STATUS_ABERTO, ChamadoSuporte::STATUS_EM_ATENDIMENTO])->latest('id')->get();
    }

    public function modalidadesDisponiveis(Conta $conta, Collection $pendentes): array
    {
        return array_values(array_filter(CartoesService::MODALIDADES, fn (string $modalidade) =>
            $this->cartoes->fisicoDisponivel($conta, $modalidade) && ! $pendentes->contains(
                fn (ChamadoSuporte $p) => $p->cartao_id === null && $p->modalidade_emissao === $modalidade)));
    }

    /** Reduções são imediatas. Havendo qualquer aumento, o conjunto aguarda análise. */
    public function ajustarLimitesPix(User $titular, int $porTransacao, int $diario, int $noturno): LimitePix|ChamadoSuporte
    {
        return DB::transaction(function () use ($titular, $porTransacao, $diario, $noturno) {
            [$titular, $conta] = $this->titularBloqueado($titular);
            $this->exigirAberturaAprovada($conta);
            $this->configuracaoPix->validar($porTransacao, $diario, $noturno);
            $dados = ['por_transacao' => $porTransacao, 'diario' => $diario, 'noturno' => $noturno];
            if ($this->temAumento($dados, $this->limitesAtuais($conta))) {
                return $this->solicitar($titular, ChamadoSuporte::TIPO_LIMITE_PIX, $dados);
            }

            return $this->configuracaoPix->ajustar($conta, $porTransacao, $diario, $noturno);
        }, 3);
    }

    public function ajustarLimiteCartao(User $titular, Cartao $cartao, int $limiteCentavos): Cartao|ChamadoSuporte
    {
        return DB::transaction(function () use ($titular, $cartao, $limiteCentavos) {
            [$titular, $conta] = $this->titularBloqueado($titular);
            $this->exigirAberturaAprovada($conta);
            $cartao = $conta->cartoes()->lockForUpdate()->findOrFail($cartao->id);
            $this->validarLimiteCartao($cartao, $limiteCentavos);
            if ($limiteCentavos > $cartao->limite_atual_centavos) {
                return $this->solicitar($titular, ChamadoSuporte::TIPO_LIMITE_CARTAO, [
                    'cartao_id' => $cartao->id, 'limite_centavos' => $limiteCentavos,
                ]);
            }

            return $this->cartoes->ajustarLimite($cartao, $limiteCentavos);
        }, 3);
    }

    public function aprovar(ChamadoSuporte $chamado, User $autor, string $resposta, ?int $limiteEmissao = null): ChamadoSuporte
    {
        return $this->decidir($chamado, $autor, ChamadoSuporte::DECISAO_APROVADA, $resposta, $limiteEmissao);
    }

    public function recusar(ChamadoSuporte $chamado, User $autor, string $resposta): ChamadoSuporte
    {
        return $this->decidir($chamado, $autor, ChamadoSuporte::DECISAO_RECUSADA, $resposta);
    }

    private function decidir(ChamadoSuporte $referencia, User $autor, string $decisao, string $resposta, ?int $limiteEmissao = null): ChamadoSuporte
    {
        $resposta = Validator::make(['resposta' => trim($resposta)], ['resposta' => 'required|string|max:4000'])->validate()['resposta'];

        return DB::transaction(function () use ($referencia, $autor, $decisao, $resposta, $limiteEmissao) {
            // A mesma trava usada por mudanças de perfil impede que a autorização
            // seja revogada entre a checagem do administrador e a aplicação.
            DB::select("select pg_advisory_xact_lock(hashtext('fluxo:gestao-usuarios'))");
            $referencia = ChamadoSuporte::findOrFail($referencia->id);
            $autor = User::findOrFail($autor->id);
            if ($autor->perfil !== User::PERFIL_ADMIN || $autor->id === $referencia->user_id) {
                throw new RegraDeNegocioException('A decisão desta solicitação exige outro usuário administrador.', 403);
            }
            // Mesma ordem de locks da criação e das reduções: titular, conta, chamado.
            $titular = User::withTrashed()->lockForUpdate()->findOrFail($referencia->user_id);
            $conta = Conta::query()->where('user_id', $titular->id)->lockForUpdate()->find($referencia->conta_id);
            $chamado = ChamadoSuporte::query()->lockForUpdate()->findOrFail($referencia->id);
            if (! $chamado->ehSolicitacao()) {
                throw new RegraDeNegocioException('Chamados de suporte são concluídos por uma resposta, sem aprovação de alteração.', 422);
            }
            if (! $chamado->pendente()) {
                if ($chamado->decisao === $decisao && $chamado->resposta === $resposta
                    && ($chamado->tipo !== ChamadoSuporte::TIPO_EMISSAO_CARTAO || $chamado->limite_emissao_centavos === $limiteEmissao)) {
                    return $chamado;
                }
                throw new RegraDeNegocioException('Esta solicitação já possui uma decisão definitiva.', 409);
            }

            if ($decisao === ChamadoSuporte::DECISAO_APROVADA) {
                if ($titular->trashed() || $titular->perfil !== User::PERFIL_CLIENTE || ! $conta || $conta->estaEncerrada() || $conta->tipo_conta === 'INSTITUCIONAL') {
                    throw new RegraDeNegocioException('O titular ou a conta mudou desde o envio. Esta solicitação não pode ser aprovada.', 409);
                }
                $titular->setRelation('cliente', $titular->cliente()->lockForUpdate()->first());
                if (! $titular->cliente) {
                    throw new RegraDeNegocioException('O cadastro do titular não está disponível.', 409);
                }
                $this->aplicar($chamado, $titular, $conta, $autor, $limiteEmissao);
            }

            $chamado->fill([
                'status' => ChamadoSuporte::STATUS_RESOLVIDO, 'decisao' => $decisao,
                'resposta' => $resposta, 'decidida_por' => $autor->id, 'decidida_em' => now(),
                'atendente_id' => $autor->id, 'respondido_em' => now(),
            ]);
            $chamado->registrarHistorico($decisao, $autor, $resposta);
            $chamado->save();
            $this->registrar('SOLICITACAO_'.$decisao, $chamado, $autor);

            return $chamado;
        }, 3);
    }

    private function aplicar(ChamadoSuporte $chamado, User $titular, Conta $conta, User $autor, ?int $limiteEmissao): void
    {
        $dados = $chamado->dados_solicitados ?? [];
        $anteriores = $chamado->dados_atuais ?? [];
        switch ($chamado->tipo) {
            case ChamadoSuporte::TIPO_EMISSAO_CARTAO:
                if ($limiteEmissao === null || $limiteEmissao < 0) {
                    throw new RegraDeNegocioException('Informe o limite inicial do cartão para aprovar a emissão.');
                }
                $cartao = $dados['formato'] === 'FISICO'
                    ? $this->cartoes->emitirFisico($conta, $dados['modalidade'], $dados['endereco_entrega'] ?? null, $limiteEmissao)
                    : $this->cartoes->gerarVirtual($conta->cartoes()->findOrFail($chamado->cartao_id), $limiteEmissao);
                $chamado->fill(['cartao_emitido_id' => $cartao->id, 'limite_emissao_centavos' => $limiteEmissao]);
                break;
            case ChamadoSuporte::TIPO_ALTERACAO_CADASTRAL:
                $atuais = Arr::only($this->cadastroAtual($titular), array_keys($anteriores));
                $this->exigirSnapshot($anteriores, $atuais);
                $dados = $this->validarCadastro($titular, $dados);
                $this->usuarios->editar($titular, $dados, $autor);
                break;
            case ChamadoSuporte::TIPO_LIMITE_PIX:
                $this->exigirAberturaAprovada($conta);
                $this->exigirSnapshot($anteriores, $this->limitesAtuais($conta));
                $this->configuracaoPix->ajustar($conta, $dados['por_transacao'], $dados['diario'], $dados['noturno']);
                break;
            case ChamadoSuporte::TIPO_LIMITE_CARTAO:
                $this->exigirAberturaAprovada($conta);
                $cartao = $conta->cartoes()->lockForUpdate()->findOrFail($chamado->cartao_id);
                $this->exigirSnapshot($anteriores, ['limite_centavos' => $cartao->limite_atual_centavos]);
                $this->validarLimiteCartao($cartao, $dados['limite_centavos']);
                $this->cartoes->ajustarLimite($cartao, $dados['limite_centavos']);
                break;
            case ChamadoSuporte::TIPO_DESBLOQUEIO_CONTA:
                $this->exigirSnapshot($anteriores, $this->estadoConta($conta));
                $this->contas->desbloquear($conta, porAdministrador: true);
                break;
            case ChamadoSuporte::TIPO_ENCERRAMENTO_CONTA:
                $this->exigirSnapshot($anteriores, $this->estadoConta($conta));
                // Saldo e agendamentos são verificados de novo sob lock no serviço.
                $this->contas->encerrar($conta);
                break;
        }
    }

    /** @return array{array, array, ?int} */
    private function proposta(User $titular, Conta $conta, string $tipo, array $dados): array
    {
        switch ($tipo) {
            case ChamadoSuporte::TIPO_EMISSAO_CARTAO:
                return $this->propostaEmissao($conta, $dados);
            case ChamadoSuporte::TIPO_ALTERACAO_CADASTRAL:
                $dados = $this->validarCadastro($titular, $dados);
                $cadastro = $this->cadastroAtual($titular);
                $dados = array_filter($dados, fn ($v, $k) => $v !== ($cadastro[$k] ?? null), ARRAY_FILTER_USE_BOTH);
                if (! $dados) {
                    throw new RegraDeNegocioException('Informe ao menos um dado diferente do cadastro atual.');
                }

                return [Arr::only($cadastro, array_keys($dados)), $dados, null];
            case ChamadoSuporte::TIPO_LIMITE_PIX:
                $this->exigirAberturaAprovada($conta);
                $dados = $this->validarDados($dados, ['por_transacao' => 'required|integer|min:1', 'diario' => 'required|integer|min:1', 'noturno' => 'required|integer|min:1']);
                $dados = array_map('intval', $dados);
                $this->configuracaoPix->validar($dados['por_transacao'], $dados['diario'], $dados['noturno']);
                $atuais = $this->limitesAtuais($conta);
                if (! $this->temAumento($dados, $atuais)) {
                    throw new RegraDeNegocioException('Reduções de limite são imediatas. Use o ajuste de limites Pix.');
                }

                return [$atuais, $dados, null];
            case ChamadoSuporte::TIPO_LIMITE_CARTAO:
                $this->exigirAberturaAprovada($conta);
                $dados = $this->validarDados($dados, ['cartao_id' => 'required|integer|min:1', 'limite_centavos' => 'required|integer|min:0']);
                $cartao = $conta->cartoes()->lockForUpdate()->findOrFail($dados['cartao_id']);
                $limite = (int) $dados['limite_centavos'];
                $this->validarLimiteCartao($cartao, $limite);
                if ($limite <= $cartao->limite_atual_centavos) {
                    throw new RegraDeNegocioException('Reduções de limite são imediatas. Use o ajuste do limite do cartão.');
                }

                return [['limite_centavos' => $cartao->limite_atual_centavos], ['limite_centavos' => $limite], $cartao->id];
            case ChamadoSuporte::TIPO_DESBLOQUEIO_CONTA:
                $this->validarDados($dados, []);
                $this->exigirAberturaAprovada($conta);
                if (! $conta->bloqueada) {
                    throw new RegraDeNegocioException('Esta conta já está desbloqueada.');
                }

                return [$this->estadoConta($conta), ['status' => Conta::STATUS_ATIVA, 'bloqueada' => false, 'bloqueio_backoffice' => false], null];
            case ChamadoSuporte::TIPO_ENCERRAMENTO_CONTA:
                $this->validarDados($dados, []);
                if ($conta->saldo() !== 0) {
                    throw new RegraDeNegocioException('Só é possível encerrar a conta com saldo zerado.');
                }
                if ($conta->agendamentos()->where('status', 'AGENDADO')->exists()) {
                    throw new RegraDeNegocioException('Cancele os agendamentos pendentes antes de solicitar o encerramento.');
                }

                return [$this->estadoConta($conta), ['status' => Conta::STATUS_ENCERRADA, 'bloqueada' => true], null];
        }
        throw new RegraDeNegocioException('Tipo de solicitação inválido.');
    }

    private function propostaEmissao(Conta $conta, array $dados): array
    {
        $dados = $this->validarDados($dados, [
            'formato' => 'required|in:FISICO,VIRTUAL',
            'modalidade' => 'required_if:formato,FISICO|prohibited_unless:formato,FISICO|in:DEBITO,CREDITO',
            'endereco_entrega' => 'prohibited_unless:formato,FISICO|nullable|string|max:190',
            'cartao_id' => 'required_if:formato,VIRTUAL|prohibited_unless:formato,VIRTUAL|integer|min:1',
        ]);
        if (! $conta->podeDebitar()) {
            throw new RegraDeNegocioException('A conta precisa estar aprovada, ativa e desbloqueada para solicitar cartão.', 409);
        }
        if ($dados['formato'] === 'FISICO') {
            if (! $this->cartoes->fisicoDisponivel($conta, $dados['modalidade'])) {
                throw new RegraDeNegocioException('Você já tem um cartão físico válido nesta modalidade.', 409);
            }

            return [[], [
                'formato' => 'FISICO',
                'modalidade' => $dados['modalidade'],
                'endereco_entrega' => $dados['endereco_entrega'] ?? null,
            ], null];
        }

        $fisico = $conta->cartoes()->with(['fisico.cartaoVirtual.cartao', 'virtual'])->findOrFail($dados['cartao_id']);
        if (! $this->cartoes->virtualDisponivel($fisico)) {
            throw new RegraDeNegocioException('Escolha um cartão físico ativo, dentro da validade e sem virtual válido.', 409);
        }

        return [[], ['formato' => 'VIRTUAL', 'modalidade' => $fisico->modalidade], $fisico->id];
    }

    /** Locks e validação de titular são repetidos no serviço, inclusive para chamadas fora de HTTP. */
    private function titularBloqueado(User $referencia): array
    {
        $titular = User::query()->lockForUpdate()->findOrFail($referencia->id);
        if ($titular->perfil !== User::PERFIL_CLIENTE) {
            throw new RegraDeNegocioException('Esta solicitação é exclusiva do titular da conta.', 403);
        }
        $conta = $titular->conta()->lockForUpdate()->firstOrFail();
        if ($conta->tipo_conta === 'INSTITUCIONAL' || $conta->estaEncerrada()) {
            throw new RegraDeNegocioException('Esta conta não permite novas solicitações.');
        }
        $titular->setRelation('cliente', $titular->cliente()->lockForUpdate()->firstOrFail());

        return [$titular, $conta];
    }

    private function validarCadastro(User $titular, array $dados): array
    {
        $regras = ['email' => ['sometimes', 'required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($titular)]];
        $regras += $titular->cliente->tipo_cliente === Cliente::TIPO_PJ
            ? ['razao_social' => 'sometimes|required|string|max:150', 'representante_legal' => 'sometimes|required|string|max:150']
            : ['name' => 'sometimes|required|string|max:120'];
        $dados = array_map(fn ($v) => is_string($v) ? trim($v) : $v, $dados);

        return $this->validarDados($dados, $regras);
    }

    private function validarDados(array $dados, array $regras): array
    {
        if (array_diff(array_keys($dados), array_keys($regras))) {
            throw ValidationException::withMessages(['dados' => 'Há campos não permitidos para este tipo de solicitação.']);
        }

        return Validator::make($dados, $regras)->validate();
    }

    private function cadastroAtual(User $titular): array
    {
        return ['email' => $titular->email] + ($titular->cliente->tipo_cliente === Cliente::TIPO_PJ
            ? ['razao_social' => $titular->cliente->razao_social, 'representante_legal' => $titular->cliente->representante_legal]
            : ['name' => $titular->name]);
    }

    private function limitesAtuais(Conta $conta): array
    {
        $politica = $this->limitesPix->politica($conta);

        return ['por_transacao' => (int) $politica['por_transacao'], 'diario' => (int) $politica['diario'], 'noturno' => (int) $politica['noturno_por_transacao']];
    }

    private function estadoConta(Conta $conta): array
    {
        return [
            'status' => $conta->status, 'bloqueada' => $conta->bloqueada,
            'bloqueio_backoffice' => $conta->bloqueio_backoffice,
            'versao_conta' => $conta->updated_at?->format('Y-m-d H:i:s.u'),
            // Dois alertas no mesmo segundo podem manter flags e updated_at
            // iguais. O evento append-only ainda distingue o novo bloqueio.
            'ultimo_bloqueio_id' => (int) DB::table('logs_auditoria')
                ->where('tabela', 'contas')->where('registro_id', (string) $conta->id)
                ->whereIn('operacao', ['CONTA_BLOQUEADA_CLIENTE', 'CONTA_BLOQUEADA_FRAUDE'])
                ->max('id'),
        ];
    }

    private function temAumento(array $dados, array $atuais): bool
    {
        foreach ($dados as $campo => $valor) {
            if ($valor > $atuais[$campo]) {
                return true;
            }
        }

        return false;
    }

    private function validarLimiteCartao(Cartao $cartao, int $limite): void
    {
        if ($cartao->status === Cartao::STATUS_CANCELADO || $cartao->expirado()) {
            throw new RegraDeNegocioException('Cartão cancelado ou vencido não permite alteração de limite.');
        }
        if ($limite < 0 || $limite > $cartao->limite_aprovado_centavos) {
            throw new RegraDeNegocioException('O limite deve estar entre zero e o teto pré-aprovado do cartão.');
        }
    }

    private function exigirAberturaAprovada(Conta $conta): void
    {
        if ($conta->status_abertura !== Conta::ABERTURA_APROVADA) {
            throw new RegraDeNegocioException('Aguarde a aprovação da abertura da conta para solicitar esta alteração.');
        }
    }

    private function exigirSnapshot(array $esperado, array $atual): void
    {
        if ($esperado !== $atual) {
            throw new RegraDeNegocioException('Os dados mudaram desde o envio. Recuse esta solicitação e peça ao titular que envie uma nova com os valores atuais.', 409);
        }
    }

    private function registrar(string $evento, ChamadoSuporte $chamado, User $autor): void
    {
        $this->auditoria->registrar('MOVIMENTACAO', $evento, [
            'tipo' => $chamado->tipo, 'conta_id' => $chamado->conta_id, 'cartao_id' => $chamado->cartao_id,
            'status' => $chamado->status, 'decisao' => $chamado->decisao,
        ], 'chamados_suporte', (string) $chamado->id, usuarioId: $autor->id);
    }
}
