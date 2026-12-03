@extends('web.layouts.app', ['title' => 'Solicitações e chamados'])

@section('content')
@php
    $abas = [
        'pendentes' => 'Pendentes', 'em_atendimento' => 'Em atendimento',
        'aprovadas' => 'Aprovadas', 'recusadas' => 'Recusadas',
        'resolvidas' => 'Resolvidas', 'todas' => 'Todas',
    ];
    $cores = ['warning' => 'orange', 'success' => 'green', 'danger' => 'red', 'info' => 'blue', 'muted' => ''];
@endphp
@include('web.components.heading', [
    'heading' => 'Solicitações e chamados',
    'subtitle' => 'Abertura de contas, alterações solicitadas e suporte em uma única central.',
])

<div class="stack">
    <nav class="compact-actions request-tabs" aria-label="Situação do atendimento">
        @foreach($abas as $filtro => $rotulo)
            <a class="btn {{ $status === $filtro ? 'btn-primary' : 'btn-muted' }}"
               href="{{ route('web.admin.requests', ['status' => $filtro, 'tipo' => $tipo]) }}"
               @if($status === $filtro) aria-current="page" @endif>
                {{ $rotulo }} <span>({{ number_format($totais[$filtro] ?? 0, 0, ',', '.') }})</span>
            </a>
        @endforeach
    </nav>

    <section class="panel">
        <form method="get" action="{{ route('web.admin.requests') }}" class="filter-row">
            <input type="hidden" name="status" value="{{ $status }}">
            <div class="field">
                <label for="tipo-atendimento">Tipo de atendimento</label>
                <select id="tipo-atendimento" name="tipo">
                    <option value="todas" @selected($tipo === 'todas')>Todos os tipos</option>
                    @foreach($tipos as $valor => $rotulo)
                        <option value="{{ $valor }}" @selected($tipo === $valor)>{{ $rotulo }}</option>
                    @endforeach
                </select>
            </div>
            <button class="btn btn-outline" type="submit">Filtrar</button>
            @if($tipo !== 'todas')<a class="btn btn-muted" href="{{ route('web.admin.requests', ['status' => $status]) }}">Todos os tipos</a>@endif
        </form>
    </section>

    <section class="panel">
        <div class="panel-header">
            <div>
                <h2>{{ $abas[$status] }}</h2>
                <p class="panel-subtitle">{{ $tipo === 'todas' ? 'Todos os tipos de atendimento' : ($tipos[$tipo] ?? 'Atendimentos') }}. Abra um registro para conferir os detalhes e o histórico.</p>
            </div>
            <span class="pill blue">{{ number_format($atendimentos->total(), 0, ',', '.') }} registros</span>
        </div>

        @if($atendimentos->isEmpty())
            @include('web.components.empty', [
                'icon' => 'headphones', 'heading' => 'Nenhum atendimento neste filtro',
                'description' => 'Selecione outra situação ou tipo para consultar os demais registros.',
            ])
        @else
            <div class="table-scroll">
                <table class="data-table responsive-table request-list">
                    <thead><tr><th>Atendimento</th><th>Solicitante</th><th>Enviado em</th><th>Situação</th><th>Ação</th></tr></thead>
                    <tbody>
                        @foreach($atendimentos as $atendimento)
                            <tr>
                                <td data-label="Atendimento">
                                    <strong>{{ $atendimento->titulo }}</strong>
                                    <div class="cell-secondary">{{ $atendimento->origem === 'ABERTURA' ? 'Abertura' : (in_array($atendimento->tipo, ['SUPORTE', 'CONTESTACAO_COMPRA'], true) ? 'Chamado' : 'Solicitação') }} #{{ $atendimento->id }}</div>
                                    <div class="cell-secondary">{{ $tipos[$atendimento->tipo] ?? $atendimento->tipo }}</div>
                                </td>
                                <td data-label="Solicitante"><div><strong>{{ $atendimento->cliente_nome }}</strong><div class="cell-secondary">{{ $atendimento->cliente_email }}</div></div></td>
                                <td data-label="Enviado em">{{ $atendimento->created_at?->format('d/m/Y H:i') ?? 'Data não registrada' }}</td>
                                <td data-label="Situação"><span class="pill {{ $cores[$atendimento->status_class] ?? 'blue' }}">{{ $atendimento->status_label }}</span></td>
                                <td data-label="Ação"><a href="{{ $atendimento->url }}" class="btn btn-outline btn-sm" aria-label="{{ $atendimento->pendente ? 'Analisar' : 'Ver detalhes de' }} {{ $atendimento->titulo }}, registro {{ $atendimento->id }}">{{ $atendimento->pendente ? 'Analisar' : 'Ver detalhes' }}</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @include('web.components.pagination', ['paginator' => $atendimentos])
        @endif
    </section>
</div>
@endsection
