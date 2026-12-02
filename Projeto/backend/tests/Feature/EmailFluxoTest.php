<?php

namespace Tests\Feature;

use App\Models\Conta;
use App\Models\User;
use App\Services\ContaService;
use App\Services\EntregaEmailService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class EmailFluxoTest extends TestCase
{
    use RefreshDatabase;

    public function test_servico_envia_notificacao_de_aprovacao(): void
    {
        config()->set('fluxo.email.provedor', 'resend');
        config()->set('services.resend.key', 'chave-teste');
        config()->set('mail.from.address', 'contato@example.com');
        config()->set('mail.from.name', 'Fluxo Bank');
        Http::fake(['api.resend.com/*' => Http::response(['id' => 'email-teste'], 200)]);

        $usuario = $this->usuarioComConta();
        $usuario->conta->update([
            'status' => Conta::STATUS_PENDENTE,
            'status_abertura' => Conta::ABERTURA_EM_ANALISE,
        ]);
        app(ContaService::class)->aprovarAbertura($usuario->conta->refresh(), User::factory()->backoffice()->create());

        Http::assertSent(fn ($req) => str_contains($req->url(), 'api.resend.com/emails')
            && str_contains((string) $req['subject'], 'aprovada'));
        Http::assertSentCount(1);
    }

    public function test_falha_de_email_nao_faz_aprovacao_ou_recusa_parecer_falhar(): void
    {
        config(['fluxo.email.provedor' => 'resend', 'services.resend.key' => 'chave-teste',
            'mail.from.address' => 'contato@example.com']);
        Http::fake(['api.resend.com/*' => Http::response(['error' => 'indisponível'], 503)]);
        $admin = User::factory()->backoffice()->create();

        foreach ([true, false] as $aprovada) {
            $cliente = $this->usuarioComConta();
            $cliente->conta->update(['status' => Conta::STATUS_PENDENTE, 'status_abertura' => Conta::ABERTURA_EM_ANALISE]);
            $acao = $aprovada ? 'aprovar' : 'recusar';
            $dados = $aprovada ? [] : ['motivo' => 'Documentação insuficiente.'];

            $this->withHeaders($this->autenticarSem2fa($admin))
                ->postJson("{$this->api}/backoffice/contas/{$cliente->conta->id}/kyc/{$acao}", $dados)
                ->assertOk()
                ->assertJsonPath('conta.status_abertura', $aprovada ? Conta::ABERTURA_APROVADA : Conta::ABERTURA_RECUSADA);
            $this->assertSame($aprovada ? Conta::ABERTURA_APROVADA : Conta::ABERTURA_RECUSADA, $cliente->conta->refresh()->status_abertura);

            // Uma repetição não tenta enviar um segundo e-mail nem muda a decisão.
            $this->withHeaders($this->autenticarSem2fa($admin))
                ->postJson("{$this->api}/backoffice/contas/{$cliente->conta->id}/kyc/{$acao}", $dados)->assertOk();
        }

        Http::assertSentCount(2);
    }

    public function test_decisao_revertida_na_transacao_nao_envia_email(): void
    {
        config(['fluxo.email.provedor' => 'resend', 'services.resend.key' => 'chave-teste',
            'mail.from.address' => 'contato@example.com']);
        Http::fake();
        $cliente = $this->usuarioComConta();
        $cliente->conta->update(['status' => Conta::STATUS_PENDENTE, 'status_abertura' => Conta::ABERTURA_EM_ANALISE]);
        $admin = User::factory()->backoffice()->create();

        try {
            DB::transaction(function () use ($cliente, $admin) {
                app(ContaService::class)->aprovarAbertura($cliente->conta, $admin);
                Http::assertNothingSent();
                throw new \RuntimeException('Reversão controlada do teste.');
            });
        } catch (\RuntimeException $e) {
            $this->assertSame('Reversão controlada do teste.', $e->getMessage());
        }

        Http::assertNothingSent();
        $this->assertSame(Conta::ABERTURA_EM_ANALISE, $cliente->conta->refresh()->status_abertura);
        $this->assertNull($cliente->conta->abertura_decidida_por);
    }

    public function test_servico_de_email_exige_provedor_real(): void
    {
        config()->set('fluxo.email.provedor', 'laravel');
        config()->set('mail.default', 'log');
        $this->assertFalse(app(EntregaEmailService::class)->disponivel());
    }
}
