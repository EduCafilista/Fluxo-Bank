<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\CadastroWebRequest;
use App\Models\User;
use App\Services\AuthService;
use App\Services\CadastroService;
use App\Services\RecuperacaoSenhaService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\PersonalAccessToken;

class AuthWebController extends Controller
{
    public function loginPage()
    {
        return view('web.auth.login');
    }

    public function login(Request $request, AuthService $servico): RedirectResponse
    {
        $dados = $request->validate([
            'email' => 'required|email', 'password' => 'required|string',
        ]);
        $resultado = $servico->login($dados['email'], $dados['password']);

        if ($resultado['precisa_2fa']) {
            $request->session()->regenerate();
            $request->session()->put('fluxo_2fa', [
                'token' => $resultado['token_temporario'],
                'email_mascarado' => $resultado['email_mascarado'],
            ]);

            return redirect()->route('web.2fa');
        }

        $this->iniciarSessao($request, User::where('email', $dados['email'])->firstOrFail(), $resultado['token']);

        return redirect()->route('web.home');
    }

    public function twoFactorPage(Request $request, AuthService $auth)
    {
        if (! $this->usuarioComVerificacaoPendente($request, $auth)) {
            return redirect()->route('web.login')->with('erro', 'Entre para receber um código de verificação.');
        }

        return view('web.auth.2fa', ['emailMascarado' => $request->session()->get('fluxo_2fa.email_mascarado')]);
    }

    public function twoFactorVerify(Request $request, AuthService $servico): RedirectResponse
    {
        $user = $this->usuarioComVerificacaoPendente($request, $servico);
        if (! $user) {
            return redirect()->route('web.login')->with('erro', 'Entre novamente para verificar sua conta.');
        }
        $dados = $request->validate(['codigo' => 'required|digits:6']);
        $resultado = $servico->validarSegundoFator($user, $dados['codigo']);
        $this->iniciarSessao($request, $user, $resultado['token']);

        return redirect()->route('web.home')->with('sucesso', 'Verificação concluída.');
    }

    public function twoFactorResend(Request $request, AuthService $auth): RedirectResponse
    {
        $usuario = $this->usuarioComVerificacaoPendente($request, $auth);
        if (! $usuario) {
            return redirect()->route('web.login')->with('erro', 'Faça login novamente.');
        }
        $desafio = $auth->reenviarSegundoFator($usuario);
        $request->session()->put('fluxo_2fa.email_mascarado', $desafio['email_mascarado']);

        return redirect()->route('web.2fa')->with('sucesso', 'Um novo código foi enviado para seu e-mail.');
    }

    private function usuarioComVerificacaoPendente(Request $request, AuthService $auth): ?User
    {
        $segredo = $request->session()->get('fluxo_2fa.token');
        $token = is_string($segredo) ? PersonalAccessToken::findToken($segredo) : null;
        $usuario = $token?->tokenable;

        if ($usuario instanceof User && $usuario->dois_fatores_ativo
            && in_array('2fa:pendente', $token->abilities ?? [], true)
            && $token->expires_at?->isFuture()
            && $auth->aberturaPermiteAcesso($usuario)) {
            return $usuario->withAccessToken($token);
        }

        $request->session()->forget('fluxo_2fa');

        return null;
    }

    public function registrationPage()
    {
        return view('web.auth.register');
    }

    public function register(CadastroWebRequest $request, CadastroService $servico, AuthService $auth): RedirectResponse
    {
        $servico->cadastrarCliente($request->validated());
        $this->encerrarSessao($request, $auth);
        $request->session()->put('fluxo_abertura_recebida', true);

        return redirect()->route('web.register.received');
    }

    public function registrationReceived(Request $request)
    {
        if (! $request->session()->has('fluxo_abertura_recebida')) {
            return redirect()->route('web.register');
        }

        return view('web.auth.registration-received');
    }

    public function recoveryPage()
    {
        return view('web.auth.recovery');
    }

    public function recoveryRequest(Request $request, RecuperacaoSenhaService $servico): RedirectResponse
    {
        $dados = $request->validate(['identificador' => 'required|string|max:255']);
        $servico->solicitarPorIdentificador($dados['identificador']);

        return back()->with('sucesso', 'Caso o cadastro exista, a solicitação foi enviada para análise manual pelo suporte.');
    }

    public function recoveryValidate(Request $request, RecuperacaoSenhaService $servico): RedirectResponse
    {
        $dados = $request->validate(['identificador' => 'required|string|max:255', 'codigo' => 'required|digits:6']);
        $resultado = $servico->validarCodigoPorIdentificador($dados['identificador'], $dados['codigo']);
        $request->session()->put('fluxo_recuperacao', [
            'identificador' => $dados['identificador'],
            'token' => $resultado['token_redefinicao'] ?? $resultado['token'] ?? null,
        ]);

        return back()->with('sucesso', 'Código validado. Cadastre uma nova senha.');
    }

    public function recoveryReset(Request $request, RecuperacaoSenhaService $servico): RedirectResponse
    {
        $dados = $request->validate(['password' => 'required|min:8|max:72|confirmed']);
        $recuperacao = $request->session()->get('fluxo_recuperacao');
        if (! is_array($recuperacao) || empty($recuperacao['token'])) {
            return back()->with('erro', 'Valide o código antes de redefinir a senha.');
        }
        $servico->redefinirSenha($recuperacao['token'], $dados['password'], $recuperacao['identificador']);
        $request->session()->forget('fluxo_recuperacao');

        return redirect()->route('web.login')->with('sucesso', 'Senha alterada. Entre com suas novas credenciais.');
    }

    public function logout(Request $request, AuthService $servico): RedirectResponse
    {
        $this->encerrarSessao($request, $servico);

        return redirect()->route('web.login')->with('sucesso', 'Sessão encerrada com segurança.');
    }

    private function encerrarSessao(Request $request, AuthService $servico): void
    {
        $user = $request->user('web');
        $token = PersonalAccessToken::findToken((string) $request->session()->get('fluxo_api_token', ''));
        if ($user instanceof User && $token?->tokenable_type === $user->getMorphClass()
            && (int) $token->tokenable_id === (int) $user->id) {
            $user->withAccessToken($token);
            $servico->logout($user);
        }
        Auth::guard('web')->logoutCurrentDevice();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
    }

    private function iniciarSessao(Request $request, User $user, string $token): void
    {
        $request->session()->forget('fluxo_2fa');
        Auth::guard('web')->login($user);
        $request->session()->regenerate();
        $request->session()->put('fluxo_api_token', $token);
        $request->session()->put('fluxo_ultima_atividade', now()->timestamp);
    }
}
