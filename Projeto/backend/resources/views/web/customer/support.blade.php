@extends('web.layouts.app', ['title' => 'Solicitações e suporte'])

@section('content')
@include('web.components.heading', [
    'heading' => 'Solicitações e suporte',
    'subtitle' => 'Acompanhe seus pedidos, consulte as decisões e fale com o atendimento.',
])

<div class="grid grid-main">
    <div class="stack">
        @if($conta)
            <section class="panel">
                <div class="panel-header">
                    <h2>Abertura da conta</h2>
                    <span class="pill {{ $conta->status_abertura === 'APROVADA' ? 'green' : ($conta->status_abertura === 'RECUSADA' ? 'red' : 'orange') }}">{{ $conta->status_abertura === 'APROVADA' ? 'Aprovada' : ($conta->status_abertura === 'RECUSADA' ? 'Recusada' : 'Em análise') }}</span>
                </div>
                @if($conta->status_abertura === 'APROVADA')
                    <p class="muted sm">A abertura da sua conta foi aprovada.@if($conta->status_abertura_atualizado_em) Decisão registrada em {{ $conta->status_abertura_atualizado_em->format('d/m/Y H:i') }}.@endif</p>
                @elseif($conta->status_abertura === 'RECUSADA')
                    <p class="ticket-message">{{ $conta->motivo_recusa_abertura ?: 'A abertura não foi aprovada. Entre em contato pelo formulário ao lado para esclarecer a decisão.' }}</p>
                    @if($conta->status_abertura_atualizado_em)<p class="hint">Decisão registrada em {{ $conta->status_abertura_atualizado_em->format('d/m/Y H:i') }}.</p>@endif
                @else
                    <p class="muted">Seu cadastro está em análise. A decisão será enviada ao e-mail informado no cadastro.</p>
                @endif
            </section>
        @endif

        <section class="panel">
            <div class="panel-header"><h2>Meus atendimentos</h2><span class="pill blue">{{ $chamados->total() }} registros</span></div>
            <div class="content-list">
                @forelse($chamados as $chamado)
                    <article class="card-tile" id="atendimento-{{ $chamado->id }}">
                        <div class="card-tile-footer">
                            <div>
                                <h3>{{ $chamado->assunto }}</h3>
                                <p class="muted sm">{{ $chamado->ehSolicitacao() ? 'Solicitação' : 'Chamado' }} #{{ $chamado->id }} · {{ $chamado->rotuloTipo() }}</p>
                                <small class="muted">{{ $chamado->created_at?->format('d/m/Y H:i') }}</small>
                            </div>
                            @include('web.components.ticket-status', ['chamado' => $chamado])
                        </div>

                        @if($chamado->ehSolicitacao())
                            @if($chamado->pendente())
                                <p class="request-result">{{ $chamado->tipo === 'EMISSAO_CARTAO' ? 'A emissão do cartão aguarda análise.' : 'Pedido em análise. A alteração ainda não foi aplicada.' }}</p>
                            @elseif($chamado->cartao_emitido_id)
                                <p class="request-result">Cartão aprovado e disponível em Meus cartões.</p>
                                <a class="btn btn-outline btn-sm" href="{{ route('web.cards') }}#cartao-{{ $chamado->cartao_emitido_id }}">Ver cartão liberado</a>
                            @elseif($chamado->decisao === 'APROVADA')
                                <p class="request-result">Pedido aprovado. A alteração foi aplicada em {{ $chamado->decidida_em?->format('d/m/Y H:i') ?? 'data não registrada' }}.</p>
                            @elseif($chamado->decisao === 'RECUSADA')
                                <p class="request-result">Pedido recusado. A alteração solicitada não foi aplicada.</p>
                            @endif
                        @endif

                        @if($chamado->mensagem)<p class="ticket-message">{{ $chamado->mensagem }}</p>@endif

                        <details class="request-details" @if($chamado->ehSolicitacao() && $chamado->pendente()) open @endif>
                            <summary>Ver detalhes e histórico</summary>
                            <div class="stack">
                                @if($chamado->ehSolicitacao())
                                    @include('web.components.request-changes', ['chamado' => $chamado])
                                @endif
                                @if(count($chamado->historico ?? []) || $chamado->resposta)
                                    @include('web.components.ticket-history', ['chamado' => $chamado])
                                @else
                                    <p class="muted sm">Seu atendimento foi recebido e aguarda a primeira resposta.</p>
                                @endif
                            </div>
                        </details>
                    </article>
                @empty
                    @include('web.components.empty', [
                        'icon' => 'headphones', 'heading' => 'Você ainda não tem atendimentos',
                        'description' => 'Use os atalhos para solicitar uma alteração ou abra um chamado para receber ajuda.',
                    ])
                @endforelse
            </div>
            @include('web.components.pagination', ['paginator' => $chamados])
        </section>
    </div>

    <div class="stack">
        <section class="panel">
            <div class="panel-header"><h2>Solicitar uma alteração</h2></div>
            <p class="panel-subtitle">Envie os novos dados pelo formulário correspondente e acompanhe o pedido nesta central.</p>
            <div class="shortcut-list">
                <a class="shortcut" href="{{ route('web.profile') }}#solicitar-cadastro">
                    <span class="shortcut-icon">@include('web.components.icon', ['name' => 'user'])</span>
                    <span class="shortcut-text"><strong>Dados cadastrais</strong><small>Nome, e-mail e dados da empresa</small></span>
                    @include('web.components.icon', ['name' => 'chevron-right'])
                </a>
                <a class="shortcut" href="{{ route('web.pix.limits') }}">
                    <span class="shortcut-icon">@include('web.components.icon', ['name' => 'pix'])</span>
                    <span class="shortcut-text"><strong>Limites Pix</strong><small>Aumentos passam por análise</small></span>
                    @include('web.components.icon', ['name' => 'chevron-right'])
                </a>
                <a class="shortcut" href="{{ route('web.cards') }}">
                    <span class="shortcut-icon">@include('web.components.icon', ['name' => 'card'])</span>
                    <span class="shortcut-text"><strong>Cartões</strong><small>Solicite emissão ou ajuste de limite</small></span>
                    @include('web.components.icon', ['name' => 'chevron-right'])
                </a>
                @if($conta?->bloqueada && !$conta->estaEncerrada())
                    <a class="shortcut" href="{{ route('web.profile') }}#protecao-conta">
                        <span class="shortcut-icon">@include('web.components.icon', ['name' => 'lock'])</span>
                        <span class="shortcut-text"><strong>Desbloqueio da conta</strong><small>Envie o pedido à equipe</small></span>
                        @include('web.components.icon', ['name' => 'chevron-right'])
                    </a>
                @endif
                @if($conta && !$conta->estaEncerrada())
                    <a class="shortcut" href="{{ route('web.profile') }}#encerrar-conta">
                        <span class="shortcut-icon">@include('web.components.icon', ['name' => 'wallet'])</span>
                        <span class="shortcut-text"><strong>Encerramento da conta</strong><small>Solicite a análise de encerramento</small></span>
                        @include('web.components.icon', ['name' => 'chevron-right'])
                    </a>
                @endif
            </div>
        </section>

        <section class="panel">
            <div class="panel-header"><h2>Precisa de ajuda?</h2></div>
            <p class="panel-subtitle">Abra um chamado para esclarecer dúvidas ou relatar um problema.</p>
            <form class="stack" method="post" action="{{ route('web.support.store') }}">
                @csrf
                <div class="field"><label for="assunto">Assunto</label><input id="assunto" name="assunto" value="{{ old('assunto') }}" maxlength="120" required></div>
                <div class="field"><label for="mensagem">Mensagem</label><textarea id="mensagem" name="mensagem" maxlength="2000" placeholder="Descreva o que está acontecendo" required rows="5">{{ old('mensagem') }}</textarea></div>
                <button class="btn btn-primary btn-full" type="submit">Abrir chamado</button>
            </form>
        </section>
    </div>
</div>
@endsection
