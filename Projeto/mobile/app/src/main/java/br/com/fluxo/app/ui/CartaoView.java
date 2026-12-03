package br.com.fluxo.app.ui;

import com.google.gson.JsonObject;

import java.util.Locale;

import br.com.fluxo.app.R;
import br.com.fluxo.app.databinding.ItemCartaoBinding;
import br.com.fluxo.app.util.Formatters;
import br.com.fluxo.app.util.JsonUtil;

/** Leitura dos campos de um cartão vindo da API e desenho do cartão visual. */
public final class CartaoView {
    private CartaoView() {}

    public static Long id(JsonObject o) { return JsonUtil.num(o, "id"); }

    public static String modalidade(JsonObject o) { return JsonUtil.str(o, "modalidade"); }

    public static String formato(JsonObject o) {
        return JsonUtil.str(o, "formato", "tipo_cartao", "natureza", "categoria", "tipo");
    }

    public static boolean credito(JsonObject o) {
        String m = modalidade(o);
        return m != null && m.toUpperCase(Locale.ROOT).contains("CRED");
    }

    public static boolean virtual(JsonObject o) {
        Boolean v = JsonUtil.bool(o, "virtual");
        if (v != null) return v;
        String f = formato(o);
        return f != null && f.toUpperCase(Locale.ROOT).contains("VIRT");
    }

    public static boolean bloqueado(JsonObject o) {
        Boolean b = JsonUtil.bool(o, "bloqueado");
        if (b != null) return b;
        String s = JsonUtil.str(o, "status");
        return s != null && s.toUpperCase(Locale.ROOT).contains("BLOQ");
    }

    public static Boolean comprasOnline(JsonObject o) {
        return JsonUtil.bool(o, "compras_online", "compras_online_habilitadas", "permite_compras_online");
    }

    public static Long limite(JsonObject o) { return JsonUtil.num(o, "limite_centavos", "limite"); }

    public static Long disponivel(JsonObject o) {
        return JsonUtil.num(o, "limite_disponivel_centavos", "disponivel_centavos", "limite_disponivel");
    }

    public static String validade(JsonObject o) {
        return JsonUtil.str(o, "validade", "data_validade", "vencimento", "expira_em");
    }

    public static String finalDigitos(JsonObject o) {
        String f = JsonUtil.str(o, "final", "ultimos_digitos", "numero_mascarado", "numero");
        if (f == null) return null;
        String d = f.replaceAll("\\D", "");
        if (d.length() >= 4) return d.substring(d.length() - 4);
        return f.length() > 4 ? f.substring(f.length() - 4) : f;
    }

    public static String nomeModalidade(JsonObject o) {
        String m = modalidade(o);
        if (credito(o)) return "Crédito";
        if (m != null && m.toUpperCase(Locale.ROOT).contains("DEB")) return "Débito";
        return m != null ? Formatters.bonito(m) : "Cartão";
    }

    public static String status(JsonObject o) {
        if (bloqueado(o)) return "Bloqueado";
        String s = JsonUtil.str(o, "status");
        return s != null ? Formatters.bonito(s) : "Ativo";
    }

    public static String titulo(JsonObject o) {
        String fim = finalDigitos(o);
        return nomeModalidade(o) + (fim != null ? " final " + fim : "");
    }

    public static void bind(ItemCartaoBinding ib, JsonObject o) {
        boolean virt = virtual(o);
        ib.conteudo.setBackgroundResource(virt ? R.drawable.bg_card_virtual
                : credito(o) ? R.drawable.bg_card_credit : R.drawable.bg_card_debit);
        ib.tvTipo.setText((virt ? "Virtual · " : "") + nomeModalidade(o));
        String fim = finalDigitos(o);
        ib.tvNumero.setText("•••• •••• •••• " + (fim != null ? fim : "••••"));
        ib.tvStatus.setText(status(o));
        ib.tvExtra.setText(validade(o) != null ? "Validade ••/••" : "");
    }
}
