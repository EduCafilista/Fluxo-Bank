<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\CadastroWebRequest;
use App\Models\CodigoVerificacao;
use App\Models\User;
use App\Services\AuthService;
use App\Services\CadastroService;
use App\Services\RecuperacaoSenhaService;
use App\Services\Servico2FA;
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
            ]);

            return redirect()->route('web.2fa');
        }

        $this->iniciarSessao($request, User::where('email', $dados['email'])->firstOrFail(), $resultado['token']);

        return redirect()->route('web.home');
    }

    public function twoFactorPage(Request $request)
    {
        if (! $this->usuarioComVerificacaoPendente($request)) {
            return redirect()->route('web.login');
        }

        return view('web.auth.2fa');
    }

    public function twoFactorVerify(Request $request, AuthService $servico): RedirectResponse
    {
        $user = $this->usuarioComVerificacaoPendente($request);
        if (! $user) {
            return redirect()->route('web.login')->with('erro', 'Entre novamente para verificar sua conta.');
        }
        $dados = $request->validate(['codigo' => 'required|digits:6']);
        $resultado = $servico->validarSegundoFator($user, $dados['codigo']);
        $this->iniciarSessao($request, $user, $resultado['token']);

        return redirect()->route('web.home')->with('sucesso', 'Verificação concluída.');
    }

    public function twoFactorResend(Request $request, Servico2FA $servico): RedirectResponse
    {
        $usuario = $this->usuarioComVerificacaoPendente($request);
        if (! $usuario) {
            return redirect()->route('web.login')->with('erro', 'Faça login novamente.');
        }
        $servico->gerar($usuario, CodigoVerificacao::FINALIDADE_LOGIN);

        return redirect()->route('web.2fa')->with('sucesso', 'Um novo código foi enviado para seu e-mail.');
    }

    private function usuarioComVerificacaoPendente(Request $request): ?User
    {
        $segredo = $request->session()->get('fluxo_2fa.token');
        $token = is_string($segredo) ? PersonalAccessToken::findToken($segredo) : null;
        $usuario = $token?->tokenable;

        if ($usuario instanceof User && $usuario->dois_fatores_ativo
            && in_array('2fa:pendente', $token->abilities ?? [], true)
            && $token->expires_at?->isFuture()) {
            return $usuario->withAccessToken($token);
        }

        $request->session()->forget('fluxo_2fa');

        return null;
    }

    public function registrationPage()
    {
        return view('web.auth.register');
    }

    public function register(CadastroWebRequest $request, CadastroService $servico): RedirectResponse
    {
        $servico->cadastrarCliente($request->validated());

        return redirect()->route('web.login')->with('sucesso', 'Solicitação de abertura enviada para análise da administração. Faça login para acompanhar a aprovação ou a recusa.');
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
        $token = PersonalAccessToken::findToken((string) $request->session()->get('fluxo_api_token', ''));
        if ($token && $token->tokenable_id === Auth::id()) {
            $user = Auth::user();
            $user->withAccessToken($token);
            $servico->logout($user);
        }
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('web.login')->with('sucesso', 'Sessão encerrada com segurança.');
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
