package br.com.fluxo.app.ui;

import android.os.Bundle;
import android.util.Patterns;
import android.view.View;

import androidx.appcompat.app.AppCompatActivity;

import com.google.android.material.dialog.MaterialAlertDialogBuilder;
import com.google.gson.JsonObject;

import java.util.HashMap;
import java.util.Map;

import br.com.fluxo.app.data.ApiCallback;
import br.com.fluxo.app.data.ApiClient;
import br.com.fluxo.app.databinding.ActivityRegisterBinding;
import br.com.fluxo.app.util.CpfValidator;
import br.com.fluxo.app.util.Formatters;

public class RegisterActivity extends AppCompatActivity {
    private ActivityRegisterBinding b;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        b = ActivityRegisterBinding.inflate(getLayoutInflater());
        setContentView(b.getRoot());
        b.btnCadastrar.setOnClickListener(v -> cadastrar());
    }

    private void cadastrar() {
        limparErros();
        String nome = b.etNome.getText().toString().trim();
        String cpf = b.etCpf.getText().toString().trim();
        String nasc = b.etNascimento.getText().toString().trim();
        String email = b.etEmail.getText().toString().trim();
        String senha = b.etSenha.getText().toString();

        boolean ok = true;
        if (nome.split("\\s+").length < 2) { b.tilNome.setError("Informe nome e sobrenome."); ok = false; }
        if (!CpfValidator.isValid(cpf)) { b.tilCpf.setError("CPF inválido."); ok = false; }
        String nascIso = Formatters.dataParaIso(nasc);
        if (nascIso == null) { b.tilNascimento.setError("Data inválida (dd/mm/aaaa)."); ok = false; }
        if (!Patterns.EMAIL_ADDRESS.matcher(email).matches()) { b.tilEmail.setError("E-mail inválido."); ok = false; }
        if (senha.length() < 8) { b.tilSenha.setError("Mínimo de 8 caracteres."); ok = false; }
        if (!ok) return;

        Map<String, Object> body = new HashMap<>();
        body.put("tipo_cliente", "PF");
        body.put("nome", nome);
        body.put("cpf", cpf);
        body.put("data_nascimento", nascIso);
        body.put("email", email);
        body.put("password", senha);
        body.put("dois_fatores_ativo", b.swDoisFatores.isChecked());

        carregando(true);
        ApiClient.get(this).cadastro(body).enqueue(new ApiCallback<JsonObject>() {
            @Override
            public void onSuccess(JsonObject r) {
                carregando(false);
                new MaterialAlertDialogBuilder(RegisterActivity.this)
                        .setTitle("Cadastro enviado")
                        .setMessage("Seu cadastro foi criado. Se a análise (KYC) for aprovada, "
                                + "você já pode entrar com seu e-mail e senha.")
                        .setPositiveButton("OK", (d, w) -> finish())
                        .setCancelable(false)
                        .show();
            }

            @Override
            public void onError(int code, String message) {
                carregando(false);
                b.tvErro.setText(message);
                b.tvErro.setVisibility(View.VISIBLE);
            }
        });
    }

    private void limparErros() {
        b.tilNome.setError(null); b.tilCpf.setError(null); b.tilNascimento.setError(null);
        b.tilEmail.setError(null); b.tilSenha.setError(null);
        b.tvErro.setVisibility(View.GONE);
    }

    private void carregando(boolean on) {
        b.progress.setVisibility(on ? View.VISIBLE : View.GONE);
        b.btnCadastrar.setEnabled(!on);
    }
}
