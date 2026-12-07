package br.com.fluxo.app.ui;

import android.content.Intent;
import android.os.Bundle;
import android.text.InputType;
import android.view.View;
import android.widget.EditText;
import android.widget.LinearLayout;

import androidx.appcompat.app.AlertDialog;

import androidx.appcompat.app.AppCompatActivity;

import com.google.android.material.dialog.MaterialAlertDialogBuilder;
import com.google.gson.JsonElement;
import com.google.gson.JsonObject;

import java.util.ArrayList;
import java.util.HashMap;
import java.util.List;
import java.util.Map;

import br.com.fluxo.app.data.ApiCallback;
import br.com.fluxo.app.data.ApiClient;
import br.com.fluxo.app.databinding.ActivityCartoesBinding;
import br.com.fluxo.app.databinding.ItemCartaoBinding;
import br.com.fluxo.app.util.JsonUtil;

public class CartoesActivity extends AppCompatActivity {
    private ActivityCartoesBinding b;
    private final List<String> modalidades = new ArrayList<>();

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        b = ActivityCartoesBinding.inflate(getLayoutInflater());
        setContentView(b.getRoot());
        BottomNav.setup(this, b.bottomNav, BottomNav.CARTOES);
        b.btnNovo.setOnClickListener(v -> escolherModalidade());
    }

    @Override
    protected void onResume() {
        super.onResume();
        listar();
    }

    private void listar() {
        Ui.carregando(b.progress, true);
        b.btnNovo.setEnabled(false);
        Ui.erro(b.tvErro, null);
        ApiClient.get(this).cartoes().enqueue(new ApiCallback<JsonElement>() {
            @Override
            public void onSuccess(JsonElement body) {
                if (isFinishing() || isDestroyed()) return;
                Ui.carregando(b.progress, false);
                JsonObject resposta = JsonUtil.objeto(body);
                modalidades.clear();
                for (JsonElement item : JsonUtil.findArray(resposta.get("modalidades_disponiveis"))) {
                    String modalidade = item.getAsString();
                    if ("DEBITO".equals(modalidade) || "CREDITO".equals(modalidade)) modalidades.add(modalidade);
                }
                atualizarEmissao(resposta);
                b.containerCartoes.removeAllViews();
                for (JsonElement e : JsonUtil.findArray(body)) {
                    if (!e.isJsonObject()) continue;
                    JsonObject cartao = e.getAsJsonObject();
                    if (CartaoView.id(cartao) == null) continue;
                    ItemCartaoBinding item = ItemCartaoBinding.inflate(getLayoutInflater(), b.containerCartoes, false);
                    CartaoView.bind(item, cartao);
                    item.cardRoot.setFocusable(true);
                    item.cardRoot.setContentDescription(CartaoView.titulo(cartao) + ", " + CartaoView.status(cartao) + ". Ver detalhes");
                    item.cardRoot.setOnClickListener(v -> abrirDetalhe(cartao));
                    b.containerCartoes.addView(item.getRoot());
                }
                b.tvVazio.setVisibility(b.containerCartoes.getChildCount() == 0 ? View.VISIBLE : View.GONE);
            }

            @Override
            public void onError(int code, String message) {
                fimComErro(message);
            }
        });
    }

    private void abrirDetalhe(JsonObject cartao) {
        Intent i = new Intent(this, CartaoDetalheActivity.class);
        i.putExtra(CartaoDetalheActivity.EXTRA_ID, CartaoView.id(cartao).longValue());
        startActivity(i);
    }

    private void escolherModalidade() {
        List<String> disponiveis = new ArrayList<>(modalidades);
        String[] opcoes = disponiveis.stream().map(CartoesActivity::rotuloModalidade).toArray(String[]::new);
        new MaterialAlertDialogBuilder(this)
                .setTitle("Solicitar cartão físico")
                .setItems(opcoes, (dialog, indice) -> confirmarPedidoFisico(disponiveis.get(indice))).show();
    }

    private void confirmarPedidoFisico(String modalidade) {
        LinearLayout formulario = Ui.formulario(this);
        EditText endereco = Ui.campo(formulario, "Endereço de entrega (opcional)",
                InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_FLAG_MULTI_LINE, 190);
        AlertDialog dialogo = new MaterialAlertDialogBuilder(this).setTitle("Cartão físico · " + rotuloModalidade(modalidade))
                .setMessage("A administração analisa o pedido e define o limite inicial.")
                .setView(formulario).setNegativeButton("Cancelar", null)
                .setPositiveButton("Enviar solicitação", null).show();
        dialogo.getButton(AlertDialog.BUTTON_POSITIVE).setOnClickListener(v -> {
            Map<String, Object> dados = new HashMap<>();
            dados.put("modalidade", modalidade);
            String destino = endereco.getText().toString().trim();
            if (!destino.isEmpty()) dados.put("endereco_entrega", destino);
            dialogo.getButton(AlertDialog.BUTTON_POSITIVE).setEnabled(false);
            ApiClient.get(this).emitirCartao(dados).enqueue(new ApiCallback<JsonElement>() {
                @Override public void onSuccess(JsonElement body) {
                    if (isFinishing() || isDestroyed()) return;
                    dialogo.dismiss();
                    Ui.mensagemDaApi(CartoesActivity.this, body, "Pedido enviado para análise.");
                    listar();
                }

                @Override public void onError(int code, String message) {
                    if (!dialogo.isShowing()) return;
                    endereco.setError(message);
                    dialogo.getButton(AlertDialog.BUTTON_POSITIVE).setEnabled(true);
                }
            });
        });
    }

    private static String rotuloModalidade(String tipo) {
        return "DEBITO".equals(tipo) ? "Débito" : "Crédito";
    }

    private void atualizarEmissao(JsonObject resposta) {
        b.btnNovo.setEnabled(!modalidades.isEmpty());
        b.tvEmissao.setVisibility(View.VISIBLE);
        b.tvEmissao.setText(!resposta.has("modalidades_disponiveis")
                ? "Atualize a API para enviar pedidos de emissão."
                : modalidades.isEmpty() ? "Nenhuma modalidade disponível para solicitar agora."
                : "Um cartão físico válido por modalidade. A aprovação define o limite.");
        b.containerPendentes.removeAllViews();
        for (JsonElement item : JsonUtil.findArray(resposta.get("emissoes_pendentes"))) {
            JsonObject pedido = JsonUtil.objeto(item);
            String formato = JsonUtil.num(pedido, "cartao_id") == null ? "Físico" : "Virtual";
            Ui.opcao(b.containerPendentes, formato + " · " + rotuloModalidade(JsonUtil.str(pedido, "modalidade_emissao")),
                    "#" + JsonUtil.num(pedido, "id") + " · " + JsonUtil.str(pedido, "status_descricao"),
                    v -> startActivity(new Intent(this, SolicitacoesActivity.class)));
        }
    }

    private void fimComErro(String mensagem) {
        if (isFinishing() || isDestroyed()) return;
        Ui.carregando(b.progress, false);
        b.btnNovo.setEnabled(!modalidades.isEmpty());
        Ui.erro(b.tvErro, mensagem);
    }
}
