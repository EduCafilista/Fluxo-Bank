package br.com.fluxo.app.ui;

import android.content.Intent;
import android.os.Bundle;
import android.view.View;

import androidx.appcompat.app.AppCompatActivity;

import com.google.android.material.dialog.MaterialAlertDialogBuilder;
import com.google.gson.JsonElement;
import com.google.gson.JsonObject;

import java.util.ArrayList;
import java.util.HashMap;
import java.util.List;
import java.util.Map;

import br.com.fluxo.app.data.ApiCallback;
import br.com.fluxo.app.data.ApiClient;
import br.com.fluxo.app.databinding.ActivityCartoesBinding;
import br.com.fluxo.app.databinding.ItemCartaoBinding;
import br.com.fluxo.app.util.JsonUtil;

public class CartoesActivity extends AppCompatActivity {
    private ActivityCartoesBinding b;
    private final List<JsonObject> cartoes = new ArrayList<>();
    private int selecionado = 0;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        b = ActivityCartoesBinding.inflate(getLayoutInflater());
        setContentView(b.getRoot());
        BottomNav.setup(this, b.bottomNav, BottomNav.CARTOES);

        b.btnVerCartao.setOnClickListener(v -> { JsonObject c = atual(); if (c != null) abrirDetalhe(c); });
        b.btnVirtual.setOnClickListener(v -> gerarVirtual());
        b.btnBloquear.setOnClickListener(v -> alternarBloqueio());
        b.btnNovo.setOnClickListener(v -> escolherModalidade());
    }

    @Override
    protected void onResume() {
        super.onResume();
        listar();
    }

    private JsonObject atual() {
        return selecionado < cartoes.size() ? cartoes.get(selecionado) : null;
    }

    private void listar() {
        Ui.carregando(b.progress, true);
        Ui.erro(b.tvErro, null);
        ApiClient.get(this).cartoes().enqueue(new ApiCallback<JsonElement>() {
            @Override
            public void onSuccess(JsonElement body) {
                Ui.carregando(b.progress, false);
                cartoes.clear();
                for (JsonElement e : JsonUtil.findArray(body)) {
                    if (e.isJsonObject() && CartaoView.id(e.getAsJsonObject()) != null) {
                        cartoes.add(e.getAsJsonObject());
                    }
                }
                if (selecionado >= cartoes.size()) selecionado = 0;
                render();
            }

            @Override
            public void onError(int code, String message) {
                Ui.carregando(b.progress, false);
                Ui.erro(b.tvErro, message);
            }
        });
    }

    private void render() {
        b.containerCartoes.removeAllViews();
        for (int i = 0; i < cartoes.size(); i++) {
            final int idx = i;
            ItemCartaoBinding ib = ItemCartaoBinding.inflate(getLayoutInflater(), b.containerCartoes, false);
            CartaoView.bind(ib, cartoes.get(i));
            ib.cardRoot.setStrokeWidth(i == selecionado && cartoes.size() > 1 ? Ui.dp(this, 3) : 0);
            ib.cardRoot.setOnClickListener(v -> {
                if (selecionado == idx) abrirDetalhe(cartoes.get(idx));
                else { selecionado = idx; render(); }
            });
            b.containerCartoes.addView(ib.getRoot());
        }
        boolean tem = !cartoes.isEmpty();
        b.tvVazio.setVisibility(tem ? View.GONE : View.VISIBLE);
        b.btnVerCartao.setEnabled(tem);
        b.btnVirtual.setEnabled(tem);
        b.btnBloquear.setEnabled(tem);
        JsonObject c = atual();
        b.btnBloquear.setText(c != null && CartaoView.bloqueado(c) ? "Desbloquear" : "Bloquear");
        b.tvDica.setVisibility(cartoes.size() > 1 ? View.VISIBLE : View.GONE);
        b.tvDica.setText("Selecionado: " + (c != null ? CartaoView.titulo(c) : "—")
                + ". Toque em outro cartão para trocar.");
    }

    private void abrirDetalhe(JsonObject c) {
        Intent i = new Intent(this, CartaoDetalheActivity.class);
        i.putExtra(CartaoDetalheActivity.EXTRA_ID, CartaoView.id(c));
        i.putExtra(CartaoDetalheActivity.EXTRA_JSON, c.toString());
        startActivity(i);
    }

    private ApiCallback<JsonElement> acao(final String sucesso) {
        Ui.carregando(b.progress, true);
        Ui.erro(b.tvErro, null);
        return new ApiCallback<JsonElement>() {
            @Override
            public void onSuccess(JsonElement body) {
                Ui.toast(CartoesActivity.this, sucesso);
                listar();
            }

            @Override
            public void onError(int code, String message) {
                Ui.carregando(b.progress, false);
                Ui.erro(b.tvErro, message);
            }
        };
    }

    private void gerarVirtual() {
        final JsonObject c = atual();
        if (c == null) return;
        new MaterialAlertDialogBuilder(this)
                .setTitle("Gerar cartão virtual?")
                .setMessage("Será gerado um cartão virtual vinculado ao " + CartaoView.titulo(c) + ".")
                .setNegativeButton("Cancelar", null)
                .setPositiveButton("Gerar", (d, w) ->
                        ApiClient.get(this).gerarCartaoVirtual(CartaoView.id(c)).enqueue(acao("Cartão virtual gerado")))
                .show();
    }

    private void alternarBloqueio() {
        final JsonObject c = atual();
        if (c == null) return;
        final boolean bloquear = !CartaoView.bloqueado(c);
        new MaterialAlertDialogBuilder(this)
                .setTitle(bloquear ? "Bloquear cartão?" : "Desbloquear cartão?")
                .setMessage(CartaoView.titulo(c))
                .setNegativeButton("Cancelar", null)
                .setPositiveButton(bloquear ? "Bloquear" : "Desbloquear", (d, w) -> {
                    Map<String, Object> body = new HashMap<>();
                    body.put("bloquear", bloquear);
                    ApiClient.get(this).bloqueioCartao(CartaoView.id(c), body)
                            .enqueue(acao(bloquear ? "Cartão bloqueado" : "Cartão desbloqueado"));
                })
                .show();
    }

    private void escolherModalidade() {
        final String[] mods = {"DEBITO", "CREDITO"};
        new MaterialAlertDialogBuilder(this)
                .setTitle("Solicitar cartão físico")
                .setItems(new String[]{"Débito", "Crédito"}, (d, which) -> {
                    Map<String, Object> body = new HashMap<>();
                    body.put("modalidade", mods[which]);
                    ApiClient.get(this).emitirCartao(body).enqueue(acao("Cartão solicitado"));
                })
                .show();
    }
}
