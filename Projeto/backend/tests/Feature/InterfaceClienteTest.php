<?php

namespace Tests\Feature;

use App\Models\Item;
use App\Models\ChamadoSuporte;
use App\Models\Plano;
use App\Models\User;
use App\Services\CartoesService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class InterfaceClienteTest extends TestCase
{
    use RefreshDatabase;

    public function test_inicio_oculta_aprovacao_e_abre_transferencia_na_modalidade_correta(): void
    {
        $titular = $this->usuarioComConta();
        $this->autenticarWeb($titular);

        $this->get(route('web.dashboard'))->assertOk()->assertSee('Saldo disponível')
            ->assertDontSee('Abertura aprovada')->assertDontSee('Sua solicitação foi concluída')
            ->assertSee(route('web.transferencia', ['tipo' => 'CONTA']));
        $this->get(route('web.transferencia', ['tipo' => 'CONTA']))->assertOk()->assertSee('value="CONTA" checked', false);
        $this->get(route('web.transferencia'))->assertOk()->assertSee('value="PIX" checked', false);
    }

    public function test_estados_vazios_exibem_texto_e_catalogo_esta_disponivel_apos_migrar(): void
    {
        $this->autenticarWeb($this->usuarioComConta());

        foreach ([
            'cards' => 'Você ainda não tem cartões',
            'subscriptions' => 'Sem planos contratados',
            'travel' => 'Nenhum aviso ativo ou agendado',
            'support' => 'Você ainda não tem atendimentos',
            'pix' => 'Nenhum Pix recente',
        ] as $pagina => $texto) {
            $this->get(route('web.'.$pagina))->assertOk()->assertSee($texto)->assertDontSee('@include(', false);
        }

        $this->get(route('web.subscriptions'))
            ->assertSee('Contratar Fluxo Essencial')
            ->assertSee('Nenhuma recorrência identificada');
    }

    public function test_fluxo_web_de_assinatura_exibe_itens_cobranca_e_cancelamento(): void
    {
        $user = $this->usuarioComConta();
        $this->autenticarWeb($user);

        $plano = Plano::where('nome', 'Fluxo Mais')->firstOrFail();
        $item = Item::where('nome', 'Seguro de conta')->firstOrFail();
        $this->post(route('web.subscriptions.store'), ['plano_id' => $plano->id, 'dia_cobranca' => 21])
            ->assertRedirect()->assertSessionHas('sucesso', 'Plano contratado.');

        $assinatura = $user->cliente->assinaturas()->firstOrFail();
        $this->post(route('web.subscriptions.items.store', $assinatura), ['item_id' => $item->id])->assertRedirect();

        $this->get(route('web.subscriptions'))->assertOk()
            ->assertSee('Dia de cobrança 21')
            ->assertSee('Cobranças recentes')
            ->assertSee('Seguro de conta')
            ->assertDontSee('Contratar Fluxo Mais');

        $this->delete(route('web.subscriptions.items.delete', [$assinatura, $item]), ['motivo' => 'Solicitação de teste'])->assertRedirect();
        $this->delete(route('web.subscriptions.delete', $assinatura))->assertRedirect();
        $this->get(route('web.subscriptions'))->assertOk()->assertSee('Cancelada')->assertSee('Contratar Fluxo Mais');
    }

    public function test_simulador_autoriza_apenas_cartao_do_cliente_e_reutiliza_comprovante(): void
    {
        config(['services.fluxo.simulacoes_financeiras' => true]);
        $user = $this->usuarioComConta([], 10000);
        $cartoes = app(CartoesService::class);
        $proprio = $cartoes->emitirFisico($user->conta, 'DEBITO');
        $outro = $cartoes->emitirFisico($this->usuarioComConta()->conta, 'DEBITO');
        $this->autenticarWeb($user);

        $this->get(route('web.cards'))->assertOk()->assertSee('Simular compra')->assertSee('Cartão de débito físico');
        $dados = ['valor_simulacao' => '25,00', 'estabelecimento' => 'Mercado', 'idempotencia' => (string) Str::uuid()];
        $this->post(route('web.cards.simulation'), ['cartao_id' => $outro->id] + $dados)->assertNotFound();

        $dados['cartao_id'] = $proprio->id;
        $primeira = $this->post(route('web.cards.simulation'), $dados)->assertRedirect();
        $this->post(route('web.cards.simulation'), $dados)->assertRedirect($primeira->headers->get('Location'));
        $this->assertSame(7500, $user->conta->saldo());

        $idCompra = DB::table('compras_debito_simuladas')->where('cartao_id', $proprio->id)->value('id');
        $lista = route('web.cards.purchases', $proprio);
        $this->get($lista)->assertOk()->assertSee('Mercado')->assertSee('Contestar compra');
        $this->get(route('web.cards.purchases', $outro))->assertNotFound();
        $this->from($lista)->post(route('web.cards.purchase-dispute', [$proprio, $idCompra]),
            ['motivo' => 'Preciso conferir este lançamento.'])->assertRedirect($lista);
        $this->get($lista)->assertOk()->assertSee('Contestação #')->assertDontSee('Contestar compra');
    }

    public function test_emissao_e_decisao_de_cartao_no_backoffice_web(): void
    {
        $titular = $this->usuarioComConta();
        $this->autenticarWeb($titular);
        $this->post(route('web.cards.store'), ['modalidade' => 'DEBITO'])->assertRedirect(route('web.cards'));
        $pedido = ChamadoSuporte::where('tipo', ChamadoSuporte::TIPO_EMISSAO_CARTAO)->sole();
        $this->get(route('web.cards'))->assertOk()->assertSee('Emissões em análise')->assertDontSee('Cartão de débito físico');

        $this->autenticarWeb(User::factory()->create(['perfil' => User::PERFIL_ADMIN]));
        $this->get(route('web.admin.requests', ['tipo' => 'EMISSAO_CARTAO']))
            ->assertOk()->assertSee('Emissão de cartão');
        $this->get(route('web.admin.tickets.show', $pedido))->assertOk()->assertSee('Limite inicial do cartão');
        $this->post(route('web.admin.tickets.approve', $pedido), ['limite_emissao' => '730,50'])
            ->assertRedirect(route('web.admin.tickets.show', $pedido));
        $this->assertSame(73050, $pedido->refresh()->limite_emissao_centavos);

        $this->autenticarWeb($titular);
        $this->get(route('web.cards'))->assertOk()->assertSee('Cartão de débito físico')->assertSee('730,50')
            ->assertDontSee('Emissões em análise');
    }

    public function test_cancelamento_web_move_cartao_do_titular_para_o_historico(): void
    {
        $titular = $this->usuarioComConta();
        $outro = $this->usuarioComConta();
        $cartoes = app(CartoesService::class);
        $fisico = $cartoes->emitirFisico($titular->conta, 'DEBITO');
        $cartaoDeOutroTitular = $cartoes->emitirFisico($outro->conta, 'DEBITO');
        $this->autenticarWeb($titular);

        $this->get(route('web.cards'))->assertOk()->assertSee('Cancelar cartão')
            ->assertSee('Os cartões virtuais vinculados também serão cancelados.');
        $this->post(route('web.cards.cancel', $cartaoDeOutroTitular), ['_method' => 'DELETE'])->assertNotFound();
        $destino = route('web.cards', ['historico' => 1]);
        $this->post(route('web.cards.cancel', $fisico), ['_method' => 'DELETE'])
            ->assertRedirect($destino)->assertSessionHas('sucesso', 'Cartão cancelado definitivamente.');
        $this->get($destino)->assertOk()->assertSee('Cartões cancelados')->assertSee('Compras e contestações')
            ->assertDontSee('Desbloquear cartão')->assertDontSee('Cancelar cartão');
    }

    public function test_edicao_e_exclusao_de_aviso_preservam_historico_na_web(): void
    {
        $titular = $this->usuarioComConta();
        $cartao = app(CartoesService::class)->emitirFisico($titular->conta, 'DEBITO');
        $this->autenticarWeb($titular);
        $dados = [
            'cartao_id' => $cartao->id, 'localidades' => 'Lisboa, Porto',
            'data_inicio' => now()->addDay()->toDateString(), 'data_fim' => now()->addDays(2)->toDateString(),
        ];
        $this->post(route('web.travel.store'), $dados)->assertRedirect(route('web.travel'));
        $aviso = $titular->conta->avisosViagem()->sole();
        $this->get(route('web.travel', ['editar' => $aviso->id]))->assertOk()->assertSee('Editar aviso')->assertSee('LISBOA, PORTO');
        $dados['localidades'] = 'Braga';
        $this->patch(route('web.travel.update', $aviso), $dados)->assertRedirect(route('web.travel'));
        $this->delete(route('web.travel.delete', $aviso))->assertRedirect(route('web.travel'));
        $this->get(route('web.travel'))->assertOk()->assertSee('Histórico de avisos (1)')
            ->assertSee('BRAGA')->assertSee('LISBOA, PORTO')->assertSee('Cancelado');
    }

    public function test_consulta_web_de_virtual_exige_senha_e_titular(): void
    {
        $titular = $this->usuarioComConta();
        $servico = app(CartoesService::class);
        $fisico = $servico->emitirFisico($titular->conta, 'DEBITO');
        $virtual = $servico->gerarVirtual($fisico);
        $formulario = route('web.cards.virtual-data', $virtual);
        $consulta = route('web.cards.virtual-reveal', $virtual);

        $this->autenticarWeb($this->usuarioComConta());
        $this->get($formulario)->assertNotFound();
        $this->post($consulta, ['current_password' => 'senha123'])->assertNotFound();
        $this->autenticarWeb($titular);
        $this->get($formulario)->assertOk()->assertSee('Senha atual')->assertDontSee('Código de segurança');
        $this->from($formulario)->post($consulta, ['current_password' => 'incorreta'])
            ->assertRedirect($formulario)->assertSessionHasErrors('current_password');
        $resposta = $this->post($consulta, ['current_password' => 'senha123'])->assertOk()->assertSee('Código de segurança');
        $this->assertStringContainsString('no-store', $resposta->headers->get('Cache-Control'));
        $numeroFormatado = implode(' ', str_split($virtual->virtual()->firstOrFail()->numero_cartao, 4));
        $resposta->assertSee($numeroFormatado);
        $this->get(route('web.cards'))->assertOk()->assertDontSee($numeroFormatado);
    }

    private function autenticarWeb(User $user): void
    {
        $this->actingAs($user, 'web')->withSession([
            'fluxo_api_token' => $user->createToken('sessao-web')->plainTextToken,
            'fluxo_ultima_atividade' => now()->timestamp,
        ]);
    }
}
