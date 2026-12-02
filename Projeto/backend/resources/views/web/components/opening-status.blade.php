@if(!$conta->estaEncerrada())
    @php
        $aprovada = $conta->status_abertura === 'APROVADA';
        $recusada = $conta->status_abertura === 'RECUSADA';
        $tituloAbertura = $aprovada ? 'Abertura aprovada' : ($recusada ? 'Solicitação de abertura recusada' : 'Solicitação de abertura em análise');
    @endphp
    <section class="panel" aria-labelledby="situacao-abertura">
        <div class="panel-header">
            <div><h2 id="situacao-abertura">{{ $tituloAbertura }}</h2>
                <p class="panel-subtitle">
                    @if($aprovada && $conta->podeDebitar())
                        Sua solicitação foi concluída e a conta está liberada para uso.
                    @elseif($aprovada)
                        A abertura foi aprovada. Há uma restrição operacional na conta; consulte o suporte para obter orientações.
                    @elseif($recusada)
                        A análise foi concluída com recusa. As operações da conta permanecem indisponíveis.
                    @else
                        Recebemos seu cadastro. A equipe administrativa precisa aprovar a abertura para liberar as operações da conta.
                    @endif
                </p>
            </div>
            <span class="pill {{ $aprovada ? 'green' : ($recusada ? 'red' : 'orange') }}">{{ $aprovada || $recusada ? 'Concluída' : 'Aguardando decisão' }}</span>
        </div>
        @if($recusada)
            <h3>Motivo da recusa</h3>
            <p class="ticket-message">{{ $conta->motivo_recusa_abertura ?: 'Consulte o suporte para obter mais informações sobre esta decisão.' }}</p>
        @endif
        <div class="compact-actions">
            @if($conta->status_abertura_atualizado_em)
                <span class="muted sm">Última atualização: {{ $conta->status_abertura_atualizado_em->format('d/m/Y H:i') }}</span>
            @endif
            @if(!$aprovada || !$conta->podeDebitar())
                <a class="text-link" href="{{ route('web.support') }}">Falar com o suporte →</a>
            @endif
        </div>
    </section>
@endif
