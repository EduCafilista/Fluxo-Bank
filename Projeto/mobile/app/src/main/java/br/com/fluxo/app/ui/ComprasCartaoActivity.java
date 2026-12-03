package br.com.fluxo.app.ui;

import android.os.Bundle;
import android.text.InputFilter;
import android.text.InputType;
import android.view.View;
import android.widget.EditText;

import androidx.appcompat.app.AlertDialog;
import androidx.appcompat.app.AppCompatActivity;

import com.google.android.material.dialog.MaterialAlertDialogBuilder;
import com.google.gson.JsonElement;
import com.google.gson.JsonObject;

import java.util.Collections;

import br.com.fluxo.app.data.ApiCallback;
import br.com.fluxo.app.data.ApiClient;
import br.com.fluxo.app.databinding.ActivityProtocolosBinding;
import br.com.fluxo.app.util.Formatters;
import br.com.fluxo.app.util.JsonUtil;

public class ComprasCartaoActivity extends AppCompatActivity {
    static final String EXTRA_TITULO = "titulo_cartao";
    private ActivityProtocolosBinding b;
    private long cartaoId;
    private int paginaAtual;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        cartaoId = getIntent().getLongExtra(CartaoDetalheActivity.EXTRA_ID, -1);
        if (cartaoId <= 0) { finish(); return; }
        b = ActivityProtocolosBinding.inflate(getLayoutInflater());
        setContentView(b.getRoot());
        BottomNav.setup(this, b.bottomNav, BottomNav.CARTOES);
        b.tvTitulo.setText("Compras do cartão");
        b.tvSubtitulo.setText(getIntent().getStringExtra(EXTRA_TITULO));
        b.tvVazio.setText("Nenhuma compra registrada neste cartão.");
        listar(1);
    }

    private void listar(int pagina) {
        Ui.carregando(b.progress, true);
        Ui.erro(b.tvErro, null);
        b.btnMais.setEnabled(false);
        ApiClient.get(this).comprasCartao(cartaoId, pagina).enqueue(new ApiCallback<JsonObject>() {
            @Override public void onSuccess(JsonObject body) {
                if (isFinishing() || isDestroyed()) return;
                if (pagina == 1) b.containerLista.removeAllViews();
                for (JsonElement item : JsonUtil.findArray(body)) {
                    if (item.isJsonObject()) adicionar(item.getAsJsonObject());
                }
                paginaAtual = pagina;
                b.tvVazio.setVisibility(b.containerLista.getChildCount() == 0 ? View.VISIBLE : View.GONE);
                b.btnMais.setText("Mais compras");
                b.btnMais.setVisibility(Boolean.TRUE.equals(JsonUtil.bool(body, "tem_mais")) ? View.VISIBLE : View.GONE);
                b.btnMais.setOnClickListener(v -> listar(paginaAtual + 1));
                b.btnMais.setEnabled(true);
                Ui.carregando(b.progress, false);
            }

            @Override public void onError(int code, String message) {
                if (isFinishing() || isDestroyed()) return;
                Ui.carregando(b.progress, false);
                Ui.erro(b.tvErro, message);
                b.btnMais.setText("Tentar novamente");
                b.btnMais.setVisibility(View.VISIBLE);
                b.btnMais.setEnabled(true);
                b.btnMais.setOnClickListener(v -> listar(pagina));
            }
        });
    }

    private void adicionar(JsonObject compra) {
        Long id = JsonUtil.num(compra, "id");
        Long valor = JsonUtil.num(compra, "valor_centavos");
        if (id == null || valor == null) return;
        String loja = JsonUtil.str(compra, "estabelecimento");
        String valorEData = Formatters.moeda(valor) + " · " + Formatters.dataHora(JsonUtil.str(compra, "data"));
        Long protocolo = JsonUtil.num(compra, "protocolo");
        if (protocolo != null) {
            String status = Formatters.bonito(JsonUtil.str(compra, "contestacao_status"));
            Ui.opcao(b.containerLista, loja, valorEData + "\nProtocolo #" + protocolo + " · " + status,
                    v -> startActivity(new android.content.Intent(this, SolicitacoesActivity.class)));
        } else if (Boolean.TRUE.equals(JsonUtil.bool(compra, "pode_contestar"))) {
            Ui.opcao(b.containerLista, loja, valorEData + "\nContestar compra", v -> contestar(id, loja, valorEData));
        } else {
            String status = Formatters.bonito(JsonUtil.str(compra, "status"));
            Ui.opcao(b.containerLista, loja, valorEData + "\n" + status, null).ivChevron.setVisibility(View.GONE);
        }
    }

    private void contestar(long id, String loja, String detalhes) {
        EditText motivo = new EditText(this);
        motivo.setHint("Motivo da contestação");
        motivo.setInputType(InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_FLAG_MULTI_LINE);
        motivo.setFilters(new InputFilter[]{new InputFilter.LengthFilter(2000)});
        motivo.setMinLines(2);
        AlertDialog d = new MaterialAlertDialogBuilder(this).setTitle("Contestar compra")
                .setMessage(loja + "\n" + detalhes + "\nA contestação será analisada pelo atendimento.")
                .setView(motivo).setNegativeButton("Cancelar", null).setPositiveButton("Enviar", null).show();
        d.getButton(AlertDialog.BUTTON_POSITIVE).setOnClickListener(v -> {
            String mensagem = motivo.getText().toString().trim();
            if (mensagem.isEmpty()) {
                motivo.setError("Informe o motivo.");
                return;
            }
            d.getButton(AlertDialog.BUTTON_POSITIVE).setEnabled(false);
            ApiClient.get(this).contestarCompra(cartaoId, id, Collections.singletonMap("motivo", mensagem))
                    .enqueue(new ApiCallback<JsonObject>() {
                        @Override public void onSuccess(JsonObject resultado) {
                            if (isFinishing() || isDestroyed()) return;
                            d.dismiss();
                            Ui.mensagemDaApi(ComprasCartaoActivity.this, resultado, "Contestação enviada.");
                            listar(1);
                        }

                        @Override public void onError(int code, String message) {
                            if (isFinishing() || isDestroyed()) return;
                            motivo.setError(message);
                            d.getButton(AlertDialog.BUTTON_POSITIVE).setEnabled(true);
                        }
                    });
        });
    }
}
