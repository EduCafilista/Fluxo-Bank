package br.com.fluxo.app.ui;

import android.content.Intent;
import android.os.Bundle;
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
import br.com.fluxo.app.databinding.ActivityCartaoDetalheBinding;
import br.com.fluxo.app.util.Formatters;
import br.com.fluxo.app.util.JsonUtil;
import retrofit2.Call;

public class CartaoDetalheActivity extends AppCompatActivity {
    public static final String EXTRA_ID = "id";

    private ActivityCartaoDetalheBinding b;
    private long id;
    private JsonObject cartao;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        id = getIntent().getLongExtra(EXTRA_ID, -1);
        if (id <= 0) { finish(); return; }

        b = ActivityCartaoDetalheBinding.inflate(getLayoutInflater());
        setContentView(b.getRoot());
        BottomNav.setup(this, b.bottomNav, BottomNav.CARTOES);
        b.cartao.getRoot().setVisibility(View.GONE);
        recarregar();
    }

    private void recarregar() {
        carregando(true);
        ApiClient.get(this).cartao(id).enqueue(new ApiCallback<JsonObject>() {
            @Override public void onSuccess(JsonObject body) {
                if (isFinishing() || isDestroyed()) return;
                cartao = JsonUtil.objeto(body, "cartao");
                if (CartaoView.id(cartao) == null) {
                    erro("O cartão não está disponível.");
                    return;
                }
                carregando(false);
                render();
            }

            @Override public void onError(int code, String message) { erro(message); }
        });
    }

    private void render() {
        b.cartao.getRoot().setVisibility(View.VISIBLE);
        CartaoView.bind(b.cartao, cartao);
        b.containerDados.removeAllViews();
        b.containerOpcoes.removeAllViews();

        boolean virtual = CartaoView.virtual(cartao);
        boolean bloqueado = CartaoView.bloqueado(cartao);
        boolean podeEditar = !CartaoView.cancelado(cartao) && !CartaoView.expirado(cartao);
        Long limite = CartaoView.limite(cartao);
        if (CartaoView.credito(cartao) && limite != null) {
            Ui.linha(b.containerDados, "Limite atual", Formatters.moeda(limite));
            Long teto = JsonUtil.num(cartao, "limite_aprovado_centavos");
            if (teto != null) Ui.linha(b.containerDados, "Teto pré-aprovado", Formatters.moeda(teto));
        }
        Boolean online = CartaoView.comprasOnline(cartao);
        if (online != null) Ui.linha(b.containerDados, "Compras on-line", online ? "Permitidas" : "Bloqueadas");

        if (CartaoView.credito(cartao)) {
            Long fechamento = JsonUtil.num(cartao, "dia_fechamento_fatura");
            if (fechamento != null) Ui.linha(b.containerDados, "Fechamento da fatura", "Dia " + fechamento);
        } else {
            Ui.opcao(b.containerOpcoes, "Compras e contestações", "Veja os lançamentos deste cartão", v -> {
                Intent i = new Intent(this, ComprasCartaoActivity.class);
                i.putExtra(EXTRA_ID, id);
                i.putExtra(ComprasCartaoActivity.EXTRA_TITULO, CartaoView.titulo(cartao));
                startActivity(i);
            });
        }
        if (!virtual) {
            Long virtualId = JsonUtil.num(JsonUtil.objeto(cartao, "fisico"), "cartao_virtual_id");
            if (virtualId != null) {
                Ui.opcao(b.containerOpcoes, "Ver cartão virtual", "Vinculado a este cartão físico", v -> abrirCartao(virtualId));
            } else if (!bloqueado && podeEditar) {
                Ui.opcao(b.containerOpcoes, "Gerar cartão virtual", "Use em compras on-line", v -> gerarVirtual());
            }
        }
        if (podeEditar) {
            Ui.opcao(b.containerOpcoes, bloqueado ? "Desbloquear cartão" : "Bloquear cartão", null, v -> alternarBloqueio());
            if (CartaoView.credito(cartao)) {
                Ui.opcao(b.containerOpcoes, "Ajustar limite", "Aumentos passam por análise", v -> ajustarLimite());
            }
            if (online != null) {
                Ui.opcao(b.containerOpcoes, "Compras on-line", online ? "Permitidas" : "Bloqueadas", v -> comprasOnline(online));
            }
        }
    }

    private void gerarVirtual() {
        new MaterialAlertDialogBuilder(this).setTitle("Gerar cartão virtual?")
                .setMessage("O virtual ficará vinculado a este cartão físico.")
                .setNegativeButton("Cancelar", null)
                .setPositiveButton("Gerar", (d, w) -> {
                    carregando(true);
                    ApiClient.get(this).gerarCartaoVirtual(id).enqueue(new ApiCallback<JsonElement>() {
                        @Override public void onSuccess(JsonElement body) {
                            if (isFinishing() || isDestroyed()) return;
                            Long novoId = CartaoView.id(JsonUtil.objeto(body, "cartao"));
                            if (novoId == null) recarregar();
                            else abrirCartao(novoId);
                        }

                        @Override public void onError(int code, String message) { erro(message); }
                    });
                }).show();
    }

    private void abrirCartao(long novoId) {
        Intent i = new Intent(this, CartaoDetalheActivity.class);
        i.putExtra(EXTRA_ID, novoId);
        startActivity(i);
        finish();
    }

    private void alternarBloqueio() {
        boolean bloquear = !CartaoView.bloqueado(cartao);
        String acao = bloquear ? "Bloquear" : "Desbloquear";
        new MaterialAlertDialogBuilder(this).setTitle(acao + " cartão?")
                .setNegativeButton("Cancelar", null)
                .setPositiveButton(acao, (d, w) -> executar(
                        ApiClient.get(this).bloqueioCartao(id, Collections.singletonMap("bloquear", bloquear))))
                .show();
    }

    private void ajustarLimite() {
        EditText campo = new EditText(this);
        campo.setInputType(InputType.TYPE_CLASS_NUMBER | InputType.TYPE_NUMBER_FLAG_DECIMAL);
        campo.setHint("Novo limite em reais");
        AlertDialog d = new MaterialAlertDialogBuilder(this).setTitle("Ajustar limite")
                .setView(campo).setNegativeButton("Cancelar", null).setPositiveButton("Enviar", null).show();
        d.getButton(AlertDialog.BUTTON_POSITIVE).setOnClickListener(v -> {
            String valor = campo.getText().toString().trim();
            if (!valor.matches("[0-9]+([,.][0-9]{1,2})?")) {
                campo.setError("Informe um valor como 150,00.");
                return;
            }
            long centavos = Formatters.reaisParaCentavos(valor);
            if (centavos < 0 && valor.matches("0+([,.]0{1,2})?")) centavos = 0;
            if (centavos < 0) { campo.setError("Valor fora do intervalo permitido."); return; }
            d.dismiss();
            executar(ApiClient.get(this).limiteCartao(id, Collections.singletonMap("limite_centavos", centavos)));
        });
    }

    private void comprasOnline(boolean permitido) {
        String acao = permitido ? "Bloquear" : "Permitir";
        new MaterialAlertDialogBuilder(this).setTitle(acao + " compras on-line?")
                .setNegativeButton("Cancelar", null)
                .setPositiveButton(acao, (d, w) -> executar(ApiClient.get(this).comprasOnline(id,
                        Collections.singletonMap("permitir", !permitido))))
                .show();
    }

    private void executar(Call<JsonElement> chamada) {
        carregando(true);
        chamada.enqueue(new ApiCallback<JsonElement>() {
            @Override public void onSuccess(JsonElement body) {
                if (isFinishing() || isDestroyed()) return;
                Ui.mensagemDaApi(CartaoDetalheActivity.this, body, "Operação concluída.");
                recarregar();
            }

            @Override public void onError(int code, String message) { erro(message); }
        });
    }

    private void carregando(boolean ativo) {
        Ui.carregando(b.progress, ativo);
        b.containerOpcoes.setVisibility(ativo ? View.GONE : View.VISIBLE);
        if (ativo) Ui.erro(b.tvErro, null);
    }

    private void erro(String mensagem) {
        if (isFinishing() || isDestroyed()) return;
        carregando(false);
        Ui.erro(b.tvErro, mensagem);
    }
}
