<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Usar apenas após verificar titularidade ou acesso ao backoffice. */
class ChamadoSuporteResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'user_id' => $this->user_id, 'conta_id' => $this->conta_id,
            'cartao_id' => $this->cartao_id, 'compra_debito_id' => $this->compra_debito_id,
            'cartao_emitido_id' => $this->cartao_emitido_id, 'limite_emissao_centavos' => $this->limite_emissao_centavos,
            'modalidade_emissao' => $this->modalidade_emissao,
            'tipo' => $this->tipo, 'tipo_descricao' => $this->rotuloTipo(),
            'assunto' => $this->assunto, 'mensagem' => $this->mensagem,
            'status' => $this->status, 'status_descricao' => $this->rotuloStatus(),
            'decisao' => $this->decisao, 'resposta' => $this->resposta,
            'atendente_id' => $this->atendente_id, 'respondido_em' => $this->respondido_em,
            'decidida_por' => $this->decidida_por, 'decidida_em' => $this->decidida_em,
            'created_at' => $this->created_at, 'updated_at' => $this->updated_at,
            'alteracoes' => $this->alteracoes(), 'historico' => $this->historico ?? [],
            'titular' => $this->whenLoaded('user', fn () => $this->user ? ['id' => $this->user->id, 'nome' => $this->user->name, 'email' => $this->user->email] : null),
        ];
    }
}
