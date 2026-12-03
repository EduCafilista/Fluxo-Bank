package br.com.fluxo.app.ui;

import android.content.Intent;
import android.os.Bundle;
import android.view.View;

import androidx.appcompat.app.AppCompatActivity;

import java.util.HashMap;
import java.util.Map;

import br.com.fluxo.app.data.ApiCallback;
import br.com.fluxo.app.data.ApiClient;
import br.com.fluxo.app.data.LoginResponse;
import br.com.fluxo.app.data.SessionManager;
import br.com.fluxo.app.databinding.ActivityTwoFactorBinding;

public class TwoFactorActivity extends AppCompatActivity {
    public static final String EXTRA_CANAL = "canal";
    public static final String EXTRA_CODIGO_TESTE = "codigo_teste";

    private ActivityTwoFactorBinding b;
    private SessionManager session;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        b = ActivityTwoFactorBinding.inflate(getLayoutInflater());
        setContentView(b.getRoot());
        session = new SessionManager(this);

        String canal = getIntent().getStringExtra(EXTRA_CANAL);
        String teste = getIntent().getStringExtra(EXTRA_CODIGO_TESTE);
        String info = "Enviamos um código de verificação" + (canal != null ? " por " + canal : "") + ".";
        if (teste != null) info += "\n(Ambiente de teste — código: " + teste + ")";
        b.tvInfo.setText(info);

        b.btnValidar.setOnClickListener(v -> validar());
    }

    private void validar() {
        String codigo = b.etCodigo.getText().toString().trim();
        if (!codigo.matches("\\d{6}")) {
            mostrarErro("Digite o código de 6 dígitos.");
            return;
        }
        carregando(true);
        Map<String, String> body = new HashMap<>();
        body.put("codigo", codigo);

        ApiClient.get(this).validar2fa("Bearer " + session.getTempToken(), body)
                .enqueue(new ApiCallback<LoginResponse>() {
                    @Override
                    public void onSuccess(LoginResponse r) {
                        carregando(false);
                        session.saveToken(r.token);
                        Intent i = new Intent(TwoFactorActivity.this, HomeActivity.class);
                        i.addFlags(Intent.FLAG_ACTIVITY_NEW_TASK | Intent.FLAG_ACTIVITY_CLEAR_TASK);
                        startActivity(i);
                        finish();
                    }

                    @Override
                    public void onError(int code, String message) {
                        carregando(false);
                        mostrarErro(code == 401 ? "Código inválido, expirado ou já utilizado." : message);
                    }
                });
    }

    private void carregando(boolean on) {
        b.progress.setVisibility(on ? View.VISIBLE : View.GONE);
        b.btnValidar.setEnabled(!on);
        if (on) b.tvErro.setVisibility(View.GONE);
    }

    private void mostrarErro(String msg) {
        b.tvErro.setText(msg);
        b.tvErro.setVisibility(View.VISIBLE);
    }
}
