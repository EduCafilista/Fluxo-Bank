package br.com.fluxo.app.data;

import com.google.gson.annotations.SerializedName;

public class LoginResponse {
    public String token;
    public String perfil;
    @SerializedName("expira_em") public String expiraEm;
    @SerializedName("precisa_2fa") public boolean precisa2fa;
    @SerializedName("token_temporario") public String tokenTemporario;
    @SerializedName("email_mascarado") public String emailMascarado;
}
