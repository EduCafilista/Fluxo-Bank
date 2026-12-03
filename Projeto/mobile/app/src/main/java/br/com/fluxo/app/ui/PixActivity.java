package br.com.fluxo.app.ui;

import android.content.Intent;
import android.os.Bundle;
import android.view.View;

import androidx.appcompat.app.AppCompatActivity;

import com.google.gson.JsonElement;

import br.com.fluxo.app.data.ApiCallback;
import br.com.fluxo.app.data.ApiClient;
import br.com.fluxo.app.data.ContaResponse;
import br.com.fluxo.app.databinding.ActivityPixBinding;
import br.com.fluxo.app.util.Formatters;
import br.com.fluxo.app.util.JsonUtil;
import br.com.fluxo.app.util.Lancamento;

/** Área Pix: atalhos, limite do dia e atividades Pix recentes. */
public class PixActivity extends AppCompatActivity {
    private ActivityPixBinding b;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        b = ActivityPixBinding.inflate(getLayoutInflater());
        setContentView(b.getRoot());
        BottomNav.setup(this, b.bottomNav, BottomNav.PIX);

        b.pixTransferir.setOnClickListener(v -> {
            Intent i = new Intent(this, TransferActivity.class);
            i.putExtra(TransferActivity.EXTRA_MODO, TransferActivity.MODO_PIX);
            startActivity(i);
        });
        b.pixReceber.setOnClickListener(v -> startActivity(new Intent(this, ReceberPixActivity.class)));
        b.pixPagarQr.setOnClickListener(v -> startActivity(new Intent(this, PagarQrActivity.class)));
        b.pixChaves.setOnClickListener(v -> startActivity(new Intent(this, ChavesPixActivity.class)));
        b.pixLimites.setOnClickListener(v -> startActivity(new Intent(this, SegurancaActivity.class)));
        b.pixAgendar.setOnClickListener(v -> Ui.naoDisponivel(this, "Agendar Pix"));
    }

    @Override
    protected void onResume() {
        super.onResume();
        carregarLimite();
        carregarAtividades();
    }

    private void carregarLimite() {
        ApiClient.get(this).conta().enqueue(new ApiCallback<ContaResponse>() {
            @Override
            public void onSuccess(ContaResponse r) {
                if (r == null || r.limitesPix == null) {
                    b.tvLimiteInfo.setText("Limite Pix indisponível no momento.");
                    return;
                }
                b.tvLimiteInfo.setText("Seu limite Pix disponível hoje é "
                        + Formatters.moeda(r.limitesPix.disponivelCentavos) + ".\nPor transação: "
                        + Formatters.moeda(r.limitesPix.limitePorTransacaoCentavos) + ".");
            }

            @Override
            public void onError(int code, String message) {
                b.tvLimiteInfo.setText("Não foi possível carregar seu limite Pix.");
            }
        });
    }

    private void carregarAtividades() {
        Ui.carregando(b.progress, true);
        Ui.erro(b.tvErro, null);
        ApiClient.get(this).extrato(1, 30).enqueue(new ApiCallback<JsonElement>() {
            @Override
            public void onSuccess(JsonElement body) {
                Ui.carregando(b.progress, false);
                b.containerAtividades.removeAllViews();
                int n = 0;
                for (JsonElement e : JsonUtil.findArray(body)) {
                    if (!e.isJsonObject() || n >= 5) continue;
                    Lancamento l = Lancamento.de(e.getAsJsonObject());
                    if (!l.isPix()) continue;
                    LancamentoView.adicionar(b.containerAtividades, l, true);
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
}
