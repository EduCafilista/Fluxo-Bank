<!DOCTYPE html><html lang="pt-BR"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="theme-color" content="#f7f9fc"><title>{{ $title ?? 'Acesso' }} · Fluxo Bank</title>
<link rel="icon" href="{{ asset('assets/fluxo-mark.svg') }}" type="image/svg+xml">
<script src="{{ asset('assets/fluxo-theme.js') }}"></script>
<link rel="stylesheet" href="{{ asset('assets/fluxo.css') }}"><link rel="stylesheet" href="{{ asset('assets/fluxo-theme.css') }}"><script defer src="{{ asset('assets/fluxo.js') }}"></script>
</head><body class="guest-body">
@php($telaLogin = request()->routeIs('web.login'))
@php($telaCadastro = request()->routeIs('web.register', 'web.register.received'))
<div class="guest-layout">
 <section class="guest-feature">
   @if($telaCadastro)
     <div class="brand brand-light"><img src="{{ asset('assets/fluxo-mark.svg') }}" alt=""><span>fluxo<span class="brand-period">.</span></span></div>
   @else
     <a class="brand brand-light" href="{{ route('web.login') }}"><img src="{{ asset('assets/fluxo-mark.svg') }}" alt=""><span>fluxo<span class="brand-period">.</span></span></a>
   @endif
   <div class="guest-feature-content"><span class="pill-light">BANCO DIGITAL, DO SEU JEITO</span><h1>Seu dinheiro,<br><em>no seu ritmo.</em></h1><p>Mais controle para realizar o que importa. Simples, seguro e sempre ao seu lado.</p>
     @unless($telaLogin)<div class="guest-feature-card"><span>✦</span><div><strong>Uma experiência mais fluida.</strong><small>Contas, Pix e cartões em um só lugar.</small></div></div>@endunless
   </div>
   @unless($telaLogin)<p class="guest-disclaimer">Protótipo acadêmico • Operações simuladas</p>@endunless
 </section>
 <main class="guest-main"><div class="guest-theme-tools">@include('web.components.theme-toggle')</div><div class="guest-card">
    <div class="guest-mobile-brand brand"><img src="{{ asset('assets/fluxo-mark.svg') }}" alt=""><span>fluxo<span class="brand-period">.</span></span></div>
    @if(session('sucesso'))<div class="alert alert-success" role="status">{{ session('sucesso') }}</div>@endif
    @if(session('erro'))<div class="alert alert-error" role="alert">{{ session('erro') }}</div>@endif
    @if($errors->any())<div class="alert alert-error" role="alert"><ul>@foreach($errors->all() as $erro)<li>{{ $erro }}</li>@endforeach</ul></div>@endif
    @yield('content')
 </div><p class="guest-bottom">© {{ now()->year }} Fluxo Bank.@unless($telaLogin) Ambiente de demonstração.@endunless</p></main>
</div>
</body></html>
