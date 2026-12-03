package br.com.fluxo.app.data;

import android.content.Context;

import java.io.IOException;
import java.util.UUID;
import java.util.concurrent.TimeUnit;

import okhttp3.Interceptor;
import okhttp3.OkHttpClient;
import okhttp3.Request;
import okhttp3.Response;
import okhttp3.logging.HttpLoggingInterceptor;
import retrofit2.Retrofit;
import retrofit2.converter.gson.GsonConverterFactory;

public final class ApiClient {
    /** Backend no Render. Termina com "/" (exigência do Retrofit). */
    public static final String BASE_URL = "https://fluxo-api-w858.onrender.com/api/v1/";

    private static ApiService service;

    private ApiClient() {}

    public static synchronized ApiService get(Context context) {
        if (service == null) {
            final SessionManager session = new SessionManager(context);

            Interceptor headers = new Interceptor() {
                @Override
                public Response intercept(Chain chain) throws IOException {
                    Request original = chain.request();
                    Request.Builder b = original.newBuilder().header("Accept", "application/json");
                    String token = session.getToken();
                    if (original.header("Authorization") == null && token != null) {
                        b.header("Authorization", "Bearer " + token);
                    }
                    if ("POST".equals(original.method()) && original.header("Idempotency-Key") == null) {
                        b.header("Idempotency-Key", UUID.randomUUID().toString());
                    }
                    return chain.proceed(b.build());
                }
            };

            // Timeouts longos: o plano gratuito do Render "dorme" e a 1ª chamada demora.
            // Em modo debug, mostra no Logcat (tag "okhttp.OkHttpClient") as respostas da API, sem o token.
            boolean debug = (context.getApplicationInfo().flags
                    & android.content.pm.ApplicationInfo.FLAG_DEBUGGABLE) != 0;
            HttpLoggingInterceptor log = new HttpLoggingInterceptor();
            log.setLevel(debug ? HttpLoggingInterceptor.Level.BODY : HttpLoggingInterceptor.Level.NONE);
            log.redactHeader("Authorization");

            OkHttpClient http = new OkHttpClient.Builder()
                    .addInterceptor(headers)
                    .addInterceptor(log)
                    .connectTimeout(70, TimeUnit.SECONDS)
                    .readTimeout(70, TimeUnit.SECONDS)
                    .writeTimeout(70, TimeUnit.SECONDS)
                    .build();

            service = new Retrofit.Builder()
                    .baseUrl(BASE_URL)
                    .client(http)
                    .addConverterFactory(GsonConverterFactory.create())
                    .build()
                    .create(ApiService.class);
        }
        return service;
    }
}
