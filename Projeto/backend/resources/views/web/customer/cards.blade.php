@extends('web.layouts.app', ['title' => 'Cartões'])

@section('content')
@include('web.components.heading', ['heading' => 'Meus cartões', 'subtitle' => 'Gerencie seus cartões físicos e virtuais.', 'actionLabel' => 'Acompanhar solicitações', 'actionUrl' => route('web.support')])

<div class="grid grid-main">
    <div class="stack">
        @forelse($cartoes as $cartao)
            @php
                $modalidade = $cartao->modalidade === 'DEBITO' ? 'Débito' : 'Crédito';
                $formato = $cartao->fisico ? 'físico' : 'virtual';
                $ativo = $cartao->ativo();
                $expirado = $cartao->expirado();
                $virtualVinculado = $cartao->fisico?->cartaoVirtual?->cartao;
                $pedidoVirtual = $pendentes->firstWhere('cartao_id', $cartao->id);
                $referencia = 'Cartão '.$formato.' de '.mb_strtolower($modalidade).', final '.substr($cartao->numero_mascarado, -4);
                $confirmacao = $referencia.'. O cancelamento é definitivo.';
                if ($cartao->fisico) {
                    $confirmacao .= ' Os cartões virtuais vinculados também serão cancelados.';
                }
            @endphp
            <section class="panel" id="cartao-{{ $cartao->id }}">
                <div class="panel-header">
                    <h2>Cartão de {{ mb_strtolower($modalidade) }} {{ $formato }}</h2>
                    <span class="pill {{ $ativo && !$expirado ? 'green' : 'orange' }}">{{ $expirado ? 'Expirado' : ucfirst(mb_strtolower($cartao->status)) }}</span>
                </div>
                <div class="card-overview">
                    <div class="bank-card">
                        <div class="card-head"><span class="card-label">fluxo.</span><span class="card-chip" aria-hidden="true"></span></div>
                        <div class="card-number">{{ $cartao->numero_mascarado }}</div>
                        <div class="card-bottom">
                            <span>{{ mb_strtoupper(\Illuminate\Support\Str::before(auth('web')->user()->name, ' ')) }}</span>
                        </div>
                    </div>
                    <div class="detail-list">
                        <div class="detail-item"><span class="key">Modalidade</span><strong>{{ $modalidade }}</strong></div>
                        <div class="detail-item"><span class="key">Formato</span><strong>{{ ucfirst($formato) }}</strong></div>
                        <div class="detail-item"><span class="key">Limite aprovado</span><strong>R$ {{ number_format($cartao->limite_aprovado_centavos / 100, 2, ',', '.') }}</strong></div>
                        <div class="detail-item"><span class="key">Limite atual</span><strong>R$ {{ number_format($cartao->limite_atual_centavos / 100, 2, ',', '.') }}</strong></div>
                        @if($cartao->fisico)
                            <div class="detail-item">
                                <span class="key">Compras on-line</span>
                                <span class="pill {{ $cartao->fisico->permite_compras_online ? 'green' : 'orange' }}">{{ $cartao->fisico->permite_compras_online ? 'Ativas' : 'Desativadas' }}</span>
                            </div>
                        @endif
                    </div>
                </div>

                @if($cartao->modalidade === 'DEBITO')
                    <a class="btn btn-outline" href="{{ route('web.cards.purchases', $cartao) }}">Compras e contestações</a>
                @endif
                @if(!$expirado)
                    <div class="card-manage">
                        <form method="post" action="{{ route('web.cards.block', $cartao) }}" data-confirm="Deseja alterar o bloqueio deste cartão?">
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="bloquear" value="{{ $ativo ? 1 : 0 }}">
                            <button class="btn btn-outline btn-full" type="submit">{{ $ativo ? 'Bloquear cartão' : 'Desbloquear cartão' }}</button>
                        </form>
                        @if($virtualVinculado && !$virtualVinculado->cancelado())
                            <a class="btn btn-outline btn-full" href="#cartao-{{ $virtualVinculado->id }}">Ver cartão virtual</a>
                        @endif
                        @if($pedidoVirtual)
                            <a class="btn btn-outline btn-full" href="{{ route('web.support') }}">Virtual em análise · #{{ $pedidoVirtual->id }}</a>
                        @elseif(in_array($cartao->id, $virtuaisDisponiveis, true))
                            <form method="post" action="{{ route('web.cards.virtual', $cartao) }}">
                                @csrf
                                <button class="btn btn-outline btn-full" type="submit">{{ $virtualVinculado ? 'Solicitar novo virtual' : 'Solicitar virtual' }}</button>
                            </form>
                        @endif
                        @if($cartao->virtual && $ativo && $conta->podeDebitar())
                            <a class="btn btn-outline btn-full" href="{{ route('web.cards.virtual-data', $cartao) }}">Consultar dados do virtual</a>
                        @endif
                        @if($cartao->fisico)
                            <form method="post" action="{{ route('web.cards.online', $cartao) }}" data-confirm="Alterar a permissão de compras on-line?">
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="permitir" value="{{ $cartao->fisico->permite_compras_online ? 0 : 1 }}">
                                <button class="btn btn-outline btn-full" type="submit">{{ $cartao->fisico->permite_compras_online ? 'Desativar compras on-line' : 'Ativar compras on-line' }}</button>
                            </form>
                        @endif
                    </div>
                    <hr class="panel-divider">
                    <p class="muted sm" id="limite-ajuda-{{ $cartao->id }}">Reduções de limite são imediatas. Aumentos seguem para análise e só são aplicados após a aprovação, respeitando o limite máximo do cartão.</p>
                    <form class="form-actions form-end" method="post" action="{{ route('web.cards.limit', $cartao) }}" data-confirm="Confirmar o ajuste de limite? Reduções são aplicadas agora; aumentos ficam em análise até a aprovação.">
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="cartao_limite" value="{{ $cartao->id }}">
                        <div class="field">
                            <label for="limite-{{ $cartao->id }}">Limite desejado (R$)</label>
                            <input id="limite-{{ $cartao->id }}" name="valor" value="{{ (int) old('cartao_limite') === $cartao->id ? old('valor') : '' }}" inputmode="decimal" maxlength="24" placeholder="1000,00" aria-describedby="limite-ajuda-{{ $cartao->id }}" required>
                        </div>
                        <button class="btn btn-outline" type="submit">Enviar ajuste de limite</button>
                    </form>
                @endif
                <div class="form-actions">
                    <form method="post" action="{{ route('web.cards.cancel', $cartao) }}"
                        data-confirm="{{ $confirmacao }}" data-confirm-title="Cancelar cartão?"
                        data-confirm-action="Cancelar definitivamente" data-confirm-danger>
                        @csrf
                        @method('DELETE')
                        <button class="btn btn-danger" type="submit" aria-label="Cancelar {{ mb_strtolower($referencia) }}">Cancelar cartão</button>
                    </form>
                </div>
            </section>
        @empty
            <section class="panel">
                @include('web.components.empty', ['icon' => 'card', 'heading' => $historico->isEmpty() ? 'Você ainda não tem cartões' : 'Todos os seus cartões foram cancelados'])
                @if($modalidades)
                    <a class="text-link" href="#new-card-title">Solicitar cartão físico →</a>
                @endif
            </section>
        @endforelse

        @if($historico->isNotEmpty())
            <details class="panel card-history" @if(request()->boolean('historico')) open @endif>
                <summary>Cartões cancelados <span class="pill red">{{ $historico->count() }}</span></summary>
                <ul class="card-history-list">
                    @foreach($historico as $cartao)
                        <li class="detail-item" id="cartao-{{ $cartao->id }}">
                            <div>
                                <strong>{{ $cartao->fisico ? 'Físico' : 'Virtual' }} · {{ $cartao->modalidade === 'DEBITO' ? 'Débito' : 'Crédito' }}</strong>
                                <div class="muted sm">Final {{ substr($cartao->numero_mascarado, -4) }}</div>
                            </div>
                            @if($cartao->modalidade === 'DEBITO')
                                <a class="btn btn-outline btn-sm" href="{{ route('web.cards.purchases', $cartao) }}"
                                    aria-label="Compras e contestações do cartão final {{ substr($cartao->numero_mascarado, -4) }}">Compras e contestações</a>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </details>
        @endif
    </div>

    <div class="stack">
        @if($pendentes->isNotEmpty())
            <section class="panel">
                <div class="panel-header"><h2>Emissões em análise</h2></div>
                @foreach($pendentes as $pedido)
                    <div class="detail-item">
                        <span>{{ $pedido->dados_solicitados['formato'] === 'FISICO' ? 'Físico' : 'Virtual' }} · {{ $pedido->modalidade_emissao === 'DEBITO' ? 'Débito' : 'Crédito' }}</span>
                        <a href="{{ route('web.support') }}">#{{ $pedido->id }} · {{ $pedido->rotuloStatus() }}</a>
                    </div>
                @endforeach
            </section>
        @endif
        @if(config('services.fluxo.simulacoes_financeiras', false))
            <section class="panel simulation-panel" aria-labelledby="simulation-title">
                <div class="panel-header">
                    <h2 id="simulation-title">Simular compra</h2>
                    @include('web.components.icon', ['name' => 'card'])
                </div>
                @if($cartoesSimulacao->isEmpty())
                    <p class="muted">Para simular, use uma conta ativa com cartão de débito válido e desbloqueado.</p>
                @else
                    <form class="stack" method="post" action="{{ route('web.cards.simulation') }}" data-confirm="Confirmar a compra simulada no débito?">
                        @csrf
                        <input type="hidden" name="idempotencia" value="{{ old('idempotencia', (string) \Illuminate\Support\Str::uuid()) }}">
                        <div class="field">
                            <label for="cartao-simulacao">Cartão de débito</label>
                            <select id="cartao-simulacao" name="cartao_id" required>
                                @foreach($cartoesSimulacao as $opcao)
                                    <option value="{{ $opcao->id }}" @selected((int) old('cartao_id') === $opcao->id)>
                                        {{ $opcao->fisico ? 'Físico' : 'Virtual' }} · final {{ substr($opcao->numero_mascarado, -4) }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="field">
                            <label for="valor-simulacao">Valor da compra (R$)</label>
                            <input id="valor-simulacao" name="valor_simulacao" value="{{ old('valor_simulacao') }}" placeholder="25,00" inputmode="decimal" required>
                        </div>
                        <div class="field">
                            <label for="estabelecimento">Estabelecimento</label>
                            <input id="estabelecimento" name="estabelecimento" value="{{ old('estabelecimento') }}" maxlength="120" required>
                        </div>
                        <div class="field">
                            <label for="localidade">Localidade <span class="optional">(opcional)</span></label>
                            <input id="localidade" name="localidade" value="{{ old('localidade') }}" maxlength="120" placeholder="Ex.: São Paulo">
                        </div>
                        <label class="check-label"><input type="checkbox" name="online" value="1" @checked(old('online'))> Compra on-line</label>
                        <button class="btn btn-primary btn-full" type="submit">Simular compra</button>
                    </form>
                @endif
            </section>
        @endif

        <section class="panel" aria-labelledby="new-card-title">
            <div class="panel-header"><h2 id="new-card-title">Solicitar novo cartão</h2></div>
            @if($modalidades)
            <p class="muted sm">Você pode ter um cartão físico válido de cada modalidade. A administração analisa o pedido e define o limite.</p>
            <form class="stack" method="post" action="{{ route('web.cards.store') }}" data-confirm="Confirma a solicitação de um novo cartão físico?">
                @csrf
                <div class="field">
                    <label for="modalidade">Modalidade</label>
                    <select id="modalidade" name="modalidade">
                        @foreach($modalidades as $opcao)
                            <option value="{{ $opcao }}" @selected(old('modalidade') === $opcao)>{{ $opcao === 'DEBITO' ? 'Débito' : 'Crédito' }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="field">
                    <label for="endereco_entrega">Endereço de entrega <span class="optional">(opcional)</span></label>
                    <textarea id="endereco_entrega" name="endereco_entrega" rows="3" maxlength="190" placeholder="Rua, número e cidade">{{ old('endereco_entrega') }}</textarea>
                </div>
                <button class="btn btn-primary btn-full" type="submit">Enviar solicitação</button>
            </form>
            @else
                <p class="muted sm">Nenhuma modalidade está disponível para solicitar agora. Confira os cartões válidos e os pedidos em análise.</p>
            @endif
        </section>
    </div>
</div>
@endsection
