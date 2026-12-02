@extends('web.layouts.app', ['title' => 'Gerenciar conta'])
@section('content')
@php
    $admin = auth('web')->user()->perfil === 'ADMIN';
    $gerenciavel = !$conta->estaEncerrada() && $conta->tipo_conta !== 'INSTITUCIONAL';
    $kycPendente = in_array($conta->status_abertura, ['PENDENTE', 'EM_ANALISE'], true);
@endphp
<a class="back-link" href="{{ route('web.admin.requests') }}">← Solicitações de abertura</a>
@include('web.components.heading', ['heading' => 'Conta '.$conta->numero, 'subtitle' => $conta->cliente?->nomeExibicao() ?? $conta->user?->name ?? 'Titular indisponível'])

<div class="grid grid-main">
    <div class="stack">
        <section class="panel">
            <div class="panel-header"><h2>Dados da conta</h2>
                @if($admin && $conta->user)<a class="text-link" href="{{ route('web.admin.users.edit', $conta->user) }}">Abrir usuário →</a>@endif
            </div>
            <dl class="account-summary">
                <div><dt>Status operacional</dt><dd>{{ ucfirst(strtolower($conta->status)) }}</dd></div>
                <div><dt>Situação da abertura</dt><dd>{{ str_replace('_', ' ', ucfirst(strtolower($conta->status_abertura))) }}</dd></div>
                <div><dt>Tipo de conta</dt><dd>{{ $conta->tipo_conta }}</dd></div>
                <div><dt>Agência</dt><dd>{{ $conta->agencia }}</dd></div>
                @if($conta->cliente?->documentoMascarado())
                    <div><dt>{{ $conta->cliente->ehPessoaFisica() ? 'CPF' : 'CNPJ' }}</dt><dd>{{ $conta->cliente->documentoMascarado() }}</dd></div>
                @endif
                @if($conta->cliente?->data_nascimento)
                    <div><dt>Data de nascimento</dt><dd>{{ $conta->cliente->data_nascimento->format('d/m/Y') }} ({{ $conta->cliente->data_nascimento->age }} anos)</dd></div>
                @endif
                @if($conta->cliente?->representante_legal)
                    <div><dt>Representante legal</dt><dd>{{ $conta->cliente->representante_legal }}</dd></div>
                @endif
                <div><dt>Data de cadastro</dt><dd>{{ $conta->created_at?->format('d/m/Y H:i') ?? '—' }}</dd></div>
                <div><dt>E-mail do titular</dt><dd>{{ $conta->user?->email ?? '—' }}</dd></div>
            </dl>
        </section>

        @if($gerenciavel && $kycPendente)
            <section class="panel">
                <div class="panel-header"><div><h2>Decidir solicitação de abertura</h2><p class="panel-subtitle">Confira o cadastro e registre a decisão. O titular poderá consultar o resultado no próprio painel.</p></div></div>
                @if($conta->bloqueio_backoffice)
                    <p class="info-box">Esta conta possui um bloqueio por fraude. A aprovação da abertura preserva esse bloqueio.</p>
                @endif
                <form method="post" action="{{ route('web.admin.accounts.approve', $conta) }}" data-confirm="Aprovar a abertura desta conta?">
                    @csrf
                    <button class="btn btn-primary" type="submit">Aprovar abertura</button>
                </form>
                <hr class="panel-divider">
                <form method="post" action="{{ route('web.admin.accounts.reject', $conta) }}" class="stack" data-confirm="Recusar a abertura desta conta?">
                    @csrf
                    <div class="field"><label for="motivo-recusa">Motivo da recusa</label><textarea id="motivo-recusa" name="motivo" maxlength="190" rows="3" aria-describedby="motivo-recusa-ajuda" required>{{ old('motivo') }}</textarea><p class="hint" id="motivo-recusa-ajuda">O motivo será exibido ao titular. Explique de forma objetiva o que impede a abertura.</p></div>
                    <div><button class="btn btn-danger" type="submit">Recusar abertura</button></div>
                </form>
            </section>
        @elseif(in_array($conta->status_abertura, ['APROVADA', 'RECUSADA'], true))
            <section class="panel">
                <div class="panel-header"><h2>Decisão registrada</h2><span class="pill {{ $conta->status_abertura === 'APROVADA' ? 'green' : 'red' }}">{{ $conta->status_abertura === 'APROVADA' ? 'Aprovada' : 'Recusada' }}</span></div>
                <dl class="account-summary">
                    <div><dt>Conclusão da análise</dt><dd>{{ $conta->status_abertura_atualizado_em?->format('d/m/Y H:i') ?? 'Data não registrada' }}</dd></div>
                    <div><dt>Responsável pela decisão</dt><dd>{{ $conta->aberturaDecididaPor?->name ?? 'Não registrado' }}</dd></div>
                </dl>
                @if($conta->status_abertura === 'RECUSADA')
                    <hr class="panel-divider">
                    <h3>Motivo informado ao titular</h3>
                    <p class="ticket-message">{{ $conta->motivo_recusa_abertura ?: 'Esta decisão anterior não possui um motivo registrado no cadastro da conta.' }}</p>
                @endif
                <p class="hint">A situação da abertura está disponível no painel do titular. O envio por e-mail depende do serviço de notificações.</p>
            </section>
        @endif

        @if($gerenciavel && $admin)
            <section class="panel">
                <div class="panel-header"><h2>Limites Pix</h2></div>
                <form method="post" action="{{ route('web.admin.accounts.limits', $conta) }}" class="stack">
                    @csrf
                    @method('PATCH')
                    <div class="form-grid">
                        <div class="field"><label for="por_transacao">Por transação (centavos)</label><input id="por_transacao" name="por_transacao" type="number" min="1" value="{{ old('por_transacao', $politica['por_transacao']) }}" required></div>
                        <div class="field"><label for="diario">Diário (centavos)</label><input id="diario" name="diario" type="number" min="1" value="{{ old('diario', $politica['diario']) }}" required></div>
                        <div class="field"><label for="noturno">Por transação à noite (centavos)</label><input id="noturno" name="noturno" type="number" min="1" value="{{ old('noturno', $politica['noturno_por_transacao']) }}" required></div>
                    </div>
                    <div><button class="btn btn-outline" type="submit">Salvar limites</button></div>
                </form>
            </section>
        @endif
    </div>

    @if($gerenciavel)
        <div class="stack">
            <section class="panel">
                <div class="panel-header"><h2>Bloqueio da conta</h2></div>
                @if($conta->bloqueio_backoffice)
                    <p class="muted">A conta está bloqueada por suspeita de fraude.</p>
                @else
                    <form method="post" action="{{ route('web.admin.accounts.block', $conta) }}" class="stack" data-confirm="Bloquear esta conta por suspeita de fraude?">
                        @csrf
                        <div class="field"><label for="motivo-fraude">Motivo do bloqueio por fraude</label><textarea id="motivo-fraude" name="motivo" maxlength="190" rows="2" required></textarea></div>
                        <div><button class="btn btn-outline" type="submit">Bloquear conta</button></div>
                    </form>
                @endif
                @if($admin && $conta->bloqueada && $conta->status_abertura === 'APROVADA')
                    <form class="form-actions" method="post" action="{{ route('web.admin.accounts.unblock', $conta) }}" data-confirm="Desbloquear esta conta?">
                        @csrf
                        <button class="btn btn-primary" type="submit">Desbloquear conta</button>
                    </form>
                @endif
            </section>

            @if($admin && $conta->user)
                <section class="panel">
                    <h2>Recuperação de acesso</h2>
                    <p class="muted sm">Valide a identidade do titular antes de entregar o código temporário.</p>
                    <form method="post" action="{{ route('web.admin.recovery.code') }}" data-confirm="Emitir código de recuperação para esta conta?">
                        @csrf
                        <input type="hidden" name="conta_id" value="{{ $conta->id }}">
                        <button class="btn btn-outline" type="submit">Emitir código</button>
                    </form>
                    @if(session('codigo_recuperacao'))
                        <p class="info-box" role="status">Código temporário <strong>{{ session('codigo_recuperacao') }}</strong></p>
                    @endif
                </section>
                <section class="panel danger-panel">
                    <h2>Encerrar conta</h2>
                    <p class="muted sm">A conta precisa ter saldo zerado e nenhum agendamento pendente.</p>
                    <form method="post" action="{{ route('web.admin.accounts.close', $conta) }}" data-confirm="Encerrar esta conta bancária?">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-danger">Encerrar conta</button>
                    </form>
                </section>
            @endif
        </div>
    @endif
</div>
@endsection
