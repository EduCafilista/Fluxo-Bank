<?php

namespace App\Http\Controllers;

use App\Http\Resources\ChamadoSuporteResource;
use App\Models\ChamadoSuporte;
use App\Services\SolicitacaoContaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SolicitacaoContaController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        return response()->json(['solicitacoes' => ChamadoSuporteResource::collection(
            $request->user()->chamados()->whereIn('tipo', ChamadoSuporte::TIPOS_SOLICITACAO)->latest('id')->get(),
        )]);
    }

    public function store(Request $request, SolicitacaoContaService $servico): JsonResponse
    {
        $dados = $request->validate([
            'tipo' => ['required', Rule::in(ChamadoSuporte::TIPOS_SOLICITACAO)],
            'dados' => 'sometimes|array', 'mensagem' => 'nullable|string|max:2000',
            'current_password' => 'required_if:tipo,ALTERACAO_CADASTRAL|string',
        ]);
        if ($dados['tipo'] === ChamadoSuporte::TIPO_ALTERACAO_CADASTRAL
            && ! Hash::check($dados['current_password'], $request->user()->password)) {
            throw ValidationException::withMessages(['current_password' => 'A senha atual não confere.']);
        }
        $chamado = $servico->solicitar($request->user(), $dados['tipo'], $dados['dados'] ?? [], $dados['mensagem'] ?? '');

        return response()->json([
            'mensagem' => 'Solicitação enviada para análise. A alteração será aplicada somente após aprovação.',
            'solicitacao' => new ChamadoSuporteResource($chamado),
        ], 202);
    }

    public function show(Request $request, ChamadoSuporte $chamado): JsonResponse
    {
        abort_unless($chamado->user_id === $request->user()->id && $chamado->ehSolicitacao(), 404);

        return response()->json(['solicitacao' => new ChamadoSuporteResource($chamado)]);
    }

    public function aprovar(Request $request, ChamadoSuporte $chamado, SolicitacaoContaService $servico): JsonResponse
    {
        $emissao = $chamado->tipo === ChamadoSuporte::TIPO_EMISSAO_CARTAO;
        $dados = $request->validate([
            'resposta' => 'required|string|max:4000',
            'limite_emissao_centavos' => [$emissao ? 'required' : 'prohibited', 'integer', 'min:0', 'max:999999999999'],
        ]);

        return response()->json([
            'mensagem' => 'Solicitação aprovada e alteração aplicada.',
            'solicitacao' => new ChamadoSuporteResource($servico->aprovar(
                $chamado, $request->user(), $dados['resposta'], $emissao ? (int) $dados['limite_emissao_centavos'] : null)),
        ]);
    }

    public function recusar(Request $request, ChamadoSuporte $chamado, SolicitacaoContaService $servico): JsonResponse
    {
        $dados = $request->validate(['resposta' => 'required|string|max:4000']);

        return response()->json([
            'mensagem' => 'Solicitação recusada. A alteração não foi aplicada.',
            'solicitacao' => new ChamadoSuporteResource($servico->recusar($chamado, $request->user(), $dados['resposta'])),
        ]);
    }
}
