package br.com.fluxo.app.ui;

import android.Manifest;
import android.content.Intent;
import android.content.pm.PackageManager;
import android.net.Uri;
import android.os.Bundle;
import android.provider.Settings;
import android.view.View;

import androidx.activity.result.ActivityResultLauncher;
import androidx.activity.result.contract.ActivityResultContracts;
import androidx.appcompat.app.AppCompatActivity;
import androidx.core.content.ContextCompat;

import com.google.android.material.dialog.MaterialAlertDialogBuilder;
import com.google.gson.JsonElement;
import com.google.gson.JsonObject;
import com.journeyapps.barcodescanner.ScanContract;
import com.journeyapps.barcodescanner.ScanOptions;

import java.util.HashMap;
import java.util.Map;

import br.com.fluxo.app.data.ApiCallback;
import br.com.fluxo.app.databinding.ActivityPagarQrBinding;
import br.com.fluxo.app.data.ApiClient;
import br.com.fluxo.app.util.Formatters;
import br.com.fluxo.app.util.JsonUtil;

/**
 * Pagar Pix por QR Code: pede permissão da câmera, escaneia (ou aceita o copia e cola),
 * consulta a cobrança na API (/pix/pagamentos/revisar) e só paga após confirmação (/pix/pagamentos).
 */
public class PagarQrActivity extends AppCompatActivity {
    private ActivityPagarQrBinding b;
    private String payload;
    private long valor;
    private String favorecido;

    /** Resultado da janela do Android "Permitir que o Fluxo acesse a câmera?". */
    private final ActivityResultLauncher<String> pedirPermissao =
            registerForActivityResult(new ActivityResultContracts.RequestPermission(), concedida -> {
                if (concedida) abrirScanner();
                else if (!shouldShowRequestPermissionRationale(Manifest.permission.CAMERA)) permissaoNegadaSempre();
                else Ui.erro(b.tvErro, "Sem acesso à câmera. Você ainda pode colar o código Pix abaixo.");
            });

    private final ActivityResultLauncher<ScanOptions> scanner =
            registerForActivityResult(new ScanContract(), resultado -> {
                if (resultado.getContents() == null) return; // usuário voltou sem escanear
                b.etCodigo.setText(resultado.getContents());
                revisar(resultado.getContents());
            });

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        b = ActivityPagarQrBinding.inflate(getLayoutInflater());
        setContentView(b.getRoot());

