package br.com.fluxo.app.ui;

import android.content.Intent;
import android.os.Bundle;
import android.text.InputType;
import android.util.Patterns;
import android.view.View;
import android.widget.EditText;
import android.widget.LinearLayout;

import androidx.appcompat.app.AlertDialog;
import androidx.appcompat.app.AppCompatActivity;

import com.google.android.material.dialog.MaterialAlertDialogBuilder;
import com.google.gson.JsonElement;
import com.google.gson.JsonObject;

import java.util.HashMap;
import java.util.LinkedHashMap;
import java.util.Map;

import br.com.fluxo.app.data.ApiCallback;
import br.com.fluxo.app.data.ApiClient;
import br.com.fluxo.app.databinding.ActivityDadosPessoaisBinding;
import br.com.fluxo.app.util.Formatters;
import br.com.fluxo.app.util.JsonUtil;

public class DadosPessoaisActivity extends AppCompatActivity {
    private ActivityDadosPessoaisBinding b;
    private JsonObject usuario;
    private JsonObject cliente;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        b = ActivityDadosPessoaisBinding.inflate(getLayoutInflater());
        setContentView(b.getRoot());
        BottomNav.setup(this, b.bottomNav, BottomNav.PERFIL);
        b.btnAlterar.setOnClickListener(v -> solicitarAlteracao());
        b.btnSolicitacoes.setOnClickListener(v -> startActivity(new Intent(this, SolicitacoesActivity.class)));
    }

    @Override
    protected void onResume() {
        super.onResume();
        carregar();
    }

    private void carregar() {
        Ui.carregando(b.progress, true);
        Ui.erro(b.tvErro, null);
        ApiClient.get(this).eu().enqueue(new ApiCallback<JsonElement>() {
            @Override public void onSuccess(JsonElement resultado) {
                if (isFinishing() || isDestroyed()) return;
                Ui.carregando(b.progress, false);
                usuario = JsonUtil.objeto(resultado);
                cliente = JsonUtil.cliente(resultado);
                renderizar();
            }

            @Override public void onError(int code, String message) {
                if (isFinishing() || isDestroyed()) return;
                Ui.carregando(b.progress, false);
                Ui.erro(b.tvErro, message);
            }
        });
    }

    private void renderizar() {
        b.containerDados.removeAllViews();
        b.containerContas.removeAllViews();
        boolean pj = "PJ".equals(JsonUtil.str(cliente, "tipo"));
        Ui.linha(b.containerDados, pj ? "Razão social" : "Nome", JsonUtil.str(cliente, "nome"));
        Ui.linha(b.containerDados, "Representante legal", JsonUtil.str(cliente, "representante_legal"));
        Ui.linha(b.containerDados, "E-mail", JsonUtil.str(usuario, "email"));
        Ui.linha(b.containerDados, pj ? "CNPJ" : "CPF", JsonUtil.str(cliente, "documento_mascarado"));

        for (JsonElement e : JsonUtil.findArray(usuario.get("contas"))) {
            if (!e.isJsonObject()) continue;
            JsonObject conta = e.getAsJsonObject();
            String numero = JsonUtil.str(conta, "numero");
            String abertura = Formatters.bonito(JsonUtil.str(conta, "status_abertura"));
            String motivo = JsonUtil.str(conta, "motivo_recusa_abertura");
            String texto = (abertura != null ? "Abertura " + abertura.toLowerCase(java.util.Locale.ROOT) : "Situação indisponível");
            Ui.linha(b.containerContas, "Conta " + numero, texto + (motivo != null ? "\n" + motivo : ""));
        }
        boolean temConta = b.containerContas.getChildCount() > 0;
        b.tvSecaoContas.setVisibility(temConta ? View.VISIBLE : View.GONE);
        b.btnAlterar.setEnabled(temConta && JsonUtil.str(cliente, "tipo") != null);
    }

    private void solicitarAlteracao() {
        boolean pj = "PJ".equals(JsonUtil.str(cliente, "tipo"));
        LinearLayout formulario = Ui.formulario(this);
        Map<String, EditText> campos = new LinkedHashMap<>();
        int nome = InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_FLAG_CAP_WORDS;
        if (pj) {
            campos.put("razao_social", Ui.campo(formulario, "Razão social", nome, 150));
            campos.put("representante_legal", Ui.campo(formulario, "Representante legal", nome, 150));
            campos.get("razao_social").setText(JsonUtil.str(cliente, "nome"));
            campos.get("representante_legal").setText(JsonUtil.str(cliente, "representante_legal"));
        } else {
            campos.put("name", Ui.campo(formulario, "Nome", nome, 120));
            campos.get("name").setText(JsonUtil.str(cliente, "nome"));
        }
        EditText email = Ui.campo(formulario, "E-mail", InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_VARIATION_EMAIL_ADDRESS, 255);
        email.setText(JsonUtil.str(usuario, "email"));
        campos.put("email", email);
        EditText senha = Ui.campo(formulario, "Senha atual", InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_VARIATION_PASSWORD, 72);
        AlertDialog dialog = new MaterialAlertDialogBuilder(this).setTitle("Alteração de cadastro")
                .setMessage("Os novos dados só serão aplicados após a aprovação.")
                .setView(formulario).setNegativeButton("Cancelar", null).setPositiveButton("Enviar", null).show();

        dialog.getButton(AlertDialog.BUTTON_POSITIVE).setOnClickListener(v -> {
            Map<String, Object> novosDados = new HashMap<>();
            for (Map.Entry<String, EditText> campo : campos.entrySet()) {
                String valor = campo.getValue().getText().toString().trim();
                String chave = campo.getKey();
                if (valor.isEmpty() || ("email".equals(chave) && !Patterns.EMAIL_ADDRESS.matcher(valor).matches())) {
                    campo.getValue().setError("Informe um valor válido.");
                    return;
                }
                novosDados.put(chave, valor);
            }
            if (senha.length() == 0) {
                senha.setError("Confirme sua senha atual.");
                return;
            }
            Map<String, Object> pedido = new HashMap<>();
            pedido.put("tipo", "ALTERACAO_CADASTRAL");
            pedido.put("dados", novosDados);
            pedido.put("current_password", senha.getText().toString());
            dialog.getButton(AlertDialog.BUTTON_POSITIVE).setEnabled(false);

            ApiClient.get(this).solicitar(pedido).enqueue(new ApiCallback<JsonObject>() {
                @Override public void onSuccess(JsonObject body) {
                    if (isFinishing() || isDestroyed()) return;
                    dialog.dismiss();
                    Ui.mensagemDaApi(DadosPessoaisActivity.this, body, "Alteração enviada para análise.");
                }

                @Override public void onError(int code, String message) {
                    if (isFinishing() || isDestroyed()) return;
                    dialog.getButton(AlertDialog.BUTTON_POSITIVE).setEnabled(true);
                    Ui.erro(b.tvErro, message);
                    if (message.toLowerCase(java.util.Locale.ROOT).contains("senha")) senha.setError(message);
                    else new MaterialAlertDialogBuilder(DadosPessoaisActivity.this)
                            .setTitle("Confira a solicitação").setMessage(message).setPositiveButton("Voltar", null).show();
                }
            });
        });
    }
}
