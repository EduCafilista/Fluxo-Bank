@extends('web.layouts.app', ['title' => 'Solicitações de abertura'])
@section('content')
@php
    $abas = ['pendentes' => 'Pendentes', 'aprovadas' => 'Aprovadas', 'recusadas' => 'Recusadas', 'todas' => 'Todas'];
    $vazias = [
        'pendentes' => 'Nenhuma solicitação pendente',
        'aprovadas' => 'Nenhuma solicitação aprovada',
        'recusadas' => 'Nenhuma solicitação recusada',
        'todas' => 'Nenhuma solicitação de abertura',
    ];
@endphp
@include('web.components.heading', ['heading' => 'Solicitações de abertura', 'subtitle' => 'Analise os novos cadastros e acompanhe as decisões registradas.'])
<div class="stack">
    <nav class="compact-actions" aria-label="Filtrar solicitações de abertura">
        @foreach($abas as $filtro => $rotulo)
            <a class="btn {{ $status === $filtro ? 'btn-primary' : 'btn-muted' }}"
               href="{{ route('web.admin.requests', ['status' => $filtro]) }}"
               @if($status === $filtro) aria-current="page" @endif>
                {{ $rotulo }} ({{ number_format($totais[$filtro], 0, ',', '.') }})
            </a>
        @endforeach
    </nav>

    <section class="panel">
        <div class="panel-header">
            <div><h2>{{ $abas[$status] }}</h2>
                <p class="panel-subtitle">{{ $status === 'pendentes' ? 'Abra uma solicitação para conferir o cadastro e aprovar ou recusar a abertura.' : ($status === 'todas' ? 'Consulte os pedidos e acompanhe a situação de cada análise.' : 'As decisões concluídas permanecem disponíveis para consulta.') }}</p>
            </div>
            <span class="pill {{ $status === 'recusadas' ? 'red' : ($status === 'aprovadas' ? 'green' : 'blue') }}">{{ $solicitacoes->total() }}</span>
        </div>
        @if($solicitacoes->isEmpty())
            @include('web.components.empty', ['icon' => 'wallet', 'heading' => $vazias[$status]])
        @else
            <div class="table-scroll"><table class="data-table responsive-table">
                <thead><tr><th>Pedido</th><th>Solicitante</th><th>Conta</th><th>Situação</th><th>Conclusão</th><th>Ação</th></tr></thead>
                <tbody>
                @foreach($solicitacoes as $conta)
                    @php
                        $pendente = in_array($conta->status_abertura, ['PENDENTE', 'EM_ANALISE'], true);
                        $aprovada = $conta->status_abertura === 'APROVADA';
                    @endphp
                    <tr>
                        <td data-label="Pedido">{{ $conta->created_at?->format('d/m/Y H:i') }}</td>
                        <td data-label="Solicitante"><div><strong>{{ $conta->cliente?->nomeExibicao() ?? $conta->user?->name ?? 'Titular indisponível' }}</strong><div class="cell-secondary">{{ $conta->user?->email }}</div></div></td>
                        <td data-label="Conta">{{ $conta->numero }}</td>
                        <td data-label="Situação"><span class="pill {{ $pendente ? 'orange' : ($aprovada ? 'green' : 'red') }}">{{ $pendente ? 'Em análise' : ($aprovada ? 'Aprovada' : 'Recusada') }}</span></td>
                        <td data-label="Conclusão">{{ $pendente ? 'Aguardando decisão' : ($conta->status_abertura_atualizado_em?->format('d/m/Y H:i') ?? 'Data não registrada') }}</td>
                        <td data-label="Ação"><a href="{{ route('web.admin.accounts.show', $conta) }}" class="btn btn-outline btn-sm" aria-label="{{ $pendente && !$conta->estaEncerrada() ? 'Analisar' : 'Ver decisão' }} da conta {{ $conta->numero }}">{{ $pendente && !$conta->estaEncerrada() ? 'Analisar' : 'Ver decisão' }}</a></td>
                    </tr>
                @endforeach
                </tbody>
            </table></div>
            @include('web.components.pagination', ['paginator' => $solicitacoes])
        @endif
    </section>
</div>
@endsection
