<?php

namespace App\Http\Controllers\Web;

use App\Exceptions\RegraDeNegocioException;
use App\Http\Controllers\Controller;
use App\Models\Agendamento;
use App\Models\Assinatura;
use App\Models\AssinaturaCartao;
use App\Models\AvisoViagem;
use App\Http\Requests\AvisoViagemRequest;
use App\Models\Cartao;
use App\Models\ChamadoSuporte;
use App\Models\ChavePix;
use App\Models\CobrancaPix;
use App\Models\Conta;
use App\Models\Item;
use App\Models\Plano;
use App\Models\Transacao;
use App\Services\AgendamentoService;
use App\Services\AssinaturaService;
use App\Services\AuthService;
use App\Services\AvisoViagemService;
use App\Services\CartoesService;
use App\Services\ChamadoSuporteService;
use App\Services\ChavePixService;
use App\Services\CompraDebitoSimuladaService;
use App\Services\ContaService;
use App\Services\PagamentosService;
use App\Services\SolicitacaoContaService;
use App\Services\TransferenciaService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Adaptador web: reaproveita os mesmos Services que a API REST, nunca replica operações financeiras. */
class BankActionController extends Controller
{
    private function conta(Request $request): Conta
    {
        return $request->user('web')->conta()->firstOrFail();
    }

    private function centavos(string $valor): int
    {
        $valor = trim($valor);
        if (! preg_match('/^\d{1,10}(?:[,.]\d{1,2})?$/', $valor)) {
            throw ValidationException::withMessages(['valor' => 'Informe um valor válido, por exemplo 250,00.']);
        }
        $partes = preg_split('/[,.]/', $valor, 2);

        return (int) $partes[0] * 100 + (int) str_pad($partes[1] ?? '0', 2, '0');
    }

    private function cartaoDoCliente(Request $request, Cartao $cartao): Cartao
    {
        abort_unless($cartao->conta_id === $this->conta($request)->id, 404);

        return $cartao;
    }

    public function ajustarLimitesPix(Request $request, SolicitacaoContaService $servico): RedirectResponse
    {
        $dados = $request->validate([
            'por_transacao' => 'required|string', 'diario' => 'required|string', 'noturno' => 'required|string',
        ]);
        $resultado = $servico->ajustarLimitesPix($request->user('web'), $this->centavos($dados['por_transacao']),
            $this->centavos($dados['diario']), $this->centavos($dados['noturno']));
        if ($resultado instanceof ChamadoSuporte) {
            return $this->pedidoEnviado($resultado);
        }

        return back()->with('sucesso', 'Limites Pix reduzidos. A proteção já está em vigor.');
    }

    public function revisarTransferencia(Request $request, ChavePixService $chaves): RedirectResponse
    {
        $dados = $request->validate([
            'tipo_destino' => 'required|in:PIX,CONTA',
            'destino' => 'required|string|max:120',
            'valor' => 'required|string|max:24',
            'descricao' => 'nullable|string|max:120',
        ]);
        $centavos = $this->centavos($dados['valor']);
        abort_if($centavos <= 0, 422, 'Informe um valor maior que zero.');

        $origem = $this->conta($request);
        if ($dados['tipo_destino'] === 'PIX') {
            try {
                $chave = $chaves->resolver($dados['destino']);
            } catch (RegraDeNegocioException $e) {
                if ($e->statusHttp() === 404) {
                    throw ValidationException::withMessages(['destino' => 'Chave Pix não encontrada ou inativa. Confira os dados e tente novamente.']);
                }
                throw $e;
            }
            $destino = $chave->conta()->with('cliente')->firstOrFail();
        } else {
            // Conta identificada pelo ID interno, que deve ser informado explicitamente.
            if (! ctype_digit($dados['destino'])) {
                return back()->withInput()->with('erro', 'O ID da conta de destino deve conter apenas números.');
            }
            $destino = Conta::with('cliente')->findOrFail($dados['destino']);
        }
        if ($origem->id === $destino->id) {
            return back()->withInput()->with('erro', 'Não é possível transferir para sua própria conta.');
        }
        $request->session()->put('fluxo_transferencia', [
            'tipo' => $dados['tipo_destino'],
            'destino' => $dados['destino'],
            'destinatario' => $destino->cliente?->nomeExibicao() ?? 'Titular não identificado',
            'conta_numero' => $destino->numero,
            'valor_centavos' => $centavos,
            'descricao' => $dados['descricao'] ?? null,
            'idempotencia' => (string) Str::uuid(),
        ]);

        return redirect()->route('web.transfer.confirm');
    }

