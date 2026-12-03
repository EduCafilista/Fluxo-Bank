package br.com.fluxo.app.ui;

import android.content.Intent;
import android.os.Bundle;
import android.text.InputType;
import android.view.View;
import android.widget.EditText;
import android.widget.FrameLayout;
import android.widget.LinearLayout;

import androidx.appcompat.app.AlertDialog;
import androidx.appcompat.app.AppCompatActivity;

import com.google.android.material.dialog.MaterialAlertDialogBuilder;
import com.google.android.material.materialswitch.MaterialSwitch;
import com.google.gson.JsonElement;
import com.google.gson.JsonObject;

import java.util.Collections;
import java.util.HashMap;
import java.util.Map;

import br.com.fluxo.app.data.ApiCallback;
import br.com.fluxo.app.data.ApiClient;
import br.com.fluxo.app.data.ContaResponse;
import br.com.fluxo.app.data.SessionManager;
import br.com.fluxo.app.databinding.ActivitySegurancaBinding;
import br.com.fluxo.app.databinding.DialogLimitesBinding;
import br.com.fluxo.app.util.Formatters;
import br.com.fluxo.app.util.JsonUtil;
import br.com.fluxo.app.util.PixLimites;
import retrofit2.Call;

/** Segurança (2FA, bloqueio preventivo da conta) e limites Pix, tudo lido da API. */
public class SegurancaActivity extends AppCompatActivity {
    private ActivitySegurancaBinding b;
    private PixLimites limites;
    private boolean ignorar = false; // evita disparar o listener quando o código muda o switch

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        b = ActivitySegurancaBinding.inflate(getLayoutInflater());
        setContentView(b.getRoot());
        BottomNav.setup(this, b.bottomNav, BottomNav.PERFIL);

