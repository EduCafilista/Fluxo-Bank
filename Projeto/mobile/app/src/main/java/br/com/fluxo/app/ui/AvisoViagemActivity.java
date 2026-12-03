package br.com.fluxo.app.ui;

import android.os.Bundle;
import android.view.View;

import androidx.appcompat.app.AppCompatActivity;
import androidx.core.util.Pair;

import com.google.android.material.chip.Chip;
import com.google.android.material.datepicker.CalendarConstraints;
import com.google.android.material.datepicker.DateValidatorPointForward;
import com.google.android.material.datepicker.MaterialDatePicker;
import com.google.gson.JsonArray;
import com.google.gson.JsonElement;
import com.google.gson.JsonObject;

import java.text.SimpleDateFormat;
import java.util.ArrayList;
import java.util.Date;
import java.util.HashMap;
import java.util.List;
import java.util.Locale;
import java.util.Map;
import java.util.TimeZone;

import br.com.fluxo.app.data.ApiCallback;
import br.com.fluxo.app.data.ApiClient;
import br.com.fluxo.app.databinding.ActivityAvisoViagemBinding;
import br.com.fluxo.app.databinding.ItemOpcaoBinding;
import br.com.fluxo.app.util.Formatters;
import br.com.fluxo.app.util.JsonUtil;

/** Aviso de viagem: lista (GET /avisos-viagem) e cria um aviso para um cartão (POST /avisos-viagem). */
public class AvisoViagemActivity extends AppCompatActivity {
    private ActivityAvisoViagemBinding b;
    private final Map<Integer, Long> cartaoPorChip = new HashMap<>();
    private final Map<Long, String> nomeCartao = new HashMap<>();
    private String dataInicio, dataFim; // yyyy-MM-dd

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        b = ActivityAvisoViagemBinding.inflate(getLayoutInflater());
        setContentView(b.getRoot());
        BottomNav.setup(this, b.bottomNav, BottomNav.PERFIL);

