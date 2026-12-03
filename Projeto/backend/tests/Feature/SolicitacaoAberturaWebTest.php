<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\Conta;
use App\Models\LogAuditoria;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SolicitacaoAberturaWebTest extends TestCase
{
    use RefreshDatabase;

    public function test_cadastro_web_pf_e_pj_entra_em_solicitacoes_mesmo_com_configuracao_legada(): void
    {
        config(['fluxo.kyc.automatico' => true]);
        $pf = $this->solicitarConta();
        $this->post(route('web.register.store'), [
            'tipo_cliente' => 'PJ',
            'razao_social' => 'Empresa de Teste Ltda',
            'cnpj' => '11.222.333/0001-81',
            'representante_legal' => 'Titular da Empresa',
            'email' => 'empresa@fluxo.test',
            'password' => 'senha12345',
            'password_confirmation' => 'senha12345',
        ])->assertRedirect(route('web.login'))->assertSessionHasNoErrors();
        $pj = User::whereEmail('empresa@fluxo.test')->firstOrFail();

        foreach ([$pf, $pj] as $cliente) {
            $this->assertSame(User::PERFIL_CLIENTE, $cliente->perfil);
            $this->assertSame(Conta::ABERTURA_EM_ANALISE, $cliente->conta->status_abertura);
            $this->assertSame(Conta::STATUS_PENDENTE, $cliente->conta->status);
            $this->assertSame(Cliente::STATUS_PENDENTE, $cliente->cliente->status);
            $this->assertFalse($cliente->conta->podeDebitar());
        }

        $this->sessaoWeb(User::factory()->create(['perfil' => User::PERFIL_ADMIN]));
        $this->get(route('web.admin.requests'))->assertOk()
            ->assertViewHas('status', 'pendentes')
            ->assertViewHas('totais', ['pendentes' => 2, 'em_atendimento' => 0, 'aprovadas' => 0, 'recusadas' => 0, 'resolvidas' => 0, 'todas' => 2])
            ->assertSee($pf->email)->assertSee($pj->email);
        $this->get(route('web.admin.dashboard'))->assertOk()->assertViewHas('pendentes', 2);
    }

    public function test_aprovacao_conclui_pedido_atualiza_titular_e_nao_duplica_decisao(): void
    {
        $cliente = $this->solicitarConta();
        $conta = $cliente->conta;
        $admin = User::factory()->create(['perfil' => User::PERFIL_ADMIN]);
        $this->sessaoWeb($admin);

        $this->post(route('web.admin.accounts.approve', $conta))
            ->assertRedirect(route('web.admin.requests', ['status' => 'aprovadas']))
            ->assertSessionHas('sucesso');
        $this->assertTrue($conta->refresh()->podeDebitar());
        $this->assertSame($admin->id, $conta->abertura_decidida_por);
        $this->assertNull($conta->motivo_recusa_abertura);
        $this->assertSame(Cliente::STATUS_ATIVO, $cliente->cliente->refresh()->status);
        $decididaEm = $conta->status_abertura_atualizado_em->toDateTimeString();

        $outroAdmin = User::factory()->create(['perfil' => User::PERFIL_ADMIN]);
        $this->sessaoWeb($outroAdmin);
        $this->travel(1)->minutes();
        $this->post(route('web.admin.accounts.approve', $conta))->assertRedirect();
        $this->assertSame($admin->id, $conta->refresh()->abertura_decidida_por);
        $this->assertSame($decididaEm, $conta->status_abertura_atualizado_em->toDateTimeString());
        $this->assertSame(1, LogAuditoria::where('operacao', 'KYC_APROVADO')->where('registro_id', $conta->id)->count());

        $this->get(route('web.admin.requests'))->assertOk()
            ->assertViewHas('atendimentos', fn ($lista) => $lista->total() === 0)
            ->assertViewHas('totais', ['pendentes' => 0, 'em_atendimento' => 0, 'aprovadas' => 1, 'recusadas' => 0, 'resolvidas' => 0, 'todas' => 1]);
        $this->get(route('web.admin.requests', ['status' => 'aprovadas']))->assertOk()->assertSee($cliente->email);
        $this->from(route('web.admin.accounts.show', $conta))
            ->post(route('web.admin.accounts.reject', $conta), ['motivo' => 'Decisão concorrente'])
            ->assertSessionHas('erro');
        $this->assertSame(Conta::ABERTURA_APROVADA, $conta->refresh()->status_abertura);

        $this->sessaoWeb($cliente);
        $this->get(route('web.dashboard'))->assertOk()->assertSee('Abertura aprovada');
    }

    public function test_recusa_conclui_pedido_preserva_motivo_e_cliente_consegue_consultar_decisao(): void
    {
        $cliente = $this->solicitarConta();
        $conta = $cliente->conta;
        $admin = User::factory()->create(['perfil' => User::PERFIL_ADMIN]);
        $this->sessaoWeb($admin);
        $motivo = 'Documentação insuficiente para concluir a abertura.';

        $this->post(route('web.admin.accounts.reject', $conta), ['motivo' => $motivo])
            ->assertRedirect(route('web.admin.requests', ['status' => 'recusadas']))
            ->assertSessionHas('sucesso');
        $this->assertSame(Conta::ABERTURA_RECUSADA, $conta->refresh()->status_abertura);
        $this->assertSame(Conta::STATUS_BLOQUEADA, $conta->status);
        $this->assertSame($motivo, $conta->motivo_recusa_abertura);
        $this->assertSame($admin->id, $conta->abertura_decidida_por);
        $this->assertSame(Cliente::STATUS_BLOQUEADO, $cliente->cliente->refresh()->status);
        $this->assertFalse($conta->podeDebitar());

        $this->post(route('web.admin.accounts.reject', $conta), ['motivo' => $motivo])->assertRedirect();
        $this->assertSame(1, LogAuditoria::where('operacao', 'KYC_RECUSADO')->where('registro_id', $conta->id)->count());
        $this->post(route('web.admin.accounts.approve', $conta))->assertSessionHas('erro');
        $this->assertSame(Conta::ABERTURA_RECUSADA, $conta->refresh()->status_abertura);
        $this->get(route('web.admin.requests'))->assertOk()
            ->assertViewHas('atendimentos', fn ($lista) => $lista->total() === 0)
            ->assertViewHas('totais', ['pendentes' => 0, 'em_atendimento' => 0, 'aprovadas' => 0, 'recusadas' => 1, 'resolvidas' => 0, 'todas' => 1]);
        $this->get(route('web.admin.requests', ['status' => 'recusadas']))->assertOk()->assertSee($cliente->email);

        // A recusa bloqueia movimentações, mas permite ao titular ler o resultado.
        $this->post(route('web.logout'))->assertRedirect(route('web.login'));
        $this->post(route('web.login.store'), ['email' => $cliente->email, 'password' => 'senha12345'])
            ->assertRedirect(route('web.home'));
        $this->get(route('web.dashboard'))->assertOk()->assertSee('Solicitação de abertura recusada')->assertSee($motivo);

        $fisica = DB::table('audit_contas')->where('registro_id', (string) $conta->id)
            ->where('operacao', 'UPDATE')->latest('id')->first();
        $this->assertSame('[MASCARADO]', json_decode($fisica->depois_integral, true)['motivo_recusa_abertura']);
        $central = LogAuditoria::where('tabela', 'contas')->where('registro_id', (string) $conta->id)
            ->where('operacao', 'UPDATE')->latest('id')->firstOrFail();
        $this->assertSame('[MASCARADO]', $central->depois['motivo_recusa_abertura']);
    }

    public function test_cliente_nao_pode_listar_ou_decidir_solicitacoes(): void
    {
        $cliente = $this->solicitarConta();
        $this->get(route('web.admin.requests'))->assertRedirect(route('web.login'));
        $this->sessaoWeb($cliente);
        $this->get(route('web.admin.requests'))->assertForbidden();
        $this->post(route('web.admin.accounts.approve', $cliente->conta))->assertForbidden();
        $this->post(route('web.admin.accounts.reject', $cliente->conta), ['motivo' => 'Tentativa indevida'])->assertForbidden();
        $this->assertSame(Conta::ABERTURA_EM_ANALISE, $cliente->conta->refresh()->status_abertura);
    }

    public function test_recusa_exige_motivo_e_aprovacao_preserva_idade_minima(): void
    {
        config(['fluxo.kyc.idade_minima' => 18]);
        $cliente = $this->solicitarConta(['data_nascimento' => now()->subYears(15)->toDateString()]);
        $this->sessaoWeb(User::factory()->create(['perfil' => User::PERFIL_ADMIN]));
        $this->post(route('web.admin.accounts.reject', $cliente->conta), ['motivo' => '   '])
            ->assertSessionHasErrors('motivo');
        $this->post(route('web.admin.accounts.approve', $cliente->conta))->assertSessionHas('erro');
        $this->assertSame(Conta::ABERTURA_EM_ANALISE, $cliente->conta->refresh()->status_abertura);
        $this->assertNull($cliente->conta->abertura_decidida_por);
        $this->post(route('web.admin.accounts.reject', $cliente->conta), ['motivo' => 'Idade mínima não atendida.'])
            ->assertRedirect(route('web.admin.requests', ['status' => 'recusadas']));
    }

    private function solicitarConta(array $dados = []): User
    {
        $dados = array_merge([
            'tipo_cliente' => 'PF',
            'nome' => 'Titular da Solicitação',
            'email' => 'solicitante@fluxo.test',
            'cpf' => $this->cpfAleatorio(),
            'data_nascimento' => '1990-05-10',
            'password' => 'senha12345',
            'password_confirmation' => 'senha12345',
            'perfil' => 'ADMIN', // O autocadastro nunca promove o titular.
        ], $dados);
        $this->post(route('web.register.store'), $dados)->assertRedirect(route('web.login'))->assertSessionHasNoErrors();

        return User::whereEmail($dados['email'])->firstOrFail();
    }

    private function sessaoWeb(User $user): void
    {
        $this->actingAs($user, 'web')->withSession([
            'fluxo_api_token' => $user->createToken('web-teste')->plainTextToken,
            'fluxo_ultima_atividade' => now()->timestamp,
        ]);
    }
}
