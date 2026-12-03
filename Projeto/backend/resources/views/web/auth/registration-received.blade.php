@extends('web.layouts.guest', ['title' => 'Solicitação recebida'])

@section('content')
<h1>Solicitação recebida</h1>
<p class="lead">Enviaremos a aprovação ou a recusa para o e-mail informado no cadastro.</p>
<p>Se a abertura for aprovada, o e-mail terá o link para entrar na sua conta. Se for recusada, o e-mail informará o motivo.</p>
@endsection
