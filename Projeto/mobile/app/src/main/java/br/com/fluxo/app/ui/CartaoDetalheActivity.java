package br.com.fluxo.app.ui;

import android.content.Intent;
import android.os.Bundle;
import android.text.InputType;
import android.view.View;
import android.view.WindowManager;
import android.widget.EditText;
import android.widget.LinearLayout;

import androidx.appcompat.app.AlertDialog;
import androidx.appcompat.app.AppCompatActivity;

import com.google.android.material.dialog.MaterialAlertDialogBuilder;
import com.google.gson.JsonElement;
import com.google.gson.JsonObject;

import java.util.Collections;

import br.com.fluxo.app.R;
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
    private AlertDialog dialogoConfidencial;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        id = getIntent().getLongExtra(EXTRA_ID, -1);
        if (id <= 0) { finish(); return; }

        b = ActivityCartaoDetalheBinding.inflate(getLayoutInflater());
        setContentView(b.getRoot());
        BottomNav.setup(this, b.bottomNav, BottomNav.CARTOES);
        b.cartao.getRoot().setVisibility(View.GONE);
        b.btnRecarregar.setOnClickListener(v -> recarregar());
        recarregar();
    }

    private void recarregar() {
        carregando(true);
        ApiClient.get(this).cartao(id).enqueue(new ApiCallback<JsonObject>() {
            @Override public void onSuccess(JsonObject body) {
                if (isFinishing() || isDestroyed()) return;
                cartao = JsonUtil.objeto(body, "cartao");
                if (CartaoView.id(cartao) == null) {
                    erroAoCarregar("O cartão não está disponível.");
                    return;
                }
                carregando(false);
                render();
            }

            @Override public void onError(int code, String message) { erroAoCarregar(message); }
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
        if (limite != null) {
            Ui.linha(b.containerDados, "Limite atual", Formatters.moeda(limite));
            Long teto = JsonUtil.num(cartao, "limite_aprovado_centavos");
            if (teto != null) Ui.linha(b.containerDados, "Limite aprovado", Formatters.moeda(teto));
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
        if (Boolean.TRUE.equals(JsonUtil.bool(cartao, "pode_consultar_dados"))) {
            Ui.opcao(b.containerOpcoes, "Consultar dados do virtual", "Número, validade e código de segurança", v -> pedirSenhaDoVirtual());
        }
        if (!virtual) {
            Long virtualId = JsonUtil.num(JsonUtil.objeto(cartao, "fisico"), "cartao_virtual_id");
            if (virtualId != null) {
                Ui.opcao(b.containerOpcoes, "Ver cartão virtual", "Vinculado a este cartão físico", v -> abrirCartao(virtualId));
            }
            Long pedido = JsonUtil.num(cartao, "protocolo_virtual_pendente");
            if (pedido != null) {
                Ui.opcao(b.containerOpcoes, "Virtual em análise", "Protocolo #" + pedido,
                        v -> startActivity(new Intent(this, SolicitacoesActivity.class)));
            } else if (Boolean.TRUE.equals(JsonUtil.bool(cartao, "pode_solicitar_virtual"))) {
                Ui.opcao(b.containerOpcoes, virtualId == null ? "Solicitar cartão virtual" : "Solicitar novo virtual",
                        "Disponível após a aprovação", v -> gerarVirtual());
            }
        }
        if (podeEditar) {
            Ui.opcao(b.containerOpcoes, bloqueado ? "Desbloquear cartão" : "Bloquear cartão",
                    bloqueado ? null : "Bloqueio temporário", v -> alternarBloqueio());
            if (limite != null) {
                Ui.opcao(b.containerOpcoes, "Ajustar limite", "Aumentos passam por análise", v -> ajustarLimite());
            }
            if (online != null) {
                Ui.opcao(b.containerOpcoes, "Compras on-line", online ? "Permitidas" : "Bloqueadas", v -> comprasOnline(online));
            }
        }
        if (Boolean.TRUE.equals(JsonUtil.bool(cartao, "pode_cancelar"))) {
            Ui.perigo(Ui.opcao(b.containerOpcoes, getString(R.string.cartao_cancelar),
                    getString(R.string.cartao_cancelar_subtitulo), v -> confirmarCancelamento()));
        }
    }

    private void confirmarCancelamento() {
        int mensagem = CartaoView.virtual(cartao)
                ? R.string.cartao_cancelar_virtual_mensagem : R.string.cartao_cancelar_fisico_mensagem;
        AlertDialog dialogo = new MaterialAlertDialogBuilder(this)
                .setTitle(R.string.cartao_cancelar_titulo)
                .setMessage(getString(mensagem, CartaoView.titulo(cartao)))
                .setNegativeButton(R.string.voltar, null)
                .setPositiveButton(R.string.cartao_cancelar_confirmar,
                        (d, w) -> executar(ApiClient.get(this).cancelarCartao(id)))
                .show();
        dialogo.getButton(AlertDialog.BUTTON_POSITIVE).setTextColor(getColor(R.color.fluxo_debit));
    }

    private void gerarVirtual() {
        new MaterialAlertDialogBuilder(this).setTitle("Solicitar cartão virtual?")
                .setMessage("O cartão ficará disponível após a aprovação e a definição do limite.")
                .setNegativeButton("Cancelar", null)
                .setPositiveButton("Solicitar", (d, w) -> executar(ApiClient.get(this).gerarCartaoVirtual(id))).show();
    }

    private void pedirSenhaDoVirtual() {
        LinearLayout formulario = Ui.formulario(this);
        EditText senha = Ui.campo(formulario, "Senha atual",
                InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_VARIATION_PASSWORD, 72);
        senha.setSaveEnabled(false);
        AlertDialog dialogo = new MaterialAlertDialogBuilder(this).setTitle("Confirme sua senha")
                .setView(formulario).setNegativeButton("Cancelar", null)
                .setPositiveButton("Mostrar dados", null).show();
        proteger(dialogo);
        dialogo.getButton(AlertDialog.BUTTON_POSITIVE).setOnClickListener(v -> {
            if (senha.length() == 0) {
                senha.setError("Informe sua senha atual.");
                return;
            }
            dialogo.getButton(AlertDialog.BUTTON_POSITIVE).setEnabled(false);
            ApiClient.get(this).dadosVirtuais(id, Collections.singletonMap("current_password", senha.getText().toString()))
                    .enqueue(new ApiCallback<JsonObject>() {
                        @Override public void onSuccess(JsonObject resposta) {
                            if (!dialogo.isShowing() || isFinishing() || isDestroyed()) return;
                            senha.setText("");
                            dialogo.dismiss();
                            mostrarDadosVirtuais(JsonUtil.objeto(resposta, "dados"));
                        }

                        @Override public void onError(int code, String mensagem) {
                            if (!dialogo.isShowing() || isFinishing() || isDestroyed()) return;
                            senha.setError(mensagem);
                            dialogo.getButton(AlertDialog.BUTTON_POSITIVE).setEnabled(true);
                        }
                    });
        });
    }

    private void mostrarDadosVirtuais(JsonObject dados) {
        String numero = JsonUtil.str(dados, "numero_cartao");
        if (numero == null) {
            erro("O número do cartão está indisponível.");
            return;
        }
        LinearLayout painel = Ui.formulario(this);
        Ui.linha(painel, "Titular", JsonUtil.str(dados, "titular"));
        Ui.linha(painel, "Número", numero.replaceAll("(.{4})(?!$)", "$1 "));
        Ui.linha(painel, "Validade", JsonUtil.str(dados, "validade"));
        Ui.linha(painel, "Código de segurança", JsonUtil.str(dados, "cvv"));
        Ui.linha(painel, "Disponível até", Formatters.dataHora(JsonUtil.str(dados, "expira_em")));
        proteger(new MaterialAlertDialogBuilder(this).setTitle("Dados do cartão virtual")
                .setMessage("Uso simulado no Fluxo.").setView(painel).setPositiveButton("Fechar", null).show());
    }

    private void proteger(AlertDialog dialogo) {
        dialogoConfidencial = dialogo;
        if (dialogo.getWindow() != null) {
            dialogo.getWindow().addFlags(WindowManager.LayoutParams.FLAG_SECURE);
        }
    }

    @Override protected void onStop() {
        if (dialogoConfidencial != null) {
            dialogoConfidencial.dismiss();
            dialogoConfidencial = null;
        }
        super.onStop();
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
            d.getButton(AlertDialog.BUTTON_POSITIVE).setEnabled(false);
            ApiClient.get(this).limiteCartao(id, Collections.singletonMap("limite_centavos", centavos))
                    .enqueue(new ApiCallback<JsonElement>() {
                        @Override public void onSuccess(JsonElement resposta) {
                            if (isFinishing() || isDestroyed()) return;
                            d.dismiss();
                            Ui.mensagemDaApi(CartaoDetalheActivity.this, resposta, "Ajuste de limite enviado.");
                            recarregar();
                        }

                        @Override public void onError(int codigo, String mensagem) {
                            if (!d.isShowing()) return;
                            campo.setError(mensagem);
                            d.getButton(AlertDialog.BUTTON_POSITIVE).setEnabled(true);
                        }
                    });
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
        b.btnRecarregar.setVisibility(View.GONE);
        if (ativo) Ui.erro(b.tvErro, null);
    }

    private void erroAoCarregar(String mensagem) {
        if (isFinishing() || isDestroyed()) return;
        erro(mensagem);
        b.containerOpcoes.setVisibility(View.GONE);
        b.btnRecarregar.setVisibility(View.VISIBLE);
    }

    private void erro(String mensagem) {
        if (isFinishing() || isDestroyed()) return;
        carregando(false);
        Ui.erro(b.tvErro, mensagem);
    }
}
