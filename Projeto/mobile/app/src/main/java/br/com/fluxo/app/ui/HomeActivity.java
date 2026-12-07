package br.com.fluxo.app.ui;

import android.content.Intent;
import android.os.Bundle;
import android.view.View;

import androidx.appcompat.app.AppCompatActivity;

import com.google.gson.JsonElement;

import br.com.fluxo.app.R;
import br.com.fluxo.app.data.ApiCallback;
import br.com.fluxo.app.data.ApiClient;
import br.com.fluxo.app.data.ContaResponse;
import br.com.fluxo.app.data.SessionManager;
import br.com.fluxo.app.databinding.ActivityHomeBinding;
import br.com.fluxo.app.util.Formatters;
import br.com.fluxo.app.util.JsonUtil;
import br.com.fluxo.app.util.Lancamento;

public class HomeActivity extends AppCompatActivity {
    private ActivityHomeBinding b;
    private long saldo = -1;
    private boolean saldoVisivel = true;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        b = ActivityHomeBinding.inflate(getLayoutInflater());
        setContentView(b.getRoot());
        BottomNav.setup(this, b.bottomNav, BottomNav.INICIO);

        saldoVisivel = savedInstanceState == null || savedInstanceState.getBoolean("saldoVisivel", true);
        mostrarSaldo();
        b.btnOlho.setOnClickListener(v -> { saldoVisivel = !saldoVisivel; mostrarSaldo(); });
        b.tilePix.setOnClickListener(v -> abrir(PixActivity.class));
        b.tileTransferir.setOnClickListener(v -> {
            Intent i = new Intent(this, TransferActivity.class);
            i.putExtra(TransferActivity.EXTRA_MODO, TransferActivity.MODO_CONTA);
            startActivity(i);
        });
        b.tileReceber.setOnClickListener(v -> abrir(ReceberPixActivity.class));
        b.tileExtrato.setOnClickListener(v -> abrir(ExtratoActivity.class));
        b.tileCartoes.setOnClickListener(v -> abrir(CartoesActivity.class));
        b.tileLimites.setOnClickListener(v -> abrir(SegurancaActivity.class));
        b.tvVerTudo.setOnClickListener(v -> abrir(ExtratoActivity.class));
        b.btnAssinaturas.setOnClickListener(v -> abrir(AssinaturasActivity.class));
    }

    @Override
    protected void onSaveInstanceState(Bundle outState) {
        outState.putBoolean("saldoVisivel", saldoVisivel);
        super.onSaveInstanceState(outState);
    }

    @Override
    protected void onResume() {
        super.onResume();
        // Atualiza sempre que voltar (ex.: depois de uma transferência).
        carregarConta();
        carregarNome();
        carregarMovimentos();
    }

    private void abrir(Class<?> tela) {
        startActivity(new Intent(this, tela));
    }

    private void carregarConta() {
        Ui.carregando(b.progress, true);
        Ui.erro(b.tvErro, null);
        b.tvAtualizado.setText("Atualizando…");
        ApiClient.get(this).conta().enqueue(new ApiCallback<ContaResponse>() {
            @Override
            public void onSuccess(ContaResponse r) {
                Ui.carregando(b.progress, false);
                if (r == null) return;
                saldo = r.saldoCentavos;
                mostrarSaldo();
                b.tvAtualizado.setText("Atualizado agora");
                if (r.conta != null) {
                    String t = (r.conta.agencia != null ? "Ag " + r.conta.agencia + " · " : "")
                            + "Conta " + r.conta.numero;
                    if (r.conta.bloqueada) t += " · BLOQUEADA";
                    b.tvConta.setText(t);
                    boolean emAnalise = "EM_ANALISE".equals(r.conta.statusAbertura) || "PENDENTE".equals(r.conta.statusAbertura);
                    boolean recusada = "RECUSADA".equals(r.conta.statusAbertura);
                    b.tileTransferir.setEnabled(!emAnalise && !recusada);
                    b.tileReceber.setEnabled(!emAnalise && !recusada);
                }
            }

            @Override
            public void onError(int code, String message) {
                Ui.carregando(b.progress, false);
                if (code == 401) { // token expirou
                    encerrarSessaoLocal();
                    return;
                }
                b.tvAtualizado.setText("Não atualizado");
                Ui.erro(b.tvErro, message);
            }
        });
    }

    private void carregarNome() {
        ApiClient.get(this).eu().enqueue(new ApiCallback<JsonElement>() {
            @Override
            public void onSuccess(JsonElement r) {
                String nome = Ui.primeiroNome(JsonUtil.str(JsonUtil.cliente(r), "nome", "razao_social"));
                b.tvOla.setText(nome != null ? "Olá, " + nome + " 👋" : "Olá 👋");
            }

            @Override public void onError(int code, String message) { /* só a saudação */ }
        });
    }

    private void carregarMovimentos() {
        ApiClient.get(this).extrato(1, 3).enqueue(new ApiCallback<JsonElement>() {
            @Override
            public void onSuccess(JsonElement body) {
                b.containerMov.removeAllViews();
                int n = 0;
                for (JsonElement e : JsonUtil.findArray(body)) {
                    if (!e.isJsonObject() || n >= 3) continue;
                    LancamentoView.adicionar(b.containerMov, Lancamento.de(e.getAsJsonObject()), false);
                    n++;
                }
                b.tvMovVazio.setText("Nenhuma movimentação ainda.");
                b.tvMovVazio.setVisibility(n == 0 ? View.VISIBLE : View.GONE);
            }

            @Override
            public void onError(int code, String message) {
                b.containerMov.removeAllViews();
                b.tvMovVazio.setText("Não foi possível carregar as movimentações.");
                b.tvMovVazio.setVisibility(View.VISIBLE);
            }
        });
    }

    private void mostrarSaldo() {
        if (saldo < 0 && saldoVisivel) { b.tvSaldo.setText("R$ —"); }
        else b.tvSaldo.setText(saldoVisivel ? Formatters.moeda(saldo) : "R$ ••••••");
        b.btnOlho.setAlpha(saldoVisivel ? 1f : 0.5f);
        b.btnOlho.setContentDescription(getString(saldoVisivel ? R.string.ocultar_saldo : R.string.mostrar_saldo));
    }

    private void encerrarSessaoLocal() {
        new SessionManager(this).clear();
        Intent i = new Intent(this, LoginActivity.class);
        i.addFlags(Intent.FLAG_ACTIVITY_NEW_TASK | Intent.FLAG_ACTIVITY_CLEAR_TASK);
        startActivity(i);
        finish();
    }
}
