package br.com.fluxo.app.ui;

import android.os.Bundle;
import android.text.InputType;
import android.util.Patterns;
import android.view.View;
import android.widget.EditText;

import androidx.appcompat.app.AlertDialog;
import androidx.appcompat.app.AppCompatActivity;

import com.google.android.material.dialog.MaterialAlertDialogBuilder;
import com.google.gson.JsonElement;
import com.google.gson.JsonObject;

import java.util.ArrayList;
import java.util.Arrays;
import java.util.HashMap;
import java.util.List;
import java.util.Locale;
import java.util.Map;

import br.com.fluxo.app.data.ApiCallback;
import br.com.fluxo.app.data.ApiClient;
import br.com.fluxo.app.databinding.ActivityChavesPixBinding;
import br.com.fluxo.app.databinding.ItemOpcaoBinding;
import br.com.fluxo.app.util.CnpjValidator;
import br.com.fluxo.app.util.CpfValidator;
import br.com.fluxo.app.util.Formatters;
import br.com.fluxo.app.util.JsonUtil;

public class ChavesPixActivity extends AppCompatActivity {
    private static final String[] TIPOS = {"CPF", "CNPJ", "EMAIL", "TELEFONE", "ALEATORIA"};
    private static final String[] NOMES = {"CPF", "CNPJ", "E-mail", "Celular", "Aleatória"};

    private ActivityChavesPixBinding b;
    private List<String> tiposDisponiveis = Arrays.asList(TIPOS);

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        b = ActivityChavesPixBinding.inflate(getLayoutInflater());
        setContentView(b.getRoot());
        BottomNav.setup(this, b.bottomNav, BottomNav.PIX);

