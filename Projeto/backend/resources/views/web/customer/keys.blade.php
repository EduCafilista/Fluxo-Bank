@extends('web.layouts.app', ['title' => 'Chaves Pix'])

@section('content')
@include('web.components.heading', ['heading' => 'Minhas chaves Pix', 'subtitle' => 'Gerencie as chaves usadas para receber Pix.'])

<div class="grid grid-main">
    <section class="panel">
        <div class="panel-header"><h2>Chaves cadastradas</h2><span class="pill blue">{{ $chaves->count() }} registros</span></div>
        @forelse($chaves as $chave)
            <div class="detail-item">
                <div>
                    <strong>{{ ['EMAIL' => 'E-mail', 'TELEFONE' => 'Celular', 'ALEATORIA' => 'Aleatória'][$chave->tipo_chave] ?? $chave->tipo_chave }}</strong><br>
                    <span class="sm muted">{{ $chave->tipo_chave === 'EMAIL' ? preg_replace('/^(.{1,2}).*(@.*)$/u', '$1••••$2', $chave->valor_chave) : ('••••'.mb_substr((string) $chave->valor_chave, -4)) }}</span>
                </div>
                <div class="form-actions">
                    @php($ativa = in_array($chave->id, $idsAtivos, true))
                    <span class="pill {{ $ativa ? 'green' : 'red' }}">{{ $ativa ? 'Ativa' : ($chave->status === 'ATIVA' ? 'Inválida' : 'Revogada') }}</span>
                    @if($chave->status === 'ATIVA')
                        <form method="post" action="{{ route('web.pix.keys.delete', $chave) }}" data-confirm="Deseja revogar esta chave Pix?">
                            @csrf @method('DELETE')
                            <button class="btn btn-danger btn-sm">Revogar</button>
                        </form>
                    @endif
                </div>
            </div>
        @empty
            @include('web.components.empty', ['icon' => 'pix', 'heading' => 'Nenhuma chave cadastrada'])
        @endforelse
    </section>

    <section class="panel" style="height:fit-content">
        <h2>Adicionar chave</h2>
        @if($conta->podeDebitar())
            <p class="panel-subtitle">Use o documento do titular, o e-mail verificado ou uma chave aleatória. Chaves de celular dependem de confirmação por SMS.</p>
            @unless(in_array('EMAIL', $tipos, true))
                <p class="sm muted">Confirme seu e-mail em <a href="{{ route('web.profile') }}">Perfil e segurança</a> para cadastrá-lo como chave.</p>
            @endunless
            <form method="post" action="{{ route('web.pix.keys.store') }}" class="stack">
                @csrf
                <div class="field">
                    <label for="tipo_chave">Tipo de chave</label>
                    <select id="tipo_chave" name="tipo_chave" data-key-type>
                        @foreach($tipos as $tipo)
                            <option value="{{ $tipo }}" @selected(old('tipo_chave', 'ALEATORIA') === $tipo)>
                                {{ ['ALEATORIA' => 'Aleatória', 'EMAIL' => 'E-mail', 'TELEFONE' => 'Celular'][$tipo] ?? $tipo }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="field">
                    <label for="valor_chave">Valor da chave</label>
                    <input id="valor_chave" name="valor_chave" value="{{ old('valor_chave') }}" data-key-value maxlength="120" autocomplete="off"
                        @disabled(old('tipo_chave', 'ALEATORIA') === 'ALEATORIA') placeholder="Gerada automaticamente">
                </div>
                <button class="btn btn-primary btn-full">Cadastrar chave</button>
            </form>
        @else
            <p class="info-box">O cadastro de chaves requer uma conta aprovada, ativa e desbloqueada.</p>
        @endif
    </section>
</div>
@endsection
