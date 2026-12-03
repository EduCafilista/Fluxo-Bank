<?php

namespace App\Http\Controllers;

use App\Http\Resources\ChamadoSuporteResource;
use App\Models\ChamadoSuporte;
use App\Services\ChamadoSuporteService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ChamadoSuporteController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        return response()->json([
            'chamados' => ChamadoSuporteResource::collection($request->user()->chamados()->latest('id')->get()),
        ]);
    }

    public function store(Request $request, ChamadoSuporteService $servico): JsonResponse
    {
        $dados = $request->validate([
            'assunto' => 'required|string|max:120',
            'mensagem' => 'required|string|max:2000',
        ]);

        $chamado = $servico->abrir($request->user(), $dados['assunto'], $dados['mensagem']);

        return response()->json(['mensagem' => 'Chamado aberto.', 'chamado' => new ChamadoSuporteResource($chamado)], 201);
    }

    public function show(Request $request, ChamadoSuporte $chamado): JsonResponse
    {
        abort_unless($chamado->user_id === $request->user()->id, 404, 'Chamado não encontrado.');

        return response()->json(new ChamadoSuporteResource($chamado));
    }
}
