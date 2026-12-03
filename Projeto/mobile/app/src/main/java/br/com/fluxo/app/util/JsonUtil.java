package br.com.fluxo.app.util;

import com.google.gson.JsonArray;
import com.google.gson.JsonElement;
import com.google.gson.JsonObject;

/** Leitura tolerante de JSON cujo formato exato não está no OpenAPI. */
public final class JsonUtil {
    private JsonUtil() {}

    private static final String[] LIST_KEYS = {"data", "itens", "items", "lancamentos", "transacoes",
            "extrato", "chaves", "chaves_pix", "cartoes", "resultados"};

    /** Acha a lista: o próprio array, ou o 1º campo conhecido que seja array (inclusive em "data"). */
    public static JsonArray findArray(JsonElement root) {
        if (root == null || root.isJsonNull()) return new JsonArray();
        if (root.isJsonArray()) return root.getAsJsonArray();
        if (root.isJsonObject()) {
            JsonObject o = root.getAsJsonObject();
            for (String k : LIST_KEYS) {
                if (o.has(k)) {
                    JsonElement e = o.get(k);
                    if (e.isJsonArray()) return e.getAsJsonArray();
                    if (e.isJsonObject()) {
                        JsonArray inner = findArray(e);
                        if (inner.size() > 0) return inner;
                    }
                }
            }
            for (String k : o.keySet()) { // último recurso: qualquer array
                if (o.get(k).isJsonArray()) return o.get(k).getAsJsonArray();
            }
        }
        return new JsonArray();
    }

    /** Devolve o 1º sub-objeto encontrado entre as chaves; senão o próprio objeto (ou {} se não for objeto). */
    public static JsonObject objeto(JsonElement root, String... keys) {
        if (root == null || !root.isJsonObject()) return new JsonObject();
        JsonObject o = root.getAsJsonObject();
        for (String k : keys) {
            if (o.has(k) && o.get(k).isJsonObject()) return o.getAsJsonObject(k);
        }
        return o;
    }

    /** Dados do cliente na resposta de /eu. */
    public static JsonObject cliente(JsonElement root) {
        return objeto(root, "cliente", "usuario", "user", "data");
    }

    public static String str(JsonObject o, String... keys) {
        if (o == null) return null;
        for (String k : keys) {
            if (o.has(k) && !o.get(k).isJsonNull() && o.get(k).isJsonPrimitive()) {
                String v = o.get(k).getAsString();
                if (!v.trim().isEmpty()) return v;
            }
        }
        return null;
    }

    public static Long num(JsonObject o, String... keys) {
        if (o == null) return null;
        for (String k : keys) {
            if (o.has(k) && !o.get(k).isJsonNull() && o.get(k).isJsonPrimitive()) {
                try { return o.get(k).getAsLong(); } catch (Exception ignored) { }
            }
        }
        return null;
    }

    public static Boolean bool(JsonObject o, String... keys) {
        if (o == null) return null;
        for (String k : keys) {
            if (o.has(k) && !o.get(k).isJsonNull() && o.get(k).isJsonPrimitive()) {
                String v = o.get(k).getAsString();
                if (v.equals("1") || v.equalsIgnoreCase("true")) return true;
                if (v.equals("0") || v.equalsIgnoreCase("false")) return false;
            }
        }
        return null;
    }
}
