package br.com.fluxo.app.ui;

import androidx.lifecycle.LiveData;
import androidx.lifecycle.MutableLiveData;
import androidx.lifecycle.ViewModel;

import com.google.gson.JsonObject;

import java.util.Collections;
import java.util.HashMap;
import java.util.Map;
import java.util.function.Consumer;

import br.com.fluxo.app.data.ApiCallback;
import br.com.fluxo.app.data.ApiService;
import br.com.fluxo.app.util.JsonUtil;
import retrofit2.Call;

public final class RecuperacaoSenhaViewModel extends ViewModel {
    enum Etapa { SOLICITACAO, CODIGO, NOVA_SENHA, CONCLUIDA }

    static final class Estado {
        final Etapa etapa;
        final boolean carregando;
        final String mensagem;
        final String erro;

        Estado(Etapa etapa, boolean carregando, String mensagem, String erro) {
            this.etapa = etapa;
            this.carregando = carregando;
            this.mensagem = mensagem;
            this.erro = erro;
        }
    }

    private final MutableLiveData<Estado> estado =
            new MutableLiveData<>(new Estado(Etapa.SOLICITACAO, false, null, null));
    private Call<JsonObject> pendente;
    private String identificadorValidado;
    private String tokenRedefinicao;

    LiveData<Estado> estado() {
        return estado;
    }

    void alternarSolicitacaoECodigo() {
        if (pendente != null) return;
        Etapa etapa = estado.getValue().etapa;
        publicar(etapa == Etapa.CODIGO ? Etapa.SOLICITACAO : Etapa.CODIGO, null, null);
    }

    void solicitar(ApiService api, String identificador) {
        Call<JsonObject> chamada = api.solicitarRecuperacao(Collections.singletonMap("identificador", identificador));
        executar(chamada, resposta -> publicar(Etapa.CODIGO, JsonUtil.str(resposta, "mensagem"), null));
    }

    void validarCodigo(ApiService api, String identificador, String codigo) {
        Map<String, String> dados = new HashMap<>();
        dados.put("identificador", identificador);
        dados.put("codigo", codigo);
        executar(api.validarCodigoRecuperacao(dados), resposta -> {
            String token = JsonUtil.str(resposta, "token_redefinicao");
            if (token == null) {
                publicar(Etapa.CODIGO, null, "A API não retornou a autorização. Solicite um novo código ao suporte.");
                return;
            }
            identificadorValidado = identificador;
            tokenRedefinicao = token;
            publicar(Etapa.NOVA_SENHA, null, null);
        });
    }

    void redefinir(ApiService api, String senha, String confirmacao) {
        Map<String, String> dados = new HashMap<>();
        dados.put("identificador", identificadorValidado);
        dados.put("token_redefinicao", tokenRedefinicao);
        dados.put("password", senha);
        dados.put("password_confirmation", confirmacao);
        executar(api.redefinirSenha(dados), resposta -> {
            limparAutorizacao();
            publicar(Etapa.CONCLUIDA, null, null);
        });
    }

    private void executar(Call<JsonObject> chamada, Consumer<JsonObject> sucesso) {
        if (pendente != null) return;
        Estado atual = estado.getValue();
        pendente = chamada;
        estado.setValue(new Estado(atual.etapa, true, atual.mensagem, null));
        chamada.enqueue(new ApiCallback<JsonObject>() {
            @Override public void onSuccess(JsonObject resposta) {
                if (pendente != chamada) return;
                pendente = null;
                sucesso.accept(resposta);
            }

            @Override public void onError(int codigo, String mensagem) {
                if (pendente != chamada) return;
                pendente = null;
                if (codigo == 401 && atual.etapa == Etapa.NOVA_SENHA) {
                    limparAutorizacao();
                    publicar(Etapa.CODIGO, null, "A autorização expirou ou já foi usada. Solicite um novo código ao suporte.");
                    return;
                }
                publicar(atual.etapa, atual.mensagem, mensagem);
            }
        });
    }

    private void publicar(Etapa etapa, String mensagem, String erro) {
        estado.setValue(new Estado(etapa, false, mensagem, erro));
    }

    private void limparAutorizacao() {
        identificadorValidado = null;
        tokenRedefinicao = null;
    }

    @Override protected void onCleared() {
        if (pendente != null) {
            pendente.cancel();
            pendente = null;
        }
        limparAutorizacao();
    }
}
