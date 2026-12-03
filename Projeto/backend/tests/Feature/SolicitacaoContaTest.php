<?php

namespace Tests\Feature;

use App\Exceptions\RegraDeNegocioException;
use App\Models\ChamadoSuporte;
use App\Models\User;
use App\Services\CartoesService;
use App\Services\ContaService;
use App\Services\LimitePixService;
use App\Services\SolicitacaoContaService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SolicitacaoContaTest extends TestCase
{
    use RefreshDatabase;

    public function test_cadastro_fica_pendente_cifrado_e_mascarado_na_auditoria(): void
    {
        $titular = $this->usuarioComConta();
        $antes = $titular->email;
        $resposta = $this->withHeaders($this->autenticarSem2fa($titular))->postJson("{$this->api}/solicitacoes", [
            'tipo' => 'ALTERACAO_CADASTRAL', 'dados' => ['name' => 'Nome Solicitado', 'email' => 'solicitado@fluxo.test'],
            'current_password' => 'senha123', 'mensagem' => 'Corrigir os meus dados.',
        ])->assertStatus(202)->assertJsonPath('solicitacao.status', 'ABERTO')->assertJsonCount(2, 'solicitacao.alteracoes');
        $id = $resposta->json('solicitacao.id');
        $this->assertSame($antes, $titular->refresh()->email);
        $this->assertSame('Cliente Teste', $titular->cliente->nome);
        $pedido = ChamadoSuporte::findOrFail($id);
        $this->assertSame('Nome Solicitado', $pedido->dados_solicitados['name']);
        $this->assertArrayNotHasKey('dados_solicitados', $pedido->toArray());
        $bruto = DB::table('chamados_suporte')->where('id', $id)->first();
        $this->assertStringNotContainsString('Nome Solicitado', $bruto->dados_solicitados);
        $this->assertStringNotContainsString('solicitado@fluxo.test', $bruto->dados_solicitados);
        $this->assertStringNotContainsString('Corrigir os meus dados.', $bruto->historico);
        $audit = DB::table('audit_chamados_suporte')->where('registro_id', (string) $id)->where('operacao', 'INSERT')->first();
        $snapshot = json_decode($audit->depois, true);
        $this->assertSame('[PROTEGIDO]', $snapshot['dados_solicitados']);
        $this->assertSame('[PROTEGIDO]', $snapshot['historico']);
        $this->assertStringNotContainsString('solicitado@fluxo.test', json_encode($audit));
    }

    public function test_admin_aplica_cadastro_uma_vez_e_revoga_apenas_acessos_do_titular(): void
    {
        $titular = $this->usuarioComConta();
        $hTitular = $this->autenticarSem2fa($titular);
        $admin = $this->admin();
        $hAdmin = $this->autenticarSem2fa($admin);
        $pedido = app(SolicitacaoContaService::class)->solicitar($titular, 'ALTERACAO_CADASTRAL', ['name' => 'Nome Aprovado', 'email' => 'aprovado@fluxo.test']);
        $url = "{$this->api}/backoffice/solicitacoes/{$pedido->id}/aprovar";
        $this->withHeaders($hAdmin)->postJson($url, ['resposta' => 'Dados conferidos.'])->assertOk()->assertJsonPath('solicitacao.decisao', 'APROVADA');
        $this->assertSame('aprovado@fluxo.test', $titular->refresh()->email);
        $this->assertSame('Nome Aprovado', $titular->name);
        $this->assertSame('Nome Aprovado', $titular->cliente->nome);
        $this->assertSame(0, $titular->tokens()->count());
        $this->assertSame(1, $admin->tokens()->count());
        $this->assertSame($admin->id, $pedido->refresh()->decidida_por);
        $this->assertCount(2, $pedido->historico);
        $this->withHeaders($hAdmin)->postJson($url, ['resposta' => 'Dados conferidos.'])->assertOk();
        $this->assertCount(2, $pedido->refresh()->historico);
        $this->assertSame(1, DB::table('logs_auditoria')->where('operacao', 'SOLICITACAO_APROVADA')->where('registro_id', (string) $pedido->id)->count());
        $this->withHeaders($hAdmin)->postJson("{$this->api}/backoffice/solicitacoes/{$pedido->id}/recusar", ['resposta' => 'Outra decisão.'])->assertStatus(409);
        $this->app['auth']->forgetGuards();
        $this->withHeaders($hTitular)->getJson("{$this->api}/solicitacoes")->assertUnauthorized();
    }

    public function test_recusa_preserva_dados_e_apenas_titular_le_o_detalhe(): void
    {
        $titular = $this->usuarioComConta();
        $pedido = app(SolicitacaoContaService::class)->solicitar($titular, 'ALTERACAO_CADASTRAL', ['name' => 'Não aplicar']);
        $this->withHeaders($this->autenticarSem2fa($this->admin()))
            ->postJson("{$this->api}/backoffice/solicitacoes/{$pedido->id}/recusar", ['resposta' => 'Envie a documentação correta.'])
            ->assertOk()->assertJsonPath('solicitacao.decisao', 'RECUSADA');
        $this->assertSame('Cliente Teste', $titular->refresh()->name);
        $this->withHeaders($this->autenticarSem2fa($titular))->getJson("{$this->api}/solicitacoes/{$pedido->id}")
            ->assertOk()->assertJsonPath('solicitacao.resposta', 'Envie a documentação correta.');
        $outro = $this->usuarioComConta();
        $this->withHeaders($this->autenticarSem2fa($outro))->getJson("{$this->api}/solicitacoes/{$pedido->id}")->assertNotFound();
        $this->withHeaders($this->autenticarSem2fa($outro))->getJson("{$this->api}/chamados/{$pedido->id}")->assertNotFound();
    }

    public function test_atendente_pode_responder_sem_aplicar_mas_nao_decidir_ou_fechar_pedido(): void
    {
        $titular = $this->usuarioComConta();
        $pedido = app(SolicitacaoContaService::class)->solicitar($titular, 'ALTERACAO_CADASTRAL', ['name' => 'Nome Pendente']);
        $atendente = User::factory()->backoffice()->create();
        $h = $this->autenticarSem2fa($atendente);
        $this->withHeaders($h)->patchJson("{$this->api}/backoffice/chamados/{$pedido->id}", ['resposta' => 'Em análise.', 'status' => 'EM_ATENDIMENTO'])
            ->assertOk()->assertJsonPath('chamado.status', 'EM_ATENDIMENTO');
        $this->assertSame('Cliente Teste', $titular->refresh()->name);
        $this->withHeaders($h)->patchJson("{$this->api}/backoffice/chamados/{$pedido->id}", ['resposta' => 'Fechado.', 'status' => 'RESOLVIDO'])->assertStatus(409);
        foreach (['aprovar', 'recusar'] as $acao) {
            $this->withHeaders($h)->postJson("{$this->api}/backoffice/solicitacoes/{$pedido->id}/{$acao}", ['resposta' => 'Decidir.'])->assertForbidden();
        }
        $this->withHeaders($this->autenticarSem2fa($titular))->postJson("{$this->api}/backoffice/solicitacoes/{$pedido->id}/aprovar", ['resposta' => 'Minha decisão.'])->assertForbidden();
        $this->assertCount(2, $pedido->refresh()->historico);
        $this->assertNull($pedido->decisao);
    }

    public function test_email_passou_a_ser_usado_impede_aprovacao_sem_marcar_como_concluido(): void
    {
        $titular = $this->usuarioComConta();
        $pedido = app(SolicitacaoContaService::class)->solicitar($titular, 'ALTERACAO_CADASTRAL', ['name' => 'Não aplicar parcialmente', 'email' => 'ocupado@fluxo.test']);
        User::factory()->create(['email' => 'ocupado@fluxo.test']);
        $this->withHeaders($this->autenticarSem2fa($this->admin()))->postJson("{$this->api}/backoffice/solicitacoes/{$pedido->id}/aprovar", ['resposta' => 'Conferido.'])->assertStatus(422);
        $this->assertSame('Cliente Teste', $titular->refresh()->name);
        $this->assertNull($pedido->refresh()->decisao);
        $this->assertCount(1, $pedido->historico);
    }

    public function test_snapshot_obsoleto_nao_sobrescreve_nova_edicao(): void
    {
        $titular = $this->usuarioComConta();
        $pedido = app(SolicitacaoContaService::class)->solicitar($titular, 'ALTERACAO_CADASTRAL', ['name' => 'Proposta antiga']);
        $titular->update(['name' => 'Mudança posterior']);
        $this->withHeaders($this->autenticarSem2fa($this->admin()))->postJson("{$this->api}/backoffice/solicitacoes/{$pedido->id}/aprovar", ['resposta' => 'Conferido.'])->assertStatus(409);
        $this->assertSame('Mudança posterior', $titular->refresh()->name);
        $this->assertTrue($pedido->refresh()->pendente());
    }

    public function test_senha_e_allowlist_impedem_pedido_com_campos_privilegiados(): void
    {
        $titular = $this->usuarioComConta();
        $h = $this->autenticarSem2fa($titular);
        $base = ['tipo' => 'ALTERACAO_CADASTRAL', 'dados' => ['name' => 'Novo Nome']];
        $this->withHeaders($h)->postJson("{$this->api}/solicitacoes", $base)->assertStatus(422);
        $this->withHeaders($h)->postJson("{$this->api}/solicitacoes", $base + ['current_password' => 'errada'])->assertStatus(422);
        $this->withHeaders($h)->postJson("{$this->api}/solicitacoes", [
            'tipo' => 'ALTERACAO_CADASTRAL', 'current_password' => 'senha123', 'dados' => ['perfil' => 'ADMIN', 'password' => 'admin123'],
        ])->assertStatus(422);
        $this->assertSame(0, $titular->chamados()->count());
        $this->assertSame('CLIENTE', $titular->refresh()->perfil);
    }

    public function test_repeticao_identica_reusa_pedido_e_proposta_diferente_conflita(): void
    {
        $titular = $this->usuarioComConta();
        $h = $this->autenticarSem2fa($titular);
        $dados = ['tipo' => 'ALTERACAO_CADASTRAL', 'current_password' => 'senha123', 'dados' => ['name' => 'Novo Nome']];
        $id = $this->withHeaders($h)->postJson("{$this->api}/solicitacoes", $dados)->assertStatus(202)->json('solicitacao.id');
        $this->withHeaders($h)->postJson("{$this->api}/solicitacoes", $dados)->assertStatus(202)->assertJsonPath('solicitacao.id', $id);
        $dados['dados']['name'] = 'Outro Nome';
        $this->withHeaders($h)->postJson("{$this->api}/solicitacoes", $dados)->assertStatus(409);
        $this->assertSame(1, $titular->chamados()->count());
    }

    public function test_pix_reduz_imediatamente_mas_aumento_misto_fica_inteiro_pendente(): void
    {
        $titular = $this->usuarioComConta();
        $h = $this->autenticarSem2fa($titular);
        $reduzido = ['por_transacao' => 10000, 'diario' => 50000, 'noturno' => 5000];
        $this->withHeaders($h)->patchJson("{$this->api}/pix/limites", $reduzido)->assertOk();
        $this->assertSame(10000, app(LimitePixService::class)->politica($titular->conta)['por_transacao']);
        $id = $this->withHeaders($h)->patchJson("{$this->api}/pix/limites", ['por_transacao' => 20000, 'diario' => 40000, 'noturno' => 4000])
            ->assertStatus(202)->json('solicitacao.id');
        $politica = app(LimitePixService::class)->politica($titular->conta);
        $this->assertSame(10000, $politica['por_transacao']);
        $this->assertSame(50000, $politica['diario']);
        $this->assertSame(5000, $politica['noturno_por_transacao']);
        $this->withHeaders($this->autenticarSem2fa($this->admin()))->postJson("{$this->api}/backoffice/solicitacoes/{$id}/aprovar", ['resposta' => 'Limites aprovados.'])->assertOk();
        $politica = app(LimitePixService::class)->politica($titular->conta);
        $this->assertSame(20000, $politica['por_transacao']);
        $this->assertSame(40000, $politica['diario']);
        $this->assertSame(4000, $politica['noturno_por_transacao']);
    }

    public function test_reducao_pix_posterior_invalida_pedido_antigo_e_teto_e_revalidado(): void
    {
        $titular = $this->usuarioComConta();
        $servico = app(SolicitacaoContaService::class);
        $servico->ajustarLimitesPix($titular, 10000, 50000, 5000);
        $pedido = $servico->ajustarLimitesPix($titular, 20000, 50000, 5000);
        $h = $this->autenticarSem2fa($this->admin());
        config(['fluxo.limites_pix.por_transacao' => 15000]);
        $this->withHeaders($h)->postJson("{$this->api}/backoffice/solicitacoes/{$pedido->id}/aprovar", ['resposta' => 'Aprovar.'])->assertStatus(422);
        $this->assertTrue($pedido->refresh()->pendente());
        config(['fluxo.limites_pix.por_transacao' => 500000]);
        $servico->ajustarLimitesPix($titular, 8000, 40000, 4000);
        $this->withHeaders($h)->postJson("{$this->api}/backoffice/solicitacoes/{$pedido->id}/aprovar", ['resposta' => 'Aprovar.'])->assertStatus(409);
        $this->assertSame(8000, app(LimitePixService::class)->politica($titular->conta)['por_transacao']);
    }

    public function test_limite_cartao_respeita_dono_teto_e_aprovacao_do_aumento(): void
    {
        $titular = $this->usuarioComConta();
        $cartao = app(CartoesService::class)->emitirFisico($titular->conta, 'CREDITO');
        $h = $this->autenticarSem2fa($titular);
        $url = "{$this->api}/cartoes/{$cartao->id}/limite";
        $this->withHeaders($h)->patchJson($url, ['limite_centavos' => 10000])->assertOk();
        $id = $this->withHeaders($h)->patchJson($url, ['limite_centavos' => 20000])->assertStatus(202)->json('solicitacao.id');
        $this->assertSame(10000, $cartao->refresh()->limite_atual_centavos);
        $outro = $this->usuarioComConta();
        $this->withHeaders($this->autenticarSem2fa($outro))->postJson("{$this->api}/solicitacoes", [
            'tipo' => 'LIMITE_CARTAO', 'dados' => ['cartao_id' => $cartao->id, 'limite_centavos' => 30000],
        ])->assertNotFound();
        $cartao->update(['limite_aprovado_centavos' => 15000]);
        $hAdmin = $this->autenticarSem2fa($this->admin());
        $this->withHeaders($hAdmin)->postJson("{$this->api}/backoffice/solicitacoes/{$id}/aprovar", ['resposta' => 'Conferido.'])->assertStatus(422);
        $cartao->update(['limite_aprovado_centavos' => 200000]);
        $this->withHeaders($hAdmin)->postJson("{$this->api}/backoffice/solicitacoes/{$id}/aprovar", ['resposta' => 'Conferido.'])->assertOk();
        $this->assertSame(20000, $cartao->refresh()->limite_atual_centavos);
    }

    public function test_desbloqueio_administrativo_vira_pedido_e_so_decisao_aplica(): void
    {
        $titular = $this->usuarioComConta();
        app(ContaService::class)->bloquearPorFraude($titular->conta, 'Conferir acesso.');
        $id = $this->withHeaders($this->autenticarSem2fa($titular))->deleteJson("{$this->api}/conta/bloqueio")
            ->assertStatus(202)->assertJsonPath('conta.bloqueada', true)->json('solicitacao.id');
        $this->assertTrue($titular->conta->refresh()->bloqueio_backoffice);
        $this->withHeaders($this->autenticarSem2fa($this->admin()))->postJson("{$this->api}/backoffice/solicitacoes/{$id}/aprovar", ['resposta' => 'Identidade confirmada.'])->assertOk();
        $this->assertFalse($titular->conta->refresh()->bloqueio_backoffice);
        $this->assertTrue($titular->conta->podeDebitar());
    }

    public function test_novo_bloqueio_nao_e_anulado_por_solicitacao_antiga(): void
    {
        $titular = $this->usuarioComConta();
        app(ContaService::class)->bloquear($titular->conta, 'Proteção.');
        $pedido = app(SolicitacaoContaService::class)->solicitar($titular, 'DESBLOQUEIO_CONTA');
        app(ContaService::class)->bloquearPorFraude($titular->conta, 'Novo alerta.');
        $this->withHeaders($this->autenticarSem2fa($this->admin()))->postJson("{$this->api}/backoffice/solicitacoes/{$pedido->id}/aprovar", ['resposta' => 'Aprovar.'])->assertStatus(409);
        $this->assertTrue($titular->conta->refresh()->bloqueio_backoffice);
        $this->assertTrue($pedido->refresh()->pendente());
    }

    public function test_encerramento_revalida_saldo_e_falha_sem_decisao_parcial(): void
    {
        $titular = $this->usuarioComConta();
        $pedido = app(SolicitacaoContaService::class)->solicitar($titular, 'ENCERRAMENTO_CONTA');
        $this->depositar($titular->conta, 100);
        $this->withHeaders($this->autenticarSem2fa($this->admin()))->postJson("{$this->api}/backoffice/solicitacoes/{$pedido->id}/aprovar", ['resposta' => 'Pode encerrar.'])->assertStatus(422);
        $this->assertSame('ATIVA', $titular->conta->refresh()->status);
        $this->assertTrue($pedido->refresh()->pendente());
        $this->assertCount(1, $pedido->historico);
    }

    public function test_alerta_de_fraude_repetido_no_mesmo_segundo_invalida_desbloqueio_antigo(): void
    {
        $this->travelTo(now()->startOfSecond());
        $titular = $this->usuarioComConta();
        app(ContaService::class)->bloquearPorFraude($titular->conta, 'Primeiro alerta.');
        $pedido = app(SolicitacaoContaService::class)->solicitar($titular, 'DESBLOQUEIO_CONTA');
        $versaoAnterior = $titular->conta->refresh()->updated_at->toIso8601String();
        app(ContaService::class)->bloquearPorFraude($titular->conta, 'Novo alerta independente.');
        $this->assertSame($versaoAnterior, $titular->conta->refresh()->updated_at->toIso8601String());
        $this->withHeaders($this->autenticarSem2fa($this->admin()))
            ->postJson("{$this->api}/backoffice/solicitacoes/{$pedido->id}/aprovar", ['resposta' => 'Aprovar.'])
            ->assertStatus(409);
        $this->assertTrue($titular->conta->refresh()->bloqueio_backoffice);
        $this->assertTrue($pedido->refresh()->pendente());
        $this->travelBack();
    }

    public function test_aprovacao_de_encerramento_revoga_chaves_e_finaliza_pedido(): void
    {
        $titular = $this->comChavePix($this->usuarioComConta());
        $id = $this->withHeaders($this->autenticarSem2fa($titular))->deleteJson("{$this->api}/conta")->assertStatus(202)->json('solicitacao.id');
        $this->assertSame('ATIVA', $titular->conta->refresh()->status);
        $this->withHeaders($this->autenticarSem2fa($this->admin()))->postJson("{$this->api}/backoffice/solicitacoes/{$id}/aprovar", ['resposta' => 'Encerramento conferido.'])->assertOk();
        $this->assertSame('ENCERRADA', $titular->conta->refresh()->status);
        $this->assertSame(0, $titular->conta->chavesPix()->where('status', 'ATIVA')->count());
        $this->assertSame('APROVADA', ChamadoSuporte::findOrFail($id)->decisao);
    }

    public function test_conta_encerrada_impede_novo_pedido_e_aprovacao_mas_permite_recusa(): void
    {
        $titular = $this->usuarioComConta();
        $pedido = app(SolicitacaoContaService::class)->solicitar($titular, 'ALTERACAO_CADASTRAL', ['name' => 'Novo Nome']);
        app(ContaService::class)->encerrar($titular->conta);
        $this->withHeaders($this->autenticarSem2fa($titular))->postJson("{$this->api}/solicitacoes", [
            'tipo' => 'ALTERACAO_CADASTRAL', 'current_password' => 'senha123', 'dados' => ['name' => 'Outro Nome'],
        ])->assertStatus(422);
        $h = $this->autenticarSem2fa($this->admin());
        $this->withHeaders($h)->postJson("{$this->api}/backoffice/solicitacoes/{$pedido->id}/aprovar", ['resposta' => 'Aplicar.'])->assertStatus(409);
        $this->withHeaders($h)->postJson("{$this->api}/backoffice/solicitacoes/{$pedido->id}/recusar", ['resposta' => 'Conta encerrada.'])->assertOk();
    }

    public function test_banco_impede_resolucao_sem_decisao_e_servico_revalida_perfil_persistido(): void
    {
        $titular = $this->usuarioComConta();
        $pedido = app(SolicitacaoContaService::class)->solicitar($titular, 'ALTERACAO_CADASTRAL', ['name' => 'Novo Nome']);
        try {
            DB::transaction(fn () => DB::table('chamados_suporte')->where('id', $pedido->id)->update(['status' => 'RESOLVIDO']));
            $this->fail('O banco aceitou uma solicitação concluída sem decisão.');
        } catch (QueryException $e) {
            $this->assertSame('23514', $e->errorInfo[0]);
        }
        $atendente = User::factory()->backoffice()->create();
        $atendente->perfil = 'ADMIN';
        try {
            app(SolicitacaoContaService::class)->aprovar($pedido, $atendente, 'Aplicar.');
            $this->fail('Um perfil apenas alterado em memória conseguiu decidir.');
        } catch (RegraDeNegocioException $e) {
            $this->assertSame(403, $e->statusHttp());
        }
        $this->assertTrue($pedido->refresh()->pendente());
    }

    private function admin(): User
    {
        return User::factory()->backoffice(User::PERFIL_ADMIN)->create();
    }
}
