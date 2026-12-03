package br.com.fluxo.app.ui;

import android.os.Bundle;
import android.view.View;

import androidx.appcompat.app.AppCompatActivity;

import com.google.gson.JsonElement;
import com.google.gson.JsonObject;

import java.util.HashMap;
import java.util.HashSet;
import java.util.Locale;
import java.util.Map;
import java.util.Set;

import br.com.fluxo.app.data.ApiCallback;
import br.com.fluxo.app.data.ApiClient;
import br.com.fluxo.app.databinding.ActivityDadosPessoaisBinding;
import br.com.fluxo.app.util.Formatters;
import br.com.fluxo.app.util.JsonUtil;

/** Mostra todos os dados cadastrais que GET /eu devolve (cliente e contas). */
public class DadosPessoaisActivity extends AppCompatActivity {
    private static final Map<String, String> ROTULOS = new HashMap<>();
    private static final Set<String> OCULTOS = new HashSet<>();
    static {
        String[][] r = {
                {"nome", "Nome"}, {"razao_social", "Razão social"}, {"nome_social", "Nome social"},
                {"email", "E-mail"}, {"cpf", "CPF"}, {"cpf_mascarado", "CPF"}, {"cnpj", "CNPJ"},
                {"cnpj_mascarado", "CNPJ"}, {"documento", "Documento"}, {"telefone", "Telefone"},
                {"celular", "Celular"}, {"telefone_mascarado", "Telefone"}, {"data_nascimento", "Nascimento"},
                {"tipo_cliente", "Tipo de cliente"}, {"status_kyc", "Análise cadastral"}, {"kyc_status", "Análise cadastral"},
                {"dois_fatores_ativo", "Verificação em duas etapas"}, {"perfil", "Perfil"},
                {"endereco", "Endereço"}, {"cep", "CEP"}, {"cidade", "Cidade"}, {"uf", "UF"}, {"estado", "Estado"},
                {"renda_mensal_centavos", "Renda mensal"}, {"profissao", "Profissão"},
        };
        for (String[] p : r) ROTULOS.put(p[0], p[1]);
        for (String k : new String[]{"id", "created_at", "updated_at", "deleted_at", "password", "senha",
                "remember_token", "token", "email_verified_at", "usuario_id", "cliente_id"}) OCULTOS.add(k);
    }

    private ActivityDadosPessoaisBinding b;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        b = ActivityDadosPessoaisBinding.inflate(getLayoutInflater());
        setContentView(b.getRoot());
        BottomNav.setup(this, b.bottomNav, BottomNav.PERFIL);
        carregar();
    }

    private void carregar() {
        Ui.carregando(b.progress, true);
        Ui.erro(b.tvErro, null);
        ApiClient.get(this).eu().enqueue(new ApiCallback<JsonElement>() {
            @Override
            public void onSuccess(JsonElement r) {
                Ui.carregando(b.progress, false);
                b.containerDados.removeAllViews();
                b.containerContas.removeAllViews();
                JsonObject root = r != null && r.isJsonObject() ? r.getAsJsonObject() : new JsonObject();
                JsonObject cli = JsonUtil.cliente(r);

                // Nome e e-mail primeiro, depois o restante
                adicionar("nome", JsonUtil.str(cli, "nome", "razao_social"));
                adicionar("email", JsonUtil.str(cli, "email"));
                for (Map.Entry<String, JsonElement> e : cli.entrySet()) {
                    String k = e.getKey();
                    if (k.equals("nome") || k.equals("razao_social") || k.equals("email")) continue;
                    if (e.getValue().isJsonObject()) { // ex.: endereco { rua, numero, ... }
                        for (Map.Entry<String, JsonElement> s : e.getValue().getAsJsonObject().entrySet()) {
                            if (s.getValue().isJsonPrimitive()) adicionar(s.getKey(), s.getValue().getAsString());
                        }
                    } else if (e.getValue().isJsonPrimitive()) {
                        adicionar(k, e.getValue().getAsString());
                    }
                }
                if (cli != root) adicionar("perfil", JsonUtil.str(root, "perfil"));
                if (b.containerDados.getChildCount() == 0) Ui.linha(b.containerDados, "Dados", "Nenhum dado retornado.");

                int n = 0;
                for (JsonElement e : JsonUtil.findArray(root.has("contas") ? root.get("contas") : new JsonObject())) {
                    if (!e.isJsonObject()) continue;
                    JsonObject c = e.getAsJsonObject();
                    String num = JsonUtil.str(c, "numero", "id");
                    String tipo = Formatters.bonito(JsonUtil.str(c, "tipo_conta", "tipo"));
                    String st = Formatters.bonito(JsonUtil.str(c, "status"));
                    Ui.linha(b.containerContas, "Conta " + (num != null ? num : ""),
                            (tipo != null ? tipo : "Conta") + (st != null ? " · " + st : ""));
                    n++;
                }
                b.tvSecaoContas.setVisibility(n > 0 ? View.VISIBLE : View.GONE);
            }

            @Override
            public void onError(int code, String message) {
                Ui.carregando(b.progress, false);
                Ui.erro(b.tvErro, message);
            }
        });
    }

    private void adicionar(String chave, String valor) {
        if (valor == null || valor.trim().isEmpty()) return;
        String k = chave.toLowerCase(Locale.ROOT);
        if (OCULTOS.contains(k) || k.endsWith("_id")) return;
        String rotulo = ROTULOS.containsKey(k) ? ROTULOS.get(k) : Formatters.bonito(k);
        String v = valor;
        if (v.equalsIgnoreCase("true") || (k.endsWith("_ativo") && v.equals("1"))) v = "Sim";
        else if (v.equalsIgnoreCase("false") || (k.endsWith("_ativo") && v.equals("0"))) v = "Não";
        else if (k.endsWith("_centavos")) { try { v = Formatters.moeda(Long.parseLong(v)); } catch (Exception ignored) { } }
        else if (v.matches("\\d{4}-\\d{2}-\\d{2}.*")) v = Formatters.dataHora(v);
        else if (k.contains("status") || k.contains("tipo") || k.equals("perfil")) v = Formatters.bonito(v);
        // evita duplicar (ex.: cpf e cpf_mascarado)
        for (int i = 0; i < b.containerDados.getChildCount(); i++) {
            android.view.View row = b.containerDados.getChildAt(i);
            android.widget.TextView t = row.findViewById(br.com.fluxo.app.R.id.tvRotulo);
            if (t != null && t.getText().toString().equals(rotulo)) return;
        }
        Ui.linha(b.containerDados, rotulo, v);
    }
}
