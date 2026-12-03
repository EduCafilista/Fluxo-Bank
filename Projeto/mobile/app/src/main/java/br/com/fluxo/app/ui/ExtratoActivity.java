package br.com.fluxo.app.ui;

import android.os.Bundle;
import android.view.LayoutInflater;
import android.view.View;
import android.view.ViewGroup;

import androidx.annotation.NonNull;
import androidx.appcompat.app.AppCompatActivity;
import androidx.recyclerview.widget.LinearLayoutManager;
import androidx.recyclerview.widget.RecyclerView;

import com.google.gson.JsonArray;
import com.google.gson.JsonElement;

import java.util.ArrayList;
import java.util.List;

import br.com.fluxo.app.data.ApiCallback;
import br.com.fluxo.app.data.ApiClient;
import br.com.fluxo.app.data.ContaResponse;
import br.com.fluxo.app.databinding.ActivityExtratoBinding;
import br.com.fluxo.app.databinding.ItemLancamentoBinding;
import br.com.fluxo.app.util.Formatters;
import br.com.fluxo.app.util.JsonUtil;
import br.com.fluxo.app.util.Lancamento;

public class ExtratoActivity extends AppCompatActivity {
    private static final int POR_PAGINA = 20;

    private ActivityExtratoBinding b;
    private final List<Lancamento> todos = new ArrayList<>();
    private final List<Lancamento> visiveis = new ArrayList<>();
    private Adapter adapter;
    private int pagina = 1;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        b = ActivityExtratoBinding.inflate(getLayoutInflater());
        setContentView(b.getRoot());
        BottomNav.setup(this, b.bottomNav, BottomNav.EXTRATO);

        adapter = new Adapter();
        b.rvExtrato.setLayoutManager(new LinearLayoutManager(this));
        b.rvExtrato.setAdapter(adapter);
        b.btnMais.setOnClickListener(v -> carregar());
        b.chipsFiltro.setOnCheckedStateChangeListener((group, ids) -> aplicarFiltro());

        carregarSaldo();
        carregar();
    }

    private void carregarSaldo() {
        ApiClient.get(this).conta().enqueue(new ApiCallback<ContaResponse>() {
            @Override
            public void onSuccess(ContaResponse r) {
                if (r != null) b.tvSaldo.setText(Formatters.moeda(r.saldoCentavos));
            }

            @Override public void onError(int code, String message) { /* a lista mostra o erro */ }
        });
    }

    private void carregar() {
        Ui.carregando(b.progress, true);
        Ui.erro(b.tvErro, null);
        b.btnMais.setVisibility(View.GONE);
        ApiClient.get(this).extrato(pagina, POR_PAGINA).enqueue(new ApiCallback<JsonElement>() {
            @Override
            public void onSuccess(JsonElement body) {
                Ui.carregando(b.progress, false);
                JsonArray arr = JsonUtil.findArray(body);
                for (JsonElement e : arr) {
                    if (e.isJsonObject()) todos.add(Lancamento.de(e.getAsJsonObject()));
                }
                aplicarFiltro();
                if (arr.size() >= POR_PAGINA) {
                    pagina++;
                    b.btnMais.setVisibility(View.VISIBLE);
                }
            }

            @Override
            public void onError(int code, String message) {
                Ui.carregando(b.progress, false);
                Ui.erro(b.tvErro, message);
                if (!todos.isEmpty()) b.btnMais.setVisibility(View.VISIBLE);
            }
        });
    }

    private void aplicarFiltro() {
        int checked = b.chipsFiltro.getCheckedChipId();
        visiveis.clear();
        for (Lancamento l : todos) {
            if (checked == b.chipEntradas.getId() && l.debito) continue;
            if (checked == b.chipSaidas.getId() && !l.debito) continue;
            visiveis.add(l);
        }
        adapter.notifyDataSetChanged();
        b.tvVazio.setVisibility(visiveis.isEmpty() && b.progress.getVisibility() != View.VISIBLE
                ? View.VISIBLE : View.GONE);
    }

    private class Adapter extends RecyclerView.Adapter<Adapter.VH> {
        class VH extends RecyclerView.ViewHolder {
            final ItemLancamentoBinding ib;
            VH(ItemLancamentoBinding ib) { super(ib.getRoot()); this.ib = ib; }
        }

        @NonNull
        @Override
        public VH onCreateViewHolder(@NonNull ViewGroup parent, int viewType) {
            return new VH(ItemLancamentoBinding.inflate(LayoutInflater.from(parent.getContext()), parent, false));
        }

        @Override
        public void onBindViewHolder(@NonNull VH h, int position) {
            LancamentoView.bind(h.ib, visiveis.get(position), false);
        }

        @Override
        public int getItemCount() { return visiveis.size(); }
    }
}
