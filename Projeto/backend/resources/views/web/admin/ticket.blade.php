@extends('web.layouts.app', ['title' => 'Detalhes do atendimento'])

@section('content')
@php
    $solicitacao = $chamado->ehSolicitacao();
    $emissao = $chamado->tipo === \App\Models\ChamadoSuporte::TIPO_EMISSAO_CARTAO;
    $pendente = $chamado->pendente();
    $podeDecidir = $podeDecidir ?? auth('web')->user()->perfil === 'ADMIN';
@endphp
<a class="back-link" href="{{ route('web.admin.requests') }}">← Solicitações e chamados</a>
@include('web.components.heading', [
    'heading' => $chamado->assunto,
    'subtitle' => ($solicitacao ? 'Solicitação' : 'Chamado').' #'.$chamado->id.' · '.$chamado->rotuloTipo(),
])

<div class="grid grid-main">
    <div class="stack">
        <section class="panel">
            <div class="panel-header"><h2>Dados do atendimento</h2>@include('web.components.ticket-status', ['chamado' => $chamado])</div>
            <dl class="account-summary">
                <div><dt>Titular</dt><dd>{{ $chamado->user?->name ?? 'Titular indisponível' }}</dd></div>
                <div><dt>E-mail atual</dt><dd>{{ $chamado->user?->email ?? 'Não informado' }}</dd></div>
                <div><dt>Enviado em</dt><dd>{{ $chamado->created_at?->format('d/m/Y H:i') }}</dd></div>
                <div><dt>Conta</dt><dd>{{ $chamado->conta?->numero ?? 'Não vinculada' }}</dd></div>
                @if($chamado->cartao)<div><dt>Cartão</dt><dd>{{ $chamado->cartao->numero_mascarado }}</dd></div>@endif
            </dl>
            @if($chamado->mensagem)
                <hr class="panel-divider">
                <h3>Mensagem do titular</h3>
                <p class="ticket-message">{{ $chamado->mensagem }}</p>
            @endif
        </section>

        @if($solicitacao)
            <section class="panel">
                <div class="panel-header"><h2>{{ $emissao ? 'Cartão solicitado' : 'Alteração solicitada' }}</h2></div>
                @if($pendente)
                    <p class="info-box">{{ $emissao ? 'O cartão será disponibilizado ao titular após aprovação.' : 'Esta solicitação aguarda decisão.' }}</p>
                @elseif($chamado->decisao === 'APROVADA')
                    <p class="info-box success-box">A solicitação foi aprovada e a alteração foi aplicada na conclusão da análise.</p>
                @else
                    <p class="info-box danger-box">A solicitação foi recusada. A alteração pedida não foi aplicada por esta decisão.</p>
                @endif
                @include('web.components.request-changes', ['chamado' => $chamado])
                @if($chamado->decisao)
                    <hr class="panel-divider">
                    <dl class="account-summary">
                        <div><dt>Responsável pela decisão</dt><dd>{{ $chamado->decisor?->name ?? 'Não registrado' }}</dd></div>
                        <div><dt>Decidida em</dt><dd>{{ $chamado->decidida_em?->format('d/m/Y H:i') ?? 'Data não registrada' }}</dd></div>
                    </dl>
                @endif
            </section>
        @endif

        <section class="panel">
            <div class="panel-header"><h2>Histórico do atendimento</h2></div>
            @if(count($chamado->historico ?? []) || $chamado->resposta)
                @include('web.components.ticket-history', ['chamado' => $chamado])
            @else
                <p class="muted">O atendimento foi recebido e aguarda a primeira resposta.</p>
            @endif
        </section>
    </div>

    <div class="stack">
        @if($solicitacao && $pendente)
            @if($podeDecidir)
                <section class="panel">
                    <div class="panel-header"><h2>Decidir solicitação</h2></div>
                    <p class="muted sm">Confira a alteração e registre a decisão. A aprovação aplica o pedido; a recusa encerra a análise sem aplicá-lo.</p>
                    <form class="stack" method="post" action="{{ route('web.admin.tickets.approve', $chamado) }}" data-confirm="Aprovar esta solicitação e aplicar a alteração na conta?">
                        @csrf
                        <div class="field">
                            <label for="motivo-aprovacao">Mensagem da aprovação <span class="optional">(opcional)</span></label>
                            <textarea id="motivo-aprovacao" name="resposta" maxlength="4000" rows="3" aria-describedby="decisao-ajuda">{{ old('resposta') }}</textarea>
                            <p class="hint" id="decisao-ajuda">O titular verá a mensagem junto ao resultado do pedido.</p>
                        </div>
                        @if($emissao)
                            <div class="field">
                                <label for="limite-emissao">Limite inicial do cartão (R$)</label>
                                <input id="limite-emissao" name="limite_emissao" inputmode="decimal" maxlength="13"
                                       value="{{ old('limite_emissao') }}" placeholder="Ex.: 750,00" required>
                                @if($chamado->cartao)
                                    <p class="hint">Máximo do cartão físico: R$ {{ number_format($chamado->cartao->limite_aprovado_centavos / 100, 2, ',', '.') }}.</p>
                                @endif
                            </div>
                        @endif
                        <button class="btn btn-primary btn-full" type="submit">{{ $emissao ? 'Aprovar e disponibilizar cartão' : 'Aprovar e aplicar' }}</button>
                    </form>
                    <hr class="panel-divider">
                    <form class="stack" method="post" action="{{ route('web.admin.tickets.refuse', $chamado) }}" data-confirm="Recusar esta solicitação? A alteração não será aplicada.">
                        @csrf
                        <div class="field">
                            <label for="motivo-recusa">Motivo da recusa</label>
                            <textarea id="motivo-recusa" name="resposta" minlength="3" maxlength="4000" rows="3" required>{{ old('resposta') }}</textarea>
                        </div>
                        <button class="btn btn-danger btn-full" type="submit">Recusar solicitação</button>
                    </form>
                </section>
            @else
                <div class="info-box">@include('web.components.icon', ['name' => 'shield'])<span>A aprovação ou recusa deste pedido cabe a um administrador. Você pode registrar o atendimento abaixo.</span></div>
            @endif
        @endif

        @if($pendente)
            <section class="panel">
                <div class="panel-header"><h2>{{ $solicitacao ? 'Registrar atendimento' : 'Responder chamado' }}</h2></div>
                @if($solicitacao)<p class="muted sm">Uma resposta mantém o pedido em análise. Para concluir a alteração, um administrador precisa aprovar ou recusar.</p>@endif
                <form method="post" action="{{ route('web.admin.tickets.reply', $chamado) }}" class="stack">
                    @csrf
                    @method('PATCH')
                    <div class="field"><label for="resposta-atendimento">Resposta ao titular</label><textarea id="resposta-atendimento" name="resposta" rows="4" maxlength="4000" required>{{ old('resposta') }}</textarea></div>
                    @if($solicitacao)
                        <input type="hidden" name="status" value="EM_ATENDIMENTO">
                    @else
                        <div class="field"><label for="status-atendimento">Situação após a resposta</label><select id="status-atendimento" name="status"><option value="EM_ATENDIMENTO" @selected(old('status') !== 'RESOLVIDO')>Em atendimento</option><option value="RESOLVIDO" @selected(old('status') === 'RESOLVIDO')>Resolvido</option></select></div>
                    @endif
                    <button class="btn btn-outline btn-full" type="submit">Enviar resposta</button>
                </form>
            </section>
        @else
            <section class="panel">
                <h2>Atendimento concluído</h2>
                <p class="muted sm">O resultado e as respostas estão disponíveis para o titular na central de solicitações e suporte.</p>
                <a class="btn btn-outline btn-full" href="{{ route('web.admin.requests') }}">Voltar à central</a>
            </section>
        @endif
    </div>
</div>
@endsection
