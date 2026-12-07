@extends('web.layouts.app', ['title' => 'Início'])

@section('content')
<div class="page-heading">
    <div>
        <h1 class="hero-title">Olá, {{ \Illuminate\Support\Str::before(auth('web')->user()->name, ' ') }} <span aria-hidden="true">👋</span></h1>
    </div>
    <span class="pill {{ $conta->podeDebitar() ? 'green' : 'orange' }}">
        Conta {{ $conta->bloqueada ? 'bloqueada' : mb_strtolower($conta->status) }}
    </span>
</div>

@if(!$conta->podeDebitar())
    <p class="info-box">
        @include('web.components.icon', ['name' => 'info'])
        <span>As movimentações estão indisponíveis. <a class="text-link" href="{{ route('web.support') }}">Consultar suporte</a></span>
    </p>
@endif

<div class="grid grid-main">
    <div class="stack">
        <div class="balance-card">
            <div class="balance-card-top">
                <div>
                    <p class="balance-label">Saldo disponível</p>
                    <div class="balance-amount" data-balance-amount data-value="R$ {{ number_format($saldo / 100, 2, ',', '.') }}">R$ {{ number_format($saldo / 100, 2, ',', '.') }}</div>
                </div>
                <div>
                    <button type="button" class="icon-button" aria-label="Ocultar saldo" data-toggle-balance>@include('web.components.icon', ['name' => 'eye'])</button>
                    <p class="balance-account">Ag {{ $conta->agencia }}<br>Conta {{ $conta->numero }}</p>
                </div>
            </div>
        </div>
        @if($conta->podeDebitar())
            <nav class="quick-actions" aria-label="Movimentar dinheiro">
                <a class="quick-action" href="{{ route('web.transferencia') }}"><span class="quick-action-icon">@include('web.components.icon', ['name' => 'pix'])</span>Fazer Pix</a>
                <a class="quick-action" href="{{ route('web.transferencia', ['tipo' => 'CONTA']) }}"><span class="quick-action-icon">@include('web.components.icon', ['name' => 'arrow-up-right'])</span>Transferir</a>
                <a class="quick-action" href="{{ route('web.pix.receive') }}"><span class="quick-action-icon">@include('web.components.icon', ['name' => 'arrow-down-left'])</span>Receber</a>
                <a class="quick-action" href="{{ route('web.payments') }}"><span class="quick-action-icon">@include('web.components.icon', ['name' => 'receipt'])</span>Pagar</a>
            </nav>
        @endif
        <section class="panel">
            <div class="panel-header">
                <h2>Últimas movimentações</h2>
                <a href="{{ route('web.extrato') }}" class="text-link">Ver extrato →</a>
            </div>
            @forelse($lancamentos as $movimento)
                @include('web.components.movement', ['movimento' => $movimento])
            @empty
                @include('web.components.empty', ['heading' => 'Nenhuma movimentação ainda', 'description' => 'Suas movimentações recentes aparecem aqui.'])
            @endforelse
        </section>
    </div>
    <div class="stack">
        <div class="grid grid-2 sm-two">
            <div class="stat-card"><div><div class="stat-label">Entradas de hoje</div><div class="stat-number positive-text">R$ {{ number_format($resumo['creditos_centavos'] / 100, 2, ',', '.') }}</div></div></div>
            <div class="stat-card"><div><div class="stat-label">Saídas de hoje</div><div class="stat-number">R$ {{ number_format($resumo['debitos_centavos'] / 100, 2, ',', '.') }}</div></div></div>
        </div>
        <section class="panel">
            <div class="panel-header"><h2>Sua conta Fluxo</h2><span class="pill blue">{{ $conta->tipo_conta }}</span></div>
            <div class="detail-list">
                <div class="detail-item"><span class="key">Titular</span><span class="value">{{ $conta->cliente?->nomeExibicao() ?? auth('web')->user()->name }}</span></div>
                <div class="detail-item"><span class="key">Agência</span><span class="value">{{ $conta->agencia }}</span></div>
                <div class="detail-item"><span class="key">Conta</span><span class="value">{{ $conta->numero }}</span></div>
                <div class="detail-item"><span class="key">Cartões emitidos</span><span class="value">{{ $cartoes }}</span></div>
                <div class="detail-item"><span class="key">Chaves Pix ativas</span><span class="value">{{ $chaves }}</span></div>
            </div>
        </section>
        <section class="panel">
            <div class="panel-header"><h2>Acesso rápido</h2></div>
            <div class="shortcut-list">
                <a class="shortcut" href="{{ route('web.cards') }}"><span class="shortcut-icon">@include('web.components.icon', ['name' => 'card'])</span><span class="shortcut-text"><strong>Meus cartões</strong><small>Limites, bloqueio e cancelamento</small></span>@include('web.components.icon', ['name' => 'chevron-right'])</a>
                <a class="shortcut" href="{{ route('web.schedules') }}"><span class="shortcut-icon">@include('web.components.icon', ['name' => 'calendar'])</span><span class="shortcut-text"><strong>Meus agendamentos</strong><small>Programe transferências</small></span>@include('web.components.icon', ['name' => 'chevron-right'])</a>
                <a class="shortcut" href="{{ route('web.support') }}"><span class="shortcut-icon">@include('web.components.icon', ['name' => 'headphones'])</span><span class="shortcut-text"><strong>Precisa de ajuda?</strong><small>Abra um chamado com o suporte</small></span>@include('web.components.icon', ['name' => 'chevron-right'])</a>
            </div>
        </section>
    </div>
</div>
@endsection
