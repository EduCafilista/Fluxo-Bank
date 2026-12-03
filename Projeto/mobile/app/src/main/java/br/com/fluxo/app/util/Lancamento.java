package br.com.fluxo.app.util;

import com.google.gson.JsonObject;

import java.util.Locale;

/** Um lançamento do extrato, lido de forma tolerante do JSON da API. */
public final class Lancamento {
    public final String descricao;
    public final String dataIso;
    public final String categoria;
    public final long valorAbs;
    public final boolean debito;
    private final String texto; // tudo em maiúsculas, para filtros

    private Lancamento(String descricao, String dataIso, String categoria, long valorAbs, boolean debito, String texto) {
        this.descricao = descricao;
        this.dataIso = dataIso;
        this.categoria = categoria;
        this.valorAbs = valorAbs;
        this.debito = debito;
        this.texto = texto;
    }

    public static Lancamento de(JsonObject o) {
        String desc = JsonUtil.str(o, "descricao", "historico", "titulo", "categoria", "tipo");
        String data = JsonUtil.str(o, "created_at", "data_hora", "data", "criado_em", "data_lancamento");
        Long valor = JsonUtil.num(o, "valor_centavos", "valor");
        String tipo = JsonUtil.str(o, "tipo", "natureza", "sentido", "tipo_lancamento");
        String cat = JsonUtil.str(o, "categoria", "tipo_transacao", "subtipo", "origem");

        boolean deb = tipo != null && tipo.toUpperCase(Locale.ROOT).contains("DEB");
        boolean cred = tipo != null && tipo.toUpperCase(Locale.ROOT).contains("CRED");
        long v = valor == null ? 0 : valor;
        if (!deb && !cred) deb = v < 0;

        String texto = ((desc == null ? "" : desc) + " " + (tipo == null ? "" : tipo) + " "
                + (cat == null ? "" : cat)).toUpperCase(Locale.ROOT);
        return new Lancamento(desc != null ? desc : "Movimentação", data,
                cat != null ? Formatters.bonito(cat) : (deb ? "Saída" : "Entrada"),
                Math.abs(v), deb, texto);
    }

    public boolean contem(String... termos) {
        for (String t : termos) if (texto.contains(t)) return true;
        return false;
    }

    public boolean isPix() { return contem("PIX", "TRANSF"); }

    public boolean isAssinatura() { return contem("ASSINATURA", "STREAMING", "MENSALIDADE", "RECORRENTE"); }
}
