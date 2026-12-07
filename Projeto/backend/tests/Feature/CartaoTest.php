<?php

namespace Tests\Feature;

use App\Models\AssinaturaCartao;
use App\Models\Cartao;
use App\Models\ChamadoSuporte;
use App\Models\User;
use App\Services\AvisoViagemService;
use App\Services\CartoesService;
use App\Services\CentralAtendimentoService;
use App\Services\CompraDebitoSimuladaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CartaoTest extends TestCase
{
    use RefreshDatabase;

    public function test_emissao_fisica_aguarda_decisao_com_limite_e_limita_pedidos_por_modalidade(): void
    {
        $user = $this->usuarioComConta();

        $this->withHeaders($this->autenticarSem2fa($user));
        $dados = ['modalidade' => 'DEBITO'];
        $protocolo = $this->postJson("{$this->api}/cartoes", $dados)
            ->assertAccepted()->assertJsonMissingPath('cartao')->json('solicitacao.id');
        $this->postJson("{$this->api}/cartoes", $dados)->assertAccepted()->assertJsonPath('solicitacao.id', $protocolo);
        $pedidoCredito = $this->postJson("{$this->api}/cartoes", ['modalidade' => 'CREDITO'])
            ->assertAccepted()->json('solicitacao.id');
        $this->getJson("{$this->api}/cartoes")->assertOk()->assertJsonCount(0, 'cartoes')
            ->assertJsonCount(2, 'emissoes_pendentes')->assertJsonCount(0, 'modalidades_disponiveis');
        $this->postJson("{$this->api}/backoffice/solicitacoes/{$protocolo}/aprovar", [
            'resposta' => 'Aprovação indevida', 'limite_emissao_centavos' => 30000,
        ])->assertForbidden();

        $admin = User::factory()->create(['perfil' => User::PERFIL_ADMIN]);
        $aprovar = "{$this->api}/backoffice/solicitacoes/{$protocolo}/aprovar";
        $this->withHeaders($this->autenticarSem2fa($admin))->postJson($aprovar, ['resposta' => 'Aprovado.'])->assertUnprocessable();
        $cartaoId = $this->postJson($aprovar, ['resposta' => 'Aprovado.', 'limite_emissao_centavos' => 30000])
            ->assertOk()->assertJsonPath('solicitacao.limite_emissao_centavos', 30000)->json('solicitacao.cartao_emitido_id');
        $this->postJson($aprovar, ['resposta' => 'Aprovado.', 'limite_emissao_centavos' => 30000])
            ->assertOk()->assertJsonPath('solicitacao.cartao_emitido_id', $cartaoId);
        $this->postJson("{$this->api}/backoffice/solicitacoes/{$pedidoCredito}/recusar", ['resposta' => 'Pedido recusado.'])
            ->assertOk()->assertJsonPath('solicitacao.decisao', 'RECUSADA');
        $this->withHeaders($this->autenticarSem2fa($user))->getJson("{$this->api}/cartoes/{$cartaoId}")
            ->assertOk()->assertJsonPath('cartao.modalidade', 'DEBITO')
            ->assertJsonPath('cartao.limite_atual_centavos', 30000)
            ->assertJsonPath('cartao.fisico.permite_compras_online', false);
        $this->postJson("{$this->api}/cartoes", $dados)->assertConflict();
        $this->assertSame(1, $user->conta->cartoes()->count());
        $this->getJson("{$this->api}/solicitacoes/{$pedidoCredito}")
            ->assertOk()->assertJsonPath('solicitacao.decisao', 'RECUSADA')->assertJsonPath('solicitacao.cartao_emitido_id', null);
        $this->postJson("{$this->api}/cartoes", ['modalidade' => 'CREDITO'])
            ->assertAccepted()->assertJsonPath('solicitacao.id', fn ($id) => $id !== $pedidoCredito);
    }

    public function test_gera_virtual_a_partir_do_fisico_ativo(): void
    {
        $user = $this->usuarioComConta();
        $h = $this->autenticarSem2fa($user);

        $cartaoId = app(CartoesService::class)->emitirFisico($user->conta, 'CREDITO')->id;

        $pedido = $this->withHeaders($h)->postJson("{$this->api}/cartoes/{$cartaoId}/virtual")
            ->assertAccepted()->assertJsonMissingPath('cartao')->json('solicitacao.id');
        $this->getJson("{$this->api}/cartoes/{$cartaoId}")->assertJsonPath('cartao.fisico.cartao_virtual_id', null);
        $this->getJson("{$this->api}/cartoes/{$cartaoId}")->assertJsonPath('cartao.protocolo_virtual_pendente', $pedido);
        $admin = User::factory()->create(['perfil' => User::PERFIL_ADMIN]);
        $this->withHeaders($this->autenticarSem2fa($admin));
        $aprovar = "{$this->api}/backoffice/solicitacoes/{$pedido}/aprovar";
        $this->postJson($aprovar, ['resposta' => 'Aprovado.', 'limite_emissao_centavos' => 200001])->assertUnprocessable();
        $virtual = $this->postJson($aprovar, ['resposta' => 'Aprovado.', 'limite_emissao_centavos' => 120000])
            ->assertOk()->json('solicitacao.cartao_emitido_id');

        $this->withHeaders($this->autenticarSem2fa($user))->getJson("{$this->api}/cartoes/{$cartaoId}")
            ->assertOk()->assertJsonPath('cartao.fisico.cartao_virtual_id', $virtual);
        $this->getJson("{$this->api}/cartoes/{$virtual}")
            ->assertOk()->assertJsonPath('cartao.fisico', null)->assertJsonStructure(['cartao' => ['virtual' => ['gerado_em']]]);

        $this->assertDatabaseHas('cartoes_virtuais', ['cartao_fisico_id' => Cartao::find($cartaoId)->fisico->id]);
    }

    public function test_contestacao_e_vinculada_a_compra_do_titular_e_nao_repete_protocolo(): void
    {
        config(['services.fluxo.simulacoes_financeiras' => true]);
        $user = $this->usuarioComConta([], 10000);
        $outro = $this->usuarioComConta();
        $cartao = app(CartoesService::class)->emitirFisico($user->conta, 'DEBITO', limiteCentavos: 2500);
        $outroCartao = app(CartoesService::class)->emitirFisico($outro->conta, 'DEBITO');
        app(CompraDebitoSimuladaService::class)->comprar($cartao, 2500, 'Mercado', 'contestacao-teste');

        $url = "{$this->api}/cartoes/{$cartao->id}/compras";
        $this->withHeaders($this->autenticarSem2fa($user));
        $this->postJson("{$url}-simuladas", ['estabelecimento' => 'Mercado', 'valor_centavos' => 2501], ['Idempotency-Key' => 'acima-do-limite'])
            ->assertUnprocessable()->assertJsonPath('erro', 'A compra ultrapassa o limite atual deste cartão.');
        $this->deleteJson("{$this->api}/cartoes/{$cartao->id}")->assertOk();
        $compra = $this->getJson($url)->assertOk()->assertJsonPath('compras.0.pode_contestar', true)->json('compras.0.id');
        $dados = ['motivo' => 'Não reconheço esta compra.'];
        $protocolo = $this->postJson("{$url}/{$compra}/contestar", $dados)
            ->assertCreated()->assertJsonPath('chamado.tipo_descricao', 'Contestação de compra')->json('chamado.id');
        $this->postJson("{$url}/{$compra}/contestar", $dados)->assertOk()->assertJsonPath('chamado.id', $protocolo);
        $this->getJson($url)->assertOk()->assertJsonPath('compras.0.protocolo', $protocolo)
            ->assertJsonPath('compras.0.pode_contestar', false);
        $this->getJson("{$this->api}/chamados")->assertJsonPath('chamados.0.id', $protocolo);

        $this->withHeaders($this->autenticarSem2fa($outro))->getJson($url)->assertNotFound();
        $this->postJson("{$this->api}/cartoes/{$outroCartao->id}/compras/{$compra}/contestar", $dados)->assertNotFound();
        $this->assertSame(7500, $user->conta->saldo());
        $this->assertSame(1, ChamadoSuporte::where('compra_debito_id', $compra)->count());
        $this->assertSame(1, app(CentralAtendimentoService::class)->totais('CONTESTACAO_COMPRA')['pendentes']);
    }

    public function test_cancelar_fisico_bloqueado_cancela_virtuais_e_preserva_o_estado_ao_repetir(): void
    {
        config(['services.fluxo.simulacoes_financeiras' => true]);
        $titular = $this->usuarioComConta([], 10000);
        $servico = app(CartoesService::class);
        $fisico = $servico->emitirFisico($titular->conta, 'DEBITO');
        $virtualAntigo = $servico->gerarVirtual($fisico);
        $virtualAntigo->virtual->update(['expira_em' => now()->subDay()]);
        $virtual = $servico->gerarVirtual($fisico);
        $servico->definirComprasOnline($fisico, true);
        $servico->bloqueio($fisico, true);

        $url = "{$this->api}/cartoes/{$fisico->id}";
        $this->withHeaders($this->autenticarSem2fa($this->usuarioComConta()))->deleteJson($url)->assertNotFound();
        $this->withHeaders($this->autenticarSem2fa($titular))->getJson($url)->assertJsonPath('cartao.pode_cancelar', true);
        $this->patchJson("{$url}/limite", ['limite_centavos' => 10000])->assertOk();
        $pedido = $this->patchJson("{$url}/limite", ['limite_centavos' => 15000])->assertAccepted()->json('solicitacao.id');

        $this->deleteJson($url)->assertOk()->assertJsonPath('cartao.status', 'CANCELADO')
            ->assertJsonPath('cartao.fisico.permite_compras_online', false);
        $this->deleteJson($url)->assertOk()->assertJsonPath('cartao.status', 'CANCELADO');
        $this->getJson($url)->assertOk()->assertJsonPath('cartao.pode_cancelar', false);
        $this->assertSame(Cartao::STATUS_CANCELADO, $virtualAntigo->refresh()->status);
        $this->assertSame(Cartao::STATUS_CANCELADO, $virtual->refresh()->status);
        $this->assertDatabaseCount('cartoes', 3);
        $this->assertSame(3, DB::table('logs_auditoria')->where('operacao', 'CARTAO_CANCELADO')->count());
        $this->assertFalse(ChamadoSuporte::findOrFail($pedido)->pendente());
        $this->patchJson("{$url}/bloqueio", ['bloquear' => false])->assertUnprocessable();
        $this->patchJson("{$url}/compras-online", ['permitir' => true])->assertUnprocessable();
        $this->patchJson("{$url}/limite", ['limite_centavos' => 1000])->assertUnprocessable();
        $this->postJson("{$this->api}/cartoes/{$virtual->id}/compras-simuladas", ['valor_centavos' => 1000, 'estabelecimento' => 'Mercado'],
            ['Idempotency-Key' => 'cartao-cancelado'])->assertUnprocessable();
        $this->postJson("{$this->api}/cartoes", ['modalidade' => 'DEBITO'])->assertAccepted();
    }

    public function test_cancelar_so_o_virtual_libera_novo_pedido_e_preserva_o_fisico(): void
    {
        $titular = $this->usuarioComConta();
        $servico = app(CartoesService::class);
        $fisico = $servico->emitirFisico($titular->conta, 'DEBITO');
        $virtual = $servico->gerarVirtual($fisico);
        $url = "{$this->api}/cartoes/{$virtual->id}";

        $this->withHeaders($this->autenticarSem2fa($titular))->deleteJson($url)
            ->assertOk()->assertJsonPath('cartao.status', 'CANCELADO');
        $this->postJson("{$url}/dados-virtuais", ['current_password' => 'senha123'])->assertConflict();
        $this->getJson("{$this->api}/cartoes/{$fisico->id}")->assertOk()->assertJsonPath('cartao.status', 'ATIVO')
            ->assertJsonPath('cartao.pode_solicitar_virtual', true);
        $this->postJson("{$this->api}/cartoes/{$fisico->id}/virtual")->assertAccepted();
    }

    public function test_nao_permite_gerar_segundo_cartao_virtual_para_mesmo_fisico(): void
    {
        $user = $this->usuarioComConta();
        $h = $this->autenticarSem2fa($user);

        $servico = app(CartoesService::class);
        $fisico = $servico->emitirFisico($user->conta, 'DEBITO');
        $cartaoId = $fisico->id;
        $virtual = $servico->gerarVirtual($fisico);

        $this->withHeaders($h)->postJson("{$this->api}/cartoes/{$cartaoId}/virtual")
            ->assertConflict();
        $virtual->virtual->update(['expira_em' => now()->subDay()]);
        $this->postJson("{$this->api}/cartoes/{$cartaoId}/virtual")->assertAccepted();
    }

    public function test_virtual_nao_pode_ser_gerado_de_cartao_bloqueado(): void
    {
        $user = $this->usuarioComConta();
        $h = $this->autenticarSem2fa($user);

        $cartaoId = app(CartoesService::class)->emitirFisico($user->conta, 'DEBITO')->id;

        $this->withHeaders($h)->patchJson("{$this->api}/cartoes/{$cartaoId}/bloqueio", ['bloquear' => true]);

        $this->withHeaders($h)->postJson("{$this->api}/cartoes/{$cartaoId}/virtual")
            ->assertConflict();
    }

    public function test_dados_virtuais_exigem_titular_e_senha_e_nao_entram_na_listagem_ou_cache(): void
    {
        $user = $this->usuarioComConta();
        $outro = $this->usuarioComConta();
        $servico = app(CartoesService::class);
        $fisico = $servico->emitirFisico($user->conta, 'DEBITO');
        $virtual = $servico->gerarVirtual($fisico);
        $rota = "{$this->api}/cartoes/{$virtual->id}/dados-virtuais";
        $this->withHeaders($this->autenticarSem2fa($outro))->postJson($rota, ['current_password' => 'senha123'])->assertNotFound();
        $this->withHeaders($this->autenticarSem2fa($user) + ['Idempotency-Key' => 'consulta-de-dados']);
        $this->postJson("{$this->api}/cartoes/{$fisico->id}/dados-virtuais", ['current_password' => 'senha123'])->assertNotFound();
        $resposta = $this->postJson($rota, ['current_password' => 'senha123'])->assertOk();
        $dados = $resposta->json('dados');
        $this->assertStringContainsString('no-store', $resposta->headers->get('Cache-Control'));
        $this->assertMatchesRegularExpression('/^0000[0-9]{12}$/', $dados['numero_cartao']);
        $this->assertStringEndsWith(substr($virtual->numero_mascarado, -4), $dados['numero_cartao']);
        $this->assertMatchesRegularExpression('/^[0-9]{3}$/', $dados['cvv']);
        $this->assertNotSame($dados['numero_cartao'], $virtual->virtual()->first()->getRawOriginal('numero_cartao'));
        $this->assertNotSame($dados['cvv'], $virtual->virtual()->first()->getRawOriginal('cvv'));
        $this->postJson($rota, ['current_password' => 'senha123'])->assertOk()->assertJsonPath('dados', $dados);
        $this->postJson($rota, ['current_password' => 'incorreta'])->assertUnprocessable();
        $auditoria = DB::table('audit_cartoes_virtuais')->where('registro_id', (string) $virtual->virtual->id)
            ->where('operacao', 'UPDATE')->latest('id')->value('depois');
        $this->assertJson($auditoria);
        $this->assertSame('[MASCARADO]', json_decode($auditoria, true)['numero_cartao']);
        $this->assertSame('[PROTEGIDO]', json_decode($auditoria, true)['cvv']);
        $this->assertSame('[PROTEGIDO]', json_decode($auditoria, true)['expira_em']);
        $auditoriaCartao = DB::table('audit_cartoes')->where('registro_id', (string) $virtual->id)
            ->latest('id')->value('depois');
        $this->assertSame('[PROTEGIDO]', json_decode($auditoriaCartao, true)['validade']);
        $this->getJson("{$this->api}/cartoes/{$virtual->id}")
            ->assertJsonMissingPath('cartao.validade')->assertJsonMissingPath('cartao.virtual.expira_em')
            ->assertJsonMissingPath('cartao.virtual.cvv')->assertJsonMissingPath('cartao.virtual.numero_cartao');
    }

    public function test_limite_acima_do_teto_e_recusado(): void
    {
        $user = $this->usuarioComConta();
        $h = $this->autenticarSem2fa($user);

        $cartaoId = app(CartoesService::class)->emitirFisico($user->conta, 'CREDITO')->id;

        $this->withHeaders($h)->patchJson("{$this->api}/cartoes/{$cartaoId}/limite", ['limite_centavos' => 9999999])
            ->assertStatus(422);

        $this->withHeaders($h)->patchJson("{$this->api}/cartoes/{$cartaoId}/limite", ['limite_centavos' => 150000])
            ->assertOk()
            ->assertJsonPath('cartao.limite_atual_centavos', 150000);
    }

    public function test_flag_de_compras_online_so_existe_no_fisico(): void
    {
        $user = $this->usuarioComConta();
        $h = $this->autenticarSem2fa($user);

        $cartaoId = app(CartoesService::class)->emitirFisico($user->conta, 'DEBITO')->id;

        $this->withHeaders($h)->patchJson("{$this->api}/cartoes/{$cartaoId}/compras-online", ['permitir' => true])
            ->assertOk()
            ->assertJsonPath('permite_compras_online', true);

        $this->assertTrue(Cartao::find($cartaoId)->fisico->permite_compras_online);
    }

    public function test_registra_e_cancela_aviso_de_viagem_no_cartao(): void
    {
        $user = $this->usuarioComConta();
        $h = $this->autenticarSem2fa($user);

        $cartaoId = app(CartoesService::class)->emitirFisico($user->conta, 'CREDITO')->id;

        $dados = [
            'cartao_id' => $cartaoId,
            'localidades' => ['Lisboa', 'Porto'],
            'data_inicio' => now()->toDateString(),
            'data_fim' => now()->addDays(7)->toDateString(),
        ];
        $avisoId = $this->withHeaders($h)->postJson("{$this->api}/avisos-viagem", $dados)
            ->assertCreated()
            ->assertJsonPath('aviso.status', 'ATIVO')
            ->json('aviso.id');

        $this->withHeaders($h)->getJson("{$this->api}/avisos-viagem")
            ->assertOk()
            ->assertJsonCount(1, 'avisos');

        $dados['localidades'] = ['Braga'];
        $url = "{$this->api}/avisos-viagem/{$avisoId}";
        $outro = $this->usuarioComConta();
        $this->withHeaders($this->autenticarSem2fa($outro))->patchJson($url, $dados)->assertNotFound();
        $this->withHeaders($this->autenticarSem2fa($user))->patchJson($url, $dados)->assertOk()
            ->assertJsonPath('aviso.localidades.0', 'BRAGA')
            ->assertJsonPath('aviso.historico.0.localidades.0', 'LISBOA')
            ->assertJsonPath('aviso.historico.1.acao', 'EDITADO');
        $this->withHeaders($h)->deleteJson("{$this->api}/avisos-viagem/{$avisoId}")
            ->assertOk()
            ->assertJsonPath('aviso.status', 'CANCELADO')->assertJsonPath('aviso.historico.2.acao', 'CANCELADO');
        $this->patchJson($url, $dados)->assertConflict();
    }

    public function test_lista_e_cancela_assinatura_recorrente_do_cartao(): void
    {
        $user = $this->usuarioComConta();
        $h = $this->autenticarSem2fa($user);

        $cartaoId = app(CartoesService::class)->emitirFisico($user->conta, 'CREDITO')->id;

        $recorrencia = AssinaturaCartao::create([
            'cartao_id' => $cartaoId,
            'conta_id' => $user->conta->id,
            'identificador_estabelecimento' => 'NETFLIX-BR',
            'nome_estabelecimento' => 'Netflix',
            'periodicidade' => 'MENSAL',
            'valor_estimado_centavos' => 3990,
            'status' => 'ATIVA',
            'origem' => 'DETECTADA',
            'confianca' => 0.95,
        ]);

        $this->withHeaders($h)->getJson("{$this->api}/assinaturas-cartao?cartao_id={$cartaoId}")
            ->assertOk()
            ->assertJsonCount(1, 'assinaturas_cartao');

        $this->withHeaders($h)->deleteJson("{$this->api}/assinaturas-cartao/{$recorrencia->id}")
            ->assertOk();

        $this->assertDatabaseHas('assinaturas_cartao', [
            'id' => $recorrencia->id,
            'status' => 'CANCELADA',
        ]);
    }

    public function test_aviso_de_viagem_so_autoriza_compra_no_cartao_associado(): void
    {
        config(['services.fluxo.simulacoes_financeiras' => true]);
        $usuario = $this->usuarioComConta([], 20000);
        $conta = $usuario->conta;
        $cartoes = app(CartoesService::class);
        $fisico = $cartoes->emitirFisico($conta, 'DEBITO');
        $virtual = $cartoes->gerarVirtual($fisico);
        $h = $this->autenticarSem2fa($usuario);
        $dados = ['valor_centavos' => 1000, 'estabelecimento' => 'Mercado', 'localidade' => 'Curitiba'];

        app(AvisoViagemService::class)
            ->criar($conta, $fisico, ['Curitiba'], now()->toDateString(), now()->addDay()->toDateString());
        $this->withHeaders($h + ['Idempotency-Key' => 'viagem-virtual'])
            ->postJson("{$this->api}/cartoes/{$virtual->id}/compras-simuladas", $dados)->assertForbidden();
        $this->withHeaders($h + ['Idempotency-Key' => 'viagem-fisico'])
            ->postJson("{$this->api}/cartoes/{$fisico->id}/compras-simuladas", $dados)->assertCreated();
    }

    public function test_aviso_vencido_permanece_no_historico_sem_aceitar_alteracoes(): void
    {
        $titular = $this->usuarioComConta();
        $conta = $titular->conta;
        $cartao = app(CartoesService::class)->emitirFisico($conta, 'DEBITO');
        $aviso = app(AvisoViagemService::class)->criar($conta, $cartao, ['Lisboa'], now()->toDateString(), now()->toDateString());
        $this->travel(1)->days();
        $this->withHeaders($this->autenticarSem2fa($titular))->getJson("{$this->api}/avisos-viagem")
            ->assertOk()->assertJsonPath('avisos.0.situacao', 'EXPIRADO')->assertJsonPath('avisos.0.pode_alterar', false);
        $this->deleteJson("{$this->api}/avisos-viagem/{$aviso->id}")->assertConflict();
    }

    public function test_edita_aviso_legado_sem_perder_periodo_original(): void
    {
        $titular = $this->usuarioComConta();
        $cartao = app(CartoesService::class)->emitirFisico($titular->conta, 'DEBITO');
        $inicio = now()->subDay()->toDateString();
        $aviso = $titular->conta->avisosViagem()->create([
            'cartao_id' => $cartao->id, 'status' => 'ATIVO', 'localidades' => ['LISBOA'],
            'data_inicio' => $inicio, 'data_fim' => now()->toDateString(),
        ]);
        $outraConta = $this->usuarioComConta()->conta;
        $cartaoAlheio = app(CartoesService::class)->emitirFisico($outraConta, 'DEBITO');
        $url = "{$this->api}/avisos-viagem";
        $this->withHeaders($this->autenticarSem2fa($titular))->getJson($url)->assertOk()
            ->assertJsonPath('avisos.0.historico.0.acao', 'CRIADO');

        $dados = ['cartao_id' => $cartao->id, 'localidades' => ['Porto'], 'data_inicio' => $inicio, 'data_fim' => now()->addDay()->toDateString()];
        $this->patchJson("{$url}/{$aviso->id}", ['cartao_id' => $cartaoAlheio->id] + $dados)->assertNotFound();
        $this->patchJson("{$url}/{$aviso->id}", ['data_fim' => now()->subDays(2)->toDateString()] + $dados)->assertUnprocessable();
        $this->patchJson("{$url}/{$aviso->id}", $dados)->assertOk()
            ->assertJsonPath('aviso.historico.0.localidades.0', 'LISBOA')
            ->assertJsonPath('aviso.historico.1.data_inicio', $inicio);
    }
}
