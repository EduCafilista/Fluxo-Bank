package br.com.fluxo.app.data;

import com.google.gson.JsonElement;
import com.google.gson.JsonObject;

import java.util.Map;

import retrofit2.Call;
import retrofit2.http.Body;
import retrofit2.http.DELETE;
import retrofit2.http.GET;
import retrofit2.http.PATCH;
import retrofit2.http.Header;
import retrofit2.http.POST;
import retrofit2.http.Path;
import retrofit2.http.Query;

/** Contrato da API Fluxo (/api/v1). Valores monetários sempre em centavos. */
public interface ApiService {

    @POST("login")
    Call<LoginResponse> login(@Body LoginRequest body);

    @POST("senha/recuperacao/solicitar")
    Call<JsonObject> solicitarRecuperacao(@Body Map<String, String> body);

    @POST("senha/recuperacao/validar")
    Call<JsonObject> validarCodigoRecuperacao(@Body Map<String, String> body);

    @POST("senha/recuperacao/redefinir")
    Call<JsonObject> redefinirSenha(@Body Map<String, String> body);

    @POST("2fa/validar")
    Call<LoginResponse> validar2fa(@Header("Authorization") String bearerTemporario,
                                   @Body Map<String, String> body);

    @POST("2fa/reenviar")
    Call<JsonObject> reenviar2fa(@Header("Authorization") String bearerTemporario);

    @POST("2fa/ativar")
    Call<JsonObject> ativar2fa(@Body Map<String, String> body);

    @POST("2fa/confirmar-ativacao")
    Call<JsonObject> confirmarAtivacao2fa(@Body Map<String, String> body);

    @POST("2fa/desativar")
    Call<JsonObject> desativar2fa(@Body Map<String, String> body);

    @POST("cadastro")
    Call<JsonObject> cadastro(@Body Map<String, Object> body);

    @GET("conta")
    Call<ContaResponse> conta();

    @POST("logout")
    Call<JsonObject> logout();

    // ---- Etapa 2 ----
    // Formatos de resposta ainda não documentados no OpenAPI: lidos de forma tolerante (JsonElement).
    @GET("conta/extrato")
    Call<JsonElement> extrato(@Query("page") int page, @Query("per_page") int perPage);

    @POST("transferencias")
    Call<JsonElement> transferir(@Body Map<String, Object> body);

    @GET("chaves-pix")
    Call<JsonElement> chavesPix();

    @POST("chaves-pix")
    Call<JsonElement> criarChavePix(@Body Map<String, Object> body);

    @DELETE("chaves-pix/{id}")
    Call<JsonElement> revogarChavePix(@Path("id") long id);

    // ---- Etapa 3 ----
    @GET("cartoes")
    Call<JsonElement> cartoes();

    @GET("cartoes/{id}")
    Call<JsonObject> cartao(@Path("id") long id);

    @DELETE("cartoes/{id}")
    Call<JsonElement> cancelarCartao(@Path("id") long id);

    @POST("cartoes/{id}/dados-virtuais")
    Call<JsonObject> dadosVirtuais(@Path("id") long id, @Body Map<String, String> body);

    @GET("cartoes/{id}/compras")
    Call<JsonObject> comprasCartao(@Path("id") long id, @Query("page") int pagina);

    @POST("cartoes/{id}/compras/{compra}/contestar")
    Call<JsonObject> contestarCompra(@Path("id") long id, @Path("compra") long compra,
                                    @Body Map<String, String> body);

    @POST("cartoes")
    Call<JsonElement> emitirCartao(@Body Map<String, Object> body);

    @POST("cartoes/{id}/virtual")
    Call<JsonElement> gerarCartaoVirtual(@Path("id") long id);

    @PATCH("cartoes/{id}/bloqueio")
    Call<JsonElement> bloqueioCartao(@Path("id") long id, @Body Map<String, Object> body);

    @PATCH("cartoes/{id}/limite")
    Call<JsonElement> limiteCartao(@Path("id") long id, @Body Map<String, Object> body);

    @PATCH("cartoes/{id}/compras-online")
    Call<JsonElement> comprasOnline(@Path("id") long id, @Body Map<String, Object> body);

    @GET("eu")
    Call<JsonElement> eu();

    @POST("conta/bloqueio")
    Call<JsonElement> bloquearConta(@Body Map<String, Object> body);

    @DELETE("conta/bloqueio")
    Call<JsonElement> desbloquearConta();

    @GET("chamados")
    Call<JsonObject> chamados();

    @POST("chamados")
    Call<JsonObject> abrirChamado(@Body Map<String, String> body);

    @POST("solicitacoes")
    Call<JsonObject> solicitar(@Body Map<String, Object> body);

    // ---- Pix: limites, cobrança (receber) e pagamento por QR ----
    @GET("pix/limites")
    Call<JsonElement> pixLimites();

    /** Corpo: por_transacao, diario, noturno (centavos, todos obrigatórios). */
    @PATCH("pix/limites")
    Call<JsonElement> alterarPixLimites(@Body Map<String, Object> body);

    /** Corpo: valor_centavos, descricao. Devolve payload_emv. */
    @POST("pix/cobrancas")
    Call<JsonElement> criarCobranca(@Body Map<String, Object> body);

    /** Corpo: payload_emv. Só consulta (não movimenta a conta). */
    @POST("pix/pagamentos/revisar")
    Call<JsonElement> revisarPagamentoPix(@Body Map<String, Object> body);

    /** Corpo: payload_emv. Efetiva o pagamento. */
    @POST("pix/pagamentos")
    Call<JsonElement> pagarPix(@Body Map<String, Object> body);

    // ---- Aviso de viagem ----
    @GET("avisos-viagem")
    Call<JsonElement> avisosViagem();

    /** Corpo: cartao_id, localidades[], data_inicio, data_fim (yyyy-MM-dd). */
    @POST("avisos-viagem")
    Call<JsonElement> criarAvisoViagem(@Body Map<String, Object> body);

    @PATCH("avisos-viagem/{id}")
    Call<JsonElement> editarAvisoViagem(@Path("id") long id, @Body Map<String, Object> body);

    @DELETE("avisos-viagem/{id}")
    Call<JsonElement> excluirAvisoViagem(@Path("id") long id);
}
