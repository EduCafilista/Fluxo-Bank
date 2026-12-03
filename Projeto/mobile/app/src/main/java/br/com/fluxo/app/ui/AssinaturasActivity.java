package br.com.fluxo.app.ui;

import android.os.Bundle;
import android.view.View;

import androidx.appcompat.app.AppCompatActivity;

import com.google.gson.JsonElement;

import br.com.fluxo.app.data.ApiCallback;
import br.com.fluxo.app.data.ApiClient;
import br.com.fluxo.app.data.ContaResponse;
import br.com.fluxo.app.databinding.ActivityAssinaturasBinding;
import br.com.fluxo.app.util.Formatters;
import br.com.fluxo.app.util.JsonUtil;
import br.com.fluxo.app.util.Lancamento;

/**
 * Plano = dados da conta (API). Cobranças recorrentes = lançamentos do extrato marcados como assinatura.
 * A API ainda não tem endpoints para adicionar/remover/cancelar: os botões avisam e não alteram nada.
 */
public class AssinaturasActivity extends AppCompatActivity {
    private ActivityAssinaturasBinding b;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        b = ActivityAssinaturasBinding.inflate(getLayoutInflater());
        setContentView(b.getRoot());
        BottomNav.setup(this, b.bottomNav, BottomNav.PERFIL);

        b.btnAdicionar.setOnClickListener(v -> Ui.naoDisponivel(this, "Adicionar item"));
        b.btnRemover.setOnClickListener(v -> Ui.naoDisponivel(this, "Remover item"));
        b.btnCancelarAssinatura.setOnClickListener(v -> Ui.naoDisponivel(this, "Cancelar assinatura"));
    }

    @Override
    protected void onResume() {
        super.onResume();
        carregarPlano();
        carregarRecorrentes();
    }

    private void carregarPlano() {
        ApiClient.get(this).conta().enqueue(new ApiCallback<ContaResponse>() {
            @Override
            public void onSuccess(ContaResponse r) {
                if (r == null || r.conta == null) return;
                String tipo = Formatters.bonito(r.conta.tipoConta);
                b.tvPlano.setText(tipo != null ? "Conta " + tipo.toLowerCase() : "Conta Fluxo");
                String st = r.conta.bloqueada ? "Bloqueada"
                        : (r.conta.status != null ? Formatters.bonito(r.conta.status) : "Ativa");
                b.tvPlanoInfo.setText("Conta " + r.conta.numero + " · " + st);
            }

            @Override
            public void onError(int code, String message) { b.tvPlanoInfo.setText("Não foi possível carregar."); }
        });
    }

    private void carregarRecorrentes() {
        Ui.carregando(b.progress, true);
        Ui.erro(b.tvErro, null);
        ApiClient.get(this).extrato(1, 100).enqueue(new ApiCallback<JsonElement>() {
            @Override
            public void onSuccess(JsonElement body) {
                Ui.carregando(b.progress, false);
                b.containerAssinaturas.removeAllViews();
                int n = 0;
                for (JsonElement e : JsonUtil.findArray(body)) {
                    if (!e.isJsonObject()) continue;
                    Lancamento l = Lancamento.de(e.getAsJsonObject());
                    if (!l.isAssinatura()) continue;
                    LancamentoView.adicionar(b.containerAssinaturas, l, false);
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
