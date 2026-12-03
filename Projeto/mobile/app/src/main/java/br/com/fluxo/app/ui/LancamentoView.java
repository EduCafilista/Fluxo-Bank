package br.com.fluxo.app.ui;

import android.view.LayoutInflater;
import android.view.View;
import android.widget.LinearLayout;

import androidx.core.content.ContextCompat;

import br.com.fluxo.app.R;
import br.com.fluxo.app.databinding.ItemLancamentoBinding;
import br.com.fluxo.app.util.Formatters;
import br.com.fluxo.app.util.Lancamento;

/** Preenche o card de um lançamento (usado na Home, Pix, Extrato e Assinaturas). */
public final class LancamentoView {
    private LancamentoView() {}

    public static void bind(ItemLancamentoBinding ib, Lancamento l, boolean mostrarHora) {
        int icone;
        if (l.isAssinatura()) icone = R.drawable.ic_play;
        else if (!l.debito) icone = R.drawable.ic_arrow_in;
        else if (l.contem("MERCADO", "COMPRA", "CARTAO", "CARTÃO", "LOJA", "RESTAURANTE")) icone = R.drawable.ic_cart;
        else icone = R.drawable.ic_arrow_out;
        ib.ivIcone.setImageResource(icone);

        ib.tvDescricao.setText(l.descricao);
        String quando = Formatters.dataRelativa(l.dataIso);
        String extra = mostrarHora ? Formatters.hora(l.dataIso) : l.categoria;
        if (extra == null || extra.isEmpty()) ib.tvData.setText(quando);
        else ib.tvData.setText(quando.isEmpty() ? extra : quando + " · " + extra);

        ib.tvValor.setText((l.debito ? "- " : "+ ") + Formatters.moeda(l.valorAbs));
        ib.tvValor.setTextColor(ContextCompat.getColor(ib.getRoot().getContext(),
                l.debito ? R.color.fluxo_text : R.color.fluxo_credit));
    }

    public static View adicionar(LinearLayout container, Lancamento l, boolean mostrarHora) {
        ItemLancamentoBinding ib = ItemLancamentoBinding.inflate(
                LayoutInflater.from(container.getContext()), container, false);
        bind(ib, l, mostrarHora);
        container.addView(ib.getRoot());
        return ib.getRoot();
    }
}
