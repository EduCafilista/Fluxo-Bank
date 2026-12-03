package br.com.fluxo.app.ui;

import android.content.Intent;
import android.os.Bundle;

import androidx.appcompat.app.AppCompatActivity;

import com.google.gson.JsonElement;

import java.util.HashMap;
import java.util.Map;

import br.com.fluxo.app.data.ApiCallback;
import br.com.fluxo.app.data.ApiClient;
import br.com.fluxo.app.databinding.ActivityRevisaoBinding;
import br.com.fluxo.app.util.Formatters;

/** Passo 2: revisão. Só segue para o comprovante se a API confirmar a transferência. */
public class RevisaoTransferenciaActivity extends AppCompatActivity {
    public static final String EXTRA_MODO = "modo";
    public static final String EXTRA_CHAVE = "chave";
    public static final String EXTRA_TIPO_CHAVE = "tipo_chave";
    public static final String EXTRA_CONTA_ID = "conta_id";
    public static final String EXTRA_CENTAVOS = "centavos";
    public static final String EXTRA_DESCRICAO = "descricao";

    private ActivityRevisaoBinding b;
    private boolean pix;
    private String chave, tipoChave, descricao;
    private long contaId, centavos;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        b = ActivityRevisaoBinding.inflate(getLayoutInflater());
        setContentView(b.getRoot());

        Intent in = getIntent();
        pix = !TransferActivity.MODO_CONTA.equals(in.getStringExtra(EXTRA_MODO));
        chave = in.getStringExtra(EXTRA_CHAVE);
        tipoChave = in.getStringExtra(EXTRA_TIPO_CHAVE);
        contaId = in.getLongExtra(EXTRA_CONTA_ID, -1);
        centavos = in.getLongExtra(EXTRA_CENTAVOS, 0);
        descricao = in.getStringExtra(EXTRA_DESCRICAO);

        b.tvValor.setText(Formatters.moeda(centavos));
        b.tvTotal.setText(Formatters.moeda(centavos));
        if (pix) {
            Ui.linha(b.containerDados, "Chave", chave);
            Ui.linha(b.containerDados, "Tipo de chave", tipoChave);
            Ui.linha(b.containerDados, "Tipo", "Pix");
        } else {
            Ui.linha(b.containerDados, "Conta de destino", "ID " + contaId);
            Ui.linha(b.containerDados, "Tipo", "Transferência entre contas Fluxo");
        }
        Ui.linha(b.containerDados, "Descrição", descricao);

        b.btnConfirmar.setOnClickListener(v -> enviar());
        b.btnCancelar.setOnClickListener(v -> finish());
    }

    private void enviar() {
        Map<String, Object> body = new HashMap<>();
        body.put("valor_centavos", centavos);
        if (pix) body.put("chave_pix", chave);
        else body.put("conta_destino_id", contaId);
        if (descricao != null && !descricao.isEmpty()) body.put("descricao", descricao);

        carregando(true);
        ApiClient.get(this).transferir(body).enqueue(new ApiCallback<JsonElement>() {
            @Override
            public void onSuccess(JsonElement r) {
                carregando(false);
                Intent i = new Intent(RevisaoTransferenciaActivity.this, ComprovanteActivity.class);
                i.putExtra(ComprovanteActivity.EXTRA_RESPOSTA, r != null ? r.toString() : "{}");
                i.putExtra(ComprovanteActivity.EXTRA_CENTAVOS, centavos);
                i.putExtra(ComprovanteActivity.EXTRA_DESTINO, pix ? chave : "Conta ID " + contaId);
                i.putExtra(ComprovanteActivity.EXTRA_TIPO, pix ? "Pix" : "Transferência entre contas Fluxo");
                i.putExtra(ComprovanteActivity.EXTRA_DESCRICAO, descricao);
                startActivity(i);
                finish();
            }

            @Override
            public void onError(int code, String message) {
                carregando(false);
                Ui.erro(b.tvErro, code == 403 ? "Conta bloqueada ou cadastro não aprovado. " + message : message);
            }
        });
    }

    private void carregando(boolean on) {
        Ui.carregando(b.progress, on);
        b.btnConfirmar.setEnabled(!on);
        b.btnCancelar.setEnabled(!on);
        if (on) Ui.erro(b.tvErro, null);
    }
}
