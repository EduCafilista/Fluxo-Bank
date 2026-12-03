package br.com.fluxo.app.util;

import android.content.Context;

import androidx.appcompat.app.AppCompatDelegate;

/**
 * Tema claro/escuro no modelo do dark mode do Tailwind:
 * sem escolha salva segue o sistema (prefers-color-scheme); a escolha manual fica salva no aparelho.
 */
public final class Tema {
    private Tema() {}

    public static final String CLARO = "light", ESCURO = "dark", SISTEMA = "system";
    private static final String PREFS = "fluxo_prefs", CHAVE = "tema";

    public static String atual(Context c) {
        return c.getSharedPreferences(PREFS, Context.MODE_PRIVATE).getString(CHAVE, SISTEMA);
    }

    public static void salvarEAplicar(Context c, String tema) {
        if (SISTEMA.equals(tema)) {
            c.getSharedPreferences(PREFS, Context.MODE_PRIVATE).edit().remove(CHAVE).apply();
        } else {
            c.getSharedPreferences(PREFS, Context.MODE_PRIVATE).edit().putString(CHAVE, tema).apply();
        }
        aplicar(c);
    }

    public static void aplicar(Context c) {
        String t = atual(c);
        AppCompatDelegate.setDefaultNightMode(
                ESCURO.equals(t) ? AppCompatDelegate.MODE_NIGHT_YES
                        : CLARO.equals(t) ? AppCompatDelegate.MODE_NIGHT_NO
                        : AppCompatDelegate.MODE_NIGHT_FOLLOW_SYSTEM);
    }

    public static String nome(String t) {
        return ESCURO.equals(t) ? "Escuro" : CLARO.equals(t) ? "Claro" : "Padrão do sistema";
    }
}
