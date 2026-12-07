<?php

namespace App\Services;

use App\Exceptions\RegraDeNegocioException;
use App\Models\Cartao;
use App\Models\CartaoFisico;
use App\Models\CartaoVirtual;
use App\Models\Conta;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class CartoesService
{
    public const MODALIDADES = [Cartao::MODALIDADE_DEBITO, Cartao::MODALIDADE_CREDITO];

    public function fisicoDisponivel(Conta $conta, string $modalidade): bool
    {
        return $conta->podeDebitar() && ! $conta->cartoes()->where('modalidade', $modalidade)
            ->whereHas('fisico')->where('status', '!=', Cartao::STATUS_CANCELADO)
            ->whereDate('validade', '>=', now()->startOfMonth()->toDateString())->exists();
    }

    public function virtualDisponivel(Cartao $cartao): bool
    {
        $fisico = $cartao->fisico;
        $virtual = $fisico?->cartaoVirtual;

        return $fisico && $cartao->ativo() && ! $cartao->expirado()
            && (! $virtual || $virtual->expira_em->isPast() || $virtual->cartao?->status === Cartao::STATUS_CANCELADO);
    }

    public function emitirFisico(Conta $conta, string $modalidade, ?string $enderecoEntrega = null, ?int $limiteCentavos = null): Cartao
    {
        $modalidade = mb_strtoupper($modalidade);

        if (! in_array($modalidade, self::MODALIDADES, true)) {
            throw new RegraDeNegocioException('Modalidade inválida. Use DEBITO ou CREDITO.');
        }

        $limite = $limiteCentavos ?? (int) config('fluxo.cartoes.limite_aprovado_padrao');

        return DB::transaction(function () use ($conta, $modalidade, $enderecoEntrega, $limite) {
            $conta = Conta::query()->lockForUpdate()->findOrFail($conta->id);
            if (! $conta->podeDebitar()) {
                throw new RegraDeNegocioException('A conta precisa estar aprovada, ativa e desbloqueada para emitir cartão.', 409);
            }
            if (! $this->fisicoDisponivel($conta, $modalidade)) {
                throw new RegraDeNegocioException('Já existe um cartão físico válido nesta modalidade.', 409);
            }
            $cartao = Cartao::create([
                'conta_id' => $conta->id,
                'modalidade' => $modalidade,
                'numero_mascarado' => $this->numeroMascarado(),
                'validade' => now()->addYears((int) config('fluxo.cartoes.validade_anos'))->startOfMonth(),
                'cvv_hash' => Hash::make((string) random_int(100, 999)),
                'status' => Cartao::STATUS_ATIVO,
                'limite_aprovado_centavos' => $limite,
                'limite_atual_centavos' => $limite,
                'dia_fechamento_fatura' => 1,
            ]);

            CartaoFisico::create([
                'cartao_id' => $cartao->id,
                'data_emissao' => now()->toDateString(),
                'endereco_entrega' => $enderecoEntrega,
                'permite_compras_online' => false,
            ]);

            app(AuditoriaService::class)->registrar(
                'MOVIMENTACAO',
                'CARTAO_FISICO_EMITIDO',
                ['cartao_id' => $cartao->id, 'modalidade' => $modalidade],
                'cartoes',
                (string) $cartao->id,
            );

            return $cartao->load(['fisico']);
        });
    }

    public function gerarVirtual(Cartao $cartaoFisico, ?int $limiteCentavos = null): Cartao
    {
        return DB::transaction(function () use ($cartaoFisico, $limiteCentavos) {
            $conta = Conta::query()->lockForUpdate()->findOrFail($cartaoFisico->conta_id);
            $cartaoFisico = $conta->cartoes()->with(['fisico', 'virtual'])->lockForUpdate()->findOrFail($cartaoFisico->id);

            if (! $conta->podeDebitar()) {
                throw new RegraDeNegocioException('A conta precisa estar aprovada, ativa e desbloqueada para gerar cartão virtual.', 403);
            }
            if (! $cartaoFisico->ativo()) {
                throw new RegraDeNegocioException('O cartão físico precisa estar ativo para gerar o virtual.');
            }
            if (! $cartaoFisico->fisico) {
                throw new RegraDeNegocioException('Este cartão não possui instância física.');
            }
            if ($cartaoFisico->expirado()) {
                throw new RegraDeNegocioException('O cartão físico está vencido.');
            }
            if (! $this->virtualDisponivel($cartaoFisico)) {
                throw new RegraDeNegocioException('Este cartão físico já possui um virtual dentro da validade.', 409);
            }
            if ($limiteCentavos !== null && $limiteCentavos > $cartaoFisico->limite_aprovado_centavos) {
                throw new RegraDeNegocioException('O limite do virtual deve caber no limite aprovado do cartão físico.');
            }

            $expiraEm = now()->addDays((int) config('fluxo.cartoes.dias_virtual'));
            $cartaoVirtual = Cartao::create([
                'conta_id' => $cartaoFisico->conta_id,
                'modalidade' => $cartaoFisico->modalidade,
                'numero_mascarado' => $this->numeroMascarado(),
                'validade' => $expiraEm,
                'cvv_hash' => Hash::make((string) random_int(100, 999)),
                'status' => Cartao::STATUS_ATIVO,
                'limite_aprovado_centavos' => $limiteCentavos ?? $cartaoFisico->limite_aprovado_centavos,
                'limite_atual_centavos' => $limiteCentavos ?? $cartaoFisico->limite_atual_centavos,
                'dia_fechamento_fatura' => $cartaoFisico->dia_fechamento_fatura,
            ]);

            CartaoVirtual::create([
                'cartao_id' => $cartaoVirtual->id,
                'cartao_fisico_id' => $cartaoFisico->fisico->id,
                'gerado_em' => now(),
                'expira_em' => $expiraEm,
            ]);

            app(AuditoriaService::class)->registrar(
                'MOVIMENTACAO',
                'CARTAO_VIRTUAL_GERADO',
                ['cartao_id' => $cartaoVirtual->id, 'origem' => $cartaoFisico->id],
                'cartoes_virtuais',
                (string) $cartaoVirtual->id,
            );

            return $cartaoVirtual->load('virtual');
        });
    }

    public function dadosVirtuais(Conta $conta, Cartao $cartao): array
    {
        return DB::transaction(function () use ($conta, $cartao) {
            $conta = Conta::query()->lockForUpdate()->findOrFail($conta->id);
            $cartao = $conta->cartoes()->lockForUpdate()->findOrFail($cartao->id);
            $virtual = $cartao->virtual()->lockForUpdate()->firstOrFail();
            if (! $conta->podeDebitar() || ! $cartao->ativo() || $cartao->expirado()) {
                throw new RegraDeNegocioException('Os dados ficam disponíveis quando a conta e o cartão virtual estão ativos.', 409);
            }

            if ($virtual->numero_cartao === null || $virtual->cvv === null) {
                // A faixa 0000 identifica o cartão acadêmico, sem emissor de pagamentos.
                $virtual->numero_cartao = '0000'.str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT).substr($cartao->numero_mascarado, -4);
                $virtual->cvv = str_pad((string) random_int(0, 999), 3, '0', STR_PAD_LEFT);
                $virtual->save();
                $cartao->update(['cvv_hash' => Hash::make($virtual->cvv)]);
            }

            return [
                'numero_cartao' => $virtual->numero_cartao,
                'validade' => $cartao->validade->format('m/Y'),
                'cvv' => $virtual->cvv,
                'expira_em' => $virtual->expira_em->toIso8601String(),
                'titular' => $conta->user->name,
            ];
        });
    }

    public function bloqueio(Cartao $cartao, bool $bloquear): Cartao
    {
        if ($cartao->status === Cartao::STATUS_CANCELADO || $cartao->expirado()) {
            throw new RegraDeNegocioException('Cartão cancelado ou vencido não pode ser alterado.');
        }

        $cartao->update(['status' => $bloquear ? Cartao::STATUS_BLOQUEADO : Cartao::STATUS_ATIVO]);

        app(AuditoriaService::class)->registrar(
            'MOVIMENTACAO',
            $bloquear ? 'CARTAO_BLOQUEADO' : 'CARTAO_DESBLOQUEADO',
            ['cartao_id' => $cartao->id],
            'cartoes',
            (string) $cartao->id,
        );

        return $cartao->refresh();
    }

    public function ajustarLimite(Cartao $cartao, int $novoLimiteCentavos): Cartao
    {
        if ($novoLimiteCentavos < 0) {
            throw new RegraDeNegocioException('O limite não pode ser negativo.');
        }

        if ($novoLimiteCentavos > $cartao->limite_aprovado_centavos) {
            throw new RegraDeNegocioException(
                'Limite acima do teto pré-aprovado (máx. '.number_format($cartao->limite_aprovado_centavos / 100, 2, ',', '.').').',
            );
        }

        $cartao->update(['limite_atual_centavos' => $novoLimiteCentavos]);

        return $cartao->refresh();
    }

    public function definirComprasOnline(Cartao $cartao, bool $permitir): CartaoFisico
    {
        $fisico = $cartao->fisico;

        if (! $fisico) {
            throw new RegraDeNegocioException('Somente o cartão físico possui a flag de compras on-line.');
        }

        $fisico->update(['permite_compras_online' => $permitir]);

        return $fisico->refresh();
    }

    private function numeroMascarado(): string
    {
        $final = str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);

        return '**** **** **** '.$final;
    }
}
