package br.com.fluxo.app.ui;

import android.content.Intent;
import android.os.Bundle;
import android.view.View;

import androidx.appcompat.app.AppCompatActivity;

import com.google.android.material.dialog.MaterialAlertDialogBuilder;
import com.google.gson.JsonElement;
import com.google.gson.JsonObject;

import java.util.Collections;

import br.com.fluxo.app.data.ApiCallback;
import br.com.fluxo.app.data.ApiClient;
import br.com.fluxo.app.databinding.ActivityCartoesBinding;
import br.com.fluxo.app.databinding.ItemCartaoBinding;
import br.com.fluxo.app.util.JsonUtil;

public class CartoesActivity extends AppCompatActivity {
    private ActivityCartoesBinding b;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        b = ActivityCartoesBinding.inflate(getLayoutInflater());
        setContentView(b.getRoot());
        BottomNav.setup(this, b.bottomNav, BottomNav.CARTOES);
        b.btnNovo.setOnClickListener(v -> escolherModalidade());
    }

    @Override
    protected void onResume() {
        super.onResume();
        listar();
    }

    private void listar() {
        Ui.carregando(b.progress, true);
        b.btnNovo.setEnabled(false);
        Ui.erro(b.tvErro, null);
        ApiClient.get(this).cartoes().enqueue(new ApiCallback<JsonElement>() {
            @Override
            public void onSuccess(JsonElement body) {
                if (isFinishing() || isDestroyed()) return;
                Ui.carregando(b.progress, false);
                b.btnNovo.setEnabled(true);
                b.containerCartoes.removeAllViews();
                for (JsonElement e : JsonUtil.findArray(body)) {
                    if (!e.isJsonObject()) continue;
                    JsonObject cartao = e.getAsJsonObject();
                    if (CartaoView.id(cartao) == null) continue;
                    ItemCartaoBinding item = ItemCartaoBinding.inflate(getLayoutInflater(), b.containerCartoes, false);
                    CartaoView.bind(item, cartao);
                    item.cardRoot.setFocusable(true);
                    item.cardRoot.setContentDescription(CartaoView.titulo(cartao) + ", " + CartaoView.status(cartao) + ". Ver detalhes");
                    item.cardRoot.setOnClickListener(v -> abrirDetalhe(cartao));
                    b.containerCartoes.addView(item.getRoot());
                }
                b.tvVazio.setVisibility(b.containerCartoes.getChildCount() == 0 ? View.VISIBLE : View.GONE);
            }

            @Override
            public void onError(int code, String message) {
                fimComErro(message);
            }
        });
    }

    private void abrirDetalhe(JsonObject cartao) {
        Intent i = new Intent(this, CartaoDetalheActivity.class);
        i.putExtra(CartaoDetalheActivity.EXTRA_ID, CartaoView.id(cartao).longValue());
        startActivity(i);
    }

    private void escolherModalidade() {
        String[] modalidades = {"DEBITO", "CREDITO"};
        new MaterialAlertDialogBuilder(this)
                .setTitle("Solicitar cartão físico")
                .setItems(new String[]{"Débito", "Crédito"}, (dialog, indice) -> {
                    b.btnNovo.setEnabled(false);
                    Ui.carregando(b.progress, true);
                    ApiClient.get(this).emitirCartao(Collections.singletonMap("modalidade", modalidades[indice]))
                            .enqueue(new ApiCallback<JsonElement>() {
                                @Override public void onSuccess(JsonElement body) {
                                    if (isFinishing() || isDestroyed()) return;
                                    JsonObject cartao = JsonUtil.objeto(body, "cartao");
                                    if (CartaoView.id(cartao) != null) abrirDetalhe(cartao);
                                    else listar();
                                }

                                @Override public void onError(int code, String message) { fimComErro(message); }
                            });
                }).show();
    }

    private void fimComErro(String mensagem) {
        if (isFinishing() || isDestroyed()) return;
        Ui.carregando(b.progress, false);
        b.btnNovo.setEnabled(true);
        Ui.erro(b.tvErro, mensagem);
    }
}