    public function confirmarTransferencia(Request $request, TransferenciaService $transferencias): RedirectResponse
    {
        $pendente = $request->session()->get('fluxo_transferencia');
        if (! is_array($pendente) || ! isset($pendente['idempotencia'])) {
            return redirect()->route('web.transferencia')->with('erro', 'Revise os dados antes de confirmar.');
        }
        $origem = $this->conta($request);
        if ($pendente['tipo'] === 'PIX') {
            $transacao = $transferencias->transferirPorChavePix(
                $origem, $pendente['destino'], $pendente['valor_centavos'],
                $pendente['descricao'], $pendente['idempotencia'],
            );
        } else {
            $transacao = $transferencias->transferir(
                $origem, Conta::findOrFail($pendente['destino']), $pendente['valor_centavos'],
                $pendente['descricao'], Transacao::TIPO_TED_INTERNA, $pendente['idempotencia'],
            );
        }
        $request->session()->forget('fluxo_transferencia');

        return redirect()->route('web.receipt', $transacao)->with('sucesso', 'Transferência realizada.');
    }

    public function gerarCobrancaPix(Request $request, PagamentosService $pagamentos): RedirectResponse
    {
        $dados = $request->validate([
            'valor' => 'required|string', 'descricao' => 'nullable|string|max:120',
            'expiracao_minutos' => 'nullable|integer|between:1,1440',
        ]);
        $cobranca = $pagamentos->gerarCobrancaPix($this->conta($request), $this->centavos($dados['valor']),
            $dados['descricao'] ?? null, (int) ($dados['expiracao_minutos'] ?? 5));
        $request->session()->put('fluxo_cobranca', $cobranca);

        return redirect()->route('web.pix.receive')->with('sucesso', 'Cobrança Pix gerada.');
    }

    public function cancelarCobrancaPix(Request $request, CobrancaPix $cobranca, PagamentosService $servico): RedirectResponse
    {
        $servico->cancelarCobrancaPix($this->conta($request), $cobranca);
        $request->session()->forget('fluxo_cobranca');

        return redirect()->route('web.pix.receive')->with('sucesso', 'Cobrança Pix cancelada.');
    }

    public function criarChave(Request $request, ChavePixService $servico): RedirectResponse
    {
        $dados = $request->validate(['tipo_chave' => 'required|in:CPF,CNPJ,EMAIL,TELEFONE,ALEATORIA', 'valor_chave' => 'required_unless:tipo_chave,ALEATORIA|nullable|string|max:120']);
        $servico->cadastrar($this->conta($request), $dados['tipo_chave'], $dados['valor_chave'] ?? '');

        return back()->with('sucesso', 'Chave Pix cadastrada.');
    }

    public function excluirChave(Request $request, ChavePix $chave, ChavePixService $servico): RedirectResponse
    {
        abort_unless($chave->conta_id === $this->conta($request)->id, 404);
        $servico->revogar($chave);

        return back()->with('sucesso', 'Chave Pix revogada.');
    }

    public function emitirCartao(Request $request, SolicitacaoContaService $servico): RedirectResponse
    {
        $dados = $request->validate(['modalidade' => 'required|in:DEBITO,CREDITO', 'endereco_entrega' => 'nullable|string|max:190']);
        $pedido = $servico->solicitar($request->user('web'), ChamadoSuporte::TIPO_EMISSAO_CARTAO, ['formato' => 'FISICO'] + $dados);

        return redirect()->route('web.cards')->with('sucesso', 'Pedido #'.$pedido->id.' em análise. O cartão ficará disponível após a aprovação.');
    }

