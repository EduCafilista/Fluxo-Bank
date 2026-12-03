package br.com.fluxo.app.ui;

import android.os.Bundle;
import android.util.Patterns;
import android.view.View;
import android.widget.AdapterView;
import android.widget.ArrayAdapter;
import android.widget.Spinner;

import androidx.appcompat.app.AppCompatActivity;

import com.google.android.material.dialog.MaterialAlertDialogBuilder;
import com.google.android.material.textfield.TextInputLayout;
import com.google.gson.JsonObject;

import java.util.HashMap;
import java.util.Map;

import br.com.fluxo.app.data.ApiCallback;
import br.com.fluxo.app.data.ApiClient;
import br.com.fluxo.app.databinding.ActivityRegisterBinding;
import br.com.fluxo.app.util.CnpjValidator;
import br.com.fluxo.app.util.CpfValidator;
import br.com.fluxo.app.util.Formatters;

public class RegisterActivity extends AppCompatActivity {
    private static final String[] TIPOS_CONTA = {"CORRENTE", "POUPANCA", "SALARIO"};
    private ActivityRegisterBinding b;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        b = ActivityRegisterBinding.inflate(getLayoutInflater());
        setContentView(b.getRoot());
        preencher(b.spTipoCliente, "Pessoa física", "Pessoa jurídica");
        preencher(b.spTipoConta, "Conta corrente", "Conta poupança", "Conta salário");
        b.spTipoCliente.setOnItemSelectedListener(new AdapterView.OnItemSelectedListener() {
            @Override public void onItemSelected(AdapterView<?> parent, View view, int posicao, long id) {
                exibirCampos(posicao == 1);
            }

            @Override public void onNothingSelected(AdapterView<?> parent) { }
        });
        b.btnCadastrar.setOnClickListener(v -> cadastrar());
    }

    private void preencher(Spinner campo, String... opcoes) {
        ArrayAdapter<String> a = new ArrayAdapter<>(this, android.R.layout.simple_spinner_item, opcoes);
        a.setDropDownViewResource(android.R.layout.simple_spinner_dropdown_item);
        campo.setAdapter(a);
    }

    private void exibirCampos(boolean pj) {
        int pf = pj ? View.GONE : View.VISIBLE;
        b.tilNome.setVisibility(pf);
        b.tilCpf.setVisibility(pf);
        b.tilNascimento.setVisibility(pf);
        b.spTipoConta.setVisibility(pf);
        int empresa = pj ? View.VISIBLE : View.GONE;
        b.tilRazao.setVisibility(empresa);
        b.tilCnpj.setVisibility(empresa);
        b.tilRepresentante.setVisibility(empresa);
    }

    private void cadastrar() {
        Ui.erro(b.tvErro, null);
        boolean pj = b.spTipoCliente.getSelectedItemPosition() == 1;
        String email = b.etEmail.getText().toString().trim();
        String senha = b.etSenha.getText().toString();
        String confirmacao = b.etConfirmacao.getText().toString();
        boolean valido = validar(b.tilEmail, Patterns.EMAIL_ADDRESS.matcher(email).matches() && email.length() <= 255,
                "Informe um e-mail válido.");
        valido &= validar(b.tilSenha, senha.length() >= 8 && senha.length() <= 72, "Use de 8 a 72 caracteres.");
        valido &= validar(b.tilConfirmacao, !confirmacao.isEmpty() && confirmacao.equals(senha), "As senhas precisam ser iguais.");

        Map<String, Object> dados = new HashMap<>();
        dados.put("tipo_cliente", pj ? "PJ" : "PF");
        dados.put("email", email);
        dados.put("password", senha);
        dados.put("password_confirmation", confirmacao);
        valido &= pj ? preencherPj(dados) : preencherPf(dados);
        if (!valido) return;

        carregando(true);
        ApiClient.get(this).cadastro(dados).enqueue(new ApiCallback<JsonObject>() {
            @Override public void onSuccess(JsonObject resultado) {
                carregando(false);
                new MaterialAlertDialogBuilder(RegisterActivity.this)
                        .setTitle("Solicitação enviada")
                        .setMessage("Entre com seu e-mail e senha para acompanhar a abertura. As movimentações ficam disponíveis após a aprovação.")
                        .setPositiveButton("Voltar ao login", (d, w) -> finish())
                        .setCancelable(false).show();
            }

            @Override public void onError(int code, String message) {
                carregando(false);
                Ui.erro(b.tvErro, message);
            }
        });
    }

    private boolean preencherPf(Map<String, Object> dados) {
        String nome = b.etNome.getText().toString().trim();
        String cpf = b.etCpf.getText().toString().trim();
        String nascimento = b.etNascimento.getText().toString().trim();
        String data = nascimento.matches("[0-9]{2}/[0-9]{2}/[0-9]{4}") ? Formatters.dataParaIso(nascimento) : null;
        boolean valido = validar(b.tilNome, !nome.isEmpty() && nome.length() <= 120, "Informe o nome do titular.");
        valido &= validar(b.tilCpf, cpf.matches("[0-9.-]+") && CpfValidator.isValid(cpf), "Informe um CPF válido.");
        valido &= validar(b.tilNascimento, data != null, "Informe uma data válida (dd/mm/aaaa).");
        dados.put("nome", nome);
        dados.put("cpf", cpf);
        dados.put("data_nascimento", data);
        dados.put("tipo_conta", TIPOS_CONTA[b.spTipoConta.getSelectedItemPosition()]);
        return valido;
    }

    private boolean preencherPj(Map<String, Object> dados) {
        String razao = b.etRazao.getText().toString().trim();
        String cnpj = b.etCnpj.getText().toString().trim();
        String representante = b.etRepresentante.getText().toString().trim();
        boolean valido = validar(b.tilRazao, !razao.isEmpty(), "Informe a razão social.");
        valido &= validar(b.tilCnpj, CnpjValidator.isValid(cnpj), "Informe um CNPJ válido.");
        valido &= validar(b.tilRepresentante, !representante.isEmpty(), "Informe o representante legal.");
        dados.put("razao_social", razao);
        dados.put("cnpj", cnpj);
        dados.put("representante_legal", representante);
        return valido;
    }

    private boolean validar(TextInputLayout campo, boolean valido, String mensagem) {
        campo.setError(valido ? null : mensagem);
        return valido;
    }

    private void carregando(boolean ativo) {
        Ui.carregando(b.progress, ativo);
        b.btnCadastrar.setEnabled(!ativo);
    }
}
