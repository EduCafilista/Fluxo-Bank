package br.com.fluxo.app.ui;

import android.content.Intent;
import android.os.Bundle;
import android.text.InputType;
import android.util.Patterns;
import android.view.View;

import androidx.appcompat.app.AppCompatActivity;

import br.com.fluxo.app.data.ApiCallback;
import br.com.fluxo.app.data.ApiClient;
import br.com.fluxo.app.data.ContaResponse;
import br.com.fluxo.app.databinding.ActivityTransferBinding;
import br.com.fluxo.app.util.CpfValidator;
import br.com.fluxo.app.util.Formatters;

/**
 * Passo 1 da transferência: coleta os dados e valida.
 * Modo PIX (por chave) ou CONTA (por ID da conta Fluxo). O envio acontece na tela de revisão.
 */
public class TransferActivity extends AppCompatActivity {
    public static final String EXTRA_MODO = "modo";
    public static final String MODO_PIX = "PIX";
    public static final String MODO_CONTA = "CONTA";

    private ActivityTransferBinding b;
    private String modo;
    private long saldo = -1;
    private long limiteTransacao = -1;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        b = ActivityTransferBinding.inflate(getLayoutInflater());
        setContentView(b.getRoot());

        modo = getIntent().getStringExtra(EXTRA_MODO);
        if (modo == null) modo = MODO_PIX;

        if (MODO_CONTA.equals(modo)) {
            b.tvTitulo.setText("Transferir");
            b.tvSubtitulo.setText("Envie para outra conta Fluxo");
            b.tvLabelChave.setVisibility(View.GONE);
            b.tilChave.setVisibility(View.GONE);
            b.tvLabelTipo.setVisibility(View.GONE);
            b.chipsTipo.setVisibility(View.GONE);
            b.tvLabelConta.setVisibility(View.VISIBLE);
            b.tilContaId.setVisibility(View.VISIBLE);
        }

        b.chipsTipo.setOnCheckedStateChangeListener((g, ids) -> ajustarTipo());
        ajustarTipo();
        b.btnContinuar.setOnClickListener(v -> continuar());
        carregarConta();
    }

    private String infoBase() {
        return MODO_CONTA.equals(modo)
                ? "Transferências entre contas Fluxo são processadas imediatamente."
                : "Transferências Pix são processadas imediatamente.";
    }

    private void carregarConta() {
        b.tvInfo.setText(infoBase());
        ApiClient.get(this).conta().enqueue(new ApiCallback<ContaResponse>() {
            @Override
            public void onSuccess(ContaResponse r) {
                if (r == null) return;
                saldo = r.saldoCentavos;
                String t = infoBase() + "\nSaldo disponível: " + Formatters.moeda(r.saldoCentavos);
                if (r.limitesPix != null) {
                    limiteTransacao = r.limitesPix.limitePorTransacaoCentavos;
                    t += "\nLimite por transação: " + Formatters.moeda(limiteTransacao);
                }
                b.tvInfo.setText(t);
            }

            @Override public void onError(int code, String message) { /* só informativo */ }
        });
    }

    private String tipoSelecionado() {
        int id = b.chipsTipo.getCheckedChipId();
        if (id == b.chipEmail.getId()) return "E-mail";
        if (id == b.chipCelular.getId()) return "Celular";
        if (id == b.chipAleatoria.getId()) return "Aleatória";
        return "CPF/CNPJ";
    }

    private void ajustarTipo() {
        switch (tipoSelecionado()) {
            case "E-mail":
                b.etChave.setInputType(InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_VARIATION_EMAIL_ADDRESS);
                b.etChave.setHint("nome@email.com");
                break;
            case "Celular":
                b.etChave.setInputType(InputType.TYPE_CLASS_PHONE);
                b.etChave.setHint("(11) 91234-5678");
                break;
            case "Aleatória":
                b.etChave.setInputType(InputType.TYPE_CLASS_TEXT);
                b.etChave.setHint("Chave aleatória");
                break;
            default:
                b.etChave.setInputType(InputType.TYPE_CLASS_NUMBER);
                b.etChave.setHint("Somente números");
        }
        b.tilChave.setError(null);
    }

    private String validarChave(String chave) {
        if (chave.isEmpty()) return "Informe a chave Pix.";
        String digitos = chave.replaceAll("\\D", "");
        switch (tipoSelecionado()) {
            case "E-mail":
                return Patterns.EMAIL_ADDRESS.matcher(chave).matches() ? null : "E-mail inválido.";
            case "Celular":
                return digitos.length() >= 10 && digitos.length() <= 13 ? null : "Celular inválido (com DDD).";
            case "Aleatória":
                return chave.length() >= 8 ? null : "Chave aleatória inválida.";
            default:
                if (digitos.length() == 11) return CpfValidator.isValid(digitos) ? null : "CPF inválido.";
                return digitos.length() == 14 ? null : "Informe um CPF (11) ou CNPJ (14 dígitos).";
        }
    }

    private void continuar() {
        b.tilChave.setError(null);
        b.tilContaId.setError(null);
        b.tilValor.setError(null);
        Ui.erro(b.tvErro, null);

        String chave = b.etChave.getText().toString().trim();
        String contaId = b.etContaId.getText().toString().trim();
        long centavos = Formatters.reaisParaCentavos(b.etValor.getText().toString());
        String desc = b.etDescricao.getText().toString().trim();

        boolean ok = true;
        if (MODO_PIX.equals(modo)) {
            String e = validarChave(chave);
            if (e != null) { b.tilChave.setError(e); ok = false; }
        } else if (!contaId.matches("\\d+")) {
            b.tilContaId.setError("Informe o ID numérico da conta."); ok = false;
        }
        if (centavos <= 0) { b.tilValor.setError("Valor inválido (ex.: 25,50)."); ok = false; }
        else if (saldo >= 0 && centavos > saldo) { b.tilValor.setError("Saldo insuficiente."); ok = false; }
        else if (limiteTransacao > 0 && centavos > limiteTransacao) {
            b.tilValor.setError("Acima do limite por transação (" + Formatters.moeda(limiteTransacao) + ").");
            ok = false;
        }
        if (!ok) return;

        Intent i = new Intent(this, RevisaoTransferenciaActivity.class);
        i.putExtra(RevisaoTransferenciaActivity.EXTRA_MODO, modo);
        i.putExtra(RevisaoTransferenciaActivity.EXTRA_CENTAVOS, centavos);
        i.putExtra(RevisaoTransferenciaActivity.EXTRA_DESCRICAO, desc);
        if (MODO_PIX.equals(modo)) {
            i.putExtra(RevisaoTransferenciaActivity.EXTRA_CHAVE, chave);
            i.putExtra(RevisaoTransferenciaActivity.EXTRA_TIPO_CHAVE, tipoSelecionado());
        } else {
            i.putExtra(RevisaoTransferenciaActivity.EXTRA_CONTA_ID, Long.parseLong(contaId));
        }
        startActivity(i);
    }
}
