package br.com.fluxo.app.ui;

import android.os.Bundle;
import android.graphics.Rect;
import android.view.View;

import androidx.appcompat.app.AppCompatActivity;
import androidx.core.util.Pair;
import androidx.core.view.OneShotPreDrawListener;

import com.google.android.material.chip.Chip;
import com.google.android.material.datepicker.CalendarConstraints;
import com.google.android.material.datepicker.DateValidatorPointForward;
import com.google.android.material.datepicker.MaterialDatePicker;
import com.google.android.material.dialog.MaterialAlertDialogBuilder;
import com.google.gson.JsonArray;
import com.google.gson.JsonElement;
import com.google.gson.JsonObject;

import java.text.ParseException;
import java.text.SimpleDateFormat;
import java.util.ArrayList;
import java.util.Date;
import java.util.HashMap;
import java.util.LinkedHashMap;
import java.util.List;
import java.util.Locale;
import java.util.Map;
import java.util.TimeZone;

import br.com.fluxo.app.R;
import br.com.fluxo.app.data.ApiCallback;
import br.com.fluxo.app.data.ApiClient;
import br.com.fluxo.app.databinding.ActivityAvisoViagemBinding;
import br.com.fluxo.app.util.Formatters;
import br.com.fluxo.app.util.JsonUtil;
import retrofit2.Call;

