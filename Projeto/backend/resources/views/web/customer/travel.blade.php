@extends('web.layouts.app', ['title' => 'Viagens'])

@section('content')
@include('web.components.heading', ['heading' => 'Avisos de viagem', 'subtitle' => 'Escolha o cartão, os destinos e as datas em que pretende usá-lo.'])

<div class="grid grid-main">
    <section class="panel">
        <div class="panel-header"><h2>Ativos e agendados</h2></div>
        @forelse($avisos as $aviso)
            @include('web.customer.travel-row', ['aviso' => $aviso])
        @empty
            @include('web.components.empty', ['icon' => 'plane', 'heading' => 'Nenhum aviso ativo ou agendado'])
        @endforelse

        <details class="panel-divider">
            <summary>Histórico de avisos ({{ $historico->count() }})</summary>
            @forelse($historico as $aviso)
                @include('web.customer.travel-row', ['aviso' => $aviso])
            @empty
                <p class="muted sm">Avisos vencidos e cancelados aparecem aqui.</p>
            @endforelse
        </details>
    </section>

    <section class="panel" id="form-aviso">
        <div class="panel-header"><h2>{{ $edicao ? 'Editar aviso' : 'Novo aviso' }}</h2></div>
        @if($cartoes->isEmpty())
            <p class="muted">Você precisa de um cartão ativo para registrar um aviso.</p>
            <a class="btn btn-outline" href="{{ route('web.cards') }}">Ver cartões</a>
        @else
            @php
                $destinos = old('localidades', $edicao?->localidades ?? []);
                $inicioOriginal = $edicao?->data_inicio?->toDateString();
                $inicioMinimo = min($inicioOriginal ?? now()->toDateString(), now()->toDateString());
            @endphp
            <form class="stack" method="post" action="{{ $edicao ? route('web.travel.update', $edicao) : route('web.travel.store') }}">
                @csrf
                @if($edicao) @method('PATCH') @endif
                <div class="field">
                    <label for="cartao-viagem">Cartão</label>
                    <select id="cartao-viagem" name="cartao_id" required>
                        @foreach($cartoes as $cartao)
                            <option value="{{ $cartao->id }}" @selected((int) old('cartao_id', $edicao?->cartao_id) === $cartao->id)>
                                {{ $cartao->modalidade === 'DEBITO' ? 'Débito' : 'Crédito' }} {{ $cartao->virtual ? 'virtual' : 'físico' }} · final {{ substr($cartao->numero_mascarado, -4) }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="field">
                    <label for="localidades">Destinos separados por vírgula</label>
                    <input id="localidades" name="localidades" value="{{ is_array($destinos) ? implode(', ', $destinos) : $destinos }}" placeholder="Ex.: Belo Horizonte, São Paulo" required maxlength="618">
                </div>
                <div class="form-grid">
                    <div class="field"><label for="data_inicio">Início</label><input id="data_inicio" name="data_inicio" type="date" min="{{ $inicioMinimo }}" value="{{ old('data_inicio', $inicioOriginal) }}" required></div>
                    <div class="field"><label for="data_fim">Fim</label><input id="data_fim" name="data_fim" type="date" min="{{ now()->toDateString() }}" value="{{ old('data_fim', $edicao?->data_fim?->toDateString()) }}" required></div>
                </div>
                <button class="btn btn-primary btn-full" type="submit">{{ $edicao ? 'Salvar alterações' : 'Registrar aviso' }}</button>
                @if($edicao)<a class="btn btn-outline btn-full" href="{{ route('web.travel') }}">Sair da edição</a>@endif
            </form>
        @endif
    </section>
</div>
@endsection
