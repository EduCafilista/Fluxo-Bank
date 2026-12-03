package br.com.fluxo.app.ui;

import android.content.ClipData;
import android.content.ClipboardManager;
import android.content.Intent;
import android.os.Bundle;
import android.view.View;

import androidx.appcompat.app.AppCompatActivity;

import com.google.gson.JsonElement;
import com.google.gson.JsonObject;

import java.util.HashMap;
import java.util.Locale;
import java.util.Map;

import br.com.fluxo.app.data.ApiCallback;
import br.com.fluxo.app.data.ApiClient;
import br.com.fluxo.app.databinding.ActivityReceberPixBinding;
import br.com.fluxo.app.util.Formatters;
import br.com.fluxo.app.util.JsonUtil;
import br.com.fluxo.app.util.QrCode;

/** Gera uma cobrança Pix na API (/pix/cobrancas) e mostra o QR Code / copia e cola devolvido. */
public class ReceberPixActivity extends AppCompatActivity {
    private ActivityReceberPixBinding b;
    private String payload;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        b = ActivityReceberPixBinding.inflate(getLayoutInflater());
        setContentView(b.getRoot());

        b.btnGerar.setOnClickListener(v -> gerar());
        Ui.aoMudar(b.etValor, this::limpar);
        Ui.aoMudar(b.etDescricao, this::limpar);
        b.btnCompartilhar.setOnClickListener(v -> compartilhar());
        b.btnCopiar.setOnClickListener(v -> copiar());
        b.btnCadastrarChave.setOnClickListener(v -> startActivity(new Intent(this, ChavesPixActivity.class)));
        limpar();
    }

    private void limpar() {
        payload = null;
        b.ivQr.setImageDrawable(null);
        b.tvQrVazio.setVisibility(View.VISIBLE);
        b.tvChave.setText("");
        b.tvCodigo.setText("");
        b.btnCompartilhar.setEnabled(false);
        b.btnCopiar.setEnabled(false);
    }

    private void gerar() {
        b.tilValor.setError(null);
        Ui.erro(b.tvErro, null);
        long centavos = Formatters.reaisParaCentavos(b.etValor.getText().toString());
        if (centavos <= 0) { b.tilValor.setError("Informe o valor (ex.: 250,00)."); return; }
        String desc = b.etDescricao.getText().toString().trim();

        Map<String, Object> body = new HashMap<>();
        body.put("valor_centavos", centavos);
        if (!desc.isEmpty()) body.put("descricao", desc);

        Ui.carregando(b.progress, true);
        b.btnGerar.setEnabled(false);
        ApiClient.get(this).criarCobranca(body).enqueue(new ApiCallback<JsonElement>() {
            @Override
            public void onSuccess(JsonElement r) {
                Ui.carregando(b.progress, false);
                b.btnGerar.setEnabled(true);
                JsonObject o = JsonUtil.objeto(r, "cobranca", "data");
                String p = JsonUtil.str(o, "payload_emv", "payload", "copia_e_cola", "emv");
                if (p == null) { Ui.erro(b.tvErro, "A API não devolveu o código Pix."); return; }
                mostrar(p, centavos);
            }

            @Override
            public void onError(int code, String message) {
                Ui.carregando(b.progress, false);
                b.btnGerar.setEnabled(true);
                Ui.erro(b.tvErro, message);
                boolean semChave = message != null && message.toLowerCase(Locale.ROOT).contains("chave");
                b.btnCadastrarChave.setVisibility(semChave ? View.VISIBLE : View.GONE);
            }
        });
    }

    private void mostrar(String p, long centavos) {
        try {
            b.ivQr.setImageBitmap(QrCode.gerar(p, 600));
        } catch (Exception e) {
            Ui.erro(b.tvErro, "Não foi possível desenhar o QR Code.");
            return;
        }
        payload = p;
        b.tvQrVazio.setVisibility(View.GONE);
        b.tvChave.setText("Cobrança de " + Formatters.moeda(centavos));
        b.tvCodigo.setText(p);
        b.btnCompartilhar.setEnabled(true);
        b.btnCopiar.setEnabled(true);
        b.btnCadastrarChave.setVisibility(View.GONE);
    }

    private void compartilhar() {
        if (payload == null) return;
        Intent s = new Intent(Intent.ACTION_SEND);
        s.setType("text/plain");
        s.putExtra(Intent.EXTRA_TEXT, "Pix copia e cola:\n" + payload);
        startActivity(Intent.createChooser(s, "Compartilhar QR Code"));
    }

    private void copiar() {
        if (payload == null) return;
        ClipboardManager cm = (ClipboardManager) getSystemService(CLIPBOARD_SERVICE);
        if (cm != null) {
            cm.setPrimaryClip(ClipData.newPlainText("Pix", payload));
            Ui.toast(this, "Código Pix copiado");
        }
    }
}