    public function gerarVirtual(Request $request, Cartao $cartao, SolicitacaoContaService $servico): RedirectResponse
    {
        $pedido = $servico->solicitar($request->user('web'), ChamadoSuporte::TIPO_EMISSAO_CARTAO,
            ['formato' => 'VIRTUAL', 'cartao_id' => $this->cartaoDoCliente($request, $cartao)->id]);

        return redirect()->route('web.cards')->with('sucesso', 'Pedido de cartão virtual #'.$pedido->id.' em análise.');
    }

    public function revelarCartaoVirtual(Request $request, Cartao $cartao, CartoesService $servico)
    {
        $this->cartaoDoCliente($request, $cartao);
        abort_unless($cartao->virtual()->exists(), 404);
        $request->validate(['current_password' => 'required|current_password:web'], [
            'current_password.current_password' => 'A senha atual não confere.',
        ]);
        $dados = $servico->dadosVirtuais($this->conta($request), $cartao);

        return response()->view('web.customer.card-virtual-data', compact('cartao', 'dados'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function bloquearCartao(Request $request, Cartao $cartao, CartoesService $servico): RedirectResponse
    {
        $dados = $request->validate(['bloquear' => 'required|boolean']);
        $servico->bloqueio($this->cartaoDoCliente($request, $cartao), (bool) $dados['bloquear']);

        return back()->with('sucesso', $dados['bloquear'] ? 'Cartão bloqueado.' : 'Cartão desbloqueado.');
    }

    public function cancelarCartao(Request $request, Cartao $cartao, CartoesService $servico): RedirectResponse
    {
        $servico->cancelar($cartao, $request->user('web'));

        return redirect()->route('web.cards', ['historico' => 1])->with('sucesso', 'Cartão cancelado definitivamente.');
    }

    public function contestarCompraCartao(Request $request, Cartao $cartao, int $compra, ChamadoSuporteService $servico): RedirectResponse
    {
        $this->cartaoDoCliente($request, $cartao);
        $dados = $request->validate(['motivo' => 'required|string|max:2000']);
        $pedido = $servico->contestarCompra($request->user('web'), $cartao, $compra, $dados['motivo']);

        return back()->with('sucesso', 'Contestação #'.$pedido->id.'. Acompanhe a resposta em Solicitações e suporte.');
    }

    public function comprasOnline(Request $request, Cartao $cartao, CartoesService $servico): RedirectResponse
    {
        $dados = $request->validate(['permitir' => 'required|boolean']);
        $servico->definirComprasOnline($this->cartaoDoCliente($request, $cartao), (bool) $dados['permitir']);

        return back()->with('sucesso', 'Permissão de compras on-line atualizada.');
    }

    public function limiteCartao(Request $request, Cartao $cartao, SolicitacaoContaService $servico): RedirectResponse
    {
        $dados = $request->validate(['valor' => 'required|string']);
        $resultado = $servico->ajustarLimiteCartao($request->user('web'), $this->cartaoDoCliente($request, $cartao), $this->centavos($dados['valor']));
        if ($resultado instanceof ChamadoSuporte) {
            return $this->pedidoEnviado($resultado);
        }

        return back()->with('sucesso', 'Limite do cartão reduzido. A proteção já está em vigor.');
    }

    public function simularCompra(Request $request, CompraDebitoSimuladaService $servico): RedirectResponse
    {
        abort_unless(config('services.fluxo.simulacoes_financeiras', false), 403, 'Simulações financeiras desativadas.');
        $dados = $request->validate(['cartao_id' => 'required|integer']);
        $cartao = $this->conta($request)->cartoes()->findOrFail($dados['cartao_id']);

        return $this->registrarCompraSimulada($request, $cartao, $servico, 'valor_simulacao');
    }

    public function compraDebito(Request $request, Cartao $cartao, CompraDebitoSimuladaService $servico): RedirectResponse
    {
        abort_unless(config('services.fluxo.simulacoes_financeiras', false), 403, 'Simulações financeiras desativadas.');

        return $this->registrarCompraSimulada($request, $this->cartaoDoCliente($request, $cartao), $servico, 'valor');
    }

    private function registrarCompraSimulada(Request $request, Cartao $cartao, CompraDebitoSimuladaService $servico, string $campoValor): RedirectResponse
    {
        $dados = $request->validate([
            $campoValor => 'required|string|max:24',
            'estabelecimento' => 'required|string|min:2|max:120',
            'online' => 'nullable|boolean',
            'localidade' => 'nullable|string|max:120',
            'idempotencia' => 'nullable|uuid',
        ]);
        $resultado = $servico->comprar(
            $cartao,
            $this->centavos($dados[$campoValor]),
            $dados['estabelecimento'],
            $dados['idempotencia'] ?? (string) Str::uuid(),
            (bool) ($dados['online'] ?? false),
            $dados['localidade'] ?? null,
        );

        return redirect()->route('web.receipt', $resultado['transacao'])->with('sucesso', 'Compra simulada registrada.');
    }

    public function agendar(Request $request, AgendamentoService $servico): RedirectResponse
    {
        $dados = $request->validate([
            'destino_id' => 'required|integer|exists:contas,id',
            'valor' => 'required|string|max:24',
            'agendado_para' => 'required|date',
            'descricao' => 'nullable|string|max:120',
            'recorrente' => 'nullable|boolean',
            'idempotencia' => 'nullable|uuid',
        ]);
        $servico->agendar(
            $this->conta($request), Conta::findOrFail($dados['destino_id']), $this->centavos($dados['valor']),
            $dados['agendado_para'], $dados['descricao'] ?? null,
            chaveIdempotencia: $dados['idempotencia'] ?? '', recorrente: (bool) ($dados['recorrente'] ?? false),
        );

        return back()->with('sucesso', 'Transferência agendada.');
    }

    public function agendarBoleto(Request $request, AgendamentoService $servico): RedirectResponse
    {
        $dados = $request->validate([
            'linha_digitavel' => 'required|string|max:70',
            'valor_boleto' => 'required|string|max:24',
            'data_boleto' => 'required|date',
            'idempotencia' => 'nullable|uuid',
        ]);
        $servico->agendarBoleto(
            $this->conta($request), $dados['linha_digitavel'], $this->centavos($dados['valor_boleto']),
            $dados['data_boleto'], $dados['idempotencia'] ?? '',
        );

        return back()->with('sucesso', 'Pagamento de boleto agendado.');
    }

    public function cancelarAgendamento(Request $request, Agendamento $agendamento, AgendamentoService $servico): RedirectResponse
    {
        $servico->cancelar($agendamento, $this->conta($request));

        return back()->with('sucesso', 'Agendamento cancelado.');
    }

    public function revisarPagamentoPix(Request $request, PagamentosService $servico): RedirectResponse
    {
        $dados = $request->validate(['payload_emv' => 'required|string|max:512']);
        $revisao = $servico->revisarCobrancaPix($this->conta($request), $dados['payload_emv']);
        $request->session()->put('fluxo_pagamento_pix', $revisao + ['payload_emv' => $dados['payload_emv']]);

        return redirect()->route('web.payments.pix.confirm');
    }

    public function pagarPix(Request $request, PagamentosService $servico): RedirectResponse
    {
        $pagamento = $request->session()->get('fluxo_pagamento_pix');
        if (! is_array($pagamento)) {
            return redirect()->route('web.payments');
        }

        $transacao = $servico->pagarCobrancaPix($this->conta($request), $pagamento['payload_emv']);
        $request->session()->forget('fluxo_pagamento_pix');

        return redirect()->route('web.receipt', $transacao)->with('sucesso', 'Cobrança Pix paga.');
    }

    public function revisarBoleto(Request $request, PagamentosService $servico): RedirectResponse
    {
        $dados = $request->validate(['linha_digitavel' => 'required|string', 'valor' => 'required|string']);
        $digitos = $servico->validarCodigoBoleto($dados['linha_digitavel']);
        $valor = $this->centavos($dados['valor']);
        if ($valor <= 0) {
            throw new RegraDeNegocioException('Informe um valor maior que zero.');
        }
        $request->session()->put('fluxo_boleto', [
            'linha' => $digitos, 'valor_centavos' => $valor,
            'idempotencia' => (string) Str::uuid(),
        ]);

        return redirect()->route('web.payments.confirm');
    }

    public function pagarBoleto(Request $request, PagamentosService $servico): RedirectResponse
    {
        $boleto = $request->session()->get('fluxo_boleto');
        if (! is_array($boleto)) {
            return redirect()->route('web.payments');
        }
        $transacao = $servico->pagarBoleto($this->conta($request), $boleto['linha'], $boleto['valor_centavos'], $boleto['idempotencia']);
        $request->session()->forget('fluxo_boleto');

        return redirect()->route('web.receipt', $transacao)->with('sucesso', 'Boleto pago.');
    }

    public function contratarPlano(Request $request, AssinaturaService $servico): RedirectResponse
    {
        $dados = $request->validate(['plano_id' => 'required|integer|exists:planos,id', 'dia_cobranca' => 'nullable|integer|between:1,28']);
        $servico->contratar($request->user('web')->cliente()->firstOrFail(), Plano::findOrFail($dados['plano_id']), $dados['dia_cobranca'] ?? null);

        return back()->with('sucesso', 'Plano contratado.');
    }

    private function assinaturaDoCliente(Request $request, Assinatura $assinatura): Assinatura
    {
        abort_unless($assinatura->cliente_id === $request->user('web')->cliente?->id, 404);

        return $assinatura;
    }

    public function cancelarPlano(Request $request, Assinatura $assinatura, AssinaturaService $servico): RedirectResponse
    {
        $servico->cancelar($this->assinaturaDoCliente($request, $assinatura));

        return back()->with('sucesso', 'Assinatura cancelada.');
    }

    public function adicionarItem(Request $request, Assinatura $assinatura, AssinaturaService $servico): RedirectResponse
    {
        $dados = $request->validate(['item_id' => 'required|integer|exists:itens,id']);
        $servico->adicionarItem($this->assinaturaDoCliente($request, $assinatura), Item::findOrFail($dados['item_id']));

        return back()->with('sucesso', 'Item adicionado à assinatura.');
    }

    public function removerItem(Request $request, Assinatura $assinatura, Item $item, AssinaturaService $servico): RedirectResponse
    {
        $dados = $request->validate(['motivo' => 'required|string|max:190']);
        $servico->removerItem($this->assinaturaDoCliente($request, $assinatura), $item, $dados['motivo']);

        return back()->with('sucesso', 'Item removido.');
    }

    public function cancelarRecorrencia(Request $request, AssinaturaCartao $recorrencia): RedirectResponse
    {
        abort_unless($recorrencia->conta_id === $this->conta($request)->id, 404);
        $recorrencia->update(['status' => 'CANCELADA']);

        return back()->with('sucesso', 'Recorrência cancelada.');
    }

    public function criarAviso(AvisoViagemRequest $request, AvisoViagemService $servico): RedirectResponse
    {
        $dados = $request->validated();
        $conta = $this->conta($request);
        $servico->criar($conta, $conta->cartoes()->findOrFail($dados['cartao_id']),
            $dados['localidades'], $dados['data_inicio'], $dados['data_fim']);

        return redirect()->route('web.travel')->with('sucesso', 'Aviso de viagem registrado.');
    }

    public function editarAviso(AvisoViagemRequest $request, AvisoViagem $aviso, AvisoViagemService $servico): RedirectResponse
    {
        $conta = $this->conta($request);
        abort_unless($aviso->conta_id === $conta->id, 404);
        $dados = $request->validated();
        $servico->editar($aviso, $conta->cartoes()->findOrFail($dados['cartao_id']),
            $dados['localidades'], $dados['data_inicio'], $dados['data_fim']);

        return redirect()->route('web.travel')->with('sucesso', 'Aviso de viagem atualizado.');
    }

    public function cancelarAviso(Request $request, AvisoViagem $aviso, AvisoViagemService $servico): RedirectResponse
    {
        abort_unless($aviso->conta_id === $this->conta($request)->id, 404);
        $servico->cancelar($aviso);

        return redirect()->route('web.travel')->with('sucesso', 'Aviso removido da lista ativa. Você pode consultá-lo no histórico.');
    }

    public function criarChamado(Request $request, ChamadoSuporteService $servico): RedirectResponse
    {
        $dados = $request->validate(['assunto' => 'required|string|max:120', 'mensagem' => 'required|string|max:2000']);
        $servico->abrir($request->user('web'), $dados['assunto'], $dados['mensagem']);

        return back()->with('sucesso', 'Chamado aberto. Nossa equipe acompanhará sua solicitação.');
    }

    public function atualizarCadastro(Request $request, SolicitacaoContaService $servico): RedirectResponse
    {
        $usuario = $request->user('web');
        $pj = $usuario->cliente?->tipo_cliente === 'PJ';
        $dados = $request->validate([
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($usuario)],
            'current_password' => 'required|current_password:web',
        ] + ($pj
            ? ['razao_social' => 'required|string|max:150', 'representante_legal' => 'required|string|max:150']
            : ['name' => 'required|string|max:120']));
        unset($dados['current_password']);
        $chamado = $servico->solicitar($usuario, 'ALTERACAO_CADASTRAL', $dados);

        return $this->pedidoEnviado($chamado);
    }

    public function bloquearConta(Request $request, ContaService $servico): RedirectResponse
    {
        $dados = $request->validate(['motivo' => 'required|string|max:190']);
        $servico->bloquear($this->conta($request), $dados['motivo']);

        return back()->with('sucesso', 'Sua conta foi bloqueada preventivamente.');
    }

    public function desbloquearConta(Request $request, SolicitacaoContaService $servico): RedirectResponse
    {
        $dados = $request->validate(['mensagem' => 'nullable|string|max:2000']);
        $chamado = $servico->solicitar($request->user('web'), 'DESBLOQUEIO_CONTA', [], $dados['mensagem'] ?? '');

        return $this->pedidoEnviado($chamado);
    }

    public function encerrarConta(Request $request, SolicitacaoContaService $servico): RedirectResponse
    {
        $dados = $request->validate(['confirmacao' => 'required|in:ENCERRAR', 'mensagem' => 'nullable|string|max:2000']);
        $chamado = $servico->solicitar($request->user('web'), 'ENCERRAMENTO_CONTA', [], $dados['mensagem'] ?? '');

        return $this->pedidoEnviado($chamado);
    }

    private function pedidoEnviado(ChamadoSuporte $chamado): RedirectResponse
    {
        return redirect()->route('web.support')
            ->with('sucesso', 'Solicitação #'.$chamado->id.' enviada para análise. A alteração será aplicada após aprovação. Acompanhe a decisão nesta página.');
    }

    public function confirmarAtivacaoDoisFatores(Request $request, AuthService $servico): RedirectResponse
    {
        $dados = $request->validate(['codigo' => 'required|digits:6']);
        abort_unless($request->session()->get('fluxo_ativacao_2fa_pendente') === true, 403);
        $servico->ativarDoisFatores($request->user('web'), $dados['codigo']);
        auth('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('web.login')->with('sucesso', '2FA ativado. Entre novamente para usar o código recebido por e-mail.');
    }

    public function configurarDoisFatores(Request $request, AuthService $servico): RedirectResponse
    {
        $dados = $request->validate(['ativar' => 'required|boolean', 'current_password' => 'required|current_password:web']);
        $user = $request->user('web');
        if ($dados['ativar']) {
            $desafio = $servico->solicitarAtivacaoDoisFatores($user);
            $request->session()->put('fluxo_ativacao_2fa_pendente', true);

            return back()->with('sucesso', 'Enviamos um código para '.$desafio['email_mascarado'].'. Confirme abaixo para ativar.');
        }
        $servico->desativarDoisFatores($user);
        $request->session()->forget('fluxo_ativacao_2fa_pendente');

        return back()->with('sucesso', 'Verificação em duas etapas desativada.');
    }
}
