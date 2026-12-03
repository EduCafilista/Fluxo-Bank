<?php

namespace Tests\Feature;

use App\Models\Conta;
use App\Models\User;
use App\Services\ChamadoSuporteService;
use App\Services\SolicitacaoContaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CentralAtendimentoWebTest extends TestCase
{
    use RefreshDatabase;

    public function test_central_reune_abertura_suporte_e_alteracao_com_filtros_e_contagem(): void
    {
        $titular = $this->usuarioComConta();
        $abertura = $this->usuarioComConta(['email' => 'abertura@fluxo.test']);
        $abertura->conta->update(['status' => Conta::STATUS_PENDENTE, 'status_abertura' => Conta::ABERTURA_EM_ANALISE]);
        $suporte = app(ChamadoSuporteService::class)->abrir($titular, 'Dúvida sobre extrato', 'Preciso entender um lançamento.');
        $pedido = app(SolicitacaoContaService::class)->solicitar($titular, 'ALTERACAO_CADASTRAL', ['name' => 'Nome Corrigido', 'email' => $titular->email]);
        $this->sessaoWeb(User::factory()->create(['perfil' => User::PERFIL_ADMIN]));

        $this->get(route('web.admin.requests'))->assertOk()
            ->assertViewHas('atendimentos', fn ($lista) => $lista->total() === 3)
            ->assertViewHas('totais', fn ($totais) => $totais['pendentes'] === 3)
            ->assertSee('abertura@fluxo.test')->assertSee($suporte->assunto)->assertSee($pedido->assunto);
        $this->get(route('web.admin.requests', ['tipo' => 'ALTERACAO_CADASTRAL']))->assertOk()
            ->assertViewHas('atendimentos', fn ($lista) => $lista->total() === 1 && $lista->first()->id === $pedido->id)
            ->assertViewHas('totais', fn ($totais) => $totais['todas'] === 1);
        $this->get(route('web.admin.dashboard'))->assertOk()->assertViewHas('pendentes', 3);
        $this->get(route('web.admin.tickets', ['status' => 'ABERTO']))
            ->assertRedirect(route('web.admin.requests', ['tipo' => 'SUPORTE', 'status' => 'pendentes']));
    }

    public function test_perfil_so_muda_apos_admin_aprovar_e_titular_acompanha(): void
    {
        $titular = $this->usuarioComConta();
        $nomeAtual = $titular->name;
        $this->sessaoWeb($titular);
        $dados = ['name' => 'Nome Corrigido', 'email' => $titular->email, 'current_password' => 'senha123'];
        $this->patch(route('web.profile.update'), $dados)->assertRedirect(route('web.support'))->assertSessionHasNoErrors();
        $pedido = $titular->chamados()->firstOrFail();
        $this->assertSame($nomeAtual, $titular->refresh()->name);
        $this->assertNull($pedido->decisao);
        $this->assertArrayNotHasKey('current_password', $pedido->dados_solicitados);
        $this->get(route('web.support'))->assertOk()->assertSee('Nome Corrigido')->assertSee($nomeAtual);
        $this->get(route('web.profile'))->assertOk()
            ->assertViewHas('solicitacoesPendentes', fn ($pedidos) => $pedidos->contains('id', $pedido->id));

        $admin = User::factory()->create(['perfil' => User::PERFIL_ADMIN]);
        $this->sessaoWeb($admin);
        $this->get(route('web.admin.tickets.show', $pedido))->assertOk()->assertSee('Nome Corrigido')->assertSee($nomeAtual);
        $this->post(route('web.admin.tickets.approve', $pedido), ['resposta' => 'Correção conferida e autorizada.'])
            ->assertRedirect(route('web.admin.tickets.show', $pedido))->assertSessionHas('sucesso');
        $this->assertSame('Nome Corrigido', $titular->refresh()->name);
        $this->assertSame('Nome Corrigido', $titular->cliente->refresh()->nome);
        $this->assertSame('APROVADA', $pedido->refresh()->decisao);
        $this->assertSame($admin->id, $pedido->decidida_por);

        $this->sessaoWeb($titular);
        $this->get(route('web.support'))->assertOk()->assertSee('Correção conferida e autorizada.');
        $this->get(route('web.profile'))->assertOk()
            ->assertViewHas('solicitacoesPendentes', fn ($pedidos) => $pedidos->isEmpty());
    }

    public function test_senha_e_permissoes_protegem_envio_e_decisao_e_recusa_preserva_cadastro(): void
    {
        $titular = $this->usuarioComConta();
        $nomeAtual = $titular->name;
        $this->sessaoWeb($titular);
        $this->patch(route('web.profile.update'), ['name' => 'Novo Nome', 'email' => $titular->email, 'current_password' => 'incorreta'])
            ->assertSessionHasErrors('current_password');
        $this->assertSame(0, $titular->chamados()->count());
        $pedido = app(SolicitacaoContaService::class)->solicitar($titular, 'ALTERACAO_CADASTRAL', ['name' => 'Novo Nome', 'email' => $titular->email]);
        $this->post(route('web.admin.tickets.approve', $pedido))->assertForbidden();
        $this->get(route('web.admin.tickets.show', $pedido))->assertForbidden();
        $this->sessaoWeb(User::factory()->create(['perfil' => User::PERFIL_ATENDENTE]));
        $this->post(route('web.admin.tickets.approve', $pedido))->assertForbidden();
        $this->post(route('web.admin.tickets.refuse', $pedido), ['resposta' => 'Não autorizado'])->assertForbidden();
        $this->patch(route('web.admin.tickets.reply', $pedido), ['resposta' => 'Concluído sem aprovação', 'status' => 'RESOLVIDO'])
            ->assertSessionHas('erro');
        $this->assertNull($pedido->refresh()->decisao);

        $this->sessaoWeb(User::factory()->create(['perfil' => User::PERFIL_ADMIN]));
        $this->post(route('web.admin.tickets.refuse', $pedido), ['resposta' => '   '])->assertSessionHasErrors('resposta');
        $this->post(route('web.admin.tickets.refuse', $pedido), ['resposta' => 'Dados precisam de correção.'])
            ->assertRedirect(route('web.admin.tickets.show', $pedido))->assertSessionHas('sucesso');
        $this->assertSame($nomeAtual, $titular->refresh()->name);
        $this->assertSame('RECUSADA', $pedido->refresh()->decisao);
        $this->post(route('web.admin.tickets.approve', $pedido))->assertSessionHas('erro');
        $this->assertSame($nomeAtual, $titular->refresh()->name);

        $this->sessaoWeb($titular);
        $this->get(route('web.support'))->assertOk()->assertSee('Dados precisam de correção.');
        $outro = $this->usuarioComConta();
        $this->sessaoWeb($outro);
        $this->get(route('web.support'))->assertOk()->assertDontSee('Dados precisam de correção.');
    }

    public function test_resposta_de_suporte_aparece_na_central_e_no_historico_do_titular(): void
    {
        $titular = $this->usuarioComConta();
        $this->sessaoWeb($titular);
        $this->post(route('web.support.store'), ['assunto' => 'Dúvida de atendimento', 'mensagem' => 'Como consultar meu comprovante?'])
            ->assertRedirect()->assertSessionHas('sucesso');
        $chamado = $titular->chamados()->firstOrFail();
        $this->sessaoWeb(User::factory()->create(['perfil' => User::PERFIL_ATENDENTE]));
        $this->patch(route('web.admin.tickets.reply', $chamado), ['resposta' => 'Estamos verificando seu pedido.', 'status' => 'EM_ATENDIMENTO'])
            ->assertRedirect(route('web.admin.tickets.show', $chamado));
        $this->get(route('web.admin.requests', ['status' => 'em_atendimento', 'tipo' => 'SUPORTE']))->assertOk()
            ->assertViewHas('atendimentos', fn ($lista) => $lista->total() === 1);
        $this->patch(route('web.admin.tickets.reply', $chamado), ['resposta' => 'Abra o lançamento e escolha Comprovante.', 'status' => 'RESOLVIDO'])
            ->assertRedirect(route('web.admin.tickets.show', $chamado));
        $this->get(route('web.admin.requests', ['status' => 'resolvidas', 'tipo' => 'SUPORTE']))->assertOk()
            ->assertViewHas('atendimentos', fn ($lista) => $lista->total() === 1);
        $this->sessaoWeb($titular);
        $this->get(route('web.support'))->assertOk()->assertSee('Estamos verificando seu pedido.')
            ->assertSee('Abra o lançamento e escolha Comprovante.');
    }

    private function sessaoWeb(User $user): void
    {
        $this->app['auth']->forgetGuards();
        $this->actingAs($user, 'web')->withSession([
            'fluxo_api_token' => $user->createToken('web-teste')->plainTextToken,
            'fluxo_ultima_atividade' => now()->timestamp,
        ]);
    }
}