        b.btnPeriodo.setOnClickListener(v -> escolherPeriodo());
        b.btnSalvar.setOnClickListener(v -> salvar());
        carregarCartoes();
    }

    private void carregarCartoes() {
        Ui.carregando(b.progress, true);
        ApiClient.get(this).cartoes().enqueue(new ApiCallback<JsonElement>() {
            @Override
            public void onSuccess(JsonElement body) {
                b.chipsCartao.removeAllViews();
                cartaoPorChip.clear();
                boolean primeiro = true;
                for (JsonElement e : JsonUtil.findArray(body)) {
                    if (!e.isJsonObject()) continue;
                    JsonObject c = e.getAsJsonObject();
                    Long id = CartaoView.id(c);
                    if (id == null) continue;
                    String nome = (CartaoView.virtual(c) ? "Virtual " : "") + CartaoView.titulo(c);
                    nomeCartao.put(id, nome);
                    Chip chip = (Chip) getLayoutInflater().inflate(br.com.fluxo.app.R.layout.view_chip, b.chipsCartao, false);
                    chip.setId(View.generateViewId());
                    chip.setText(nome);
                    b.chipsCartao.addView(chip);
                    cartaoPorChip.put(chip.getId(), id);
                    if (primeiro) { chip.setChecked(true); primeiro = false; }
                }
                b.tvSemCartao.setText("Você não tem cartões para vincular ao aviso.");
                b.tvSemCartao.setVisibility(cartaoPorChip.isEmpty() ? View.VISIBLE : View.GONE);
                b.btnSalvar.setEnabled(!cartaoPorChip.isEmpty());
                carregarAvisos();
            }

            @Override
            public void onError(int code, String message) {
                Ui.carregando(b.progress, false);
                b.tvSemCartao.setText("Não foi possível carregar seus cartões.");
                Ui.erro(b.tvErro, message);
                carregarAvisos();
            }
        });
    }

    private void carregarAvisos() {
        Ui.carregando(b.progress, true);
        ApiClient.get(this).avisosViagem().enqueue(new ApiCallback<JsonElement>() {
            @Override
            public void onSuccess(JsonElement body) {
                Ui.carregando(b.progress, false);
                b.containerAvisos.removeAllViews();
                int n = 0;
                for (JsonElement e : JsonUtil.findArray(body)) {
                    if (!e.isJsonObject()) continue;
                    JsonObject a = e.getAsJsonObject();
                    String locais = localidades(a);
                    String ini = JsonUtil.str(a, "data_inicio", "inicio");
                    String fim = JsonUtil.str(a, "data_fim", "fim");
                    Long cid = JsonUtil.num(a, "cartao_id");
                    if (cid == null) cid = CartaoView.id(JsonUtil.objeto(a, "cartao"));
                    String sub = "Período: " + Formatters.dataHora(ini) + " — " + Formatters.dataHora(fim);
                    if (cid != null && nomeCartao.containsKey(cid)) sub += "\n" + nomeCartao.get(cid);
                    ItemOpcaoBinding ob = Ui.opcao(b.containerAvisos, locais != null ? locais : "Viagem", sub, null);
                    ob.ivChevron.setVisibility(View.GONE);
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

    private static String localidades(JsonObject a) {
        if (a.has("localidades") && a.get("localidades").isJsonArray()) {
            List<String> l = new ArrayList<>();
            for (JsonElement x : a.getAsJsonArray("localidades")) {
                if (x.isJsonPrimitive()) l.add(x.getAsString());
                else if (x.isJsonObject()) {
                    String s = JsonUtil.str(x.getAsJsonObject(), "nome", "localidade", "cidade");
                    if (s != null) l.add(s);
                }
            }
            return l.isEmpty() ? null : android.text.TextUtils.join(", ", l);
        }
        return JsonUtil.str(a, "localidades", "localidade", "destino", "destinos");
    }

    private void escolherPeriodo() {
        CalendarConstraints limites = new CalendarConstraints.Builder()
                .setValidator(DateValidatorPointForward.now()).build();
        MaterialDatePicker<Pair<Long, Long>> picker = MaterialDatePicker.Builder.dateRangePicker()
                .setTitleText("Período da viagem")
                .setCalendarConstraints(limites)
                .build();
        picker.addOnPositiveButtonClickListener(sel -> {
            if (sel == null || sel.first == null || sel.second == null) return;
            SimpleDateFormat iso = new SimpleDateFormat("yyyy-MM-dd", Locale.US);
            iso.setTimeZone(TimeZone.getTimeZone("UTC")); // o seletor devolve datas em UTC
            dataInicio = iso.format(new Date(sel.first));
            dataFim = iso.format(new Date(sel.second));
            b.btnPeriodo.setText(Formatters.dataHora(dataInicio) + " — " + Formatters.dataHora(dataFim));
        });
        picker.show(getSupportFragmentManager(), "periodo");
    }

    private void salvar() {
        Ui.erro(b.tvErro, null);
        b.tilLocalidades.setError(null);
        Long cartao = cartaoPorChip.get(b.chipsCartao.getCheckedChipId());
        JsonArray locais = new JsonArray();
        for (String s : b.etLocalidades.getText().toString().split(",")) {
            if (!s.trim().isEmpty()) locais.add(s.trim());
        }
        if (cartao == null) { Ui.erro(b.tvErro, "Escolha um cartão."); return; }
        if (locais.size() == 0) { b.tilLocalidades.setError("Informe ao menos um destino."); return; }
        if (dataInicio == null) { Ui.erro(b.tvErro, "Escolha as datas da viagem."); return; }

        List<String> lista = new ArrayList<>();
        for (JsonElement x : locais) lista.add(x.getAsString());
        Map<String, Object> body = new HashMap<>();
        body.put("cartao_id", cartao);
        body.put("localidades", lista);
        body.put("data_inicio", dataInicio);
        body.put("data_fim", dataFim);

        Ui.carregando(b.progress, true);
        b.btnSalvar.setEnabled(false);
        ApiClient.get(this).criarAvisoViagem(body).enqueue(new ApiCallback<JsonElement>() {
            @Override
            public void onSuccess(JsonElement r) {
                b.btnSalvar.setEnabled(true);
                Ui.toast(AvisoViagemActivity.this, "Aviso de viagem registrado");
                b.etLocalidades.setText("");
                dataInicio = dataFim = null;
                b.btnPeriodo.setText("Escolher datas");
                carregarAvisos();
            }

            @Override
            public void onError(int code, String message) {
                Ui.carregando(b.progress, false);
                b.btnSalvar.setEnabled(true);
                Ui.erro(b.tvErro, message);
            }
        });
    }
}
