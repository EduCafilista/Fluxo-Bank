package br.com.fluxo.app.util;

public final class CnpjValidator {
    private CnpjValidator() {}

    public static boolean isValid(String valor) {
        if (valor == null || !valor.matches("[0-9./-]+")) return false;
        String cnpj = valor.replaceAll("\\D", "");
        if (cnpj.length() != 14 || cnpj.matches("([0-9])\\1{13}")) return false;
        return digito(cnpj, 12) == cnpj.charAt(12) - '0' && digito(cnpj, 13) == cnpj.charAt(13) - '0';
    }

    private static int digito(String cnpj, int tamanho) {
        int soma = 0;
        int peso = 2;
        for (int i = tamanho - 1; i >= 0; i--) {
            soma += (cnpj.charAt(i) - '0') * peso;
            peso = peso == 9 ? 2 : peso + 1;
        }
        int resto = soma % 11;
        return resto < 2 ? 0 : 11 - resto;
    }
}
