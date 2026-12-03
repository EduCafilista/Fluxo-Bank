package br.com.fluxo.app.ui;

import android.os.Bundle;
import android.text.InputType;
import android.view.View;
import android.widget.EditText;

import androidx.appcompat.app.AppCompatActivity;

import com.google.android.material.dialog.MaterialAlertDialogBuilder;
import com.google.gson.JsonElement;
import com.google.gson.JsonObject;

import java.util.HashMap;
import java.util.Locale;
import java.util.Map;

import br.com.fluxo.app.data.ApiCallback;
import br.com.fluxo.app.data.ApiClient;
import br.com.fluxo.app.databinding.ActivityChavesPixBinding;
import br.com.fluxo.app.databinding.ItemOpcaoBinding;
import br.com.fluxo.app.util.Formatters;
import br.com.fluxo.app.util.JsonUtil;

public class ChavesPixActivity extends AppCompatActivity {
    private static final String[] TIPOS = {"CPF", "CNPJ", "EMAIL", "TELEFONE", "ALEATORIA"};
    private static final String[] NOMES = {"CPF", "CNPJ", "E-mail", "Celular", "Aleatória"};

    private ActivityChavesPixBinding b;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        b = ActivityChavesPixBinding.inflate(getLayoutInflater());
        setContentView(b.getRoot());
        BottomNav.setup(this, b.bottomNav, BottomNav.PIX);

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
                    final String sub = valor != null ? valor : "(gerada pelo banco)";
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
        new MaterialAlertDialogBuilder(this)
                .setTitle("Tipo de chave")
                .setItems(NOMES, (d, which) -> {
                    if (TIPOS[which].equals("ALEATORIA")) criar("ALEATORIA", null);
                    else pedirValor(TIPOS[which], NOMES[which]);
                })
                .show();
    }

    private void pedirValor(final String tipo, String nome) {
        final EditText et = new EditText(this);
        et.setInputType(tipo.equals("EMAIL")
                ? InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_VARIATION_EMAIL_ADDRESS
                : tipo.equals("TELEFONE") ? InputType.TYPE_CLASS_PHONE : InputType.TYPE_CLASS_NUMBER);
        et.setHint("Valor da chave (" + nome + ")");
        int p = Ui.dp(this, 20);
        android.widget.FrameLayout box = new android.widget.FrameLayout(this);
        box.setPadding(p, Ui.dp(this, 8), p, 0);
        box.addView(et);
        new MaterialAlertDialogBuilder(this)
                .setTitle("Cadastrar chave " + nome)
                .setView(box)
                .setNegativeButton("Cancelar", null)
                .setPositiveButton("Cadastrar", (d, w) -> {
                    String v = et.getText().toString().trim();
                    if (v.isEmpty()) { Ui.erro(b.tvErro, "Informe o valor da chave."); return; }
                    criar(tipo, v);
                })
                .show();
    }

    private void criar(String tipo, String valor) {
        Map<String, Object> body = new HashMap<>();
        body.put("tipo_chave", tipo);
        if (valor != null) body.put("valor_chave", valor);
        Ui.carregando(b.progress, true);
        ApiClient.get(this).criarChavePix(body).enqueue(new ApiCallback<JsonElement>() {
            @Override
            public void onSuccess(JsonElement r) {
                Ui.toast(ChavesPixActivity.this, "Chave cadastrada");
                listar();
            }

            @Override
            public void onError(int code, String message) {
                Ui.carregando(b.progress, false);
                Ui.erro(b.tvErro, code == 409 ? "Essa chave já está registrada em outra conta." : message);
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
