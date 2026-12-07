<?php

namespace Tests\Feature;

use App\Exceptions\RegraDeNegocioException;
use App\Models\CodigoVerificacao;
use App\Services\Servico2FA;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ResponseSequence;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SegurancaDoisFatoresTest extends TestCase
{
    use RefreshDatabase;

    private function configurarEmail(?ResponseSequence $respostas = null): void
    {
        config()->set('fluxo.email.provedor', 'resend');
        config()->set('services.resend.key', 'test-key');
        config()->set('mail.from.address', 'notificacoes@example.com');
        config()->set('mail.from.name', 'Fluxo Bank');
        config()->set('fluxo.dois_fatores.canal', 'EMAIL');
        config()->set('fluxo.dois_fatores.entrega_email_ativa', true);
        Http::fake(['https://api.resend.com/emails' => $respostas ?? Http::response(['id' => 'teste-001'], 200)]);
    }

    public function test_ativacao_exige_senha_e_confirmacao_por_email(): void
    {
        $this->configurarEmail();
        $user = $this->usuarioComConta();
        $user->forceFill(['email_verified_at' => null])->save();
        $outraSessao = $this->autenticarSem2fa($user);
        $h = $this->autenticarSem2fa($user);

        $this->withHeaders($h)->postJson("{$this->api}/2fa/ativar", [])->assertStatus(422);
        $this->withHeaders($h)->postJson("{$this->api}/2fa/ativar", [
            'senha_atual' => 'errada',
        ])->assertStatus(422);
        $this->assertFalse((bool) $user->refresh()->dois_fatores_ativo);

        $inicio = $this->withHeaders($h)->postJson("{$this->api}/2fa/ativar", [
            'senha_atual' => 'senha123',
        ])->assertStatus(202);
        $this->assertFalse((bool) $user->refresh()->dois_fatores_ativo);
        $codigo = $inicio->json('codigo_teste');
        $this->assertSame(6, strlen($codigo));
        $this->app['auth']->forgetGuards();
        $this->withHeaders($outraSessao)->postJson("{$this->api}/2fa/confirmar-ativacao", ['codigo' => $codigo])
            ->assertUnauthorized();
        $this->app['auth']->forgetGuards();

        $this->withHeaders($h)->postJson("{$this->api}/2fa/confirmar-ativacao", [
            'codigo' => $codigo,
        ])->assertOk();
        $this->assertTrue((bool) $user->refresh()->dois_fatores_ativo);
        $this->assertNotNull($user->email_verified_at);

        $this->assertSame(0, $user->tokens()->count(), 'Todos os tokens antigos devem ser revogados.');
        $this->app['auth']->forgetGuards(); // Remove o cache de guarda da requisição anterior nos testes.
        $this->withHeaders($h)->getJson("{$this->api}/eu")->assertUnauthorized();
    }

    public function test_desativacao_exige_senha_atual(): void
    {
        $user = $this->usuarioComConta();
        $user->forceFill(['dois_fatores_ativo' => true])->save();
        $headers = $this->autenticarSem2fa($user);
        $this->withHeaders($headers)->postJson("{$this->api}/2fa/desativar", [])->assertStatus(422);
        $this->withHeaders($headers)->postJson("{$this->api}/2fa/desativar", [
            'senha_atual' => 'invalida',
        ])->assertStatus(422);
        $this->withHeaders($headers)->postJson("{$this->api}/2fa/desativar", [
            'senha_atual' => 'senha123',
        ])->assertOk();
        $this->assertFalse((bool) $user->refresh()->dois_fatores_ativo);
    }

    public function test_ativacao_web_exige_codigo_enviado_para_a_sessao(): void
    {
        $this->configurarEmail();
        $user = $this->usuarioComConta();
        $this->post(route('web.login.store'), ['email' => $user->email, 'password' => 'senha123'])
            ->assertRedirect(route('web.home'));
        $this->from(route('web.profile'))->post(route('web.profile.2fa'), [
            'ativar' => true, 'current_password' => 'senha123',
        ])->assertRedirect(route('web.profile'));
        $this->assertFalse($user->refresh()->dois_fatores_ativo);
        $mensagem = Http::recorded()->sole()[0];
        $this->assertSame([$user->email], $mensagem['to']);
        $this->assertSame(1, preg_match('/\b([0-9]{6})\b/', $mensagem['text'], $codigo));

        $this->post(route('web.profile.2fa.confirm'), ['codigo' => $codigo[1]])->assertRedirect(route('web.login'));
        $this->assertGuest('web');
        $this->assertTrue($user->refresh()->dois_fatores_ativo);
        $this->assertFalse($user->tokens()->exists());
    }

    public function test_login_web_usa_o_codigo_do_email_e_preserva_o_desafio_se_o_reenvio_falhar(): void
    {
        $this->configurarEmail(Http::sequence()->push(['id' => 'email-teste'], 200)->pushStatus(503));
        $user = $this->usuarioComConta(['dois_fatores_ativo' => true]);

        $this->post(route('web.login.store'), ['email' => $user->email, 'password' => 'senha123'])
            ->assertRedirect(route('web.2fa'));
        $this->assertGuest('web');
        $mensagem = Http::recorded()->first()[0];
        $this->assertSame([$user->email], $mensagem['to']);
        $this->assertSame(1, preg_match('/\b([0-9]{6})\b/', $mensagem['text'], $codigo));

        $this->get(route('web.2fa'))->assertOk()->assertSee('e-mail do seu cadastro');
        $this->get(route('web.home'))->assertRedirect(route('web.login'));
        $this->from(route('web.2fa'))->post(route('web.2fa.resend'))
            ->assertRedirect(route('web.2fa'))->assertSessionHas('erro');

        $this->post(route('web.2fa.verify'), ['codigo' => $codigo[1]])
            ->assertRedirect(route('web.home'))->assertSessionMissing('fluxo_2fa');
        $this->assertAuthenticatedAs($user, 'web');
        Http::assertSentCount(2);
    }

    public function test_login_api_em_ambiente_publicado_entrega_codigo_sem_expor_o_valor_na_resposta(): void
    {
        $this->configurarEmail();
        $this->app->detectEnvironment(fn () => 'production');
        $user = $this->usuarioComConta(['dois_fatores_ativo' => true]);

        $login = $this->postJson("{$this->api}/login", ['email' => $user->email, 'password' => 'senha123'])
            ->assertOk()->assertJsonPath('precisa_2fa', true)->assertJsonPath('codigo_teste', null)
            ->assertJsonMissingPath('token')->assertJsonMissingPath('refresh_token');
        $mensagem = Http::recorded()->first()[0];
        $this->assertSame([$user->email], $mensagem['to']);
        $this->assertSame(1, preg_match('/\b([0-9]{6})\b/', $mensagem['text'], $codigo));

        $this->withToken($login->json('token_temporario'))
            ->postJson("{$this->api}/2fa/validar", ['codigo' => $codigo[1]])
            ->assertOk()->assertJsonStructure(['token', 'refresh_token']);
    }

    public function test_login_api_com_falha_de_entrega_nao_emite_token(): void
    {
        $this->configurarEmail(Http::sequence()->pushStatus(503));
        $user = $this->usuarioComConta(['dois_fatores_ativo' => true]);

        $this->postJson("{$this->api}/login", ['email' => $user->email, 'password' => 'senha123'])
            ->assertStatus(503);

        $this->assertFalse($user->tokens()->exists());
        $this->assertFalse($user->codigosVerificacao()->exists());
    }

    public function test_app_reenvia_codigo_somente_com_token_pendente_e_valida_o_email_mais_recente(): void
    {
        $this->configurarEmail();
        $user = $this->usuarioComConta(['dois_fatores_ativo' => true]);
        $login = $this->postJson("{$this->api}/login", ['email' => $user->email, 'password' => 'senha123'])
            ->assertOk()->assertJsonPath('precisa_2fa', true);
        $anterior = $user->codigosVerificacao()->firstOrFail();

        $this->withToken($login->json('token_temporario'))->postJson("{$this->api}/2fa/reenviar")
            ->assertOk()->assertJsonMissingPath('codigo_teste')->assertJsonStructure(['expira_em']);
        $this->assertNotNull($anterior->refresh()->utilizado_em);

        Http::assertSentCount(2);
        $mensagem = Http::recorded()->last()[0];
        $this->assertSame([$user->email], $mensagem['to']);
        $this->assertSame(1, preg_match('/\b([0-9]{6})\b/', $mensagem['text'], $codigo));

        $sessao = $this->postJson("{$this->api}/2fa/validar", ['codigo' => $codigo[1]])->assertOk()->json('token');
        $this->app['auth']->forgetGuards();
        $this->withToken($sessao)->postJson("{$this->api}/2fa/reenviar")->assertForbidden();
    }

    public function test_reenvio_no_app_preserva_o_codigo_do_login_web_em_paralelo(): void
    {
        $this->configurarEmail();
        $user = $this->usuarioComConta(['email' => 'cliente@example.com', 'dois_fatores_ativo' => true]);
        $credenciais = ['email' => $user->email, 'password' => 'senha123'];

        $this->post(route('web.login.store'), $credenciais)->assertRedirect(route('web.2fa'));
        $this->get(route('web.2fa'))->assertOk()->assertSee('c***@example.com');
        $codigoWeb = $user->codigosVerificacao()->sole();
        $mensagemWeb = Http::recorded()->first()[0];
        $this->assertSame(1, preg_match('/\b([0-9]{6})\b/', $mensagemWeb['text'], $matchWeb));

        $tokenApp = $this->postJson("{$this->api}/login", $credenciais)
            ->assertOk()->assertJsonPath('email_mascarado', 'c***@example.com')->json('token_temporario');

        $this->withToken($tokenApp)->postJson("{$this->api}/2fa/reenviar")->assertOk();
        $this->assertNull($codigoWeb->refresh()->utilizado_em);
        Http::assertSentCount(3);
        $mensagemApp = Http::recorded()->last()[0];
        $this->assertSame([$user->email], $mensagemApp['to']);
        $this->assertSame(1, preg_match('/\b([0-9]{6})\b/', $mensagemApp['text'], $matchApp));

        $this->postJson("{$this->api}/2fa/validar", ['codigo' => $matchApp[1]])
            ->assertOk()->assertJsonStructure(['token']);
        $this->app['auth']->forgetGuards();
        $this->post(route('web.2fa.verify'), ['codigo' => $matchWeb[1]])->assertRedirect(route('web.home'));
        $this->assertAuthenticatedAs($user, 'web');
    }

    public function test_app_pode_reenviar_codigo_expirado_enquanto_o_login_esta_pendente(): void
    {
        $this->configurarEmail();
        $user = $this->usuarioComConta(['dois_fatores_ativo' => true]);
        $login = $this->postJson("{$this->api}/login", ['email' => $user->email, 'password' => 'senha123'])->assertOk();

        $this->travel(4)->minutes();
        $this->withToken($login->json('token_temporario'))
            ->postJson("{$this->api}/2fa/validar", ['codigo' => $login->json('codigo_teste')])
            ->assertUnauthorized()->assertJsonPath('erro', 'Código expirado. Solicite um novo.');
        $this->postJson("{$this->api}/2fa/reenviar")->assertOk();

        $mensagem = Http::recorded()->last()[0];
        $this->assertSame(1, preg_match('/\b([0-9]{6})\b/', $mensagem['text'], $codigo));
        $this->postJson("{$this->api}/2fa/validar", ['codigo' => $codigo[1]])->assertOk();
    }

    public function test_codigo_nao_pode_ser_reutilizado_e_nao_e_sha256_reversivel(): void
    {
        $this->configurarEmail();
        $user = $this->usuarioComConta();
        $servico = app(Servico2FA::class);
        $codigo = $servico->gerar($user, CodigoVerificacao::FINALIDADE_ATIVACAO_2FA)['codigo'];
        $registro = CodigoVerificacao::where('user_id', $user->id)->latest('id')->firstOrFail();

        $this->assertStringStartsWith('$2y$', $registro->codigo_hash);
        $this->assertSame(60, strlen($registro->codigo_hash));
        $servico->validar($user, $codigo, CodigoVerificacao::FINALIDADE_ATIVACAO_2FA);

        try {
            $servico->validar($user, $codigo, CodigoVerificacao::FINALIDADE_ATIVACAO_2FA);
            $this->fail('Código já utilizado deveria ser recusado.');
        } catch (RegraDeNegocioException $e) {
            $this->assertSame(401, $e->statusHttp());
        }
    }

    public function test_tentativas_incorretas_persistem_sem_rollback(): void
    {
        $this->configurarEmail();
        $user = $this->usuarioComConta();
        $servico = app(Servico2FA::class);
        $codigo = $servico->gerar($user, CodigoVerificacao::FINALIDADE_ATIVACAO_2FA)['codigo'];
        $errado = $codigo === '000000' ? '999999' : '000000';

        for ($tentativa = 1; $tentativa <= 3; $tentativa++) {
            try {
                $servico->validar($user, $errado, CodigoVerificacao::FINALIDADE_ATIVACAO_2FA);
                $this->fail('Código incorreto não pode validar.');
            } catch (RegraDeNegocioException $e) {
                $this->assertContains($e->statusHttp(), [401, 429]);
            }
        }
        $registro = CodigoVerificacao::where('user_id', $user->id)->latest('id')->firstOrFail();
        $this->assertSame(3, $registro->tentativas);
        $this->expectException(RegraDeNegocioException::class);
        $servico->validar($user, $codigo, CodigoVerificacao::FINALIDADE_ATIVACAO_2FA);
    }
}
