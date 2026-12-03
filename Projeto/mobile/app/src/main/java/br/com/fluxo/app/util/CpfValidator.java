package br.com.fluxo.app.util;

public final class CpfValidator {
    private CpfValidator() {}

    public static boolean isValid(String cpf) {
        String d = cpf == null ? "" : cpf.replaceAll("\\D", "");
        if (d.length() != 11 || d.matches("(\\d)\\1{10}")) return false;
        return digito(d, 9) == d.charAt(9) - '0' && digito(d, 10) == d.charAt(10) - '0';
    }

    private static int digito(String d, int len) {
        int soma = 0;
        for (int i = 0; i < len; i++) soma += (d.charAt(i) - '0') * (len + 1 - i);
        int r = (soma * 10) % 11;
        return r == 10 ? 0 : r;
    }
}
