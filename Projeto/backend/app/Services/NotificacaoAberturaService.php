<?php

namespace App\Services;

use App\Models\Conta;
use Illuminate\Support\Facades\Log;

class NotificacaoAberturaService
{
    public function enviarDecisao(int $contaId, bool $aprovada, ?string $motivo = null): void
    {
        // A decisão já foi confirmada no banco. Falhas no canal de e-mail não
        // desfazem a conclusão nem transformam a resposta HTTP em erro.
        try {
            $conta = Conta::with('user')->find($contaId);
            $destinatario = $conta?->user?->email;
            if (! $destinatario) {
                return;
            }

            $assunto = $aprovada ? 'Fluxo Bank — conta aprovada' : 'Fluxo Bank — solicitação recusada';
            if ($aprovada) {
                $acesso = rtrim((string) config('app.url'), '/').route('web.login', absolute: false);
                $texto = "Sua solicitação de abertura de conta foi aprovada.\nAgência {$conta->agencia} · Conta {$conta->numero}\n\n".
                    "Você já pode entrar com o e-mail e a senha do cadastro.\n{$acesso}";
            } else {
                $texto = "Sua solicitação de abertura de conta foi recusada.\n\n".
                    'Motivo da decisão: '.($motivo ?: 'Entre em contato com o suporte do Fluxo Bank.');
            }
            $email = app(EntregaEmailService::class);
            if (! $email->disponivel()) {
                Log::warning('Notificação KYC não enviada: e-mail indisponível', ['conta_id' => $contaId]);

                return;
            }

            $email->enviar($destinatario, $assunto, $texto);
        } catch (\Throwable $e) {
            Log::error('Falha na notificação de KYC', ['conta_id' => $contaId, 'erro' => $e->getMessage()]);
        }
    }
}
