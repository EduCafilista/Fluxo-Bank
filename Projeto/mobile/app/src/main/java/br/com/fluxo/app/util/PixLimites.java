package br.com.fluxo.app.util;

import com.google.gson.JsonElement;
import com.google.gson.JsonObject;

/** Limites Pix vindos de GET /pix/limites, lidos de forma tolerante. Valores em centavos (null = não informado). */
public final class PixLimites {
    public Long porTransacao, diario, noturno, disponivel;
    public Long tetoTransacao, tetoDiario, tetoNoturno;

    private static final String[] K_TRANSACAO = {"por_transacao", "limite_por_transacao_centavos", "por_transacao_centavos"};
    private static final String[] K_DIARIO = {"diario", "limite_diario_centavos", "diario_centavos"};
    private static final String[] K_NOTURNO = {"noturno", "limite_noturno_centavos", "noturno_centavos"};

    public static PixLimites de(JsonElement r) {
        PixLimites l = new PixLimites();
        JsonObject root = r != null && r.isJsonObject() ? r.getAsJsonObject() : new JsonObject();
        JsonObject o = JsonUtil.objeto(r, "limites", "limites_pix", "data");
        l.porTransacao = valor(o, K_TRANSACAO);
        l.diario = valor(o, K_DIARIO);
        l.noturno = valor(o, K_NOTURNO);
        l.disponivel = JsonUtil.num(o, "disponivel_centavos", "disponivel_hoje_centavos", "disponivel");
        if (l.disponivel == null) l.disponivel = JsonUtil.num(root, "disponivel_centavos", "disponivel_hoje_centavos", "disponivel");

        JsonObject tetos = JsonUtil.objeto(root, "tetos", "tetos_aprovados", "maximos");
        if (tetos == root) tetos = JsonUtil.objeto(o, "tetos", "tetos_aprovados", "maximos");
        if (tetos != root && tetos != o) {
            l.tetoTransacao = valor(tetos, K_TRANSACAO);
            l.tetoDiario = valor(tetos, K_DIARIO);
            l.tetoNoturno = valor(tetos, K_NOTURNO);
        }
        // Formato alternativo: {"por_transacao": {"limite": .., "teto": ..}}
        if (l.tetoTransacao == null) l.tetoTransacao = teto(o, K_TRANSACAO);
        if (l.tetoDiario == null) l.tetoDiario = teto(o, K_DIARIO);
        if (l.tetoNoturno == null) l.tetoNoturno = teto(o, K_NOTURNO);
        return l;
    }

    private static Long valor(JsonObject o, String[] keys) {
        Long v = JsonUtil.num(o, keys);
        if (v != null) return v;
        for (String k : keys) {
            if (o.has(k) && o.get(k).isJsonObject()) {
                Long s = JsonUtil.num(o.getAsJsonObject(k), "limite_centavos", "limite", "valor", "atual", "centavos");
                if (s != null) return s;
            }
        }
        return null;
    }

    private static Long teto(JsonObject o, String[] keys) {
        for (String k : keys) {
            if (o.has(k) && o.get(k).isJsonObject()) {
                Long s = JsonUtil.num(o.getAsJsonObject(k), "teto_centavos", "teto", "maximo", "max");
                if (s != null) return s;
            }
        }
        return null;
    }
}
