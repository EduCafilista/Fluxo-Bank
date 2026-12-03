package br.com.fluxo.app.ui;

import android.content.Intent;
import android.os.Bundle;

import androidx.appcompat.app.AppCompatActivity;

import com.google.android.material.dialog.MaterialAlertDialogBuilder;
import com.google.gson.JsonElement;
import com.google.gson.JsonObject;

import br.com.fluxo.app.data.ApiCallback;
import br.com.fluxo.app.data.ApiClient;
import br.com.fluxo.app.data.SessionManager;
import br.com.fluxo.app.databinding.ActivityPerfilBinding;
import br.com.fluxo.app.util.JsonUtil;
import br.com.fluxo.app.util.Tema;

public class PerfilActivity extends AppCompatActivity {
    private ActivityPerfilBinding b;
    private JsonObject cliente = new JsonObject();
    private br.com.fluxo.app.databinding.ItemOpcaoBinding temaOpcao;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        b = ActivityPerfilBinding.inflate(getLayoutInflater());
        setContentView(b.getRoot());
        BottomNav.setup(this, b.bottomNav, BottomNav.PERFIL);

        Ui.opcao(b.containerOpcoes, "Dados pessoais", null,
                v -> startActivity(new Intent(this, DadosPessoaisActivity.class)));
        Ui.opcao(b.containerOpcoes, "Segurança e limites", null,
                v -> startActivity(new Intent(this, SegurancaActivity.class)));
        Ui.opcao(b.containerOpcoes, "Solicitações e suporte", "Abertura, alterações e contestações",
                v -> startActivity(new Intent(this, SolicitacoesActivity.class)));
        Ui.opcao(b.containerOpcoes, "Minhas chaves Pix", null,
                v -> startActivity(new Intent(this, ChavesPixActivity.class)));
        Ui.opcao(b.containerOpcoes, "Assinaturas", null,
                v -> startActivity(new Intent(this, AssinaturasActivity.class)));
        Ui.opcao(b.containerOpcoes, "Aviso de viagem", null,
                v -> startActivity(new Intent(this, AvisoViagemActivity.class)));
        temaOpcao = Ui.opcao(b.containerOpcoes, "Tema", Tema.nome(Tema.atual(this)), v -> escolherTema());
        Ui.perigo(Ui.opcao(b.containerOpcoes, "Sair", null, v -> confirmarSaida()));
    }

    @Override
    protected void onResume() {
        super.onResume();
        carregarDados();
    }

    private void carregarDados() {
        Ui.carregando(b.progress, true);
        Ui.erro(b.tvErro, null);
        ApiClient.get(this).eu().enqueue(new ApiCallback<JsonElement>() {
            @Override
            public void onSuccess(JsonElement r) {
                Ui.carregando(b.progress, false);
                cliente = JsonUtil.cliente(r);
                String nome = JsonUtil.str(cliente, "nome", "razao_social");
                b.tvNome.setText(nome != null ? nome : "Cliente Fluxo");
                b.tvIniciais.setText(Ui.iniciais(nome));
                String email = JsonUtil.str(JsonUtil.objeto(r), "email");
                b.tvEmail.setText(email != null ? email : "");
            }

            @Override
            public void onError(int code, String message) {
                Ui.carregando(b.progress, false);
                b.tvNome.setText("Cliente Fluxo");
                Ui.erro(b.tvErro, message);
            }
        });
    }

    /** Claro / Escuro / Sistema — como o seletor de três opções do Tailwind. */
    private void escolherTema() {
        final String[] valores = {Tema.CLARO, Tema.ESCURO, Tema.SISTEMA};
        String[] nomes = {"Claro", "Escuro", "Padrão do sistema"};
        String atual = Tema.atual(this);
        int marcado = 2;
        for (int i = 0; i < valores.length; i++) if (valores[i].equals(atual)) marcado = i;
        new MaterialAlertDialogBuilder(this)
                .setTitle("Tema do app")
                .setSingleChoiceItems(nomes, marcado, (d, which) -> {
                    d.dismiss();
                    temaOpcao.tvSubtitulo.setText(Tema.nome(valores[which]));
                    Tema.salvarEAplicar(this, valores[which]); // a tela é recriada no novo tema
                })
                .setNegativeButton("Cancelar", null)
                .show();
    }

    private void confirmarSaida() {
        new MaterialAlertDialogBuilder(this)
                .setTitle("Sair da conta?")
                .setNegativeButton("Cancelar", null)
                .setPositiveButton("Sair", (d, w) -> sair())
                .show();
    }

    private void sair() {
        Ui.carregando(b.progress, true);
        ApiClient.get(this).logout().enqueue(new ApiCallback<JsonObject>() {
            @Override public void onSuccess(JsonObject body) { encerrarSessaoLocal(); }
            @Override public void onError(int code, String message) { encerrarSessaoLocal(); }
        });
    }

    private void encerrarSessaoLocal() {
        new SessionManager(this).clear();
        Intent i = new Intent(this, LoginActivity.class);
        i.addFlags(Intent.FLAG_ACTIVITY_NEW_TASK | Intent.FLAG_ACTIVITY_CLEAR_TASK);
        startActivity(i);
        finish();
    }
}