public class AvisoViagemActivity extends AppCompatActivity {
    private ActivityAvisoViagemBinding b;
    private final Map<Integer, Long> cartaoPorChip = new HashMap<>();
    private final Map<Long, JsonObject> cartoes = new LinkedHashMap<>();
    private Long avisoEditado;
    private Long cartaoOriginal;
    private String inicioOriginal;
    private String dataInicio;
    private String dataFim;
    private boolean ocupado;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        b = ActivityAvisoViagemBinding.inflate(getLayoutInflater());
        setContentView(b.getRoot());
        BottomNav.setup(this, b.bottomNav, BottomNav.PERFIL);
        Long selecionado = null;
        if (savedInstanceState != null) {
            avisoEditado = idSalvo(savedInstanceState, "aviso");
            cartaoOriginal = idSalvo(savedInstanceState, "cartao_original");
            selecionado = idSalvo(savedInstanceState, "cartao_selecionado");
            inicioOriginal = savedInstanceState.getString("inicio_original");
            dataInicio = savedInstanceState.getString("inicio");
            dataFim = savedInstanceState.getString("fim");
        }
        atualizarFormulario();
        b.btnPeriodo.setOnClickListener(v -> escolherPeriodo());
        b.btnSalvar.setOnClickListener(v -> salvar());
        b.btnSairEdicao.setOnClickListener(v -> limparFormulario());
        b.btnHistorico.setOnClickListener(v -> {
            boolean expandido = b.containerHistorico.getVisibility() == View.VISIBLE;
            b.containerHistorico.setVisibility(expandido ? View.GONE : View.VISIBLE);
            atualizarBotaoHistorico();
            View primeiroAviso = b.containerHistorico.getChildAt(0);
            if (!expandido && primeiroAviso != null) {
                OneShotPreDrawListener.add(primeiroAviso, () -> primeiroAviso.requestRectangleOnScreen(
                        new Rect(0, 0, primeiroAviso.getWidth(), primeiroAviso.getHeight())));
            }
        });
        carregarCartoes(selecionado);
    }

    @Override
    protected void onSaveInstanceState(Bundle out) {
        super.onSaveInstanceState(out);
        Long selecionado = cartaoPorChip.get(b.chipsCartao.getCheckedChipId());
        if (avisoEditado != null) out.putLong("aviso", avisoEditado);
        if (cartaoOriginal != null) out.putLong("cartao_original", cartaoOriginal);
        if (selecionado != null) out.putLong("cartao_selecionado", selecionado);
        out.putString("inicio_original", inicioOriginal);
        out.putString("inicio", dataInicio);
        out.putString("fim", dataFim);
    }

    private static Long idSalvo(Bundle estado, String chave) {
        return estado.containsKey(chave) ? estado.getLong(chave) : null;
    }

    private void carregarCartoes(Long selecionado) {
        ocupacao(true);
        ApiClient.get(this).cartoes().enqueue(new ApiCallback<JsonElement>() {
            @Override public void onSuccess(JsonElement body) {
                if (isFinishing() || isDestroyed()) return;
                cartoes.clear();
                for (JsonElement item : JsonUtil.findArray(body)) {
                    if (!item.isJsonObject()) continue;
                    JsonObject cartao = item.getAsJsonObject();
                    Long id = CartaoView.id(cartao);
                    if (id != null) cartoes.put(id, cartao);
                }
                montarCartoes(selecionado);
                carregarAvisos();
            }

            @Override public void onError(int code, String message) {
                if (isFinishing() || isDestroyed()) return;
                b.tvSemCartao.setText("Não foi possível carregar os cartões. Toque aqui para tentar de novo.");
                b.tvSemCartao.setOnClickListener(v -> carregarCartoes(selecionado));
                Ui.erro(b.tvErro, message);
                carregarAvisos();
            }
        });
    }

    private void montarCartoes(Long selecionado) {
        b.chipsCartao.removeAllViews();
        cartaoPorChip.clear();
        for (Map.Entry<Long, JsonObject> entrada : cartoes.entrySet()) {
            Long id = entrada.getKey();
            JsonObject cartao = entrada.getValue();
            boolean elegivel = !CartaoView.bloqueado(cartao) && !CartaoView.cancelado(cartao) && !CartaoView.expirado(cartao);
            if (!elegivel && !id.equals(cartaoOriginal)) continue;
            Chip chip = (Chip) getLayoutInflater().inflate(R.layout.view_chip, b.chipsCartao, false);
            chip.setId(View.generateViewId());
            chip.setText(CartaoView.titulo(cartao));
            b.chipsCartao.addView(chip);
            cartaoPorChip.put(chip.getId(), id);
            if (id.equals(selecionado)) chip.setChecked(true);
        }
        if (b.chipsCartao.getCheckedChipId() == View.NO_ID && b.chipsCartao.getChildCount() > 0) {
            b.chipsCartao.check(b.chipsCartao.getChildAt(0).getId());
        }
        b.tvSemCartao.setOnClickListener(null);
        b.tvSemCartao.setText("Você precisa de um cartão ativo para registrar um aviso.");
        b.tvSemCartao.setVisibility(cartaoPorChip.isEmpty() ? View.VISIBLE : View.GONE);
        b.btnSalvar.setEnabled(!ocupado && !cartaoPorChip.isEmpty());
    }

    private void carregarAvisos() {
        ocupacao(true);
        ApiClient.get(this).avisosViagem().enqueue(new ApiCallback<JsonElement>() {
            @Override public void onSuccess(JsonElement body) {
                if (isFinishing() || isDestroyed()) return;
                b.containerAvisos.removeAllViews();
                b.containerHistorico.removeAllViews();
                for (JsonElement item : JsonUtil.findArray(body)) {
                    if (!item.isJsonObject()) continue;
                    JsonObject aviso = item.getAsJsonObject();
                    String situacao = JsonUtil.str(aviso, "situacao", "status");
                    boolean ativo = "ATIVO".equals(situacao) || "AGENDADO".equals(situacao);
                    String periodo = periodo(dataDoAviso(aviso, "data_inicio"), dataDoAviso(aviso, "data_fim"));
                    String numero = JsonUtil.str(JsonUtil.objeto(aviso, "cartao"), "numero_mascarado");
                    String resumo = rotulo(situacao) + " · " + periodo + (numero == null ? "" : "\n" + numero);
                    Ui.opcao(ativo ? b.containerAvisos : b.containerHistorico, localidades(aviso), resumo,
                            v -> { if (!ocupado) abrirAviso(aviso, ativo); });
                }
                b.tvVazio.setVisibility(b.containerAvisos.getChildCount() == 0 ? View.VISIBLE : View.GONE);
                atualizarBotaoHistorico();
                ocupacao(false);
            }

            @Override public void onError(int code, String message) { mostrarErro(message); }
        });
    }

    private void atualizarBotaoHistorico() {
        int total = b.containerHistorico.getChildCount();
        b.btnHistorico.setVisibility(total == 0 ? View.GONE : View.VISIBLE);
        b.btnHistorico.setText(b.containerHistorico.getVisibility() == View.VISIBLE
                ? "Ocultar histórico" : "Ver histórico de avisos (" + total + ")");
    }

    private void abrirAviso(JsonObject aviso, boolean ativo) {
        StringBuilder detalhes = new StringBuilder(periodo(dataDoAviso(aviso, "data_inicio"), dataDoAviso(aviso, "data_fim")));
        JsonElement historico = aviso.get("historico");
        if (historico != null && historico.isJsonArray()) {
            JsonArray eventos = historico.getAsJsonArray();
            for (int i = eventos.size() - 1; i >= 0; i--) {
                JsonObject evento = eventos.get(i).getAsJsonObject();
                detalhes.append("\n\n").append(rotulo(JsonUtil.str(evento, "acao"))).append(" · ")
                        .append(Formatters.dataHora(JsonUtil.str(evento, "registrado_em")))
                        .append("\n").append(localidades(evento))
                        .append("\nCartão final ").append(JsonUtil.str(evento, "cartao_final"))
                        .append(" · ").append(periodo(dataDoAviso(evento, "data_inicio"), dataDoAviso(evento, "data_fim")));
            }
        }

        MaterialAlertDialogBuilder dialog = new MaterialAlertDialogBuilder(this)
                .setTitle(localidades(aviso)).setMessage(detalhes.toString()).setNegativeButton("Fechar", null);
        if (ativo) {
            dialog.setPositiveButton("Editar", (d, which) -> editar(aviso));
            dialog.setNeutralButton("Excluir", (d, which) -> confirmarExclusao(aviso));
        }
        dialog.show();
    }

    private void editar(JsonObject aviso) {
        avisoEditado = JsonUtil.num(aviso, "id");
        cartaoOriginal = JsonUtil.num(aviso, "cartao_id");
        inicioOriginal = dataInicio = dataDoAviso(aviso, "data_inicio");
        dataFim = dataDoAviso(aviso, "data_fim");
        b.etLocalidades.setText(localidades(aviso));
        atualizarFormulario();
        montarCartoes(cartaoOriginal);
        b.tvFormulario.requestRectangleOnScreen(new Rect(0, 0, b.tvFormulario.getWidth(), b.tvFormulario.getHeight()));
    }

    private void confirmarExclusao(JsonObject aviso) {
        Long id = JsonUtil.num(aviso, "id");
        if (id == null) return;
        new MaterialAlertDialogBuilder(this).setTitle("Excluir aviso de viagem?")
                .setMessage("Ele sairá da lista ativa e poderá ser consultado no histórico.")
                .setNegativeButton("Voltar", null)
                .setPositiveButton("Excluir aviso", (d, which) -> executar(
                        ApiClient.get(this).excluirAvisoViagem(id), id.equals(avisoEditado)))
                .show();
    }

    private void atualizarFormulario() {
        boolean edicao = avisoEditado != null;
        b.tvFormulario.setText(edicao ? "Editar aviso" : "Novo aviso");
        b.btnSalvar.setText(edicao ? "Salvar alterações" : "Registrar aviso");
        b.btnSairEdicao.setVisibility(edicao ? View.VISIBLE : View.GONE);
        b.btnPeriodo.setText(dataInicio == null ? "Escolher datas" : periodo(dataInicio, dataFim));
    }

    private void limparFormulario() {
        avisoEditado = cartaoOriginal = null;
        inicioOriginal = dataInicio = dataFim = null;
        b.etLocalidades.setText("");
        b.tilLocalidades.setError(null);
        montarCartoes(null);
        atualizarFormulario();
    }

    private void escolherPeriodo() {
        SimpleDateFormat iso = new SimpleDateFormat("yyyy-MM-dd", Locale.US);
        iso.setTimeZone(TimeZone.getTimeZone("UTC"));
        MaterialDatePicker.Builder<Pair<Long, Long>> builder = MaterialDatePicker.Builder.dateRangePicker()
                .setTitleText("Período da viagem");
        long hoje = MaterialDatePicker.todayInUtcMilliseconds();
        long minimo = hoje;
        try {
            if (inicioOriginal != null) minimo = Math.min(hoje, iso.parse(inicioOriginal).getTime());
            if (dataInicio != null && dataFim != null) {
                builder.setSelection(new Pair<>(iso.parse(dataInicio).getTime(), iso.parse(dataFim).getTime()));
            }
        } catch (ParseException ignorado) {
            // Uma data antiga fora do formato pode ser selecionada novamente.
        }
        MaterialDatePicker<Pair<Long, Long>> picker = builder.setCalendarConstraints(new CalendarConstraints.Builder()
                .setValidator(DateValidatorPointForward.from(minimo)).build()).build();
        picker.addOnPositiveButtonClickListener(sel -> {
            if (sel == null || sel.first == null || sel.second == null) return;
            dataInicio = iso.format(new Date(sel.first));
            dataFim = iso.format(new Date(sel.second));
            atualizarFormulario();
        });
        picker.show(getSupportFragmentManager(), "periodo");
    }

    private void salvar() {
        Ui.erro(b.tvErro, null);
        b.tilLocalidades.setError(null);
        Long cartao = cartaoPorChip.get(b.chipsCartao.getCheckedChipId());
        List<String> destinos = new ArrayList<>();
        for (String destino : b.etLocalidades.getText().toString().split(",")) {
            if (!destino.trim().isEmpty()) destinos.add(destino.trim());
        }
        if (cartao == null) { Ui.erro(b.tvErro, "Escolha um cartão."); return; }
        if (destinos.isEmpty() || destinos.size() > 10 || destinos.stream().anyMatch(destino -> destino.length() > 60)) {
            b.tilLocalidades.setError("Informe de 1 a 10 destinos de até 60 caracteres cada.");
            return;
        }
        if (dataInicio == null || dataFim == null) { Ui.erro(b.tvErro, "Escolha as datas da viagem."); return; }

        Map<String, Object> dados = new HashMap<>();
        dados.put("cartao_id", cartao);
        dados.put("localidades", destinos);
        dados.put("data_inicio", dataInicio);
        dados.put("data_fim", dataFim);
        executar(avisoEditado == null ? ApiClient.get(this).criarAvisoViagem(dados)
                : ApiClient.get(this).editarAvisoViagem(avisoEditado, dados), true);
    }

    private void executar(Call<JsonElement> chamada, boolean limpar) {
        Ui.erro(b.tvErro, null);
        ocupacao(true);
        chamada.enqueue(new ApiCallback<JsonElement>() {
            @Override public void onSuccess(JsonElement body) {
                if (isFinishing() || isDestroyed()) return;
                Ui.mensagemDaApi(AvisoViagemActivity.this, body, "Aviso atualizado.");
                if (limpar) limparFormulario();
                carregarAvisos();
            }

            @Override public void onError(int code, String message) { mostrarErro(message); }
        });
    }

    private void ocupacao(boolean ativa) {
        ocupado = ativa;
        Ui.carregando(b.progress, ativa);
        b.btnSalvar.setEnabled(!ativa && !cartaoPorChip.isEmpty());
        b.btnSairEdicao.setEnabled(!ativa);
        b.btnPeriodo.setEnabled(!ativa);
    }

    private void mostrarErro(String mensagem) {
        if (isFinishing() || isDestroyed()) return;
        ocupacao(false);
        Ui.erro(b.tvErro, mensagem);
    }

    private static String localidades(JsonObject aviso) {
        List<String> destinos = new ArrayList<>();
        JsonElement locais = aviso.get("localidades");
        if (locais != null && locais.isJsonArray()) {
            for (JsonElement local : locais.getAsJsonArray()) destinos.add(local.getAsString());
        }
        return destinos.isEmpty() ? "Viagem" : android.text.TextUtils.join(", ", destinos);
    }

    private static String dataDoAviso(JsonObject aviso, String campo) {
        String data = JsonUtil.str(aviso, campo);
        return data == null || data.length() < 10 ? null : data.substring(0, 10);
    }

    private static String periodo(String inicio, String fim) {
        return Formatters.dataHora(inicio) + " a " + Formatters.dataHora(fim);
    }

    private static String rotulo(String valor) {
        if ("EXPIRADO".equals(valor)) return "Vencido";
        if ("ANTERIOR".equals(valor)) return "Dados anteriores";
        return valor == null ? "Aviso" : Formatters.bonito(valor);
    }
}
