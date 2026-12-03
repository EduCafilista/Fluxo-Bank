package br.com.fluxo.app.ui;

import android.content.Intent;
import android.os.Bundle;

import androidx.appcompat.app.AppCompatActivity;

import com.google.gson.JsonObject;

import java.util.Collections;

import br.com.fluxo.app.data.ApiCallback;
import br.com.fluxo.app.data.ApiClient;
import br.com.fluxo.app.data.LoginResponse;
import br.com.fluxo.app.data.SessionManager;
import br.com.fluxo.app.databinding.ActivityTwoFactorBinding;
import retrofit2.Call;

public class TwoFactorActivity extends AppCompatActivity {
    private ActivityTwoFactorBinding b;
    private SessionManager session;
    private Call<?> chamada;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        session = new SessionManager(this);
        if (session.getTempToken() == null) {
            finish();
            return;
        }

        b = ActivityTwoFactorBinding.inflate(getLayoutInflater());
        setContentView(b.getRoot());
        b.btnValidar.setOnClickListener(v -> validar());
        b.btnReenviar.setOnClickListener(v -> reenviar());
        b.btnVoltar.setOnClickListener(v -> finish());
    }

    private void validar() {
        String codigo = b.etCodigo.getText().toString().trim();
        if (!codigo.matches("[0-9]{6}")) {
            Ui.erro(b.tvErro, "Digite o código de 6 dígitos.");
            return;
        }

        carregando(true);
        Call<LoginResponse> validar = ApiClient.get(this).validar2fa(
                "Bearer " + session.getTempToken(), Collections.singletonMap("codigo", codigo));
        chamada = validar;
        validar.enqueue(new ApiCallback<LoginResponse>() {
            @Override
            public void onSuccess(LoginResponse r) {
                carregando(false);
                if (r == null || r.token == null || r.token.isEmpty()) {
                    Ui.erro(b.tvErro, "Sessão não iniciada. Volte ao login e tente novamente.");
                    return;
                }
                session.saveToken(r.token);
                Intent i = new Intent(TwoFactorActivity.this, HomeActivity.class);
                i.addFlags(Intent.FLAG_ACTIVITY_NEW_TASK | Intent.FLAG_ACTIVITY_CLEAR_TASK);
                startActivity(i);
                finish();
            }

            @Override public void onError(int code, String message) { exibirErro(code, message); }
        });
    }

    private void reenviar() {
        carregando(true);
        Call<JsonObject> reenviar = ApiClient.get(this).reenviar2fa("Bearer " + session.getTempToken());
        chamada = reenviar;
        reenviar.enqueue(new ApiCallback<JsonObject>() {
            @Override public void onSuccess(JsonObject body) {
                carregando(false);
                b.etCodigo.setText("");
                Ui.toast(TwoFactorActivity.this, "Novo código enviado ao seu e-mail.");
            }

            @Override public void onError(int code, String message) { exibirErro(code, message); }
        });
    }

    private void exibirErro(int code, String message) {
        carregando(false);
        if (code == 403 || (code == 401 && message.startsWith("Não autenticado"))) {
            session.clearTempToken();
            b.btnValidar.setEnabled(false);
            b.btnReenviar.setEnabled(false);
            Ui.erro(b.tvErro, "O acesso expirou. Volte ao login para receber um novo código.");
        } else {
            Ui.erro(b.tvErro, code == 429 && !message.contains("código")
                    ? "Aguarde alguns minutos antes de tentar novamente." : message);
        }
    }

    private void carregando(boolean ativo) {
        Ui.carregando(b.progress, ativo);
        b.btnValidar.setEnabled(!ativo);
        b.btnReenviar.setEnabled(!ativo);
        if (ativo) Ui.erro(b.tvErro, null);
    }

    @Override
    protected void onDestroy() {
        if (chamada != null) chamada.cancel();
        if (isFinishing()) session.clearTempToken();
        super.onDestroy();
    }
}
