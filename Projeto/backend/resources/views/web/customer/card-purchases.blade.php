@extends('web.layouts.app', ['title' => 'Compras do cartão'])

@section('content')
@include('web.components.heading', [
    'heading' => 'Compras e contestações',
    'subtitle' => 'Cartão final '.substr($cartao->numero_mascarado, -4),
    'actionLabel' => 'Voltar aos cartões',
    'actionUrl' => route('web.cards').'#cartao-'.$cartao->id,
])

<section class="panel">
    @forelse($compras as $compra)
        <div class="detail-item billing-row">
            <div>
                <strong>{{ $compra['estabelecimento'] }}</strong>
                <div class="muted sm">{{ \Illuminate\Support\Carbon::parse($compra['data'])->format('d/m/Y H:i') }} · R$ {{ number_format($compra['valor_centavos'] / 100, 2, ',', '.') }}</div>
            </div>
            @if($compra['protocolo'])
                <a class="btn btn-outline btn-sm" href="{{ route('web.support') }}">Contestação #{{ $compra['protocolo'] }} · {{ match($compra['contestacao_status']) { 'RESOLVIDO' => 'Resolvida', 'EM_ATENDIMENTO' => 'Em atendimento', default => 'Aguardando análise' } }}</a>
            @elseif($compra['pode_contestar'])
                <details @if((int) old('compra_contestada') === $compra['id']) open @endif>
                    <summary>Contestar compra</summary>
                    <form method="post" class="stack" action="{{ route('web.cards.purchase-dispute', [$cartao, $compra['id']]) }}">
                        @csrf
                        <input type="hidden" name="compra_contestada" value="{{ $compra['id'] }}">
                        <div class="field">
                            <label for="motivo-{{ $compra['id'] }}">Motivo da contestação</label>
                            <textarea id="motivo-{{ $compra['id'] }}" name="motivo" maxlength="2000" rows="3" required>{{ (int) old('compra_contestada') === $compra['id'] ? old('motivo') : '' }}</textarea>
                        </div>
                        <button type="submit" class="btn btn-primary btn-sm">Enviar contestação</button>
                    </form>
                </details>
            @endif
        </div>
    @empty
        @include('web.components.empty', ['icon' => 'card', 'heading' => 'Nenhuma compra neste cartão'])
    @endforelse
    {{ $compras->links() }}
</section>
@endsection
