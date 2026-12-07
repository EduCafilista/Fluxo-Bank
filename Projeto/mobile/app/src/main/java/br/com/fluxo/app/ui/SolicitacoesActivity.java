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

import java.util.HashMap;
import java.util.Map;

import br.com.fluxo.app.data.ApiCallback;
import br.com.fluxo.app.data.ApiClient;
import br.com.fluxo.app.data.ContaResponse;
import br.com.fluxo.app.databinding.ActivityProtocolosBinding;
import br.com.fluxo.app.util.Formatters;
import br.com.fluxo.app.util.JsonUtil;

public class SolicitacoesActivity extends AppCompatActivity {
    private ActivityProtocolosBinding b;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        b = ActivityProtocolosBinding.inflate(getLayoutInflater());
        setContentView(b.getRoot());
        BottomNav.setup(this, b.bottomNav, BottomNav.PERFIL);
        b.tvTitulo.setText("Solicitações e suporte");
        b.tvSubtitulo.setText("Consulte a abertura da conta e as respostas aos seus protocolos.");
        b.tvVazio.setText("Você ainda não tem protocolos de atendimento.");
        b.btnNovo.setText("Abrir chamado");
        b.btnNovo.setVisibility(View.VISIBLE);
        b.btnNovo.setOnClickListener(v -> abrirChamado());
        carregarAbertura();
        listar();
    }

    private void abrirChamado() {
        LinearLayout formulario = Ui.formulario(this);
        EditText assunto = Ui.campo(formulario, "Assunto", InputType.TYPE_CLASS_TEXT, 120);
        EditText mensagem = Ui.campo(formulario, "Mensagem", InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_FLAG_MULTI_LINE, 2000);
        mensagem.setMinLines(2);
        AlertDialog d = new MaterialAlertDialogBuilder(this).setTitle("Abrir chamado")
                .setView(formulario).setNegativeButton("Cancelar", null).setPositiveButton("Enviar", null).show();
        d.getButton(AlertDialog.BUTTON_POSITIVE).setOnClickListener(v -> {
            String titulo = assunto.getText().toString().trim();
            String texto = mensagem.getText().toString().trim();
            if (titulo.isEmpty()) { assunto.setError("Informe o assunto."); return; }
            if (texto.isEmpty()) { mensagem.setError("Descreva o que precisa."); return; }

            Map<String, String> dados = new HashMap<>();
            dados.put("assunto", titulo);
            dados.put("mensagem", texto);
            d.getButton(AlertDialog.BUTTON_POSITIVE).setEnabled(false);
            ApiClient.get(this).abrirChamado(dados).enqueue(new ApiCallback<JsonObject>() {
                @Override public void onSuccess(JsonObject body) {
                    if (isFinishing() || isDestroyed()) return;
                    d.dismiss();
                    Ui.mensagemDaApi(SolicitacoesActivity.this, body, "Chamado aberto.");
                    listar();
                }

                @Override public void onError(int code, String message) {
                    if (isFinishing() || isDestroyed()) return;
                    mensagem.setError(message);
                    d.getButton(AlertDialog.BUTTON_POSITIVE).setEnabled(true);
                }
            });
        });
    }

    private void carregarAbertura() {
        ApiClient.get(this).conta().enqueue(new ApiCallback<ContaResponse>() {
            @Override public void onSuccess(ContaResponse body) {
                if (isFinishing() || isDestroyed() || body == null || body.conta == null) return;
                String resumo = "Abertura da conta · " + body.conta.aberturaDescricao();
                if (body.conta.motivoRecusa != null) resumo += "\n" + body.conta.motivoRecusa;
                b.tvSubtitulo.setText(resumo);
            }

            @Override public void onError(int code, String message) {
                if (!isFinishing() && !isDestroyed()) {
                    b.tvSubtitulo.setText("Status da abertura indisponível. Os protocolos aparecem abaixo.");
                }
            }
        });
    }

    private void listar() {
        Ui.carregando(b.progress, true);
        Ui.erro(b.tvErro, null);
        b.btnMais.setVisibility(View.GONE);
        ApiClient.get(this).chamados().enqueue(new ApiCallback<JsonObject>() {
            @Override public void onSuccess(JsonObject body) {
                if (isFinishing() || isDestroyed()) return;
                Ui.carregando(b.progress, false);
                b.containerLista.removeAllViews();
                for (JsonElement item : JsonUtil.findArray(body)) {
                    if (!item.isJsonObject()) continue;
                    JsonObject chamado = item.getAsJsonObject();
                    String assunto = JsonUtil.str(chamado, "assunto", "tipo_descricao");
                    String resumo = "Protocolo #" + JsonUtil.num(chamado, "id") + " · " + JsonUtil.str(chamado, "status_descricao");
                    Ui.opcao(b.containerLista, assunto, resumo, v -> mostrarChamado(chamado, assunto, resumo));
                }
                b.tvVazio.setVisibility(b.containerLista.getChildCount() == 0 ? View.VISIBLE : View.GONE);
            }

            @Override public void onError(int code, String message) {
                if (isFinishing() || isDestroyed()) return;
                Ui.carregando(b.progress, false);
                Ui.erro(b.tvErro, message);
                b.btnMais.setText("Tentar novamente");
                b.btnMais.setVisibility(View.VISIBLE);
                b.btnMais.setOnClickListener(v -> listar());
            }
        });
    }

    private void mostrarChamado(JsonObject chamado, String assunto, String resumo) {
        StringBuilder detalhes = new StringBuilder(resumo);
        boolean emissao = "EMISSAO_CARTAO".equals(JsonUtil.str(chamado, "tipo"));
        Long limite = JsonUtil.num(chamado, "limite_emissao_centavos");
        Long cartaoEmitido = JsonUtil.num(chamado, "cartao_emitido_id");
        if (emissao && limite != null) anexar(detalhes, "Limite aprovado", Formatters.moeda(limite));
        anexar(detalhes, "Motivo", JsonUtil.str(chamado, "mensagem"));
        for (JsonElement item : JsonUtil.findArray(chamado.get("alteracoes"))) {
            if (!item.isJsonObject()) continue;
            JsonObject dados = item.getAsJsonObject();
            String valor = JsonUtil.str(dados, "depois");
            anexar(detalhes, JsonUtil.str(dados, "label"), emissao ? valor : JsonUtil.str(dados, "antes") + " → " + valor);
        }
        int respostas = 0;
        for (JsonElement item : JsonUtil.findArray(chamado.get("historico"))) {
            if (!item.isJsonObject()) continue;
            JsonObject evento = item.getAsJsonObject();
            if ("ABERTURA".equals(JsonUtil.str(evento, "evento"))) continue;
            anexar(detalhes, Formatters.dataHora(JsonUtil.str(evento, "registrado_em")), JsonUtil.str(evento, "mensagem"));
            respostas++;
        }
        if (respostas == 0) anexar(detalhes, "Resposta", JsonUtil.str(chamado, "resposta"));
        MaterialAlertDialogBuilder dialogo = new MaterialAlertDialogBuilder(this).setTitle(assunto).setMessage(detalhes)
                .setPositiveButton("Fechar", null);
        if (cartaoEmitido != null) {
            dialogo.setNeutralButton("Ver cartão", (d, which) -> {
                Intent intent = new Intent(this, CartaoDetalheActivity.class);
                intent.putExtra(CartaoDetalheActivity.EXTRA_ID, cartaoEmitido.longValue());
                startActivity(intent);
            });
        }
        dialogo.show();
    }

    private void anexar(StringBuilder detalhes, String rotulo, String mensagem) {
        if (mensagem != null) detalhes.append("\n\n").append(rotulo).append("\n").append(mensagem);
    }
}
