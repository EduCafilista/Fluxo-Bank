@php
    $situacao = match($aviso->situacao) {
        'AGENDADO' => 'Agendado', 'ATIVO' => 'Ativo', 'CANCELADO' => 'Cancelado', default => 'Vencido',
    };
@endphp
<div class="detail-item billing-row">
    <div>
        <strong>{{ implode(', ', $aviso->localidades ?? []) }}</strong>
        <div class="muted sm">{{ $aviso->data_inicio->format('d/m/Y') }} a {{ $aviso->data_fim->format('d/m/Y') }} · Cartão final {{ substr($aviso->cartao->numero_mascarado, -4) }}</div>
        @if($aviso->cancelado_em)<div class="muted sm">Cancelado em {{ $aviso->cancelado_em->format('d/m/Y H:i') }}</div>@endif
        @if($aviso->historico)
            <details>
                <summary>Histórico deste aviso</summary>
                @foreach(array_reverse($aviso->historico) as $evento)
                    <p class="muted sm">
                        {{ match($evento['acao']) { 'CRIADO' => 'Criação', 'EDITADO' => 'Edição', 'CANCELADO' => 'Cancelamento', default => 'Dados anteriores' } }}
                        · {{ \Illuminate\Support\Carbon::parse($evento['registrado_em'])->format('d/m/Y H:i') }}<br>
                        {{ implode(', ', $evento['localidades']) }} · Cartão final {{ $evento['cartao_final'] }}<br>
                        {{ \Illuminate\Support\Carbon::parse($evento['data_inicio'])->format('d/m/Y') }} a {{ \Illuminate\Support\Carbon::parse($evento['data_fim'])->format('d/m/Y') }}
                    </p>
                @endforeach
            </details>
        @endif
    </div>
    <div class="compact-actions">
        <span class="pill {{ $aviso->pode_alterar ? 'green' : 'orange' }}">{{ $situacao }}</span>
        @if($aviso->pode_alterar)
            <a class="btn btn-outline btn-sm" href="{{ route('web.travel', ['editar' => $aviso->id]) }}#form-aviso">Editar</a>
            <form method="post" action="{{ route('web.travel.delete', $aviso) }}" data-confirm="Cancelar este aviso de viagem? Ele ficará disponível no histórico.">
                @csrf
                @method('DELETE')
                <button class="btn btn-danger btn-sm" type="submit">Excluir</button>
            </form>
        @endif
    </div>
</div>
