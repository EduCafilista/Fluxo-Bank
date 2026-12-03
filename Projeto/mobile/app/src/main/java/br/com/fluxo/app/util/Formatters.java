package br.com.fluxo.app.util;

import java.text.NumberFormat;
import java.text.ParseException;
import java.text.SimpleDateFormat;
import java.util.Calendar;
import java.util.Date;
import java.util.Locale;

public final class Formatters {
    private Formatters() {}

    private static final Locale BR = new Locale("pt", "BR");
    private static final String[] MESES = {"jan", "fev", "mar", "abr", "mai", "jun",
            "jul", "ago", "set", "out", "nov", "dez"};

    /** 123456 -> "R$ 1.234,56" */
    public static String moeda(long centavos) {
        NumberFormat nf = NumberFormat.getCurrencyInstance(BR);
        return nf.format(centavos / 100.0);
    }

    /** "25/12/1990" -> "1990-12-25"; devolve null se inválida. */
    public static String dataParaIso(String ddMMyyyy) {
        try {
            SimpleDateFormat in = new SimpleDateFormat("dd/MM/yyyy", Locale.US);
            in.setLenient(false);
            Date d = in.parse(ddMMyyyy);
            if (d == null || d.after(new Date())) return null;
            return new SimpleDateFormat("yyyy-MM-dd", Locale.US).format(d);
        } catch (ParseException e) {
            return null;
        }
    }

    /** "2026-11-23T14:05:00.000000Z" -> "23/11/2026 · 14:05" (sem converter fuso). */
    public static String dataHora(String iso) {
        if (iso == null || iso.length() < 10) return "";
        String[] p = iso.substring(0, 10).split("-");
        if (p.length != 3) return iso;
        String out = p[2] + "/" + p[1] + "/" + p[0];
        String h = hora(iso);
        return h.isEmpty() ? out : out + " · " + h;
    }

    /** "2026-11-23T14:05..." -> "14:05" (ou "" se não houver hora). */
    public static String hora(String iso) {
        if (iso != null && iso.length() >= 16 && (iso.charAt(10) == 'T' || iso.charAt(10) == ' ')) {
            return iso.substring(11, 16);
        }
        return "";
    }

    /** "Hoje", "Ontem", "29 set" ou "29 set 2025". */
    public static String dataRelativa(String iso) {
        if (iso == null || iso.length() < 10) return "";
        try {
            int ano = Integer.parseInt(iso.substring(0, 4));
            int mes = Integer.parseInt(iso.substring(5, 7));
            int dia = Integer.parseInt(iso.substring(8, 10));
            Calendar hoje = Calendar.getInstance();
            Calendar h0 = Calendar.getInstance();
            h0.clear();
            h0.set(hoje.get(Calendar.YEAR), hoje.get(Calendar.MONTH), hoje.get(Calendar.DAY_OF_MONTH));
            Calendar c = Calendar.getInstance();
            c.clear();
            c.set(ano, mes - 1, dia);
            long dias = Math.round((h0.getTimeInMillis() - c.getTimeInMillis()) / 86400000.0);
            if (dias == 0) return "Hoje";
            if (dias == 1) return "Ontem";
            String s = dia + " " + MESES[mes - 1];
            if (ano != hoje.get(Calendar.YEAR)) s += " " + ano;
            return s;
        } catch (Exception e) {
            return dataHora(iso);
        }
    }

    /** Data/hora atual do aparelho: "23/11/2026 · 20:30". */
    public static String agora() {
        return new SimpleDateFormat("dd/MM/yyyy · HH:mm", BR).format(new Date());
    }

    /** "25,50" / "1.234,56" -> centavos; devolve -1 se inválido ou <= 0. */
    public static long reaisParaCentavos(String texto) {
        try {
            String s = texto.trim().replace("R$", "").replace(" ", "");
            if (s.contains(",")) s = s.replace(".", "").replace(",", ".");
            java.math.BigDecimal v = new java.math.BigDecimal(s)
                    .setScale(2, java.math.RoundingMode.UNNECESSARY);
            long c = v.movePointRight(2).longValueExact();
            return c > 0 ? c : -1;
        } catch (Exception e) {
            return -1;
        }
    }

    /** "CONTA_CORRENTE" -> "Conta corrente". */
    public static String bonito(String s) {
        if (s == null || s.trim().isEmpty()) return s;
        String t = s.trim().replace('_', ' ').toLowerCase(BR);
        return Character.toUpperCase(t.charAt(0)) + t.substring(1);
    }
}
