@extends('web.layouts.app', ['title' => 'Dados do cartão virtual'])

@section('content')
@include('web.components.heading', [
    'heading' => 'Dados do cartão virtual',
    'subtitle' => 'Cartão final '.substr($cartao->numero_mascarado, -4),
    'actionLabel' => 'Voltar aos cartões',
    'actionUrl' => route('web.cards').'#cartao-'.$cartao->id,
])

<section class="panel">
    @if($dados)
        <p class="muted sm">Dados para uso simulado no Fluxo.</p>
        <dl class="account-summary">
            <div><dt>Titular</dt><dd>{{ $dados['titular'] }}</dd></div>
            <div><dt>Número</dt><dd>{{ implode(' ', str_split($dados['numero_cartao'], 4)) }}</dd></div>
            <div><dt>Validade</dt><dd>{{ $dados['validade'] }}</dd></div>
            <div><dt>Código de segurança</dt><dd>{{ $dados['cvv'] }}</dd></div>
            <div><dt>Disponível até</dt><dd>{{ $cartao->virtual->expira_em->format('d/m/Y H:i') }}</dd></div>
        </dl>
    @else
        <form class="stack" method="post" action="{{ route('web.cards.virtual-reveal', $cartao) }}">
            @csrf
            <div class="field">
                <label for="senha-cartao-virtual">Senha atual</label>
                <input id="senha-cartao-virtual" name="current_password" type="password" autocomplete="current-password" required>
            </div>
            <div><button class="btn btn-primary" type="submit">Mostrar dados</button></div>
        </form>
    @endif
</section>
@endsection
