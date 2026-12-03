<?php

namespace App\Services;

use App\Exceptions\RegraDeNegocioException;
use App\Models\Cartao;
use App\Models\ChamadoSuporte;
use App\Models\Transacao;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class ChamadoSuporteService
{
    public function abrir(User $autor, string $assunto, string $mensagem): ChamadoSuporte
    {
        $dados = Validator::make(['assunto' => trim($assunto), 'mensagem' => trim($mensagem)], [
            'assunto' => 'required|string|max:120', 'mensagem' => 'required|string|max:2000',
        ])->validate();

        return DB::transaction(function () use ($autor, $dados) {
            $chamado = new ChamadoSuporte($dados + [
                'user_id' => $autor->id, 'tipo' => ChamadoSuporte::TIPO_SUPORTE,
                'status' => ChamadoSuporte::STATUS_ABERTO,
            ]);
            $chamado->registrarHistorico('ABERTURA', $autor, $dados['mensagem']);
            $chamado->save();

            return $chamado;
        });
    }

    public function contestarCompra(User $autor, Cartao $cartao, int $compraId, string $motivo): ChamadoSuporte
    {
        $motivo = Validator::make(['motivo' => trim($motivo)], ['motivo' => 'required|string|max:2000'])->validate()['motivo'];

        return DB::transaction(function () use ($autor, $cartao, $compraId, $motivo) {
            abort_unless($cartao->conta()->where('user_id', $autor->id)->exists(), 404, 'Cartão não encontrado.');
            $compra = DB::table('compras_debito_simuladas')->where('cartao_id', $cartao->id)
                ->where('id', $compraId)->lockForUpdate()->first();
            abort_unless($compra, 404, 'Compra não encontrada neste cartão.');

            $existente = $autor->chamados()->where('compra_debito_id', $compraId)->first();
            if ($existente) {
                return $existente;
            }
            if (Transacao::whereKey($compra->transacao_id)->value('status') !== Transacao::STATUS_EFETIVADA) {
                throw new RegraDeNegocioException('Somente compras efetivadas podem ser contestadas.', 409);
            }

            $chamado = new ChamadoSuporte([
                'user_id' => $autor->id, 'conta_id' => $cartao->conta_id, 'cartao_id' => $cartao->id,
                'compra_debito_id' => $compraId, 'tipo' => ChamadoSuporte::TIPO_SUPORTE,
                'assunto' => Str::limit("Contestação da compra #{$compraId} · {$compra->estabelecimento}", 120),
                'mensagem' => $motivo, 'status' => ChamadoSuporte::STATUS_ABERTO,
            ]);
            $chamado->registrarHistorico('ABERTURA', $autor, $motivo);
            $chamado->save();

            return $chamado;
        });
    }

    public function responder(ChamadoSuporte $chamado, User $autor, string $resposta, string $status = ChamadoSuporte::STATUS_RESOLVIDO): ChamadoSuporte
    {
        $dados = Validator::make(['resposta' => trim($resposta), 'status' => $status], [
            'resposta' => 'required|string|max:4000', 'status' => 'required|in:EM_ATENDIMENTO,RESOLVIDO',
        ])->validate();

        return DB::transaction(function () use ($chamado, $autor, $dados) {
            if (! in_array(User::whereKey($autor->id)->value('perfil'), [User::PERFIL_ADMIN, User::PERFIL_ATENDENTE], true)) {
                throw new RegraDeNegocioException('Esta operação exige acesso ao atendimento.', 403);
            }
            $chamado = ChamadoSuporte::query()->lockForUpdate()->findOrFail($chamado->id);
            if ($chamado->ehSolicitacao() && $dados['status'] === ChamadoSuporte::STATUS_RESOLVIDO) {
                throw new RegraDeNegocioException('Esta solicitação precisa ser aprovada ou recusada por um administrador.', 409);
            }
            if (! $chamado->pendente()) {
                if (! $chamado->ehSolicitacao() && $chamado->status === $dados['status'] && $chamado->resposta === $dados['resposta']) {
                    return $chamado;
                }
                throw new RegraDeNegocioException('Este atendimento já foi concluído.', 409);
            }
            if ($chamado->resposta === $dados['resposta'] && $chamado->status === $dados['status'] && $chamado->atendente_id === $autor->id) {
                return $chamado;
            }
            $chamado->fill($dados + ['atendente_id' => $autor->id, 'respondido_em' => now()]);
            $chamado->registrarHistorico('RESPOSTA', $autor, $dados['resposta']);
            $chamado->save();
            app(AuditoriaService::class)->registrar('MOVIMENTACAO', 'ATENDIMENTO_RESPONDIDO', [
                'tipo' => $chamado->tipo, 'status' => $chamado->status,
            ], 'chamados_suporte', (string) $chamado->id, usuarioId: $autor->id);

            return $chamado;
        });
    }
}
