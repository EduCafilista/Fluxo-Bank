package br.com.fluxo.app.util;

import java.nio.charset.StandardCharsets;
import java.text.Normalizer;
import java.util.Locale;

/** Monta o "Pix copia e cola" estático (BR Code / EMV) a partir de uma chave real do cliente. */
public final class PixPayload {
    private PixPayload() {}

    public static String gerar(String chave, String nome, String cidade, long centavos, String descricao) {
        String conta = campo("00", "br.gov.bcb.pix") + campo("01", chave);
        if (descricao != null && !descricao.trim().isEmpty()) {
            String d = limpar(descricao, 40, false);
            int max = 99 - conta.length() - 4;
            if (max > 0 && !d.isEmpty()) conta += campo("02", d.length() > max ? d.substring(0, max) : d);
        }
        StringBuilder p = new StringBuilder();
        p.append(campo("00", "01"))
                .append(campo("26", conta))
                .append(campo("52", "0000"))
                .append(campo("53", "986"));
        if (centavos > 0) {
            p.append(campo("54", String.format(Locale.US, "%d.%02d", centavos / 100, centavos % 100)));
        }
        p.append(campo("58", "BR"))
                .append(campo("59", limpar(nome, 25, true)))
                .append(campo("60", limpar(cidade, 15, true)))
                .append(campo("62", campo("05", "***")))
                .append("6304");
        p.append(crc16(p.toString()));
        return p.toString();
    }

    /** Ajusta a chave ao formato exigido no BR Code (telefone com +55, CPF/CNPJ só dígitos). */
    public static String normalizarChave(String tipo, String valor) {
        if (valor == null) return null;
        String t = tipo == null ? "" : tipo.toUpperCase(Locale.ROOT);
        String v = valor.trim();
        if (t.contains("TEL") || t.contains("CEL")) {
            if (v.startsWith("+")) return "+" + v.replaceAll("\\D", "");
            String d = v.replaceAll("\\D", "");
            return d.startsWith("55") && d.length() > 11 ? "+" + d : "+55" + d;
        }
        if (t.contains("CPF") || t.contains("CNPJ")) return v.replaceAll("\\D", "");
        if (t.contains("MAIL")) return v.toLowerCase(Locale.ROOT);
        return v;
    }

    private static String campo(String id, String valor) {
        return id + String.format(Locale.US, "%02d", valor.length()) + valor;
    }

    private static String limpar(String s, int max, boolean maiusculas) {
        String t = s == null ? "" : Normalizer.normalize(s, Normalizer.Form.NFD).replaceAll("\\p{M}", "");
        t = t.replaceAll("[^A-Za-z0-9 .\\-]", "").trim();
        if (maiusculas) t = t.toUpperCase(Locale.ROOT);
        if (t.isEmpty()) t = "FLUXO";
        return t.length() > max ? t.substring(0, max).trim() : t;
    }

    /** CRC16-CCITT (0xFFFF, polinômio 0x1021), como exige o padrão do Banco Central. */
    static String crc16(String s) {
        int crc = 0xFFFF;
        for (byte b : s.getBytes(StandardCharsets.UTF_8)) {
            crc ^= (b & 0xFF) << 8;
            for (int i = 0; i < 8; i++) {
                crc = (crc & 0x8000) != 0 ? (crc << 1) ^ 0x1021 : crc << 1;
                crc &= 0xFFFF;
            }
        }
        return String.format(Locale.US, "%04X", crc);
    }
}
