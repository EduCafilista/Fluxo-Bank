package br.com.fluxo.app.ui;

import android.content.Intent;
import android.os.Bundle;
import android.text.InputType;
import android.view.View;
import android.widget.EditText;
import android.widget.FrameLayout;

import androidx.appcompat.app.AppCompatActivity;

import com.google.android.material.dialog.MaterialAlertDialogBuilder;
import com.google.gson.JsonElement;
import com.google.gson.JsonObject;
import com.google.gson.JsonParser;

import java.util.HashMap;
import java.util.Map;

import br.com.fluxo.app.data.ApiCallback;
import br.com.fluxo.app.data.ApiClient;
import br.com.fluxo.app.databinding.ActivityCartaoDetalheBinding;
import br.com.fluxo.app.util.Formatters;
import br.com.fluxo.app.util.JsonUtil;

public class CartaoDetalheActivity extends AppCompatActivity {
    public static final String EXTRA_ID = "id";
    public static final String EXTRA_JSON = "json";

    private ActivityCartaoDetalheBinding b;
    private long id;
    private JsonObject cartao = new JsonObject();

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        b = ActivityCartaoDetalheBinding.inflate(getLayoutInflater());
        setContentView(b.getRoot());
        BottomNav.setup(this, b.bottomNav, BottomNav.CARTOES);