        b.sw2fa.setOnCheckedChangeListener((v, on) -> {
            if (ignorar) return;
            set(b.sw2fa, !on);
            pedirSenha2fa(on);
        });
        b.btnEncerrar.setOnClickListener(v -> confirmarEncerramento());
        b.swBloqueio.setOnCheckedChangeListener((v, on) -> {
            if (ignorar) return;
            if (on) pedirMotivo(); else confirmarDesbloqueio();
        });
        b.btnAjustarLimites.setOnClickListener(v -> ajustarLimites());
        b.cardTransacao.setOnClickListener(v -> ajustarLimites());
        b.cardDiario.setOnClickListener(v -> ajustarLimites());
        b.cardNoturno.setOnClickListener(v -> ajustarLimites());
    }

    @Override
    protected void onResume() {
        super.onResume();
        carregar();
    }

    private void set(MaterialSwitch sw, boolean valor) {
        ignorar = true;
        sw.setChecked(valor);
        ignorar = false;
    }

    private void carregar() {
        Ui.carregando(b.progress, true);
        Ui.erro(b.tvErro, null);
        ApiClient.get(this).conta().enqueue(new ApiCallback<ContaResponse>() {
            @Override
            public void onSuccess(ContaResponse r) {
                Ui.carregando(b.progress, false);
                if (r == null) return;
                if (r.conta != null) set(b.swBloqueio, r.conta.bloqueada);
                if (limites == null && r.limitesPix != null) { // reserva, se /pix/limites falhar
                    PixLimites l = new PixLimites();
                    l.porTransacao = r.limitesPix.limitePorTransacaoCentavos;
                    l.diario = r.limitesPix.limiteDiarioCentavos;
                    l.noturno = r.limitesPix.limiteNoturnoCentavos;
                    l.disponivel = r.limitesPix.disponivelCentavos;
                    mostrarLimites(l);
                }
            }

            @Override
            public void onError(int code, String message) {
                Ui.carregando(b.progress, false);
                Ui.erro(b.tvErro, message);
            }
        });
        ApiClient.get(this).pixLimites().enqueue(new ApiCallback<JsonElement>() {
            @Override public void onSuccess(JsonElement r) {
                PixLimites l = PixLimites.de(r);
                if (limites != null) { // completa campos que a resposta não trouxe
                    if (l.porTransacao == null) l.porTransacao = limites.porTransacao;
                    if (l.diario == null) l.diario = limites.diario;
                    if (l.noturno == null) l.noturno = limites.noturno;
                    if (l.disponivel == null) l.disponivel = limites.disponivel;
                }
                limites = l;
                mostrarLimites(l);
            }
            @Override public void onError(int code, String message) { /* usa os limites de /conta */ }
        });
        ApiClient.get(this).eu().enqueue(new ApiCallback<JsonElement>() {
            @Override
            public void onSuccess(JsonElement r) {
                if (isFinishing() || isDestroyed()) return;
                JsonObject usuario = JsonUtil.objeto(r);
                Boolean ativo = JsonUtil.bool(usuario, "dois_fatores_ativo");
                if (ativo == null) return;
                boolean disponivel = !Boolean.FALSE.equals(JsonUtil.bool(usuario, "entrega_2fa_disponivel"));
                set(b.sw2fa, ativo);
                b.sw2fa.setEnabled(ativo || disponivel);
                b.tvEstado2fa.setText(ativo ? "Ativa · código por e-mail"
                        : disponivel ? "Inativa · código por e-mail" : "Envio de e-mail indisponível");
            }

            @Override public void onError(int code, String message) {
                if (!isFinishing() && !isDestroyed()) b.tvEstado2fa.setText("Situação indisponível");
            }
        });
    }

    private void pedirSenha2fa(boolean ativar) {
        LinearLayout formulario = Ui.formulario(this);
        EditText senha = Ui.campo(formulario, "Senha atual", InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_VARIATION_PASSWORD, 72);
        AlertDialog d = new MaterialAlertDialogBuilder(this)
                .setTitle(ativar ? "Ativar verificação por e-mail" : "Desativar verificação")
                .setMessage(ativar ? "Enviaremos um código ao e-mail do seu cadastro." : "Confirme sua senha para desativar.")
                .setView(formulario).setNegativeButton("Cancelar", null)
                .setPositiveButton(ativar ? "Enviar código" : "Desativar", null).show();
        d.getButton(AlertDialog.BUTTON_POSITIVE).setOnClickListener(v -> {
            if (senha.length() == 0) {
                senha.setError("Informe a senha atual.");
                return;
            }
            Map<String, String> dados = Collections.singletonMap("senha_atual", senha.getText().toString());
            Call<JsonObject> operacao = ativar ? ApiClient.get(this).ativar2fa(dados) : ApiClient.get(this).desativar2fa(dados);
            d.getButton(AlertDialog.BUTTON_POSITIVE).setEnabled(false);
            operacao.enqueue(new ApiCallback<JsonObject>() {
                @Override public void onSuccess(JsonObject body) {
                    if (isFinishing() || isDestroyed()) return;
                    d.dismiss();
                    if (ativar) confirmarCodigo2fa(JsonUtil.str(body, "email_mascarado"));
                    else {
                        Ui.toast(SegurancaActivity.this, "Verificação em duas etapas desativada.");
                        carregar();
                    }
                }

                @Override public void onError(int code, String message) {
                    if (isFinishing() || isDestroyed()) return;
                    d.getButton(AlertDialog.BUTTON_POSITIVE).setEnabled(true);
                    senha.setError(message);
                }
            });
        });
    }

    private void confirmarCodigo2fa(String emailMascarado) {
        LinearLayout formulario = Ui.formulario(this);
        EditText codigo = Ui.campo(formulario, "Código de 6 dígitos", InputType.TYPE_CLASS_NUMBER, 6);
        String destino = emailMascarado == null ? "o e-mail do seu cadastro" : emailMascarado;
        AlertDialog d = new MaterialAlertDialogBuilder(this).setTitle("Confirme seu e-mail")
                .setMessage("Digite o código enviado para " + destino + " para concluir a ativação.")
                .setView(formulario).setNegativeButton("Cancelar", null)
                .setNeutralButton("Reenviar código", (dialog, which) -> pedirSenha2fa(true))
                .setPositiveButton("Ativar", null).show();
        d.getButton(AlertDialog.BUTTON_POSITIVE).setOnClickListener(v -> {
            String valor = codigo.getText().toString().trim();
            if (!valor.matches("[0-9]{6}")) {
                codigo.setError("Digite os 6 dígitos.");
                return;
            }
            d.getButton(AlertDialog.BUTTON_POSITIVE).setEnabled(false);
            d.getButton(AlertDialog.BUTTON_NEUTRAL).setEnabled(false);
            ApiClient.get(this).confirmarAtivacao2fa(Collections.singletonMap("codigo", valor))
                    .enqueue(new ApiCallback<JsonObject>() {
                        @Override public void onSuccess(JsonObject body) {
                            if (isFinishing() || isDestroyed()) return;
                            d.dismiss();
                            new SessionManager(SegurancaActivity.this).clear();
                            Ui.toast(SegurancaActivity.this, "Verificação ativada. Entre novamente.");
                            Intent i = new Intent(SegurancaActivity.this, LoginActivity.class);
                            i.addFlags(Intent.FLAG_ACTIVITY_NEW_TASK | Intent.FLAG_ACTIVITY_CLEAR_TASK);
                            startActivity(i);
                            finish();
                        }

                        @Override public void onError(int code, String message) {
                            if (isFinishing() || isDestroyed()) return;
                            d.getButton(AlertDialog.BUTTON_POSITIVE).setEnabled(true);
                            d.getButton(AlertDialog.BUTTON_NEUTRAL).setEnabled(true);
                            codigo.setError(message);
                        }
                    });
        });
    }

    private void confirmarEncerramento() {
        LinearLayout formulario = Ui.formulario(this);
        EditText confirmacao = Ui.campo(formulario, "Digite ENCERRAR", InputType.TYPE_CLASS_TEXT, 8);
        AlertDialog d = new MaterialAlertDialogBuilder(this).setTitle("Solicitar encerramento")
                .setMessage("A conta só será encerrada após aprovação. Saldo e agendamentos serão conferidos.")
                .setView(formulario).setNegativeButton("Cancelar", null).setPositiveButton("Enviar pedido", null).show();
        d.getButton(AlertDialog.BUTTON_POSITIVE).setOnClickListener(v -> {
            if (!"ENCERRAR".equals(confirmacao.getText().toString().trim())) {
                confirmacao.setError("Digite ENCERRAR para confirmar.");
                return;
            }

            d.getButton(AlertDialog.BUTTON_POSITIVE).setEnabled(false);
            ApiClient.get(this).solicitar(Collections.singletonMap("tipo", "ENCERRAMENTO_CONTA"))
                    .enqueue(new ApiCallback<JsonObject>() {
                        @Override public void onSuccess(JsonObject body) {
                            if (isFinishing() || isDestroyed()) return;
                            d.dismiss();
                            Ui.mensagemDaApi(SegurancaActivity.this, body, "Pedido enviado para análise.");
                        }

                        @Override public void onError(int code, String message) {
                            if (isFinishing() || isDestroyed()) return;
                            d.getButton(AlertDialog.BUTTON_POSITIVE).setEnabled(true);
                            confirmacao.setError(message);
                        }
                    });
        });
    }

    private static String moedaOu(Long c) { return c != null ? Formatters.moeda(c) : "—"; }

    private void mostrarLimites(PixLimites l) {
        if (l == null) return;
        if (limites == null) limites = l;
        b.tvLimTransacao.setText(moedaOu(l.porTransacao));
        b.tvLimDiario.setText(moedaOu(l.diario));
        b.tvLimNoturno.setText(moedaOu(l.noturno));
        if (l.diario != null && l.diario > 0 && l.disponivel != null) {
            long usado = Math.max(0, l.diario - l.disponivel);
            b.indDiario.setProgress((int) Math.min(1000, usado * 1000 / l.diario));
            b.tvDiarioUso.setText("Disponível hoje: " + Formatters.moeda(l.disponivel));
        }
        String tetos = tetosTexto(l);
        b.tvTetos.setText(tetos);
        b.tvTetos.setVisibility(tetos == null ? View.GONE : View.VISIBLE);
    }

    private static String tetosTexto(PixLimites l) {
        if (l.tetoTransacao == null && l.tetoDiario == null && l.tetoNoturno == null) return null;
        return "Máximos aprovados — por transação: " + moedaOu(l.tetoTransacao)
                + " · diário: " + moedaOu(l.tetoDiario) + " · noturno: " + moedaOu(l.tetoNoturno);
    }

    private static String reais(Long c) {
        return c == null ? "" : String.format(java.util.Locale.US, "%d,%02d", c / 100, c % 100);
    }

    /** Edita os 3 limites e envia PATCH /pix/limites. Só atualiza a tela se a API aceitar. */
    private void ajustarLimites() {
        final DialogLimitesBinding d = DialogLimitesBinding.inflate(getLayoutInflater());
        PixLimites atual = limites != null ? limites : new PixLimites();
        d.etTransacao.setText(reais(atual.porTransacao));
        d.etDiario.setText(reais(atual.diario));
        d.etNoturno.setText(reais(atual.noturno));
        String tetos = tetosTexto(atual);
        if (tetos != null) { d.tvTetos.setText(tetos); d.tvTetos.setVisibility(View.VISIBLE); }

        final androidx.appcompat.app.AlertDialog dialog = new MaterialAlertDialogBuilder(this)
                .setTitle("Ajustar limites Pix")
                .setView(d.getRoot())
                .setNegativeButton("Cancelar", null)
                .setPositiveButton("Salvar", null) // validação abaixo, sem fechar se houver erro
                .show();
        dialog.getButton(androidx.appcompat.app.AlertDialog.BUTTON_POSITIVE).setOnClickListener(v -> {
            long t = Formatters.reaisParaCentavos(d.etTransacao.getText().toString());
            long di = Formatters.reaisParaCentavos(d.etDiario.getText().toString());
            long n = Formatters.reaisParaCentavos(d.etNoturno.getText().toString());
            d.tilTransacao.setError(t <= 0 ? "Valor inválido." : null);
            d.tilDiario.setError(di <= 0 ? "Valor inválido." : null);
            d.tilNoturno.setError(n <= 0 ? "Valor inválido." : null);
            if (t <= 0 || di <= 0 || n <= 0) return;
            if (t > di) { d.tilTransacao.setError("Não pode ser maior que o diário."); return; }
            Map<String, Object> body = new HashMap<>();
            body.put("por_transacao", t);
            body.put("diario", di);
            body.put("noturno", n);
            dialog.dismiss();
            Ui.carregando(b.progress, true);
            ApiClient.get(this).alterarPixLimites(body).enqueue(new ApiCallback<JsonElement>() {
                @Override
                public void onSuccess(JsonElement r) {
                    Ui.mensagemDaApi(SegurancaActivity.this, r, "Limites Pix atualizados.");
                    limites = null;
                    carregar();
                }

                @Override
                public void onError(int code, String message) {
                    Ui.carregando(b.progress, false);
                    Ui.erro(b.tvErro, code == 422 ? "Valor fora dos limites aprovados. " + message : message);
                }
            });
        });
    }

    private void pedirMotivo() {
        final EditText et = new EditText(this);
        et.setHint("Motivo (ex.: perdi o celular)");
        FrameLayout box = new FrameLayout(this);
        int p = Ui.dp(this, 20);
        box.setPadding(p, Ui.dp(this, 8), p, 0);
        box.addView(et);
        new MaterialAlertDialogBuilder(this)
                .setTitle("Bloquear conta")
                .setMessage("Enquanto bloqueada, a conta não faz transferências.")
                .setView(box)
                .setOnCancelListener(d -> set(b.swBloqueio, false))
                .setNegativeButton("Cancelar", (d, w) -> set(b.swBloqueio, false))
                .setPositiveButton("Bloquear", (d, w) -> {
                    String motivo = et.getText().toString().trim();
                    if (motivo.length() < 3) {
                        set(b.swBloqueio, false);
                        Ui.erro(b.tvErro, "Informe o motivo do bloqueio.");
                        return;
                    }
                    Map<String, Object> body = new HashMap<>();
                    body.put("motivo", motivo);
                    Ui.carregando(b.progress, true);
                    ApiClient.get(this).bloquearConta(body).enqueue(resultado("Conta bloqueada", false));
                })
                .show();
    }

    private void confirmarDesbloqueio() {
        new MaterialAlertDialogBuilder(this)
                .setTitle("Solicitar desbloqueio?")
                .setMessage("Sua conta permanece bloqueada enquanto o pedido estiver em análise.")
                .setOnCancelListener(d -> set(b.swBloqueio, true))
                .setNegativeButton("Cancelar", (d, w) -> set(b.swBloqueio, true))
                .setPositiveButton("Enviar pedido", (d, w) -> {
                    set(b.swBloqueio, true);
                    Ui.carregando(b.progress, true);
                    ApiClient.get(this).desbloquearConta().enqueue(resultado("Pedido de desbloqueio enviado", true));
                })
                .show();
    }

    /** valorSeFalhar: estado do switch a restaurar se a API recusar. */
    private ApiCallback<JsonElement> resultado(final String ok, final boolean valorSeFalhar) {
        return new ApiCallback<JsonElement>() {
            @Override
            public void onSuccess(JsonElement r) {
                Ui.mensagemDaApi(SegurancaActivity.this, r, ok);
                carregar();
            }

            @Override
            public void onError(int code, String message) {
                Ui.carregando(b.progress, false);
                set(b.swBloqueio, valorSeFalhar);
                Ui.erro(b.tvErro, message);
            }
        };
    }
}
