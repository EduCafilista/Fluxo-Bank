<?php

namespace App\Services;

use App\Exceptions\RegraDeNegocioException;
use App\Models\ChavePix;
use App\Models\Cliente;
use App\Models\Conta;
use App\Models\User;
use App\Rules\Cnpj;
use App\Rules\Cpf;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class ChavePixService
{
    public function tiposDaConta(Conta $conta): array
    {
        $tipos = [ChavePix::TIPO_ALEATORIA];
        if ($conta->user?->email_verified_at) {
            $tipos[] = ChavePix::TIPO_EMAIL;
        }
        $documento = match ($conta->cliente?->tipo_cliente) {
            Cliente::TIPO_PF => ChavePix::TIPO_CPF,
            Cliente::TIPO_PJ => ChavePix::TIPO_CNPJ,
            default => null,
        };
        if ($documento !== null) {
            $tipos[] = $documento;
        }

        return $tipos;
    }

    public function ativasDaConta(Conta $conta): Collection
    {
        return $conta->chavesPix()->where('status', ChavePix::STATUS_ATIVA)->get()
            ->filter(fn (ChavePix $chave) => $this->utilizavel($chave, $conta));
    }

    public function utilizavel(ChavePix $chave, Conta $conta): bool
    {
        if ($chave->status !== ChavePix::STATUS_ATIVA) {
            return false;
        }

        return match ($chave->tipo_chave) {
            ChavePix::TIPO_TELEFONE => false,
            ChavePix::TIPO_EMAIL => $conta->user?->email_verified_at !== null
                && mb_strtolower($chave->valor_chave) === mb_strtolower($conta->user->email),
            default => $this->documentoConfere($conta, $chave->tipo_chave, $chave->valor_chave),
        };
    }

    public function cadastrar(Conta $conta, string $tipo, string $valor): ChavePix
    {
        $tipo = mb_strtoupper($tipo);

        if (! in_array($tipo, ChavePix::TIPOS, true)) {
            throw new RegraDeNegocioException('Tipo de chave inválido. Use CPF, CNPJ, EMAIL, TELEFONE ou ALEATORIA.');
        }

        try {
            return DB::transaction(function () use ($conta, $tipo, $valor) {
                $titular = User::query()->lockForUpdate()->findOrFail($conta->user_id);
                $conta = Conta::query()->lockForUpdate()->findOrFail($conta->id);
                $conta->setRelation('user', $titular);
                if (! $conta->podeDebitar()) {
                    throw new RegraDeNegocioException('A conta precisa estar aprovada, ativa e desbloqueada para cadastrar chaves Pix.', 403);
                }
                $valor = $this->validarValor($conta, $tipo, trim($valor));

                if (ChavePix::where('valor_chave', $valor)->exists()) {
                    throw new RegraDeNegocioException('Esta chave Pix já está registrada.', 409);
                }

                if ($conta->chavesPix()->where('status', ChavePix::STATUS_ATIVA)->count() >= 5) {
                    throw new RegraDeNegocioException('Cada conta pode ter no máximo 5 chaves Pix ativas.');
                }

                $chave = $conta->chavesPix()->create([
                    'tipo_chave' => $tipo,
                    'valor_chave' => $valor,
                    'status' => ChavePix::STATUS_ATIVA,
                    'registrado_em' => now(),
                ]);

                app(AuditoriaService::class)->registrar(
                    'MOVIMENTACAO', 'CHAVE_PIX_CRIADA', ['tipo' => $tipo], 'chaves_pix', (string) $chave->id,
                );

                return $chave;
            });
        } catch (UniqueConstraintViolationException) {
            throw new RegraDeNegocioException('Esta chave Pix já está registrada.', 409);
        }
    }

    public function revogar(ChavePix $chave): ChavePix
    {
        if ($chave->status === ChavePix::STATUS_REVOGADA) {
            throw new RegraDeNegocioException('Chave já revogada.');
        }

        $chave->update(['status' => ChavePix::STATUS_REVOGADA, 'desativada_em' => now()]);

        app(AuditoriaService::class)->registrar(
            'MOVIMENTACAO',
            'CHAVE_PIX_REVOGADA',
            ['tipo' => $chave->tipo_chave],
            'chaves_pix',
            (string) $chave->id,
        );

        return $chave->refresh();
    }

    public function resolver(string $valor): ChavePix
    {
        $entrada = trim($valor);
        $candidatas = [$entrada, mb_strtolower($entrada)];
        $telefone = $this->telefone($entrada);
        $apenasTelefone = str_starts_with($entrada, '+') && $telefone !== null;
        if (preg_match('/\A[0-9.\/\-]+\z/', $entrada)) {
            $candidatas[] = preg_replace('/\D/', '', $entrada);
        }

        $chaves = ChavePix::query()->with(['conta.cliente', 'conta.user'])
            ->where('status', ChavePix::STATUS_ATIVA)
            ->where(function ($query) use ($candidatas, $telefone, $apenasTelefone) {
                if (! $apenasTelefone) {
                    $query->whereIn('valor_chave', $candidatas);
                }
                if ($telefone !== null) {
                    $query->orWhere(fn ($q) => $q->where('tipo_chave', ChavePix::TIPO_TELEFONE)
                        ->whereIn('valor_chave', $this->variantesTelefone($telefone)));
                }
            })->get()->filter(fn (ChavePix $chave) => $this->utilizavel($chave, $chave->conta));

        if ($chaves->count() > 1) {
            throw new RegraDeNegocioException('Esta chave é ambígua. Use o telefone com +55 ou outra chave informada pelo titular.', 409);
        }

        return $chaves->first() ?? throw new RegraDeNegocioException('Chave Pix não encontrada ou inativa.', 404);
    }

    private function validarValor(Conta $conta, string $tipo, string $valor): string
    {
        if ($tipo === ChavePix::TIPO_ALEATORIA) {
            return (string) Str::uuid();
        }

        if (in_array($tipo, [ChavePix::TIPO_CPF, ChavePix::TIPO_CNPJ], true)) {
            $regra = $tipo === ChavePix::TIPO_CPF ? new Cpf : new Cnpj;
            $documento = preg_replace('/\D/', '', $valor);
            if (! preg_match('/\A[0-9.\/\-]+\z/', $valor)
                || Validator::make(['documento' => $documento], ['documento' => ['required', $regra]])->fails()) {
                throw new RegraDeNegocioException("Informe um {$tipo} válido.");
            }
            if (! $this->documentoConfere($conta, $tipo, $documento)) {
                throw new RegraDeNegocioException("Use o {$tipo} cadastrado para o titular desta conta.");
            }

            return $documento;
        }

        if ($tipo === ChavePix::TIPO_EMAIL) {
            $email = mb_strtolower($valor);
            if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new RegraDeNegocioException('Informe um e-mail válido.');
            }
            if ($email !== mb_strtolower((string) $conta->user?->email)) {
                throw new RegraDeNegocioException('Use o e-mail cadastrado para o titular desta conta.');
            }
            if (! $conta->user->email_verified_at) {
                throw new RegraDeNegocioException('Confirme seu e-mail em Perfil → Segurança antes de cadastrar esta chave.');
            }

            return $email;
        }

        if ($this->telefone($valor) === null) {
            throw new RegraDeNegocioException('Informe um celular brasileiro válido com DDD, por exemplo (34) 99999-1234.');
        }

        throw new RegraDeNegocioException('O cadastro de chave celular está indisponível até que seja possível confirmar a posse por SMS.', 503);
    }

    private function documentoConfere(Conta $conta, string $tipo, string $valor): bool
    {
        return match ($tipo) {
            ChavePix::TIPO_CPF => $conta->cliente?->ehPessoaFisica() === true && $conta->cliente->cpf === $valor,
            ChavePix::TIPO_CNPJ => $conta->cliente?->tipo_cliente === Cliente::TIPO_PJ && $conta->cliente->cnpj === $valor,
            default => true,
        };
    }

    private function telefone(string $valor): ?string
    {
        if (! preg_match('/\A\+?[0-9() .-]+\z/', $valor)) {
            return null;
        }
        $digitos = preg_replace('/\D/', '', $valor);
        if (strlen($digitos) === 13 && str_starts_with($digitos, '55')) {
            $digitos = substr($digitos, 2);
        } elseif (str_starts_with($valor, '+')) {
            return null;
        }

        return preg_match('/\A(?:[14689][1-9]|2[12478]|3[1-578]|5[1345]|7[134579])9[0-9]{8}\z/', $digitos)
            ? '+55'.$digitos : null;
    }

    private function variantesTelefone(string $telefone): array
    {
        return [$telefone, substr($telefone, 1), substr($telefone, 3)];
    }
}
