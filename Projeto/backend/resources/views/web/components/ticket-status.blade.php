@php
    $corChamado = match (true) {
        $chamado->decisao === 'RECUSADA' => 'red',
        $chamado->decisao === 'APROVADA', $chamado->status === 'RESOLVIDO' => 'green',
        $chamado->status === 'EM_ATENDIMENTO' => 'blue',
        default => 'orange',
    };
@endphp
<span class="pill {{ $corChamado }}">{{ $chamado->rotuloStatus() }}</span>
