package br.com.fluxo.app.ui;

import android.os.Bundle;
import android.view.View;

import androidx.appcompat.app.AppCompatActivity;
import androidx.lifecycle.ViewModelProvider;

import br.com.fluxo.app.R;
import br.com.fluxo.app.data.ApiClient;
import br.com.fluxo.app.data.ApiService;
import br.com.fluxo.app.databinding.ActivityRecuperacaoSenhaBinding;

public class RecuperacaoSenhaActivity extends AppCompatActivity {
    static final String EXTRA_IDENTIFICADOR = "identificador";

    private ActivityRecuperacaoSenhaBinding b;
    private RecuperacaoSenhaViewModel recuperacao;

    @Override protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        b = ActivityRecuperacaoSenhaBinding.inflate(getLayoutInflater());
        setContentView(b.getRoot());
        recuperacao = new ViewModelProvider(this).get(RecuperacaoSenhaViewModel.class);

        if (savedInstanceState == null) {
            b.etIdentificador.setText(getIntent().getStringExtra(EXTRA_IDENTIFICADOR));
        }
        recuperacao.estado().observe(this, estado -> {
            renderizar(estado);
            b.btnContinuar.setOnClickListener(v -> continuar(estado.etapa));
        });
        b.btnAlternar.setOnClickListener(v -> recuperacao.alternarSolicitacaoECodigo());
        b.btnVoltar.setOnClickListener(v -> finish());
    }

    private void continuar(RecuperacaoSenhaViewModel.Etapa etapa) {
        if (etapa == RecuperacaoSenhaViewModel.Etapa.CONCLUIDA) {
            finish();
            return;
        }

        ApiService api = ApiClient.get(this);
        if (etapa == RecuperacaoSenhaViewModel.Etapa.NOVA_SENHA) {
            String senha = b.etSenha.getText().toString();
            String confirmacao = b.etConfirmacao.getText().toString();
            int tamanho = senha.codePointCount(0, senha.length());
            b.tilSenha.setError(tamanho < 8 || tamanho > 72 ? getString(R.string.recuperacao_erro_senha) : null);
            b.tilConfirmacao.setError(!senha.equals(confirmacao) ? getString(R.string.recuperacao_erro_confirmacao) : null);
            if (b.tilSenha.getError() == null && b.tilConfirmacao.getError() == null) {
                recuperacao.redefinir(api, senha, confirmacao);
            }
            return;
        }

        String identificador = b.etIdentificador.getText().toString().trim();
        b.tilIdentificador.setError(identificador.isEmpty() ? getString(R.string.recuperacao_erro_identificador) : null);
        if (identificador.isEmpty()) return;

        if (etapa == RecuperacaoSenhaViewModel.Etapa.SOLICITACAO) {
            recuperacao.solicitar(api, identificador);
            return;
        }
        String codigo = b.etCodigo.getText().toString().trim();
        boolean codigoValido = codigo.matches("[0-9]{6}");
        b.tilCodigo.setError(codigoValido ? null : getString(R.string.recuperacao_erro_codigo));
        if (codigoValido) recuperacao.validarCodigo(api, identificador, codigo);
    }

    private void renderizar(RecuperacaoSenhaViewModel.Estado estado) {
        boolean solicitacao = estado.etapa == RecuperacaoSenhaViewModel.Etapa.SOLICITACAO;
        boolean codigo = estado.etapa == RecuperacaoSenhaViewModel.Etapa.CODIGO;
        boolean novaSenha = estado.etapa == RecuperacaoSenhaViewModel.Etapa.NOVA_SENHA;
        boolean concluida = estado.etapa == RecuperacaoSenhaViewModel.Etapa.CONCLUIDA;

        switch (estado.etapa) {
            case SOLICITACAO:
                b.tvDescricao.setText(R.string.recuperacao_instrucoes_solicitacao);
                b.btnContinuar.setText(R.string.recuperacao_solicitar);
                break;
            case CODIGO:
                b.tvDescricao.setText(R.string.recuperacao_instrucoes_codigo);
                b.btnContinuar.setText(R.string.recuperacao_validar);
                break;
            case NOVA_SENHA:
                b.tvDescricao.setText(R.string.recuperacao_instrucoes_senha);
                b.btnContinuar.setText(R.string.recuperacao_redefinir);
                break;
            case CONCLUIDA:
                b.tvDescricao.setText(R.string.recuperacao_concluida);
                b.btnContinuar.setText(R.string.recuperacao_voltar_login);
                break;
        }

        b.tilIdentificador.setVisibility(solicitacao || codigo ? View.VISIBLE : View.GONE);
        b.tilCodigo.setVisibility(codigo ? View.VISIBLE : View.GONE);
        b.camposSenha.setVisibility(novaSenha ? View.VISIBLE : View.GONE);
        b.btnAlternar.setVisibility(solicitacao || codigo ? View.VISIBLE : View.GONE);
        b.btnAlternar.setText(solicitacao ? R.string.recuperacao_ja_tem_codigo : R.string.recuperacao_solicitar_outro);
        b.btnVoltar.setVisibility(concluida ? View.GONE : View.VISIBLE);
        b.btnContinuar.setEnabled(!estado.carregando);
        b.btnAlternar.setEnabled(!estado.carregando);
        b.etIdentificador.setEnabled(!estado.carregando);
        b.etCodigo.setEnabled(!estado.carregando);
        b.etSenha.setEnabled(!estado.carregando);
        b.etConfirmacao.setEnabled(!estado.carregando);
        if (!codigo) {
            b.etCodigo.setText("");
            b.tilCodigo.setError(null);
        }
        if (!novaSenha) {
            b.etSenha.setText("");
            b.etConfirmacao.setText("");
            b.tilSenha.setError(null);
            b.tilConfirmacao.setError(null);
        }

        b.tvMensagem.setText(estado.mensagem);
        b.tvMensagem.setVisibility(estado.mensagem == null ? View.GONE : View.VISIBLE);
        Ui.carregando(b.progress, estado.carregando);
        Ui.erro(b.tvErro, estado.erro);
    }
}