        b.btnEscanear.setOnClickListener(v -> pedirCamera());
        b.btnRevisar.setOnClickListener(v -> {
            String c = b.etCodigo.getText().toString().trim();
            if (c.isEmpty()) { b.tilCodigo.setError("Cole o código Pix."); return; }
            b.tilCodigo.setError(null);
            revisar(c);
        });
        b.btnConfirmar.setOnClickListener(v -> pagar());
        b.btnCancelar.setOnClickListener(v -> limparRevisao());
    }

    // ---------- Permissão de câmera ----------
    private void pedirCamera() {
        Ui.erro(b.tvErro, null);
        if (ContextCompat.checkSelfPermission(this, Manifest.permission.CAMERA) == PackageManager.PERMISSION_GRANTED) {
            abrirScanner();
            return;
        }
        // Explica antes de o Android perguntar.
        new MaterialAlertDialogBuilder(this)
                .setTitle("Permitir acesso à câmera?")
                .setMessage("O Fluxo usa a câmera só para ler o QR Code do Pix. Nenhuma foto é salva.")
                .setNegativeButton("Agora não", (d, w) ->
                        Ui.erro(b.tvErro, "Sem acesso à câmera. Você ainda pode colar o código Pix abaixo."))
                .setPositiveButton("Continuar", (d, w) -> pedirPermissao.launch(Manifest.permission.CAMERA))
                .show();
    }

    private void permissaoNegadaSempre() {
        new MaterialAlertDialogBuilder(this)
                .setTitle("Câmera bloqueada")
                .setMessage("O acesso à câmera foi negado. Para escanear, libere a permissão nas configurações do app.")
                .setNegativeButton("Cancelar", null)
                .setPositiveButton("Abrir configurações", (d, w) -> {
                    Intent i = new Intent(Settings.ACTION_APPLICATION_DETAILS_SETTINGS,
                            Uri.fromParts("package", getPackageName(), null));
                    startActivity(i);
                })
                .show();
    }

    private void abrirScanner() {
        ScanOptions o = new ScanOptions();
        o.setDesiredBarcodeFormats(ScanOptions.QR_CODE);
        o.setPrompt("Aponte a câmera para o QR Code Pix");
        o.setBeepEnabled(false);
        o.setOrientationLocked(false);
        scanner.launch(o);
    }

    // ---------- Consulta e pagamento (sempre pela API) ----------
    private void revisar(String codigo) {
        limparRevisao();
        Map<String, Object> body = new HashMap<>();
        body.put("payload_emv", codigo);
        carregando(true);
        ApiClient.get(this).revisarPagamentoPix(body).enqueue(new ApiCallback<JsonElement>() {
            @Override
            public void onSuccess(JsonElement r) {
                carregando(false);
                payload = codigo;
                mostrarRevisao(r);
            }

            @Override
            public void onError(int code, String message) {
                carregando(false);
                Ui.erro(b.tvErro, code == 409 ? "Esta cobrança já foi paga." : message);
            }
        });
    }

    private void mostrarRevisao(JsonElement r) {
        JsonObject o = JsonUtil.objeto(r, "cobranca", "pagamento", "data");
        Long v = JsonUtil.num(o, "valor_centavos", "valor");
        valor = v != null ? v : 0;
        favorecido = JsonUtil.str(o, "favorecido_nome", "nome_favorecido", "recebedor_nome", "favorecido",
                "recebedor", "beneficiario");
        if (favorecido == null) {
            JsonObject f = JsonUtil.objeto(o, "favorecido", "recebedor", "beneficiario", "destinatario");
            if (f != o) favorecido = JsonUtil.str(f, "nome", "titular", "razao_social");
        }
        b.tvValor.setText(Formatters.moeda(valor));
        b.containerDados.removeAllViews();
        Ui.linha(b.containerDados, "Favorecido", favorecido);
        Ui.linha(b.containerDados, "Instituição", JsonUtil.str(o, "instituicao", "banco"));
        Ui.linha(b.containerDados, "Descrição", JsonUtil.str(o, "descricao"));
        String venc = JsonUtil.str(o, "vencimento", "data_vencimento", "expira_em", "expiracao");
        Ui.linha(b.containerDados, "Vencimento", venc != null ? Formatters.dataHora(venc) : null);
        Ui.linha(b.containerDados, "Tipo", "Pix (QR Code)");
        b.layoutRevisao.setVisibility(View.VISIBLE);
    }

    private void pagar() {
        if (payload == null) return;
        Map<String, Object> body = new HashMap<>();
        body.put("payload_emv", payload);
        carregando(true);
        b.btnConfirmar.setEnabled(false);
        ApiClient.get(this).pagarPix(body).enqueue(new ApiCallback<JsonElement>() {
            @Override
            public void onSuccess(JsonElement r) {
                carregando(false);
                Intent i = new Intent(PagarQrActivity.this, ComprovanteActivity.class);
                i.putExtra(ComprovanteActivity.EXTRA_RESPOSTA, r != null ? r.toString() : "{}");
                i.putExtra(ComprovanteActivity.EXTRA_CENTAVOS, valor);
                i.putExtra(ComprovanteActivity.EXTRA_DESTINO, favorecido);
                i.putExtra(ComprovanteActivity.EXTRA_TIPO, "Pix (QR Code)");
                startActivity(i);
                finish();
            }

            @Override
            public void onError(int code, String message) {
                carregando(false);
                b.btnConfirmar.setEnabled(true);
                Ui.erro(b.tvErro, code == 409 ? "Cobrança já paga ou conflito no pagamento. " + message : message);
            }
        });
    }

    private void limparRevisao() {
        payload = null;
        b.layoutRevisao.setVisibility(View.GONE);
        b.btnConfirmar.setEnabled(true);
    }

    private void carregando(boolean on) {
        Ui.carregando(b.progress, on);
        b.btnEscanear.setEnabled(!on);
        b.btnRevisar.setEnabled(!on);
        if (on) Ui.erro(b.tvErro, null);
    }
}
