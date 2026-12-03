@if(count($chamado->historico ?? []))
    <ol class="request-history">
        @foreach($chamado->historico as $evento)
            <li>
                <div class="request-history-heading">
                    <strong>{{ match ($evento['evento'] ?? '') {
                        'APROVADA', 'APROVACAO' => 'Solicitação aprovada',
                        'RECUSADA', 'RECUSA' => 'Solicitação recusada',
                        'CRIACAO', 'ABERTURA' => 'Atendimento recebido',
                        default => ($evento['status'] ?? '') === 'RESOLVIDO' ? 'Atendimento concluído' : 'Atualização do atendimento',
                    } }}</strong>
                    <time datetime="{{ $evento['registrado_em'] ?? '' }}">{{ !empty($evento['registrado_em']) ? \Illuminate\Support\Carbon::parse($evento['registrado_em'])->format('d/m/Y H:i') : 'Data não registrada' }}</time>
                </div>
                @if(!empty($evento['autor_nome']))<p class="muted sm">{{ $evento['autor_nome'] }}</p>@endif
                @if(!empty($evento['mensagem']))<p class="ticket-message">{{ $evento['mensagem'] }}</p>@endif
            </li>
        @endforeach
    </ol>
@elseif($chamado->resposta)
    <div class="info-box {{ $chamado->decisao === 'RECUSADA' ? 'danger-box' : '' }}">
        @include('web.components.icon', ['name' => 'headphones'])
        <div>
            <strong>{{ $chamado->decisao ? 'Motivo da decisão' : 'Resposta do suporte' }}</strong>
            <p class="ticket-message">{{ $chamado->resposta }}</p>
            <small>{{ ($chamado->decidida_em ?? $chamado->respondido_em)?->format('d/m/Y H:i') }}</small>
        </div>
    </div>
@endif
