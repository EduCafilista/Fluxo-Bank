package br.com.fluxo.app.ui;

import android.content.Intent;
import android.os.Bundle;

import androidx.activity.OnBackPressedCallback;
import androidx.appcompat.app.AppCompatActivity;

import com.google.gson.JsonElement;
import com.google.gson.JsonObject;
import com.google.gson.JsonParser;

import br.com.fluxo.app.databinding.ActivityComprovanteBinding;
import br.com.fluxo.app.util.Formatters;
import br.com.fluxo.app.util.JsonUtil;

/** Comprovante montado com a resposta da API da transferência. */
public class ComprovanteActivity extends AppCompatActivity {
    public static final String EXTRA_RESPOSTA = "resposta";
    public static final String EXTRA_CENTAVOS = "centavos";
    public static final String EXTRA_DESTINO = "destino";
    public static final String EXTRA_TIPO = "tipo";
    public static final String EXTRA_DESCRICAO = "descricao";

    private ActivityComprovanteBinding b;
    private final StringBuilder texto = new StringBuilder("Comprovante Fluxo\n");

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        b = ActivityComprovanteBinding.inflate(getLayoutInflater());
        setContentView(b.getRoot());

        Intent in = getIntent();
        JsonObject t;
        try {
            JsonElement r = JsonParser.parseString(in.getStringExtra(EXTRA_RESPOSTA));
            t = JsonUtil.objeto(r, "transferencia", "transacao", "comprovante", "data");
        } catch (Exception e) {
            t = new JsonObject();
        }

        Long valorApi = JsonUtil.num(t, "valor_centavos");
        long centavos = valorApi != null ? valorApi : in.getLongExtra(EXTRA_CENTAVOS, 0);
        b.tvValor.setText(Formatters.moeda(centavos));
        texto.append("Valor: ").append(Formatters.moeda(centavos)).append('\n');

        String destinatario = JsonUtil.str(t, "destinatario_nome", "nome_destinatario", "favorecido");
        if (destinatario == null) {
            JsonObject d = JsonUtil.objeto(t, "destinatario", "destino", "conta_destino");
            if (d != t) destinatario = JsonUtil.str(d, "nome", "titular", "razao_social");
        }
        String data = JsonUtil.str(t, "created_at", "data_hora", "criado_em", "realizada_em");

        add("Destinatário", destinatario);
        add("Destino", in.getStringExtra(EXTRA_DESTINO));
        add("Data / hora", data != null ? Formatters.dataHora(data) : Formatters.agora());
        add("Instituição", JsonUtil.str(t, "instituicao", "banco"));
        add("Identificador", JsonUtil.str(t, "end_to_end_id", "e2e_id", "e2e",
                "codigo_autenticacao", "autenticacao", "codigo", "id"));
        add("Tipo", in.getStringExtra(EXTRA_TIPO));
        add("Descrição", in.getStringExtra(EXTRA_DESCRICAO));

        b.btnCompartilhar.setOnClickListener(v -> {
            Intent s = new Intent(Intent.ACTION_SEND);
            s.setType("text/plain");
            s.putExtra(Intent.EXTRA_TEXT, texto.toString().trim());
            startActivity(Intent.createChooser(s, "Compartilhar comprovante"));
        });
        b.btnInicio.setOnClickListener(v -> irInicio());
        getOnBackPressedDispatcher().addCallback(this, new OnBackPressedCallback(true) {
            @Override public void handleOnBackPressed() { irInicio(); }
        });
    }

    private void add(String rotulo, String valor) {
        if (valor == null || valor.trim().isEmpty()) return;
        Ui.linha(b.containerDados, rotulo, valor);
        texto.append(rotulo).append(": ").append(valor).append('\n');
    }

    private void irInicio() {
        Intent i = new Intent(this, HomeActivity.class);
        i.addFlags(Intent.FLAG_ACTIVITY_CLEAR_TOP | Intent.FLAG_ACTIVITY_SINGLE_TOP);
        startActivity(i);
        finish();
    }
}
