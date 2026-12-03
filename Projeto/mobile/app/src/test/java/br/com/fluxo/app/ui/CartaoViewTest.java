package br.com.fluxo.app.ui;

import com.google.gson.JsonObject;
import com.google.gson.JsonParser;

import org.junit.Test;

import static org.junit.Assert.assertEquals;
import static org.junit.Assert.assertFalse;
import static org.junit.Assert.assertNull;
import static org.junit.Assert.assertTrue;

public class CartaoViewTest {
    @Test
    public void leCartaoVirtualNoFormatoDaApi() {
        JsonObject cartao = JsonParser.parseString("{\"id\":10,\"modalidade\":\"CREDITO\","
                + "\"fisico\":null,\"virtual\":{\"expira_em\":\"2026-12-03T16:15:00-03:00\"},"
                + "\"validade\":\"12/2026\",\"expirado\":true,\"limite_atual_centavos\":150000}").getAsJsonObject();

        assertTrue(CartaoView.virtual(cartao));
        assertEquals("Virtual", CartaoView.formato(cartao));
        assertEquals("03/12/2026 · 16:15", CartaoView.validade(cartao));
        assertEquals("Expirado", CartaoView.status(cartao));
        assertEquals(Long.valueOf(150000), CartaoView.limite(cartao));
        assertNull(CartaoView.comprasOnline(cartao));
    }

    @Test
    public void lePermissaoOnlineNoObjetoFisico() {
        JsonObject cartao = JsonParser.parseString("{\"fisico\":{\"permite_compras_online\":false},"
                + "\"virtual\":null,\"validade\":\"12/2026\"}").getAsJsonObject();

        assertFalse(CartaoView.virtual(cartao));
        assertEquals("Físico", CartaoView.formato(cartao));
        assertEquals("12/2026", CartaoView.validade(cartao));
        assertEquals(Boolean.FALSE, CartaoView.comprasOnline(cartao));
    }
}
