@extends('web.layouts.guest',['title'=>'Verificar acesso'])
@section('content')
<p class="eyebrow">SEGURANÇA</p>
<h1>Confirme seu acesso</h1>
<p class="lead">
    Enviamos um código de 6 dígitos para o e-mail do seu cadastro{{ $emailMascarado ? ' ('.$emailMascarado.')' : '' }}.
    Digite o código para entrar.
</p>
<form method="post" action="{{ route('web.2fa.verify') }}">@csrf
 <div class="field"><label for="codigo">Código de verificação</label><input id="codigo" name="codigo" type="text" pattern="[0-9]{6}" minlength="6" maxlength="6" inputmode="numeric" autocomplete="one-time-code" required autofocus></div>
 <button class="btn btn-primary btn-full" type="submit">Validar código</button>
</form>
<form method="post" action="{{ route('web.2fa.resend') }}" class="form-actions">@csrf<button class="btn btn-outline" type="submit">Reenviar código por e-mail</button></form>
<p class="guest-link-footer"><a href="{{ route('web.login') }}">Voltar ao login</a></p>
@endsection
