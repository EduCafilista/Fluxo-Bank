<?php

namespace App\Services;

use App\Exceptions\RegraDeNegocioException;
use App\Exceptions\SaldoInsuficienteException;
use App\Models\Cartao;
use App\Models\Conta;
use App\Models\Transacao;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Support\Carbon;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Contracts\Pagination\Paginator;

class CompraDebitoSimuladaService
{
    public function __construct(
        private LancamentoService $lancamentos,
        private AvisoViagemService $viagens,
    ) {}

    public function historico(Cartao $cartao, int $titularId): Paginator
    {
        return DB::table('compras_debito_simuladas as compra')
            ->join('transacoes', 'transacoes.id', '=', 'compra.transacao_id')
            ->leftJoin('chamados_suporte as chamado', function (JoinClause $join) use ($titularId) {
                $join->on('chamado.compra_debito_id', '=', 'compra.id')->where('chamado.user_id', $titularId);
            })->where('compra.cartao_id', $cartao->id)->orderByDesc('compra.id')
            ->simplePaginate(30, ['compra.id', 'compra.estabelecimento', 'compra.valor_centavos', 'compra.created_at',
                'transacoes.status', 'chamado.id as protocolo', 'chamado.status as contestacao_status'])
            ->through(fn (object $compra) => [
                'id' => $compra->id,
                'estabelecimento' => $compra->estabelecimento,
                'valor_centavos' => $compra->valor_centavos,
                'data' => Carbon::parse($compra->created_at)->toIso8601String(),
                'status' => $compra->status,
                'pode_contestar' => $compra->status === Transacao::STATUS_EFETIVADA && $compra->protocolo === null,
                'protocolo' => $compra->protocolo,
                'contestacao_status' => $compra->contestacao_status,
            ]);
    }

    public function comprar(Cartao $cartao, int $valorCentavos, string $estabelecimento, string $chave, bool $online = false, ?string $localidade = null): array
    {
        if ($valorCentavos <= 0) {
            throw new RegraDeNegocioException('O valor deve ser positivo.');
        }

        $idempotencia = 'debito:'.hash('sha256', $cartao->id.'|'.$chave);
        $dados = [$cartao->id, $valorCentavos, $estabelecimento, $online];
        if ($localidade !== null) {
            $dados[] = $localidade;
        }
        $fingerprint = hash('sha256', json_encode($dados, JSON_UNESCAPED_UNICODE));

        return DB::transaction(function () use ($cartao, $valorCentavos, $estabelecimento, $online, $idempotencia, $fingerprint, $localidade) {
            // A conta é travada primeiro; outras compras da mesma conta são serializadas.
            $conta = Conta::whereKey($cartao->conta_id)->lockForUpdate()->firstOrFail();
            $registro = DB::table('compras_debito_simuladas')->where('chave_idempotencia', $idempotencia)->first();
            if ($registro) {
                if (! hash_equals($registro->fingerprint, $fingerprint)) {
                    throw new RegraDeNegocioException('Chave de idempotência reutilizada com dados diferentes.', 409);
                }

                return ['transacao' => Transacao::findOrFail($registro->transacao_id)->load('lancamentos'), 'repetida' => true];
            }

            $cartaoAtual = Cartao::whereKey($cartao->id)->lockForUpdate()->firstOrFail();
            if ($cartaoAtual->modalidade !== Cartao::MODALIDADE_DEBITO || ! $cartaoAtual->ativo()) {
                throw new RegraDeNegocioException('Cartão de débito inexistente ou inativo.');
            }
            if ($cartaoAtual->expirado()) {
                throw new RegraDeNegocioException('Cartão vencido.');
            }
            if (! $conta->podeDebitar()) {
                throw new RegraDeNegocioException('Conta não está habilitada para débito.', 403);
            }
            if ($online && $cartaoAtual->fisico && ! $cartaoAtual->fisico->permite_compras_online) {
                throw new RegraDeNegocioException('Compras online desabilitadas para este cartão.', 403);
            }
            if ($online && ! $cartaoAtual->fisico && ! $cartaoAtual->virtual) {
                throw new RegraDeNegocioException('Cartão sem modalidade física ou virtual válida.', 403);
            }
            if ($localidade && Str::upper(Str::ascii($localidade)) !== Str::upper(Str::ascii(config('fluxo.compras.localidade_referencia')))
                && ! $this->viagens->existeAvisoAtivo($cartaoAtual, $localidade)) {
                throw new RegraDeNegocioException('Compra simulada em localidade divergente. Cadastre um aviso de viagem para esse cartão.', 403);
            }

            if ($conta->saldo() < $valorCentavos) {
                throw new SaldoInsuficienteException;
            }
            if ($valorCentavos > $cartaoAtual->limite_atual_centavos) {
                throw new RegraDeNegocioException('A compra ultrapassa o limite atual deste cartão.');
            }

            $transacao = $this->lancamentos->debitar(
                $conta, $valorCentavos, 'COMPRA_DEBITO',
                'Compra débito simulada - '.$estabelecimento, $idempotencia
            );
            DB::table('compras_debito_simuladas')->insert([
                'cartao_id' => $cartaoAtual->id,
                'transacao_id' => $transacao->id,
                'valor_centavos' => $valorCentavos,
                'estabelecimento' => $estabelecimento,
                'online' => $online,
                'chave_idempotencia' => $idempotencia,
                'fingerprint' => $fingerprint,
                'created_at' => now(),
            ]);
            app(AuditoriaService::class)->registrar('MOVIMENTACAO', 'COMPRA_DEBITO_SIMULADA', [
                'cartao_id' => $cartaoAtual->id, 'transacao_id' => $transacao->id,
                'valor_centavos' => $valorCentavos, 'estabelecimento' => $estabelecimento,
            ], 'transacoes', (string) $transacao->id);

            return ['transacao' => $transacao->load('lancamentos'), 'repetida' => false];
        });
    }
}