        b.btnNovaChave.setEnabled(false);
        b.btnNovaChave.setOnClickListener(v -> escolherTipo());
        listar();
    }

    private void listar() {
        Ui.carregando(b.progress, true);
        Ui.erro(b.tvErro, null);
        ApiClient.get(this).chavesPix().enqueue(new ApiCallback<JsonElement>() {
            @Override
            public void onSuccess(JsonElement body) {
                Ui.carregando(b.progress, false);
                b.containerChaves.removeAllViews();
                JsonObject resposta = JsonUtil.objeto(body);
                JsonElement tipos = resposta.get("tipos_disponiveis");
                if (tipos != null && tipos.isJsonArray()) {
                    tiposDisponiveis = new ArrayList<>();
                    for (JsonElement tipo : tipos.getAsJsonArray()) {
                        if (tipo.isJsonPrimitive()) tiposDisponiveis.add(tipo.getAsString());
                    }
                }
                boolean podeCadastrar = !Boolean.FALSE.equals(JsonUtil.bool(resposta, "pode_cadastrar"));
                b.btnNovaChave.setEnabled(podeCadastrar && !tiposDisponiveis.isEmpty());
                if (!tiposDisponiveis.contains("TELEFONE")) {
                    String aviso = "Chaves de celular dependem de confirmação por SMS.";
                    if (!tiposDisponiveis.contains("EMAIL")) {
                        aviso += " Confirme seu e-mail em Perfil → Segurança e limites para cadastrá-lo como chave.";
                    }
                    b.tvSubtitulo.setText(aviso);
                }
                if (!podeCadastrar) Ui.erro(b.tvErro, "Sua conta precisa estar aprovada e desbloqueada para cadastrar chaves.");
                int n = 0;
                for (JsonElement e : JsonUtil.findArray(body)) {
                    if (!e.isJsonObject()) continue;
                    JsonObject o = e.getAsJsonObject();
                    String status = JsonUtil.str(o, "status");
                    if (status != null && status.toUpperCase(Locale.ROOT).contains("REVOG")) continue;
                    final Long id = JsonUtil.num(o, "id");
                    if (id == null) continue;
                    String tipo = JsonUtil.str(o, "tipo_chave", "tipo");
                    String valor = JsonUtil.str(o, "valor_chave", "chave", "valor");
                    final String titulo = tipo != null ? Formatters.bonito(tipo) : "Chave";
                    final String sub = (valor != null ? valor : "(gerada pelo banco)")
                            + (Boolean.FALSE.equals(JsonUtil.bool(o, "utilizavel")) ? "\nChave inválida para recebimento" : "");
                    ItemOpcaoBinding ob = Ui.opcao(b.containerChaves, titulo, sub, null);
                    ob.ivChevron.setVisibility(View.GONE);
                    ob.tvAcao.setText("Revogar");
                    ob.tvAcao.setVisibility(View.VISIBLE);
                    ob.tvAcao.setOnClickListener(v -> confirmarRevogar(id, titulo + " — " + sub));
                    n++;
                }
                b.tvVazio.setVisibility(n == 0 ? View.VISIBLE : View.GONE);
            }

            @Override
            public void onError(int code, String message) {
                Ui.carregando(b.progress, false);
                Ui.erro(b.tvErro, message);
            }
        });
    }

    private void escolherTipo() {
        List<String> tipos = new ArrayList<>();
        List<String> nomes = new ArrayList<>();
        for (int i = 0; i < TIPOS.length; i++) {
            if (tiposDisponiveis.contains(TIPOS[i])) {
                tipos.add(TIPOS[i]);
                nomes.add(NOMES[i]);
            }
        }
        new MaterialAlertDialogBuilder(this)
                .setTitle("Tipo de chave")
                .setItems(nomes.toArray(new String[0]), (d, which) -> {
                    String tipo = tipos.get(which);
                    if ("ALEATORIA".equals(tipo)) criar(tipo, null);
                    else pedirValor(tipo, nomes.get(which));
                }).show();
    }

    private void pedirValor(String tipo, String nome) {
        boolean email = "EMAIL".equals(tipo);
        boolean celular = "TELEFONE".equals(tipo);
        int teclado = email ? InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_VARIATION_EMAIL_ADDRESS
                : celular ? InputType.TYPE_CLASS_PHONE : InputType.TYPE_CLASS_NUMBER;
        android.widget.LinearLayout formulario = Ui.formulario(this);
        EditText et = Ui.campo(formulario, celular ? "Celular com DDD" : nome + " do cadastro", teclado, 120);
        AlertDialog pedido = new MaterialAlertDialogBuilder(this).setTitle("Cadastrar chave " + nome)
                .setView(formulario).setNegativeButton("Cancelar", null).setPositiveButton("Cadastrar", null).show();
        pedido.getButton(AlertDialog.BUTTON_POSITIVE).setOnClickListener(v -> {
            String valor = et.getText().toString().trim();
            if (!formatoValido(tipo, valor)) {
                et.setError("Informe " + (celular ? "um celular brasileiro com DDD." : "um valor válido do seu cadastro."));
                return;
            }
            pedido.dismiss();
            criar(tipo, valor);
        });
    }

    private boolean formatoValido(String tipo, String valor) {
        switch (tipo) {
            case "CPF": return valor.matches("[0-9.-]+") && CpfValidator.isValid(valor);
            case "CNPJ": return CnpjValidator.isValid(valor);
            case "EMAIL": return Patterns.EMAIL_ADDRESS.matcher(valor).matches();
            case "TELEFONE": return valor.matches("\\+?[0-9() .-]+")
                    && valor.replaceAll("\\D", "").matches("(55)?[1-9][1-9]9[0-9]{8}");
            default: return false;
        }
    }

    private void criar(String tipo, String valor) {
        Map<String, Object> body = new HashMap<>();
        body.put("tipo_chave", tipo);
        if (valor != null) body.put("valor_chave", valor);
        Ui.carregando(b.progress, true);
        Ui.erro(b.tvErro, null);
        b.btnNovaChave.setEnabled(false);
        ApiClient.get(this).criarChavePix(body).enqueue(new ApiCallback<JsonElement>() {
            @Override
            public void onSuccess(JsonElement r) {
                Ui.toast(ChavesPixActivity.this, "Chave cadastrada");
                listar();
            }

            @Override
            public void onError(int code, String message) {
                Ui.carregando(b.progress, false);
                b.btnNovaChave.setEnabled(true);
                Ui.erro(b.tvErro, message);
            }
        });
    }

    private void confirmarRevogar(final long id, String descricao) {
        new MaterialAlertDialogBuilder(this)
                .setTitle("Revogar chave?")
                .setMessage(descricao)
                .setNegativeButton("Cancelar", null)
                .setPositiveButton("Revogar", (d, w) -> {
                    Ui.carregando(b.progress, true);
                    ApiClient.get(this).revogarChavePix(id).enqueue(new ApiCallback<JsonElement>() {
                        @Override public void onSuccess(JsonElement r) {
                            Ui.toast(ChavesPixActivity.this, "Chave revogada");
                            listar();
                        }
                        @Override public void onError(int code, String message) {
                            Ui.carregando(b.progress, false);
                            Ui.erro(b.tvErro, message);
                        }
                    });
                })
                .show();
    }
}
