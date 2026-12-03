<?php

namespace App\Http\Controllers;

use App\Http\Resources\ChamadoSuporteResource;
use App\Models\Cartao;
use App\Models\ChamadoSuporte;
use App\Models\Transacao;
use App\Services\CartoesService;
use App\Services\ChamadoSuporteService;
use App\Services\SolicitacaoContaService;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class CartaoController extends Controller
{
    public function __construct(private CartoesService $cartoes) {}

    public function index(Request $request): JsonResponse
    {
        $conta = $request->user()->conta()->firstOrFail();

        $cartoes = $conta->cartoes()->with(['fisico.cartaoVirtual', 'virtual'])->orderBy('id')->get();

        return response()->json([
            'cartoes' => $cartoes->map(fn (Cartao $c) => $this->formatar($c)),
        ]);
    }

    public function show(Request $request, Cartao $cartao): JsonResponse
    {
        $this->garantirDono($request, $cartao);

        return response()->json(['cartao' => $this->formatar($cartao->load(['fisico.cartaoVirtual', 'virtual']))]);
    }

    public function compras(Request $request, Cartao $cartao): JsonResponse
    {
        $this->garantirDono($request, $cartao);
        $compras = DB::table('compras_debito_simuladas as compra')
            ->join('transacoes', 'transacoes.id', '=', 'compra.transacao_id')
            ->leftJoin('chamados_suporte as chamado', function (JoinClause $join) use ($request) {
                $join->on('chamado.compra_debito_id', '=', 'compra.id')->where('chamado.user_id', $request->user()->id);
            })->where('compra.cartao_id', $cartao->id)->orderByDesc('compra.id')
            ->simplePaginate(30, ['compra.id', 'compra.estabelecimento', 'compra.valor_centavos', 'compra.created_at',
                'transacoes.status', 'chamado.id as protocolo', 'chamado.status as contestacao_status']);

        return response()->json([
            'compras' => collect($compras->items())->map(fn (object $compra) => [
                'id' => $compra->id,
                'estabelecimento' => $compra->estabelecimento,
                'valor_centavos' => $compra->valor_centavos,
                'data' => Carbon::parse($compra->created_at)->toIso8601String(),
                'status' => $compra->status,
                'pode_contestar' => $compra->status === Transacao::STATUS_EFETIVADA && $compra->protocolo === null,
                'protocolo' => $compra->protocolo,
                'contestacao_status' => $compra->contestacao_status,
            ]),
            'tem_mais' => $compras->hasMorePages(),
        ]);
    }

    public function contestarCompra(Request $request, Cartao $cartao, int $compra, ChamadoSuporteService $servico): JsonResponse
    {
        $this->garantirDono($request, $cartao);
        $dados = $request->validate(['motivo' => 'required|string|max:2000']);
        $chamado = $servico->contestarCompra($request->user(), $cartao, $compra, $dados['motivo']);

        return response()->json([
            'mensagem' => 'Contestação registrada para análise.',
            'chamado' => new ChamadoSuporteResource($chamado),
        ], $chamado->wasRecentlyCreated ? 201 : 200);
    }

    public function store(Request $request): JsonResponse
    {
        $dados = $request->validate([
            'modalidade' => 'required|in:DEBITO,CREDITO,debito,credito',
            'endereco_entrega' => 'nullable|string|max:190',
        ]);

        $conta = $request->user()->conta()->firstOrFail();

        $cartao = $this->cartoes->emitirFisico($conta, $dados['modalidade'], $dados['endereco_entrega'] ?? null);

        return response()->json([
            'mensagem' => 'Cartão físico emitido.',
            'cartao' => $this->formatar($cartao),
        ], 201);
    }

    public function gerarVirtual(Request $request, Cartao $cartao): JsonResponse
    {
        $this->garantirDono($request, $cartao);

        $virtual = $this->cartoes->gerarVirtual($cartao);

        return response()->json([
            'mensagem' => 'Cartão virtual gerado a partir do cartão físico.',
            'cartao' => $this->formatar($virtual->load('virtual')),
        ], 201);
    }

    public function bloqueio(Request $request, Cartao $cartao): JsonResponse
    {
        $this->garantirDono($request, $cartao);

        $dados = $request->validate(['bloquear' => 'required|boolean']);

        $cartao = $this->cartoes->bloqueio($cartao, (bool) $dados['bloquear']);

        return response()->json([
            'mensagem' => $dados['bloquear'] ? 'Cartão bloqueado.' : 'Cartão desbloqueado.',
            'cartao' => $this->formatar($cartao->load(['fisico', 'virtual'])),
        ]);
    }

    public function limite(Request $request, Cartao $cartao, SolicitacaoContaService $servico): JsonResponse
    {
        $this->garantirDono($request, $cartao);

        $dados = $request->validate(['limite_centavos' => 'required|integer|min:0']);

        $resultado = $servico->ajustarLimiteCartao($request->user(), $cartao, (int) $dados['limite_centavos']);
        if ($resultado instanceof ChamadoSuporte) {
            return response()->json([
                'mensagem' => 'Solicitação de aumento do limite enviada para análise.',
                'solicitacao' => new ChamadoSuporteResource($resultado),
                'cartao' => $this->formatar($cartao->refresh()->load(['fisico', 'virtual'])),
            ], 202);
        }
        $cartao = $resultado;

        return response()->json([
            'mensagem' => 'Limite atualizado.',
            'cartao' => $this->formatar($cartao->load(['fisico', 'virtual'])),
        ]);
    }

    public function comprasOnline(Request $request, Cartao $cartao): JsonResponse
    {
        $this->garantirDono($request, $cartao);

        $dados = $request->validate(['permitir' => 'required|boolean']);

        $fisico = $this->cartoes->definirComprasOnline($cartao, (bool) $dados['permitir']);

        return response()->json([
            'mensagem' => $dados['permitir']
                ? 'Compras on-line liberadas no cartão físico.'
                : 'Compras on-line bloqueadas no cartão físico.',
            'permite_compras_online' => $fisico->permite_compras_online,
        ]);
    }

    private function garantirDono(Request $request, Cartao $cartao): void
    {
        $conta = $request->user()->conta()->firstOrFail();

        abort_unless($cartao->conta_id === $conta->id, 404, 'Cartão não encontrado.');
    }

    private function formatar(Cartao $cartao): array
    {
        return [
            'id' => $cartao->id,
            'modalidade' => $cartao->modalidade,
            'numero_mascarado' => $cartao->numero_mascarado,
            'validade' => $cartao->validade?->format('m/Y'),
            'status' => $cartao->status,
            'expirado' => $cartao->expirado(),
            'limite_aprovado_centavos' => $cartao->limite_aprovado_centavos,
            'limite_atual_centavos' => $cartao->limite_atual_centavos,
            'dia_fechamento_fatura' => $cartao->dia_fechamento_fatura,
            'fisico' => $cartao->fisico ? [
                'data_emissao' => $cartao->fisico->data_emissao?->toDateString(),
                'permite_compras_online' => $cartao->fisico->permite_compras_online,
                'cartao_virtual_id' => $cartao->fisico->cartaoVirtual?->cartao_id,
            ] : null,
            'virtual' => $cartao->virtual ? [
                'gerado_em' => $cartao->virtual->gerado_em?->toIso8601String(),
                'expira_em' => $cartao->virtual->expira_em?->toIso8601String(),
            ] : null,
        ];
    }
}
