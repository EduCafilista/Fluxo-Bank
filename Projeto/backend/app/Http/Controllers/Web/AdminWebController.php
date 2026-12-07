<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\ChamadoSuporte;
use App\Models\Cliente;
use App\Models\Conta;
use App\Models\LogAuditoria;
use App\Models\User;
use App\Services\CentralAtendimentoService;
use App\Services\ChamadoSuporteService;
use App\Services\ConfiguracaoLimitePixService;
use App\Services\ContaService;
use App\Services\LimitePixService;
use App\Services\RecuperacaoSenhaService;
use App\Services\SolicitacaoContaService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AdminWebController extends Controller
{
    public function dashboard(CentralAtendimentoService $central)
    {
        return view('web.admin.dashboard', [
            'clientes' => Cliente::count(),
            'contas' => Conta::where('tipo_conta', '!=', 'INSTITUCIONAL')->count(),
            'pendentes' => $central->totais()['pendentes'],
            'transacoesHoje' => DB::table('transacoes')->whereDate('created_at', now()->toDateString())->count(),
            'chamadosAbertos' => ChamadoSuporte::where('tipo', 'SUPORTE')->where('status', 'ABERTO')->count(),
            'registrosAuditoria' => LogAuditoria::count(),
            'recentes' => Conta::with(['cliente', 'user'])->where('tipo_conta', '!=', 'INSTITUCIONAL')->latest('id')->limit(6)->get(),
            'ultimosLogs' => LogAuditoria::latest('id')->limit(6)->get(),
        ]);
    }

    public function solicitacoes(Request $request, CentralAtendimentoService $central)
    {
        $filtros = $request->validate([
            'status' => ['nullable', Rule::in(CentralAtendimentoService::ESTADOS)],
            'tipo' => ['nullable', Rule::in(['todas', ...array_keys(CentralAtendimentoService::TIPOS)])],
        ]);
        $status = $filtros['status'] ?? 'pendentes';
        $tipo = $filtros['tipo'] ?? 'todas';

        return view('web.admin.requests', [
            'atendimentos' => $central->listar($status, $tipo),
            'status' => $status,
            'tipo' => $tipo,
            'tipos' => CentralAtendimentoService::TIPOS,
            'totais' => $central->totais($tipo),
        ]);
    }

    public function contas(Request $request)
    {
        $filtros = $request->validate([
            'busca' => 'nullable|string|max:100',
            'status' => 'nullable|in:PENDENTE,ATIVA,BLOQUEADA,ENCERRADA',
            'status_abertura' => 'nullable|in:PENDENTE,EM_ANALISE,APROVADA,RECUSADA',
        ]);
        $consulta = Conta::with(['cliente', 'user'])->where('tipo_conta', '!=', 'INSTITUCIONAL');

        foreach (['status', 'status_abertura'] as $campo) {
            if ($valor = $filtros[$campo] ?? null) {
                $consulta->where($campo, $valor);
            }
        }

        if ($termo = $filtros['busca'] ?? null) {
            $consulta->where(fn ($q) => $q->where('numero', 'ilike', '%'.$termo.'%')
                ->orWhereHas('user', fn ($u) => $u->where('name', 'ilike', '%'.$termo.'%')->orWhere('email', 'ilike', '%'.$termo.'%')));
        }

        return view('web.admin.accounts', ['contas' => $consulta->latest('id')->paginate(15)->withQueryString()]);
    }

    public function conta(Conta $conta, LimitePixService $limites)
    {
        $conta->load(['cliente', 'user', 'aberturaDecididaPor']);

        return view('web.admin.account', [
            'conta' => $conta,
            'politica' => $limites->politica($conta),
        ]);
    }

    public function desbloquear(Conta $conta, ContaService $servico): RedirectResponse
    {
        $servico->desbloquear($conta, porAdministrador: true);

        return back()->with('sucesso', 'Conta desbloqueada.');
    }

    public function encerrar(Conta $conta, ContaService $servico): RedirectResponse
    {
        $servico->encerrar($conta);

        return back()->with('sucesso', 'Conta encerrada.');
    }

    public function ajustarLimites(Request $request, Conta $conta, ConfiguracaoLimitePixService $servico): RedirectResponse
    {
        $dados = $request->validate([
            'por_transacao' => 'required|integer|min:1',
            'diario' => 'required|integer|min:1',
            'noturno' => 'required|integer|min:1',
        ]);
        $servico->ajustar($conta, (int) $dados['por_transacao'], (int) $dados['diario'], (int) $dados['noturno']);

        return back()->with('sucesso', 'Limites Pix atualizados.');
    }

    public function aprovar(Request $request, Conta $conta, ContaService $servico): RedirectResponse
    {
        $servico->aprovarAbertura($conta, $request->user('web'));

        return redirect()->route('web.admin.requests', ['status' => 'aprovadas'])
            ->with('sucesso', 'Solicitação da conta '.$conta->numero.' aprovada. A decisão já está disponível ao titular.');
    }

    public function recusar(Request $request, Conta $conta, ContaService $servico): RedirectResponse
    {
        $dados = $request->validate(['motivo' => 'required|string|max:190']);
        $servico->recusarAbertura($conta, $dados['motivo'], $request->user('web'));

        return redirect()->route('web.admin.requests', ['status' => 'recusadas'])
            ->with('sucesso', 'Solicitação da conta '.$conta->numero.' recusada. O titular pode consultar o motivo.');
    }

    public function bloquear(Request $request, Conta $conta, ContaService $servico): RedirectResponse
    {
        $dados = $request->validate(['motivo' => 'required|string|max:190']);
        $servico->bloquearPorFraude($conta, $dados['motivo']);

        return back()->with('sucesso', 'Conta bloqueada por suspeita de fraude.');
    }

    public function chamados(Request $request)
    {
        $status = match ($request->query('status')) {
            'ABERTO' => 'pendentes',
            'EM_ATENDIMENTO' => 'em_atendimento',
            'RESOLVIDO' => 'resolvidas',
            default => 'todas',
        };

        return redirect()->route('web.admin.requests', ['tipo' => 'SUPORTE', 'status' => $status]);
    }

    public function chamado(Request $request, ChamadoSuporte $chamado)
    {
        return view('web.admin.ticket', [
            'chamado' => $chamado->load(['user', 'conta.cliente', 'cartao', 'atendente', 'decisor']),
            'podeDecidir' => $request->user('web')->perfil === User::PERFIL_ADMIN,
        ]);
    }

    public function responder(Request $request, ChamadoSuporte $chamado, ChamadoSuporteService $servico): RedirectResponse
    {
        $dados = $request->validate(['resposta' => 'required|string|max:4000', 'status' => 'required|in:EM_ATENDIMENTO,RESOLVIDO']);
        $servico->responder($chamado, $request->user('web'), $dados['resposta'], $dados['status']);

        return redirect()->route('web.admin.tickets.show', $chamado)->with('sucesso', 'Atendimento atualizado.');
    }

    public function aprovarSolicitacao(Request $request, ChamadoSuporte $chamado, SolicitacaoContaService $servico): RedirectResponse
    {
        $emissao = $chamado->tipo === ChamadoSuporte::TIPO_EMISSAO_CARTAO;
        $dados = $request->validate([
            'resposta' => 'nullable|string|max:4000',
            'limite_emissao' => [$emissao ? 'required' : 'prohibited', 'regex:/^[0-9]{1,10}([,.][0-9]{1,2})?$/'],
        ], ['limite_emissao.regex' => 'Informe um limite em reais, por exemplo 750,00.']);
        $limite = null;
        if ($emissao) {
            [$reais, $centavos] = array_pad(preg_split('/[,.]/', $dados['limite_emissao'], 2), 2, '0');
            $limite = (int) $reais * 100 + (int) str_pad($centavos, 2, '0');
        }
        $servico->aprovar($chamado, $request->user('web'),
            $dados['resposta'] ?? ($emissao ? 'Cartão aprovado e disponível em Meus cartões.' : 'Solicitação aprovada e alteração aplicada.'), $limite);

        return redirect()->route('web.admin.tickets.show', $chamado)
            ->with('sucesso', 'Solicitação aprovada. A alteração foi aplicada e o titular pode consultar a decisão.');
    }

    public function recusarSolicitacao(Request $request, ChamadoSuporte $chamado, SolicitacaoContaService $servico): RedirectResponse
    {
        $dados = $request->validate(['resposta' => 'required|string|min:3|max:4000']);
        $servico->recusar($chamado, $request->user('web'), $dados['resposta']);

        return redirect()->route('web.admin.tickets.show', $chamado)
            ->with('sucesso', 'Solicitação recusada. O motivo está disponível ao titular.');
    }

    public function auditoria(Request $request)
    {
        $consulta = LogAuditoria::query()->with('usuario:id,name,email');
        foreach (['categoria', 'tabela', 'operacao', 'metodo'] as $campo) {
            if ($request->filled($campo)) {
                $consulta->where($campo, $request->query($campo));
            }
        }
        if ($request->filled('de')) {
            $consulta->whereDate('registrado_em', '>=', $request->query('de'));
        }
        if ($request->filled('ate')) {
            $consulta->whereDate('registrado_em', '<=', $request->query('ate'));
        }

        return view('web.admin.audit', [
            'registros' => $consulta->latest('id')->paginate(25)->withQueryString(),
        ]);
    }

    public function detalheLog(LogAuditoria $log)
    {
        $log->load('usuario:id,name,email');
        $diff = $log->diff
            ? DB::selectOne('select public.fn_auditoria_sanitizar(?::jsonb) as diff', [json_encode($log->diff)])->diff
            : null;

        return view('web.admin.audit-detail', ['log' => $log, 'diff' => $diff ? json_decode($diff, true) : []]);
    }

    public function codigoRecuperacao(Request $request, RecuperacaoSenhaService $recuperacao): RedirectResponse
    {
        abort_unless($request->user('web')->perfil === 'ADMIN', 403);
        $dados = $request->validate(['conta_id' => 'required|integer|exists:contas,id']);
        $conta = Conta::findOrFail($dados['conta_id']);
        $codigo = $recuperacao->gerarCodigoParaConta($conta, $request->user('web'));

        // Segredo exibido apenas ao ADMIN solicitante, uma única vez, nunca gravado no flash em logs.
        return back()->with('codigo_recuperacao', $codigo['codigo'] ?? null)
            ->with('sucesso', 'Código gerado para entrega manual ao titular; não compartilhe em canais públicos.');
    }
}
