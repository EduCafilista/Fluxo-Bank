package br.com.fluxo.app.data;

import com.google.gson.JsonElement;
import com.google.gson.JsonObject;
import com.google.gson.JsonParser;

import retrofit2.Call;
import retrofit2.Callback;
import retrofit2.Response;

/** Callback que já converte erros da API ({"erro": "...", "errors": {...}}) em mensagem. */
public abstract class ApiCallback<T> implements Callback<T> {

    public abstract void onSuccess(T body);

    /** code = 0 quando não houve resposta (sem rede / timeout). */
    public abstract void onError(int code, String message);

    @Override
    public void onResponse(Call<T> call, Response<T> response) {
        if (response.isSuccessful()) {
            onSuccess(response.body());
        } else {
            onError(response.code(), parseError(response));
        }
    }

    @Override
    public void onFailure(Call<T> call, Throwable t) {
        if (call.isCanceled()) return;
        onError(0, "Sem conexão ou servidor iniciando (pode levar até 1 minuto). Tente novamente.");
    }

    static String parseError(Response<?> response) {
        String fallback = "Erro " + response.code() + ". Tente novamente.";
        try {
            if (response.errorBody() == null) return fallback;
            JsonElement root = JsonParser.parseString(response.errorBody().string());
            if (!root.isJsonObject()) return fallback;
            JsonObject obj = root.getAsJsonObject();
            if (obj.has("errors") && obj.get("errors").isJsonObject()) {
                for (String key : obj.getAsJsonObject("errors").keySet()) {
                    JsonElement first = obj.getAsJsonObject("errors").get(key);
                    if (first.isJsonArray() && first.getAsJsonArray().size() > 0) {
                        return first.getAsJsonArray().get(0).getAsString();
                    }
                }
            }
            if (obj.has("erro")) return obj.get("erro").getAsString();
            if (obj.has("message")) return obj.get("message").getAsString();
        } catch (Exception ignored) { }
        return fallback;
    }
}
