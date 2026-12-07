<?php

namespace App\Http\Controllers;

use App\Http\Resources\ChamadoSuporteResource;
use App\Models\Cartao;
use App\Models\ChamadoSuporte;
use App\Services\CartoesService;
use App\Services\ChamadoSuporteService;
use App\Services\CompraDebitoSimuladaService;
use App\Services\SolicitacaoContaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CartaoController extends Controller
{
    public function __construct(private CartoesService $cartoes, private SolicitacaoContaService $solicitacoes) {}

    public function index(Request $request): JsonResponse
    {
        $conta = $request->user()->conta()->firstOrFail();

        $cartoes = $conta->cartoes()->with(['fisico.cartaoVirtual', 'virtual'])->latest('id')->get();
        $pendentes = $this->solicitacoes->emissoesPendentes($request->user(), $conta);

        return response()->json([
            'cartoes' => $cartoes->map(fn (Cartao $c) => $this->formatar($c)),
            'modalidades_disponiveis' => $this->solicitacoes->modalidadesDisponiveis($conta, $pendentes),
            'emissoes_pendentes' => ChamadoSuporteResource::collection($pendentes),
        ]);
    }

    public function show(Request $request, Cartao $cartao): JsonResponse
    {
        $this->garantirDono($request, $cartao);

        $cartao->load(['conta', 'fisico.cartaoVirtual.cartao', 'virtual']);
        $pendente = $this->solicitacoes->emissoesPendentes($request->user(), $cartao->conta)->firstWhere('cartao_id', $cartao->id);

        return response()->json(['cartao' => $this->formatar($cartao) + [
            'pode_cancelar' => ! $cartao->cancelado(),
            'pode_solicitar_virtual' => $cartao->conta->podeDebitar() && $this->cartoes->virtualDisponivel($cartao) && ! $pendente,
            'pode_consultar_dados' => $cartao->virtual && $cartao->conta->podeDebitar() && $cartao->ativo() && ! $cartao->expirado(),
            'protocolo_virtual_pendente' => $pendente?->id,
        ]]);
    }

    public function dadosVirtuais(Request $request, Cartao $cartao): JsonResponse
    {
        $this->garantirDono($request, $cartao);
        abort_unless($cartao->virtual()->exists(), 404, 'Cartão virtual não encontrado.');
        $request->validate(['current_password' => 'required|current_password:sanctum'], [
            'current_password.current_password' => 'A senha atual não confere.',
        ]);

        return response()->json(['dados' => $this->cartoes->dadosVirtuais($request->user()->conta, $cartao)])
            ->header('Cache-Control', 'private, no-store');
    }

    public function compras(Request $request, Cartao $cartao, CompraDebitoSimuladaService $servico): JsonResponse
    {
        $this->garantirDono($request, $cartao);
        abort_unless($cartao->modalidade === Cartao::MODALIDADE_DEBITO, 404);
        $compras = $servico->historico($cartao, $request->user()->id);

        return response()->json([
            'compras' => $compras->items(),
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

        return $this->solicitarEmissao($request, [
            'formato' => 'FISICO', 'modalidade' => mb_strtoupper($dados['modalidade']),
            'endereco_entrega' => $dados['endereco_entrega'] ?? null,
        ]);
    }

    public function gerarVirtual(Request $request, Cartao $cartao): JsonResponse
    {
        $this->garantirDono($request, $cartao);

        return $this->solicitarEmissao($request, ['formato' => 'VIRTUAL', 'cartao_id' => $cartao->id]);
    }

    private function solicitarEmissao(Request $request, array $dados): JsonResponse
    {
        $pedido = $this->solicitacoes->solicitar($request->user(), ChamadoSuporte::TIPO_EMISSAO_CARTAO, $dados);

        return response()->json([
            'mensagem' => 'Solicitação #'.$pedido->id.' em análise. O cartão aparecerá em Meus cartões após a aprovação.',
            'solicitacao' => new ChamadoSuporteResource($pedido),
        ], 202);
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

    public function cancelar(Request $request, Cartao $cartao): JsonResponse
    {
        $cartao = $this->cartoes->cancelar($cartao, $request->user());

        return response()->json([
            'mensagem' => 'Cartão cancelado definitivamente.',
            'cartao' => $this->formatar($cartao->load(['fisico.cartaoVirtual', 'virtual'])),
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
            ] : null,
        ];
    }
}
