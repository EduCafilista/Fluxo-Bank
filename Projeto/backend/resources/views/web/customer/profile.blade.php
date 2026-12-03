@extends('web.layouts.app', ['title' => 'Meu perfil'])

@section('content')
@php
    $usuario = auth('web')->user();
    $pedidos = $solicitacoesPendentes ?? collect();
    $pedidoCadastro = $pedidos->firstWhere('tipo', 'ALTERACAO_CADASTRAL');
    $pedidoDesbloqueio = $pedidos->firstWhere('tipo', 'DESBLOQUEIO_CONTA');
    $pedidoEncerramento = $pedidos->firstWhere('tipo', 'ENCERRAMENTO_CONTA');
    $entrega2faDisponivel = app(\App\Services\Servico2FA::class)->entregaDisponivel();
@endphp
@include('web.components.heading', [
    'heading' => 'Meu perfil e segurança',
    'subtitle' => 'Consulte seus dados, solicite alterações e controle a proteção da conta.',
    'actionLabel' => 'Acompanhar solicitações',
    'actionUrl' => route('web.support'),
])

<div class="grid grid-main">
    <div class="stack">
        <section class="panel">
            <div class="panel-header"><h2>Dados cadastrados</h2><span class="pill blue">{{ $usuario->perfil }}</span></div>
            <dl class="account-summary">
                <div><dt>Nome</dt><dd>{{ $usuario->name }}</dd></div>
                <div><dt>E-mail</dt><dd>{{ $usuario->email }}</dd></div>
                <div><dt>Documento</dt><dd>{{ $conta->cliente?->documentoMascarado() ?? '—' }}</dd></div>
                <div><dt>Tipo de conta</dt><dd>{{ $conta->tipo_conta }}</dd></div>
                <div><dt>Agência / conta</dt><dd>{{ $conta->agencia }} / {{ $conta->numero }}</dd></div>
                <div><dt>Situação</dt><dd><span class="pill {{ $conta->status === 'ATIVA' ? 'green' : 'orange' }}">{{ ucfirst(strtolower($conta->status)) }}</span></dd></div>
                <div><dt>Abertura da conta</dt><dd>{{ str_replace('_', ' ', ucfirst(strtolower($conta->status_abertura))) }}</dd></div>
            </dl>
        </section>

        <section class="panel" id="solicitar-cadastro">
            <div class="panel-header"><h2>Solicitar alteração de cadastro</h2></div>
            @if($pedidoCadastro)
                <div class="info-box">
                    @include('web.components.icon', ['name' => 'clock'])
                    <div><strong>Você já tem uma alteração em análise</strong><p>O cadastro atual será mantido até a aprovação. Aguarde a conclusão para enviar outro pedido.</p><a class="text-link" href="{{ route('web.support') }}#atendimento-{{ $pedidoCadastro->id }}">Acompanhar solicitação #{{ $pedidoCadastro->id }} →</a></div>
                </div>
                @include('web.components.request-changes', ['chamado' => $pedidoCadastro])
            @elseif($conta->estaEncerrada())
                <p class="muted sm">Esta conta está encerrada. Para esclarecer dúvidas sobre o cadastro, abra um chamado em <a class="text-link" href="{{ route('web.support') }}">Solicitações e suporte</a>.</p>
            @else
                <p class="panel-subtitle">Informe os dados desejados. A equipe analisará o pedido antes de atualizar o cadastro. Seu e-mail atual continua válido enquanto a solicitação estiver pendente. Se a troca de e-mail for aprovada, os acessos atuais serão encerrados e você entrará novamente com o e-mail aprovado.</p>
                <form method="post" action="{{ route('web.profile.update') }}" class="stack" data-confirm="Enviar os novos dados para análise? O cadastro será alterado somente após a aprovação.">
                    @csrf
                    @method('PATCH')
                    <div class="form-grid">
                        @if($usuario->cliente?->tipo_cliente === 'PJ')
                            <div class="field"><label for="razao_social">Razão social desejada</label><input id="razao_social" name="razao_social" maxlength="150" value="{{ old('razao_social', $usuario->cliente->razao_social) }}" required></div>
                            <div class="field"><label for="representante_legal">Representante legal</label><input id="representante_legal" name="representante_legal" maxlength="150" value="{{ old('representante_legal', $usuario->cliente->representante_legal) }}" required></div>
                        @else
                            <div class="field"><label for="name">Nome completo desejado</label><input id="name" name="name" maxlength="120" autocomplete="name" value="{{ old('name', $usuario->name) }}" required></div>
                        @endif
                        <div class="field"><label for="email">E-mail desejado</label><input id="email" name="email" type="email" maxlength="255" autocomplete="email" value="{{ old('email', $usuario->email) }}" required></div>
                        <div class="field"><label for="current_password">Confirme sua senha atual</label><input id="current_password" name="current_password" type="password" autocomplete="current-password" required></div>
                    </div>
                    <div><button class="btn btn-primary" type="submit">Enviar solicitação de alteração</button></div>
                </form>
            @endif
        </section>

        <section class="panel">
            <div class="panel-header"><h2>Verificação em duas etapas</h2>@include('web.components.icon', ['name' => 'shield'])</div>
            <p class="muted sm">Ao entrar, você recebe um código temporário no e-mail do seu cadastro.</p>
            <div class="detail-item"><span class="key">Status</span><span class="pill {{ $usuario->dois_fatores_ativo ? 'green' : 'orange' }}">{{ $usuario->dois_fatores_ativo ? 'Ativa' : 'Inativa' }}</span></div>
            @if(!$usuario->dois_fatores_ativo && !$entrega2faDisponivel)<p class="hint">O envio de códigos está indisponível. Tente ativar novamente mais tarde.</p>@endif
            <form method="post" action="{{ route('web.profile.2fa') }}" class="stack" data-confirm="Deseja {{ $usuario->dois_fatores_ativo ? 'desativar' : 'solicitar ativação do' }} 2FA?">
                @csrf
                <input type="hidden" name="ativar" value="{{ $usuario->dois_fatores_ativo ? 0 : 1 }}">
                <div class="field"><label for="senha-2fa">Confirme sua senha atual</label><input id="senha-2fa" name="current_password" type="password" autocomplete="current-password" required></div>
                <div><button class="btn btn-outline" type="submit" @disabled(!$usuario->dois_fatores_ativo && !$entrega2faDisponivel)>{{ $usuario->dois_fatores_ativo ? 'Desativar 2FA' : (session('fluxo_ativacao_2fa_pendente') ? 'Reenviar código de ativação' : 'Enviar código para ativar 2FA') }}</button></div>
            </form>
            @if(session('fluxo_ativacao_2fa_pendente') && !$usuario->dois_fatores_ativo)
                <hr class="panel-divider">
                <form method="post" action="{{ route('web.profile.2fa.confirm') }}" class="stack">
                    @csrf
                    <div class="field"><label for="codigo-ativacao">Código recebido no e-mail</label><input id="codigo-ativacao" name="codigo" inputmode="numeric" autocomplete="one-time-code" minlength="6" maxlength="6" pattern="[0-9]{6}" placeholder="000000" required></div>
                    <button class="btn btn-primary" type="submit">Confirmar ativação</button>
                </form>
            @endif
        </section>
    </div>

    <div class="stack">
        <section class="panel" id="protecao-conta">
            <h2>Proteção da conta</h2>
            <p class="panel-subtitle">O bloqueio preventivo é imediato e impede movimentações financeiras de débito.</p>
            @if($conta->estaEncerrada())
                <p class="muted sm">A conta está encerrada.</p>
            @elseif(!$conta->bloqueada)
                <form method="post" action="{{ route('web.profile.block') }}" data-confirm="Bloquear preventivamente sua conta agora?" class="stack">
                    @csrf
                    <div class="field"><label for="motivo-bloqueio">Motivo do bloqueio</label><input id="motivo-bloqueio" name="motivo" maxlength="190" required placeholder="Ex.: perdi meu dispositivo"></div>
                    <button class="btn btn-danger btn-full" type="submit">Bloquear minha conta</button>
                </form>
            @else
                <div class="info-box danger-box">@include('web.components.icon', ['name' => 'lock'])<span>Sua conta está bloqueada. O desbloqueio depende da análise da equipe.</span></div>
                @if($pedidoDesbloqueio)
                    <p class="hint"><a class="text-link" href="{{ route('web.support') }}#atendimento-{{ $pedidoDesbloqueio->id }}">Acompanhar pedido de desbloqueio #{{ $pedidoDesbloqueio->id }} →</a></p>
                @elseif($conta->status_abertura === 'APROVADA')
                    <hr class="panel-divider">
                    <form method="post" action="{{ route('web.profile.unblock') }}" data-confirm="Enviar uma solicitação de desbloqueio para análise?" class="stack">
                        @csrf
                        @method('DELETE')
                        <div class="field"><label for="mensagem-desbloqueio">Detalhes para a equipe <span class="optional">(opcional)</span></label><textarea id="mensagem-desbloqueio" name="mensagem" maxlength="2000" rows="3" placeholder="Conte por que deseja liberar a conta"></textarea></div>
                        <button class="btn btn-outline btn-full" type="submit">Solicitar desbloqueio</button>
                    </form>
                @endif
            @endif
        </section>

        <section class="panel" id="encerrar-conta">
            <h2>Encerramento da conta</h2>
            @if($conta->estaEncerrada())
                <p class="muted sm">O encerramento da conta já foi concluído. O histórico permanece disponível.</p>
            @elseif($pedidoEncerramento)
                <div class="info-box">
                    @include('web.components.icon', ['name' => 'clock'])
                    <div><strong>Pedido de encerramento em análise</strong><p>A conta será encerrada somente após a aprovação e a verificação das condições.</p><a class="text-link" href="{{ route('web.support') }}#atendimento-{{ $pedidoEncerramento->id }}">Acompanhar solicitação #{{ $pedidoEncerramento->id }} →</a></div>
                </div>
            @else
                <p class="muted sm">Envie o pedido para análise. A conclusão exige saldo zerado e nenhum agendamento pendente. O histórico contábil será preservado.</p>
                <form method="post" action="{{ route('web.profile.close') }}" data-confirm="Enviar o pedido de encerramento da conta? A equipe analisará as condições antes de concluir." class="stack">
                    @csrf
                    @method('DELETE')
                    <div class="field"><label for="mensagem-encerramento">Motivo do pedido <span class="optional">(opcional)</span></label><textarea id="mensagem-encerramento" name="mensagem" maxlength="2000" rows="3"></textarea></div>
                    <div class="field"><label for="confirmacao-encerramento">Digite ENCERRAR para solicitar</label><input id="confirmacao-encerramento" name="confirmacao" placeholder="ENCERRAR" required pattern="ENCERRAR" autocomplete="off"></div>
                    <button class="btn btn-danger btn-full" type="submit">Solicitar encerramento</button>
                </form>
            @endif
        </section>
    </div>
</div>
@endsection
