<?php

namespace App\Http\Controllers;

use App\Http\Requests\AvisoViagemRequest;
use App\Models\AvisoViagem;
use App\Services\AvisoViagemService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AvisoViagemController extends Controller
{
    public function __construct(private AvisoViagemService $avisos) {}

    public function index(Request $request): JsonResponse
    {
        $conta = $request->user()->conta()->firstOrFail();

        return response()->json([
            'avisos' => $this->avisos->listar($conta),
        ]);
    }

    public function store(AvisoViagemRequest $request): JsonResponse
    {
        $dados = $request->validated();
        $conta = $request->user()->conta()->firstOrFail();

        $aviso = $this->avisos->criar(
            $conta,
            $conta->cartoes()->findOrFail($dados['cartao_id']),
            $dados['localidades'],
            $dados['data_inicio'],
            $dados['data_fim'],
        );

        return response()->json([
            'mensagem' => 'Aviso de viagem registrado.',
            'aviso' => $aviso->load('cartao:id,numero_mascarado,modalidade'),
        ], 201);
    }

    public function update(AvisoViagemRequest $request, AvisoViagem $aviso): JsonResponse
    {
        $conta = $request->user()->conta()->firstOrFail();
        abort_unless($aviso->conta_id === $conta->id, 404, 'Aviso não encontrado.');
        $dados = $request->validated();
        $aviso = $this->avisos->editar($aviso, $conta->cartoes()->findOrFail($dados['cartao_id']),
            $dados['localidades'], $dados['data_inicio'], $dados['data_fim']);

        return response()->json([
            'mensagem' => 'Aviso de viagem atualizado.',
            'aviso' => $aviso->load('cartao:id,numero_mascarado,modalidade'),
        ]);
    }

    public function cancelar(Request $request, AvisoViagem $aviso): JsonResponse
    {
        $conta = $request->user()->conta()->firstOrFail();

        abort_unless($aviso->conta_id === $conta->id, 404, 'Aviso não encontrado.');

        return response()->json([
            'mensagem' => 'Aviso de viagem cancelado.',
            'aviso' => $this->avisos->cancelar($aviso)->load('cartao:id,numero_mascarado,modalidade'),
        ]);
    }
}
