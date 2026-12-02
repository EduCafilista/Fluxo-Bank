<?php

namespace App\Services;

use App\Exceptions\RegraDeNegocioException;
use App\Models\Cliente;
use App\Models\Conta;
use App\Models\LogAuditoria;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class CadastroService
{
    public function cadastrarCliente(array $dados): Conta
    {
        if ($dados['tipo_cliente'] === Cliente::TIPO_PJ) {
            return $this->cadastrarPessoaJuridica($dados + ['nome' => $dados['razao_social']]);
        }

        return $this->cadastrarPessoaFisica($dados);
    }

    public function cadastrarPessoaFisica(array $dados): Conta
    {
        return $this->cadastrar($dados, Cliente::TIPO_PF);
    }

    public function cadastrarPessoaJuridica(array $dados): Conta
    {
        return $this->cadastrar($dados, Cliente::TIPO_PJ);
    }

    private function cadastrar(array $dados, string $tipoCliente): Conta
    {
        return DB::transaction(function () use ($dados, $tipoCliente) {
            $user = User::create([
                'name' => $dados['nome'],
                'email' => $dados['email'],
                'password' => $dados['password'],
                'perfil' => User::PERFIL_CLIENTE,
                'dois_fatores_ativo' => false, // Exige confirmação de posse do e-mail pelo usuário
            ]);

            $cliente = Cliente::create([
                'user_id' => $user->id,
                'tipo_cliente' => $tipoCliente,
                'nome' => $dados['nome'],
                'cpf' => $tipoCliente === Cliente::TIPO_PF ? ($dados['cpf'] ?? null) : null,
                'razao_social' => $dados['razao_social'] ?? null,
                'cnpj' => $tipoCliente === Cliente::TIPO_PJ ? ($dados['cnpj'] ?? null) : null,
                'data_nascimento' => $dados['data_nascimento'] ?? null,
                'representante_legal' => $dados['representante_legal'] ?? null,
                'status' => Cliente::STATUS_PENDENTE,
            ]);

            $conta = $this->abrirConta($user, $cliente, $dados['tipo_conta'] ?? ($tipoCliente === Cliente::TIPO_PJ ? 'PJ' : 'CORRENTE'));

            $this->solicitarAnaliseDeAbertura($conta);

            app(AuditoriaService::class)->registrar(
                LogAuditoria::CATEGORIA_ACESSO,
                'CADASTRO',
                ['cliente_id' => $cliente->id, 'tipo_cliente' => $tipoCliente, 'conta' => $conta->numero],
                'clientes',
                (string) $cliente->id,
                $user->id,
            );

            return $conta->refresh();
        });
    }

    public function abrirConta(User $user, Cliente $cliente, string $tipoConta = 'CORRENTE'): Conta
    {
        if (! in_array($tipoConta, Conta::TIPOS, true)) {
            throw new RegraDeNegocioException('Tipo de conta inválido.');
        }

        if ($tipoConta === 'PJ' && $cliente->tipo_cliente !== Cliente::TIPO_PJ) {
            throw new RegraDeNegocioException('Conta PJ exige cliente Pessoa Jurídica.');
        }

        if (in_array($tipoConta, ['CORRENTE', 'POUPANCA', 'SALARIO'], true) && $cliente->tipo_cliente !== Cliente::TIPO_PF) {
            throw new RegraDeNegocioException('Este tipo de conta é exclusivo de Pessoa Física.');
        }

        return Conta::create([
            'user_id' => $user->id,
            'cliente_id' => $cliente->id,
            'numero' => $this->gerarNumeroConta(),
            'tipo_conta' => $tipoConta,
            'agencia' => '0001',
            'status' => Conta::STATUS_PENDENTE,
            'status_abertura' => Conta::ABERTURA_PENDENTE,
            'status_abertura_atualizado_em' => now(),
            'bloqueada' => false,
        ]);
    }

    private function solicitarAnaliseDeAbertura(Conta $conta): void
    {
        // Todo cadastro precisa de uma decisão do backoffice. Ambientes antigos
        // podem manter FLUXO_KYC_AUTOMATICO=true; essa opção não aprova solicitações.
        $conta->update([
            'status_abertura' => Conta::ABERTURA_EM_ANALISE,
            'status_abertura_atualizado_em' => now(),
        ]);
    }

    private function gerarNumeroConta(): string
    {
        do {
            $numero = '0001-'.str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        } while (Conta::where('numero', $numero)->exists());

        return $numero;
    }
}
