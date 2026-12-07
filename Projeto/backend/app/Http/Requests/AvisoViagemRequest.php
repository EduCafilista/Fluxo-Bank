<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AvisoViagemRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if ($this->routeIs('web.travel.*') && is_string($this->input('localidades'))) {
            $this->merge(['localidades' => preg_split('/\s*,\s*/u', trim($this->input('localidades')), -1, PREG_SPLIT_NO_EMPTY)]);
        }
    }

    public function rules(): array
    {
        return [
            'cartao_id' => 'required|integer|min:1',
            'localidades' => 'required|array|min:1|max:10',
            'localidades.*' => 'required|string|max:60',
            'data_inicio' => 'required|date_format:Y-m-d',
            'data_fim' => 'required|date_format:Y-m-d|after_or_equal:data_inicio',
        ];
    }

    public function messages(): array
    {
        return [
            'localidades.required' => 'Informe ao menos um destino.',
            'localidades.max' => 'Informe até 10 destinos.',
            'localidades.*.max' => 'Cada destino pode ter até 60 caracteres.',
            'data_fim.after_or_equal' => 'A data final deve ser igual ou posterior à data inicial.',
        ];
    }
}
