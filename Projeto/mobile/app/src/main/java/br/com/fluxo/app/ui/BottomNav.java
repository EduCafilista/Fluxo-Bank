package br.com.fluxo.app.ui;

import android.app.Activity;
import android.content.Intent;
import android.view.View;

import br.com.fluxo.app.databinding.ViewBottomNavBinding;

/** Barra inferior (Início, Extrato, Pix, Cartões, Perfil) compartilhada pelas telas principais. */
public final class BottomNav {
    private BottomNav() {}

    public static final int INICIO = 0, EXTRATO = 1, PIX = 2, CARTOES = 3, PERFIL = 4;

    private static final Class<?>[] DESTINOS = {HomeActivity.class, ExtratoActivity.class,
            PixActivity.class, CartoesActivity.class, PerfilActivity.class};

    public static void setup(final Activity a, ViewBottomNavBinding nav, final int atual) {
        View[] itens = {nav.navInicio, nav.navExtrato, nav.navPix, nav.navCartoes, nav.navPerfil};
        for (int i = 0; i < itens.length; i++) {
            final int idx = i;
            itens[i].setSelected(i == atual);
            itens[i].setOnClickListener(v -> {
                if (a.getClass() == DESTINOS[idx]) return; // já está nesta tela
                Intent it = new Intent(a, DESTINOS[idx]);
                it.addFlags(Intent.FLAG_ACTIVITY_CLEAR_TOP | Intent.FLAG_ACTIVITY_SINGLE_TOP);
                a.startActivity(it);
                a.overridePendingTransition(0, 0);
                // A Home é a raiz; as outras telas não se acumulam na pilha.
                if (!(a instanceof HomeActivity)) a.finish();
            });
        }
    }
}
