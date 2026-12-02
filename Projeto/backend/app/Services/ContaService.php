<?php

namespace App\Services;

use App\Exceptions\RegraDeNegocioException;
use App\Models\Agendamento;
use App\Models\ChavePix;
use App\Models\Cliente;
use App\Models\Conta;
use App\Models\Lancamento;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class ContaService
{
    public function saldo(Conta $conta): int
    {
        return $conta->saldo();
    }

    public function extrato(Conta $conta, int $porPagina = 50): LengthAwarePaginator
    {
        $porPagina = min(max($porPagina, 1), 50);

        return $conta->lancamentos()
            ->with('transacao:id,tipo,status,descricao,created_at')
            ->latest('id')
            ->paginate($porPagina);
    }

    public function bloquear(Conta $conta, string $motivo): Conta
    {
        return $this->alterar($conta, function (Conta $conta) use ($motivo) {
            if ($conta->status_abertura !== Conta::ABERTURA_APROVADA || $conta->bloqueio_backoffice) {
                throw new RegraDeNegocioException('O bloqueio preventivo exige uma conta aprovada e disponível.');
            }

            $conta->update(['bloqueada' => true, 'status' => Conta::STATUS_BLOQUEADA]);
            $this->registrar($conta, 'CONTA_BLOQUEADA_CLIENTE', ['motivo' => $motivo]);
        });
    }

    public function desbloquear(Conta $conta, bool $porAdministrador = false): Conta
    {
        return $this->alterar($conta, function (Conta $conta) use ($porAdministrador) {
            if ($conta->status_abertura !== Conta::ABERTURA_APROVADA) {
                throw new RegraDeNegocioException('Conta com abertura não aprovada não pode ser desbloqueada.');
            }

            if ($conta->bloqueio_backoffice && ! $porAdministrador) {
                throw new RegraDeNegocioException('O bloqueio por fraude deve ser analisado pela administração.', 403);
            }

            if ($conta->bloqueio_backoffice) {
                $conta->cliente?->update(['status' => Cliente::STATUS_ATIVO]);
            }

            $conta->update(['bloqueada' => false, 'bloqueio_backoffice' => false, 'status' => Conta::STATUS_ATIVA]);
            $this->registrar($conta, 'CONTA_DESBLOQUEADA', ['administrativo' => $porAdministrador]);
        });
    }

    public function encerrar(Conta $conta): Conta
    {
        return DB::transaction(function () use ($conta) {
            $conta = Conta::query()->lockForUpdate()->findOrFail($conta->id);

            if ($conta->estaEncerrada()) {
                return $conta;
            }

            if ($conta->tipo_conta === 'INSTITUCIONAL') {
                throw new RegraDeNegocioException('A conta institucional é protegida.');
            }

            if ($conta->saldo() !== 0) {
                throw new RegraDeNegocioException('Só é possível encerrar a conta com saldo zerado.');
            }

            if ($conta->agendamentos()->where('status', Agendamento::STATUS_AGENDADO)->exists()) {
                throw new RegraDeNegocioException('Cancele os agendamentos pendentes antes de encerrar a conta.');
            }

            $conta->update(['status' => Conta::STATUS_ENCERRADA, 'bloqueada' => true]);
            $conta->chavesPix()->where('status', ChavePix::STATUS_ATIVA)->update([
                'status' => ChavePix::STATUS_REVOGADA, 'desativada_em' => now(),
            ]);
            $this->registrar($conta, 'CONTA_ENCERRADA');

            return $conta;
        });
    }

    public function aprovarAbertura(Conta $conta, ?User $autor = null): Conta
    {
        $autor = $this->autorDaDecisao($autor);

        return $this->alterar($conta, function (Conta $conta) use ($autor) {
            // Repetir a mesma decisão não altera o responsável, a data nem envia
            // outro e-mail. O lock da conta também protege decisões simultâneas.
            if ($conta->status_abertura === Conta::ABERTURA_APROVADA) {
                return;
            }

            $this->exigirKycPendente($conta);
            $cliente = $conta->cliente;
            $idadeMinima = (int) config('fluxo.kyc.idade_minima', 18);
            if ($cliente?->ehPessoaFisica() && $cliente->data_nascimento
                && $cliente->data_nascimento->age < $idadeMinima) {
                throw new RegraDeNegocioException('A aprovação exige a idade mínima de '.$idadeMinima.' anos. A solicitação permanece em análise.');
            }

            $conta->update([
                'status_abertura' => Conta::ABERTURA_APROVADA,
                'status_abertura_atualizado_em' => now(),
                'abertura_decidida_por' => $autor->id,
                'motivo_recusa_abertura' => null,
                'status' => $conta->bloqueio_backoffice ? Conta::STATUS_BLOQUEADA : Conta::STATUS_ATIVA,
                'bloqueada' => $conta->bloqueio_backoffice,
            ]);

            if (! $conta->bloqueio_backoffice) {
                $conta->cliente?->update(['status' => Cliente::STATUS_ATIVO]);
            }

            $this->registrar($conta, 'KYC_APROVADO', autorId: $autor->id);
            $id = $conta->id;
            DB::afterCommit(fn () => app(NotificacaoAberturaService::class)->enviarDecisao($id, true));
        });
    }

    public function recusarAbertura(Conta $conta, string $motivo, ?User $autor = null): Conta
    {
        $autor = $this->autorDaDecisao($autor);
        $motivo = trim($motivo);
        if ($motivo === '' || mb_strlen($motivo) > 190) {
            throw new RegraDeNegocioException('Informe o motivo da recusa com até 190 caracteres.');
        }

        return $this->alterar($conta, function (Conta $conta) use ($motivo, $autor) {
            if ($conta->status_abertura === Conta::ABERTURA_RECUSADA
                && $conta->motivo_recusa_abertura === $motivo) {
                return;
            }

            $this->exigirKycPendente($conta);
            $conta->update([
                'status_abertura' => Conta::ABERTURA_RECUSADA,
                'status_abertura_atualizado_em' => now(),
                'abertura_decidida_por' => $autor->id,
                'motivo_recusa_abertura' => $motivo,
                'status' => Conta::STATUS_BLOQUEADA,
                'bloqueada' => true,
            ]);
            $conta->cliente?->update(['status' => Cliente::STATUS_BLOQUEADO]);
            $this->registrar($conta, 'KYC_RECUSADO', ['motivo' => $motivo], $autor->id);
            $id = $conta->id;
            DB::afterCommit(fn () => app(NotificacaoAberturaService::class)->enviarDecisao($id, false, $motivo));
        });
    }

    public function bloquearPorFraude(Conta $conta, string $motivo): Conta
    {
        return $this->alterar($conta, function (Conta $conta) use ($motivo) {
            $conta->update(['bloqueada' => true, 'bloqueio_backoffice' => true, 'status' => Conta::STATUS_BLOQUEADA]);
            $conta->cliente?->update(['status' => Cliente::STATUS_BLOQUEADO]);
            $this->registrar($conta, 'CONTA_BLOQUEADA_FRAUDE', ['motivo' => $motivo]);
        });
    }

    private function alterar(Conta $conta, callable $alteracao): Conta
    {
        return DB::transaction(function () use ($conta, $alteracao) {
            $conta = Conta::query()->lockForUpdate()->findOrFail($conta->id);

            if ($conta->estaEncerrada() || $conta->tipo_conta === 'INSTITUCIONAL') {
                throw new RegraDeNegocioException('A conta atual não permite esta alteração.');
            }

            $alteracao($conta);

            return $conta;
        });
    }

    private function exigirKycPendente(Conta $conta): void
    {
        if (! in_array($conta->status_abertura, [Conta::ABERTURA_PENDENTE, Conta::ABERTURA_EM_ANALISE], true)) {
            throw new RegraDeNegocioException('Esta solicitação já foi concluída. Atualize a página para consultar a decisão registrada.', 409);
        }
    }

    private function autorDaDecisao(?User $autor): User
    {
        $autor ??= auth()->user();
        if (! $autor || ! User::whereKey($autor->id)
            ->whereIn('perfil', [User::PERFIL_ADMIN, User::PERFIL_ATENDENTE])->exists()) {
            throw new RegraDeNegocioException('A decisão de abertura exige acesso à administração.', 403);
        }

        return $autor;
    }

    private function registrar(Conta $conta, string $evento, array $detalhes = [], ?int $autorId = null): void
    {
        app(AuditoriaService::class)->registrar('MOVIMENTACAO', $evento, $detalhes, 'contas', (string) $conta->id, usuarioId: $autorId);
    }

    public function resumoDoDia(Conta $conta): array
    {
        $lancamentos = Lancamento::where('conta_id', $conta->id)
            ->whereDate('created_at', now()->toDateString())
            ->get();

        return [
            'creditos_centavos' => (int) $lancamentos->where('tipo', 'credito')->sum('valor_centavos'),
            'debitos_centavos' => (int) $lancamentos->where('tipo', 'debito')->sum('valor_centavos'),
            'quantidade' => $lancamentos->count(),
        ];
    }
}
