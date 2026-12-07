<?php

namespace App\Services;

use App\Exceptions\RegraDeNegocioException;
use App\Models\AvisoViagem;
use App\Models\Cartao;
use App\Models\Conta;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AvisoViagemService
{
    public function listar(Conta $conta): Collection
    {
        return $conta->avisosViagem()->with('cartao:id,numero_mascarado,modalidade')
            ->latest('id')->get();
    }

    public function criar(Conta $conta, Cartao $cartao, array $localidades, string $inicio, string $fim): AvisoViagem
    {
        $aviso = new AvisoViagem(['conta_id' => $conta->id, 'status' => AvisoViagem::STATUS_ATIVO]);

        return $this->salvar($aviso, $cartao, $localidades, $inicio, $fim);
    }

    public function editar(AvisoViagem $aviso, Cartao $cartao, array $localidades, string $inicio, string $fim): AvisoViagem
    {
        return DB::transaction(function () use ($aviso, $cartao, $localidades, $inicio, $fim) {
            $aviso = AvisoViagem::query()->lockForUpdate()->findOrFail($aviso->id);
            $this->exigirAlteravel($aviso);

            return $this->salvar($aviso, $cartao, $localidades, $inicio, $fim);
        });
    }

    public function cancelar(AvisoViagem $aviso): AvisoViagem
    {
        return DB::transaction(function () use ($aviso) {
            $aviso = AvisoViagem::query()->lockForUpdate()->findOrFail($aviso->id);
            if ($aviso->status === AvisoViagem::STATUS_CANCELADO) {
                return $aviso;
            }
            $this->exigirAlteravel($aviso);
            $aviso->registrarHistorico('CANCELADO', $aviso->historico);
            $aviso->fill(['status' => AvisoViagem::STATUS_CANCELADO, 'cancelado_em' => now()])->save();

            return $aviso;
        });
    }

    private function salvar(AvisoViagem $aviso, Cartao $cartao, array $localidades, string $inicio, string $fim): AvisoViagem
    {
        if ($cartao->conta_id !== $aviso->conta_id) {
            throw new RegraDeNegocioException('Cartão não encontrado.', 404);
        }
        if ($cartao->id !== $aviso->cartao_id && (! $cartao->ativo() || $cartao->expirado())) {
            throw new RegraDeNegocioException('Escolha um cartão ativo e dentro da validade.');
        }
        $hoje = now()->toDateString();
        if ($fim < $inicio || $fim < $hoje || ($inicio < $hoje && $inicio !== $aviso->data_inicio?->toDateString())) {
            throw new RegraDeNegocioException('Confira o período da viagem. As datas novas devem ser a partir de hoje.');
        }

        $locais = array_values(array_unique(array_filter(array_map(fn (string $local) => mb_strtoupper(trim($local)), $localidades))));
        if (! $locais) {
            throw new RegraDeNegocioException('Informe ao menos um destino.');
        }
        $historico = $aviso->historico;
        $aviso->fill(['cartao_id' => $cartao->id, 'data_inicio' => $inicio, 'data_fim' => $fim, 'localidades' => $locais]);
        if ($aviso->isDirty()) {
            $aviso->setRelation('cartao', $cartao);
            $aviso->registrarHistorico($aviso->exists ? 'EDITADO' : 'CRIADO', $historico);
            $aviso->save();
        }

        return $aviso;
    }

    private function exigirAlteravel(AvisoViagem $aviso): void
    {
        if (! $aviso->pode_alterar) {
            throw new RegraDeNegocioException('Este aviso está no histórico e não pode mais ser alterado.', 409);
        }
    }

    public function existeAvisoAtivo(Cartao $cartao, string $localidade): bool
    {
        $hoje = now()->toDateString();

        return $cartao->avisosViagem()
            ->where('status', AvisoViagem::STATUS_ATIVO)
            ->where('data_inicio', '<=', $hoje)
            ->where('data_fim', '>=', $hoje)
            ->get()
            ->contains(fn (AvisoViagem $aviso) => $aviso->cobre($localidade));
    }
}
