package br.com.fluxo.app.ui;

import android.content.Intent;
import android.os.Bundle;
import android.util.Patterns;
import android.view.View;

import androidx.appcompat.app.AppCompatActivity;

import br.com.fluxo.app.data.ApiCallback;
import br.com.fluxo.app.data.ApiClient;
import br.com.fluxo.app.data.LoginRequest;
import br.com.fluxo.app.data.LoginResponse;
import br.com.fluxo.app.data.SessionManager;
import br.com.fluxo.app.databinding.ActivityLoginBinding;
import retrofit2.Call;

public class LoginActivity extends AppCompatActivity {
    private ActivityLoginBinding b;
    private SessionManager session;
    private Call<LoginResponse> chamadaLogin;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        session = new SessionManager(this);
        if (session.isLogged()) {
            irParaHome();
            return;
        }
        b = ActivityLoginBinding.inflate(getLayoutInflater());
        setContentView(b.getRoot());

        b.btnEntrar.setOnClickListener(v -> entrar());
        b.btnCriarConta.setOnClickListener(v -> startActivity(new Intent(this, RegisterActivity.class)));
        b.tvEsqueci.setOnClickListener(v -> {
            b.etSenha.setText("");
            Intent recuperacao = new Intent(this, RecuperacaoSenhaActivity.class);
            recuperacao.putExtra(RecuperacaoSenhaActivity.EXTRA_IDENTIFICADOR, b.etEmail.getText().toString().trim());
            startActivity(recuperacao);
        });
    }

    private void entrar() {
        String email = b.etEmail.getText().toString().trim();
        String senha = b.etSenha.getText().toString();

        if (!Patterns.EMAIL_ADDRESS.matcher(email).matches()) {
            Ui.erro(b.tvErro, "Informe um e-mail válido.");
            return;
        }
        if (senha.isEmpty()) {
            Ui.erro(b.tvErro, "Informe a senha.");
            return;
        }

        carregando(true);
        chamadaLogin = ApiClient.get(this).login(new LoginRequest(email, senha));
        chamadaLogin.enqueue(new ApiCallback<LoginResponse>() {
            @Override
            public void onSuccess(LoginResponse r) {
                if (isFinishing() || isDestroyed()) return;
                carregando(false);
                if (r == null) { Ui.erro(b.tvErro, "Resposta vazia do servidor. Tente novamente."); return; }
                if (r.precisa2fa) {
                    if (r.tokenTemporario == null || r.tokenTemporario.isEmpty()) {
                        Ui.erro(b.tvErro, "Não foi possível iniciar a verificação por e-mail. Tente entrar novamente.");
                        return;
                    }
                    session.saveTempToken(r.tokenTemporario);
                    b.etSenha.setText("");
                    Intent verificacao = new Intent(LoginActivity.this, TwoFactorActivity.class);
                    verificacao.putExtra(TwoFactorActivity.EXTRA_EMAIL_MASCARADO, r.emailMascarado);
                    startActivity(verificacao);
                } else {
                    if (r.token == null || r.token.isEmpty()) {
                        Ui.erro(b.tvErro, "Sessão não iniciada. Tente novamente.");
                        return;
                    }
                    session.saveToken(r.token);
                    irParaHome();
                }
            }

            @Override
            public void onError(int code, String message) {
                if (isFinishing() || isDestroyed()) return;
                carregando(false);
                Ui.erro(b.tvErro, code == 401 ? "E-mail ou senha incorretos." : message);
            }
        });
    }

    private void carregando(boolean on) {
        Ui.carregando(b.progress, on);
        b.tvAguarde.setVisibility(on ? View.VISIBLE : View.GONE);
        b.btnEntrar.setEnabled(!on);
        b.tvEsqueci.setEnabled(!on);
        if (on) Ui.erro(b.tvErro, null);
    }

    private void irParaHome() {
        Intent i = new Intent(this, HomeActivity.class);
        i.addFlags(Intent.FLAG_ACTIVITY_NEW_TASK | Intent.FLAG_ACTIVITY_CLEAR_TASK);
        startActivity(i);
        finish();
    }

    @Override
    protected void onDestroy() {
        if (chamadaLogin != null) chamadaLogin.cancel();
        super.onDestroy();
    }
}
