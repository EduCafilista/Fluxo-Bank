package br.com.fluxo.app.data;

import com.google.gson.annotations.SerializedName;

public class ContaResponse {
    public Conta conta;
    @SerializedName("saldo_centavos") public long saldoCentavos;
    @SerializedName("resumo_do_dia") public Resumo resumoDoDia;
    @SerializedName("limites_pix") public LimitesPix limitesPix;

    public static class LimitesPix {
        @SerializedName("limite_por_transacao_centavos") public long limitePorTransacaoCentavos;
        @SerializedName("limite_diario_centavos") public long limiteDiarioCentavos;
        @SerializedName("disponivel_centavos") public long disponivelCentavos;
        /** Opcional: só aparece na tela se a API enviar. */
        @SerializedName("limite_noturno_centavos") public Long limiteNoturnoCentavos;
    }

    public static class Conta {
        public String numero;
        /** Opcional: só aparece na tela se a API enviar. */
        public String agencia;
        @SerializedName("tipo_conta") public String tipoConta;
        public String status;
        public boolean bloqueada;
    }

    public static class Resumo {
        @SerializedName("creditos_centavos") public long creditosCentavos;
        @SerializedName("debitos_centavos") public long debitosCentavos;
        public int quantidade;
    }
}
