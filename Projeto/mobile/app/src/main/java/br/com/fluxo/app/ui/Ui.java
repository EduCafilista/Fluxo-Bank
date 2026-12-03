package br.com.fluxo.app.ui;

import android.content.Context;
import android.text.Editable;
import android.text.InputFilter;
import android.text.TextWatcher;
import android.view.LayoutInflater;
import android.view.View;
import android.widget.EditText;
import android.widget.LinearLayout;
import android.widget.TextView;
import android.widget.Toast;

import androidx.core.content.ContextCompat;

import com.google.android.material.dialog.MaterialAlertDialogBuilder;
import com.google.android.material.textfield.TextInputEditText;
import com.google.android.material.textfield.TextInputLayout;
import com.google.gson.JsonElement;
import com.google.gson.JsonObject;

import br.com.fluxo.app.R;
import br.com.fluxo.app.databinding.ItemLinhaBinding;
import br.com.fluxo.app.databinding.ItemOpcaoBinding;
import br.com.fluxo.app.util.JsonUtil;

/** Pequenos utilitários de interface usados por várias telas. */
public final class Ui {
    private Ui() {}

    /** Para recursos que existem no design mas ainda não têm endpoint na API: avisa e não altera nada. */
    public static void naoDisponivel(Context c, String recurso) {
        new MaterialAlertDialogBuilder(c)
                .setTitle(recurso)
                .setMessage("Esta função ainda não está disponível na API do Fluxo. Nada foi alterado na sua conta.")
                .setPositiveButton("Entendi", null)
                .show();
    }

    public static void toast(Context c, String msg) {
        Toast.makeText(c, msg, Toast.LENGTH_SHORT).show();
    }

    public static void mensagemDaApi(Context c, JsonElement corpo, String padrao) {
        String mensagem = JsonUtil.str(JsonUtil.objeto(corpo), "mensagem");
        JsonObject pedido = JsonUtil.objeto(corpo, "solicitacao", "chamado");
        Long protocolo = JsonUtil.num(pedido, "id");
        if (protocolo == null) {
            toast(c, mensagem != null ? mensagem : padrao);
        } else {
            new MaterialAlertDialogBuilder(c).setTitle("Protocolo #" + protocolo)
                    .setMessage((mensagem != null ? mensagem : padrao) + "\nAcompanhe o atendimento em Solicitações e suporte.")
                    .setPositiveButton("Entendi", null).show();
        }
    }

    public static LinearLayout formulario(Context c) {
        LinearLayout campos = new LinearLayout(c);
        campos.setOrientation(LinearLayout.VERTICAL);
        int espaco = dp(c, 24);
        campos.setPadding(espaco, dp(c, 12), espaco, 0);
        return campos;
    }

    public static EditText campo(LinearLayout formulario, String rotulo, int tipo, int maximo) {
        Context c = formulario.getContext();
        TextInputLayout layout = new TextInputLayout(c, null, com.google.android.material.R.attr.textInputOutlinedStyle);
        layout.setHint(rotulo);
        TextInputEditText entrada = new TextInputEditText(layout.getContext());
        entrada.setInputType(tipo);
        entrada.setFilters(new InputFilter[]{new InputFilter.LengthFilter(maximo)});
        layout.addView(entrada, new LinearLayout.LayoutParams(-1, -2));
        LinearLayout.LayoutParams props = new LinearLayout.LayoutParams(-1, -2);
        props.bottomMargin = dp(c, 10);
        formulario.addView(layout, props);
        return entrada;
    }

    public static void carregando(View progress, boolean on) {
        progress.setVisibility(on ? View.VISIBLE : View.GONE);
    }

    public static void erro(TextView tv, String msg) {
        if (msg == null) {
            tv.setVisibility(View.GONE);
        } else {
            tv.setText(msg);
            tv.setVisibility(View.VISIBLE);
        }
    }

    /** Adiciona uma linha "Rótulo / Valor" (ignora valores vazios). */
    public static void linha(LinearLayout container, String rotulo, String valor) {
        if (valor == null || valor.trim().isEmpty()) return;
        ItemLinhaBinding lb = ItemLinhaBinding.inflate(LayoutInflater.from(container.getContext()), container, false);
        lb.tvRotulo.setText(rotulo);
        lb.tvValor.setText(valor);
        container.addView(lb.getRoot());
    }

    /** Adiciona um item de menu (cartão com título e seta). */
    public static ItemOpcaoBinding opcao(LinearLayout container, String titulo, String subtitulo,
                                         View.OnClickListener onClick) {
        ItemOpcaoBinding ob = ItemOpcaoBinding.inflate(LayoutInflater.from(container.getContext()), container, false);
        ob.tvTitulo.setText(titulo);
        if (subtitulo != null) {
            ob.tvSubtitulo.setText(subtitulo);
            ob.tvSubtitulo.setVisibility(View.VISIBLE);
        }
        if (onClick != null) ob.cardRoot.setOnClickListener(onClick);
        container.addView(ob.getRoot());
        return ob;
    }

    public static void perigo(ItemOpcaoBinding ob) {
        ob.tvTitulo.setTextColor(ContextCompat.getColor(ob.getRoot().getContext(), R.color.fluxo_debit));
    }

    public static void aoMudar(EditText et, final Runnable r) {
        et.addTextChangedListener(new TextWatcher() {
            @Override public void beforeTextChanged(CharSequence s, int a, int b, int c) { }
            @Override public void onTextChanged(CharSequence s, int a, int b, int c) { }
            @Override public void afterTextChanged(Editable s) { r.run(); }
        });
    }

    public static int dp(Context c, int v) {
        return Math.round(v * c.getResources().getDisplayMetrics().density);
    }

    public static String primeiroNome(String nome) {
        if (nome == null || nome.trim().isEmpty()) return null;
        return nome.trim().split("\\s+")[0];
    }

    public static String iniciais(String nome) {
        if (nome == null || nome.trim().isEmpty()) return "··";
        String[] p = nome.trim().split("\\s+");
        String s = p[0].substring(0, 1);
        if (p.length > 1) s += p[p.length - 1].substring(0, 1);
        return s.toUpperCase();
    }
}
