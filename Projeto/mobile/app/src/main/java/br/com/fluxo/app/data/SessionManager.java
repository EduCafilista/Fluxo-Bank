package br.com.fluxo.app.data;

import android.content.Context;
import android.content.SharedPreferences;

/** Guarda o token da sessão. (Evolução futura: EncryptedSharedPreferences.) */
public class SessionManager {
    private static final String PREFS = "fluxo_session";
    private static final String KEY_TOKEN = "token";
    private static final String KEY_TEMP = "token_temporario";

    private final SharedPreferences prefs;

    public SessionManager(Context context) {
        prefs = context.getApplicationContext().getSharedPreferences(PREFS, Context.MODE_PRIVATE);
    }

    public void saveToken(String token) { prefs.edit().putString(KEY_TOKEN, token).remove(KEY_TEMP).apply(); }
    public String getToken() { return prefs.getString(KEY_TOKEN, null); }
    public void saveTempToken(String token) { prefs.edit().putString(KEY_TEMP, token).apply(); }
    public String getTempToken() { return prefs.getString(KEY_TEMP, null); }
    public void clearTempToken() { prefs.edit().remove(KEY_TEMP).apply(); }
    public boolean isLogged() { return getToken() != null; }
    public void clear() { prefs.edit().clear().apply(); }
}
