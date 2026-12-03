@extends('web.layouts.app', ['title' => 'Limites Pix'])

@section('content')
@include('web.components.heading', [
    'heading' => 'Meus limites Pix',
    'subtitle' => 'Consulte seus limites atuais e envie um ajuste.',
    'actionLabel' => 'Acompanhar solicitações',
    'actionUrl' => route('web.support'),
])

<div class="grid grid-main">
    <section class="panel">
        <h2>Alterar limites</h2>
        <p class="panel-subtitle">Reduções são aplicadas ao confirmar. Se algum limite aumentar, o conjunto de valores será enviado para análise e só será aplicado após a aprovação.</p>
        <form method="post" action="{{ route('web.pix.limits.save') }}" data-confirm="Confirmar o ajuste? Reduções são aplicadas agora; pedidos com aumento ficam em análise até a aprovação.">
            @csrf
            <div class="form-grid">
                <div class="field">
                    <label for="limite-transacao">Limite por transferência (R$)</label>
                    <input id="limite-transacao" name="por_transacao" inputmode="decimal" maxlength="24" value="{{ old('por_transacao', number_format($politica['por_transacao'] / 100, 2, ',', '')) }}" aria-describedby="teto-transacao" required>
                    <p class="hint" id="teto-transacao">Máximo: R$ {{ number_format($tetos['por_transacao'] / 100, 2, ',', '.') }}</p>
                </div>
                <div class="field">
                    <label for="limite-diario">Limite diário (R$)</label>
                    <input id="limite-diario" name="diario" inputmode="decimal" maxlength="24" value="{{ old('diario', number_format($politica['diario'] / 100, 2, ',', '')) }}" aria-describedby="teto-diario" required>
                    <p class="hint" id="teto-diario">Máximo: R$ {{ number_format($tetos['diario'] / 100, 2, ',', '.') }}</p>
                </div>
                <div class="field full">
                    <label for="limite-noturno">Limite noturno por transferência (R$)</label>
                    <input id="limite-noturno" name="noturno" inputmode="decimal" maxlength="24" value="{{ old('noturno', number_format($politica['noturno_por_transacao'] / 100, 2, ',', '')) }}" aria-describedby="teto-noturno" required>
                    <p class="hint" id="teto-noturno">Máximo: R$ {{ number_format($tetos['noturno_por_transacao'] / 100, 2, ',', '.') }}</p>
                </div>
            </div>
            <div class="form-actions"><button class="btn btn-primary" type="submit">Enviar ajuste de limites</button><a class="btn btn-muted" href="{{ route('web.pix') }}">Voltar ao Pix</a></div>
        </form>
    </section>

    <div class="stack">
        <section class="panel">
            <h2>Resumo de hoje</h2>
            <div class="detail-list">
                <div class="detail-item"><span class="key">Janela atual</span><span class="value">{{ $resumo['janela'] }}</span></div>
                <div class="detail-item"><span class="key">Disponível hoje</span><strong>R$ {{ number_format($resumo['disponivel_centavos'] / 100, 2, ',', '.') }}</strong></div>
                <div class="detail-item"><span class="key">Utilizado</span><strong>R$ {{ number_format($resumo['utilizado_centavos'] / 100, 2, ',', '.') }}</strong></div>
                <div class="detail-item"><span class="key">Reservado</span><strong>R$ {{ number_format($resumo['reservado_centavos'] / 100, 2, ',', '.') }}</strong></div>
            </div>
        </section>
        <div class="info-box">@include('web.components.icon', ['name' => 'info'])<span>Enquanto um aumento estiver em análise, os limites atuais continuam valendo. Sem uma chave Pix ativa, os limites reduzidos de segurança e as restrições noturnas continuam sendo aplicados.</span></div>
    </div>
</div>
@endsection
