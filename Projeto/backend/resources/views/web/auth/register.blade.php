@extends('web.layouts.guest', ['title' => 'Criar conta'])
@section('content')
<h1>Abra sua conta Fluxo</h1>
<p class="lead">Preencha seus dados para solicitar a abertura. Enviaremos a decisão para o e-mail informado.</p>
<form method="post" action="{{ route('web.register.store') }}" class="stack registration-form" data-registration>
    @csrf
    @include('web.components.registration-fields')
    <button class="btn btn-primary btn-full" type="submit">Enviar solicitação</button>
</form>
@endsection
