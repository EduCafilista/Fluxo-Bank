<?php

namespace App\Services;

use App\Models\Conta;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/** Reúne as duas origens sem duplicar os pedidos de abertura já existentes. */
class CentralAtendimentoService
{
    public const TIPOS = [
        'ABERTURA' => 'Abertura de conta',
        'SUPORTE' => 'Chamado de suporte',
        'CONTESTACAO_COMPRA' => 'Contestação de compra',
        'ALTERACAO_CADASTRAL' => 'Alteração cadastral',
        'LIMITE_PIX' => 'Aumento de limites Pix',
        'LIMITE_CARTAO' => 'Aumento de limite do cartão',
        'EMISSAO_CARTAO' => 'Emissão de cartão',
        'DESBLOQUEIO_CONTA' => 'Desbloqueio de conta',
        'ENCERRAMENTO_CONTA' => 'Encerramento de conta',
    ];

    public const ESTADOS = ['pendentes', 'em_atendimento', 'aprovadas', 'recusadas', 'resolvidas', 'todas'];

    public function totais(string $tipo = 'todas'): array
    {
        $quantidades = $this->consulta($tipo)->selectRaw('status, count(*) as total')
            ->groupBy('status')->pluck('total', 'status');
        $totais = array_fill_keys(self::ESTADOS, 0);
        foreach ($quantidades as $status => $total) {
            $totais[$status] = (int) $total;
        }
        $totais['todas'] = array_sum($totais);

        return $totais;
    }

    public function listar(string $status = 'pendentes', string $tipo = 'todas'): LengthAwarePaginator
    {
        $consulta = $this->consulta($tipo);
        if ($status !== 'todas') {
            $consulta->where('status', $status);
        }
        if (in_array($status, ['pendentes', 'em_atendimento'], true)) {
            $consulta->orderBy('created_at')->orderBy('origem')->orderBy('id');
        } else {
            $consulta->orderByDesc('atualizado_em')->orderBy('origem')->orderByDesc('id');
        }

        return $consulta->paginate(15)->withQueryString()->through(function (object $item) {
            $item->id = (int) $item->id;
            $item->created_at = Carbon::parse($item->created_at);
            $item->pendente = in_array($item->status, ['pendentes', 'em_atendimento'], true);
            [$item->status_label, $item->status_class] = match ($item->status) {
                'aprovadas' => ['Aprovada', 'success'],
                'recusadas' => ['Recusada', 'danger'],
                'em_atendimento' => ['Em atendimento', 'info'],
                'resolvidas' => ['Resolvido', 'success'],
                default => ['Aguardando análise', 'warning'],
            };
            $item->url = $item->origem === 'ABERTURA'
                ? route('web.admin.accounts.show', $item->id)
                : route('web.admin.tickets.show', $item->id);

            return $item;
        });
    }

    private function consulta(string $tipo): Builder
    {
        $aberturas = DB::table('contas')->leftJoin('users', 'users.id', '=', 'contas.user_id')
            ->where('contas.tipo_conta', '!=', 'INSTITUCIONAL')
            ->where(fn (Builder $query) => $query->where('contas.status', '!=', Conta::STATUS_ENCERRADA)
                ->orWhereIn('contas.status_abertura', [Conta::ABERTURA_APROVADA, Conta::ABERTURA_RECUSADA]))
            ->selectRaw("contas.id, 'ABERTURA' as origem, 'ABERTURA' as tipo,
                'Abertura da conta ' || contas.numero as titulo,
                COALESCE(users.name, 'Titular indisponível') as cliente_nome, users.email as cliente_email,
                contas.created_at, COALESCE(contas.status_abertura_atualizado_em, contas.created_at) as atualizado_em,
                CASE contas.status_abertura
                    WHEN 'APROVADA' THEN 'aprovadas'
                    WHEN 'RECUSADA' THEN 'recusadas'
                    ELSE 'pendentes' END as status");
        $chamados = DB::table('chamados_suporte')->leftJoin('users', 'users.id', '=', 'chamados_suporte.user_id')
            ->selectRaw("chamados_suporte.id, 'CHAMADO' as origem,
                CASE WHEN chamados_suporte.compra_debito_id IS NOT NULL THEN 'CONTESTACAO_COMPRA' ELSE chamados_suporte.tipo END as tipo,
                chamados_suporte.assunto as titulo,
                COALESCE(users.name, 'Titular indisponível') as cliente_nome, users.email as cliente_email,
                chamados_suporte.created_at, chamados_suporte.updated_at as atualizado_em,
                CASE
                    WHEN chamados_suporte.decisao = 'APROVADA' THEN 'aprovadas'
                    WHEN chamados_suporte.decisao = 'RECUSADA' THEN 'recusadas'
                    WHEN chamados_suporte.status = 'RESOLVIDO' THEN 'resolvidas'
                    WHEN chamados_suporte.status = 'EM_ATENDIMENTO' THEN 'em_atendimento'
                    ELSE 'pendentes' END as status");
        $consulta = DB::query()->fromSub($aberturas->unionAll($chamados), 'central');
        if ($tipo !== 'todas') {
            $consulta->where('tipo', $tipo);
        }

        return $consulta;
    }
}
