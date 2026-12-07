@php($alteracoes = $chamado->alteracoes())
@if($chamado->tipo === \App\Models\ChamadoSuporte::TIPO_EMISSAO_CARTAO)
    <dl class="account-summary">
        @foreach($alteracoes as $alteracao)
            <div><dt>{{ $alteracao['label'] }}</dt><dd>{{ $alteracao['depois'] }}</dd></div>
        @endforeach
        @if($chamado->limite_emissao_centavos !== null)
            <div><dt>Limite aprovado</dt><dd>R$ {{ number_format($chamado->limite_emissao_centavos / 100, 2, ',', '.') }}</dd></div>
        @endif
    </dl>
@elseif(count($alteracoes))
    <div class="table-scroll request-changes">
        <table class="data-table responsive-table">
            <caption>Comparação registrada no envio da solicitação</caption>
            <thead><tr><th scope="col">Dado</th><th scope="col">Valor no envio</th><th scope="col">Valor solicitado</th></tr></thead>
            <tbody>
                @foreach($alteracoes as $alteracao)
                    <tr>
                        <td data-label="Dado"><strong>{{ $alteracao['label'] }}</strong></td>
                        <td data-label="Valor no envio">{{ $alteracao['antes'] ?? 'Não informado' }}</td>
                        <td data-label="Valor solicitado"><strong>{{ $alteracao['depois'] ?? 'Não informado' }}</strong></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
