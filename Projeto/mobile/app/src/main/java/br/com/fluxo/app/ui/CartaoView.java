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
        return virtual(o) ? "Virtual" : "Físico";
    }

    public static boolean credito(JsonObject o) {
        String m = modalidade(o);
        return m != null && m.toUpperCase(Locale.ROOT).contains("CRED");
    }

    public static boolean virtual(JsonObject o) {
        return o.has("virtual") && o.get("virtual").isJsonObject();
    }

    public static boolean bloqueado(JsonObject o) {
        Boolean b = JsonUtil.bool(o, "bloqueado");
        if (b != null) return b;
        String s = JsonUtil.str(o, "status");
        return s != null && s.toUpperCase(Locale.ROOT).contains("BLOQ");
    }

    public static Boolean comprasOnline(JsonObject o) {
        return JsonUtil.bool(JsonUtil.objeto(o, "fisico"), "permite_compras_online");
    }

    public static Long limite(JsonObject o) { return JsonUtil.num(o, "limite_atual_centavos"); }

    public static String validade(JsonObject o) {
        if (virtual(o)) {
            String expira = JsonUtil.str(o.getAsJsonObject("virtual"), "expira_em");
            if (expira != null) return Formatters.dataHora(expira);
        }
        return JsonUtil.str(o, "validade");
    }

    public static boolean cancelado(JsonObject o) {
        return "CANCELADO".equals(JsonUtil.str(o, "status"));
    }

    public static boolean expirado(JsonObject o) {
        return Boolean.TRUE.equals(JsonUtil.bool(o, "expirado"));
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
        if (expirado(o)) return "Expirado";
        if (bloqueado(o)) return "Bloqueado";
        String s = JsonUtil.str(o, "status");
        return s != null ? Formatters.bonito(s) : "Ativo";
    }

    public static String titulo(JsonObject o) {
        String fim = finalDigitos(o);
        return formato(o) + " · " + nomeModalidade(o) + (fim != null ? " · final " + fim : "");
    }

    public static void bind(ItemCartaoBinding ib, JsonObject o) {
        boolean virt = virtual(o);
        ib.conteudo.setBackgroundResource(virt ? R.drawable.bg_card_virtual
                : credito(o) ? R.drawable.bg_card_credit : R.drawable.bg_card_debit);
        ib.tvTipo.setText(formato(o) + " · " + nomeModalidade(o));
        String fim = finalDigitos(o);
        ib.tvNumero.setText("•••• •••• •••• " + (fim != null ? fim : "••••"));
        ib.tvStatus.setText(status(o));
        String validade = validade(o);
        ib.tvExtra.setText(validade != null ? (virt ? "Expira em " : "Validade ") + validade : "");
    }
}