        id = getIntent().getLongExtra(EXTRA_ID, -1);
        try {
            cartao = JsonParser.parseString(getIntent().getStringExtra(EXTRA_JSON)).getAsJsonObject();
        } catch (Exception ignored) { }
        render();
        recarregar();
    }

    private void render() {
        CartaoView.bind(b.cartao, cartao);
        boolean credito = CartaoView.credito(cartao);
        boolean virtual = CartaoView.virtual(cartao);
        boolean bloqueado = CartaoView.bloqueado(cartao);

        Long limite = CartaoView.limite(cartao);
        if (credito && limite != null && limite > 0) {
            Long disp = CartaoView.disponivel(cartao);
            long d = disp != null ? disp : limite;
            b.layoutLimite.setVisibility(View.VISIBLE);
            b.tvLimite.setText(Formatters.moeda(d) + " de " + Formatters.moeda(limite));
            b.indLimite.setProgress((int) Math.max(0, Math.min(1000, d * 1000 / limite)));
        } else {
            b.layoutLimite.setVisibility(View.GONE);
        }

        b.containerOpcoes.removeAllViews();
        Ui.opcao(b.containerOpcoes, "Mostrar dados", null, v -> mostrarDados());
        Ui.opcao(b.containerOpcoes, bloqueado ? "Desbloquear cartão" : "Bloquear cartão",
                "Situação atual: " + CartaoView.status(cartao), v -> alternarBloqueio());
        if (!virtual) Ui.opcao(b.containerOpcoes, "Gerar cartão virtual", null, v -> gerarVirtual());
        if (credito) Ui.opcao(b.containerOpcoes, "Ajustar limite", null, v -> ajustarLimite());
        Boolean online = CartaoView.comprasOnline(cartao);
        Ui.opcao(b.containerOpcoes, "Compras on-line",
                online == null ? null : (online ? "Permitidas" : "Bloqueadas"), v -> comprasOnline());
        Ui.opcao(b.containerOpcoes, "Ver lançamentos", null,
                v -> startActivity(new Intent(this, ExtratoActivity.class)));
        Ui.opcao(b.containerOpcoes, "Contestar lançamento", null,
                v -> Ui.naoDisponivel(this, "Contestar lançamento"));
    }

    private void recarregar() {
        Ui.carregando(b.progress, true);
        ApiClient.get(this).cartoes().enqueue(new ApiCallback<JsonElement>() {
            @Override
            public void onSuccess(JsonElement body) {
                Ui.carregando(b.progress, false);
                for (JsonElement e : JsonUtil.findArray(body)) {
                    if (!e.isJsonObject()) continue;
                    Long cid = CartaoView.id(e.getAsJsonObject());
                    if (cid != null && cid == id) {
                        cartao = e.getAsJsonObject();
                        break;
                    }
                }
                render();
            }

            @Override
            public void onError(int code, String message) {
                Ui.carregando(b.progress, false);
                Ui.erro(b.tvErro, message);
            }
        });
    }

    /** Só mostra sucesso e recarrega quando a API confirma. */
    private ApiCallback<JsonElement> acao(final String sucesso) {
        Ui.carregando(b.progress, true);
        Ui.erro(b.tvErro, null);
        return new ApiCallback<JsonElement>() {
            @Override
            public void onSuccess(JsonElement body) {
                Ui.toast(CartaoDetalheActivity.this, sucesso);
                recarregar();
            }

            @Override
            public void onError(int code, String message) {
                Ui.carregando(b.progress, false);
                Ui.erro(b.tvErro, message);
            }
        };
    }

    private void mostrarDados() {
        StringBuilder sb = new StringBuilder();
        String num = JsonUtil.str(cartao, "numero_mascarado", "numero");
        String fim = CartaoView.finalDigitos(cartao);
        linha(sb, "Número", num != null ? num : (fim != null ? "•••• •••• •••• " + fim : null));
        linha(sb, "Modalidade", CartaoView.nomeModalidade(cartao));
        linha(sb, "Formato", Formatters.bonito(CartaoView.formato(cartao)));
        linha(sb, "Validade", CartaoView.validade(cartao));
        linha(sb, "Situação", CartaoView.status(cartao));
        Long limite = CartaoView.limite(cartao);
        if (limite != null) linha(sb, "Limite", Formatters.moeda(limite));
        Boolean online = CartaoView.comprasOnline(cartao);
        if (online != null) linha(sb, "Compras on-line", online ? "Permitidas" : "Bloqueadas");
        new MaterialAlertDialogBuilder(this)
                .setTitle("Dados do cartão")
                .setMessage(sb.toString().trim())
                .setPositiveButton("Fechar", null)
                .show();
    }

    private void linha(StringBuilder sb, String rotulo, String valor) {
        if (valor != null) sb.append(rotulo).append(": ").append(valor).append('\n');
    }

    private void alternarBloqueio() {
        final boolean bloquear = !CartaoView.bloqueado(cartao);
        new MaterialAlertDialogBuilder(this)
                .setTitle(bloquear ? "Bloquear cartão?" : "Desbloquear cartão?")
                .setMessage(CartaoView.titulo(cartao))
                .setNegativeButton("Cancelar", null)
                .setPositiveButton(bloquear ? "Bloquear" : "Desbloquear", (d, w) -> {
                    Map<String, Object> body = new HashMap<>();
                    body.put("bloquear", bloquear);
                    ApiClient.get(this).bloqueioCartao(id, body)
                            .enqueue(acao(bloquear ? "Cartão bloqueado" : "Cartão desbloqueado"));
                })
                .show();
    }

    private void gerarVirtual() {
        new MaterialAlertDialogBuilder(this)
                .setTitle("Gerar cartão virtual?")
                .setNegativeButton("Cancelar", null)
                .setPositiveButton("Gerar", (d, w) ->
                        ApiClient.get(this).gerarCartaoVirtual(id).enqueue(acao("Cartão virtual gerado")))
                .show();
    }

    private void ajustarLimite() {
        final EditText et = new EditText(this);
        et.setInputType(InputType.TYPE_CLASS_NUMBER | InputType.TYPE_NUMBER_FLAG_DECIMAL);
        et.setHint("Novo limite (ex.: 1500,00)");
        FrameLayout box = new FrameLayout(this);
        int p = Ui.dp(this, 20);
        box.setPadding(p, Ui.dp(this, 8), p, 0);
        box.addView(et);
        new MaterialAlertDialogBuilder(this)
                .setTitle("Ajustar limite")
                .setView(box)
                .setNegativeButton("Cancelar", null)
                .setPositiveButton("Salvar", (d, w) -> {
                    long c = Formatters.reaisParaCentavos(et.getText().toString());
                    if (c <= 0) { Ui.erro(b.tvErro, "Valor de limite inválido (ex.: 1500,00)."); return; }
                    Map<String, Object> body = new HashMap<>();
                    body.put("limite_centavos", c);
                    ApiClient.get(this).limiteCartao(id, body).enqueue(acao("Limite atualizado"));
                })
                .show();
    }

    private void comprasOnline() {
        new MaterialAlertDialogBuilder(this)
                .setTitle("Compras on-line")
                .setItems(new String[]{"Permitir", "Bloquear"}, (d, which) -> {
                    Map<String, Object> body = new HashMap<>();
                    body.put("permitir", which == 0);
                    ApiClient.get(this).comprasOnline(id, body)
                            .enqueue(acao(which == 0 ? "Compras on-line liberadas" : "Compras on-line bloqueadas"));
                })
                .show();
    }
}
