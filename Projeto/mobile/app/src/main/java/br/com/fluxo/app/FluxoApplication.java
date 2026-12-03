package br.com.fluxo.app;

import android.app.Application;

import br.com.fluxo.app.util.Tema;

/** Aplica o tema salvo antes de abrir qualquer tela (evita "piscar" no tema errado). */
public class FluxoApplication extends Application {
    @Override
    public void onCreate() {
        super.onCreate();
        Tema.aplicar(this);
    }
}
