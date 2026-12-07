<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChamadoSuporte extends Model
{
    public const STATUS_ABERTO = 'ABERTO';

    public const STATUS_EM_ATENDIMENTO = 'EM_ATENDIMENTO';

    public const STATUS_RESOLVIDO = 'RESOLVIDO';

    public const TIPO_SUPORTE = 'SUPORTE';

    public const TIPO_ALTERACAO_CADASTRAL = 'ALTERACAO_CADASTRAL';

    public const TIPO_LIMITE_PIX = 'LIMITE_PIX';

    public const TIPO_LIMITE_CARTAO = 'LIMITE_CARTAO';

    public const TIPO_EMISSAO_CARTAO = 'EMISSAO_CARTAO';

    public const TIPO_DESBLOQUEIO_CONTA = 'DESBLOQUEIO_CONTA';

    public const TIPO_ENCERRAMENTO_CONTA = 'ENCERRAMENTO_CONTA';

    public const DECISAO_APROVADA = 'APROVADA';

    public const DECISAO_RECUSADA = 'RECUSADA';

    public const TIPOS_SOLICITACAO = [
        self::TIPO_ALTERACAO_CADASTRAL, self::TIPO_LIMITE_PIX, self::TIPO_LIMITE_CARTAO,
        self::TIPO_DESBLOQUEIO_CONTA, self::TIPO_ENCERRAMENTO_CONTA, self::TIPO_EMISSAO_CARTAO,
    ];

    protected $table = 'chamados_suporte';

    protected $fillable = [
        'user_id', 'assunto', 'mensagem', 'status', 'resposta',
        'atendente_id', 'respondido_em', 'tipo', 'conta_id', 'cartao_id', 'compra_debito_id',
        'dados_atuais', 'dados_solicitados', 'decisao', 'decidida_por', 'decidida_em', 'historico',
        'cartao_emitido_id', 'limite_emissao_centavos', 'modalidade_emissao',
    ];

    // Snapshots pessoais somente nas telas e respostas explicitamente autorizadas.
    protected $hidden = ['dados_atuais', 'dados_solicitados', 'historico'];

    protected function casts(): array
    {
        return [
            'respondido_em' => 'datetime', 'decidida_em' => 'datetime',
            'dados_atuais' => 'encrypted:array', 'dados_solicitados' => 'encrypted:array',
            'historico' => 'encrypted:array',
            'limite_emissao_centavos' => 'integer',
        ];
    }

    public function ehSolicitacao(): bool
    {
        return in_array($this->tipo, self::TIPOS_SOLICITACAO, true);
    }

    public function pendente(): bool
    {
        return $this->decisao === null && in_array($this->status, [self::STATUS_ABERTO, self::STATUS_EM_ATENDIMENTO], true);
    }

    public function rotuloTipo(): string
    {
        if ($this->compra_debito_id !== null) {
            return 'Contestação de compra';
        }

        return self::rotulosTipos()[$this->tipo ?? self::TIPO_SUPORTE] ?? 'Solicitação';
    }

    public static function rotulosTipos(): array
    {
        return [
            self::TIPO_SUPORTE => 'Suporte',
            self::TIPO_ALTERACAO_CADASTRAL => 'Alteração cadastral',
            self::TIPO_LIMITE_PIX => 'Aumento de limites Pix',
            self::TIPO_LIMITE_CARTAO => 'Aumento do limite do cartão',
            self::TIPO_EMISSAO_CARTAO => 'Emissão de cartão',
            self::TIPO_DESBLOQUEIO_CONTA => 'Desbloqueio da conta',
            self::TIPO_ENCERRAMENTO_CONTA => 'Encerramento da conta',
        ];
    }

    public function rotuloStatus(): string
    {
        return match ($this->decisao ?? $this->status) {
            self::DECISAO_APROVADA => 'Aprovada',
            self::DECISAO_RECUSADA => 'Recusada',
            self::STATUS_EM_ATENDIMENTO => 'Em atendimento',
            self::STATUS_RESOLVIDO => 'Resolvido',
            default => $this->ehSolicitacao() ? 'Aguardando análise' : 'Aberto',
        };
    }

    /** Valores no envio e valores solicitados, nunca uma consulta ao estado atual. */
    public function alteracoes(): array
    {
        $rotulos = [
            'name' => 'Nome', 'email' => 'E-mail', 'razao_social' => 'Razão social',
            'representante_legal' => 'Representante legal',
            'por_transacao' => 'Pix por transação', 'diario' => 'Pix diário', 'noturno' => 'Pix noturno por transação',
            'limite_centavos' => 'Limite do cartão', 'status' => 'Situação da conta',
            'bloqueada' => 'Bloqueio da conta', 'bloqueio_backoffice' => 'Bloqueio administrativo',
            'formato' => 'Formato', 'modalidade' => 'Modalidade', 'endereco_entrega' => 'Endereço de entrega',
        ];
        $atuais = $this->dados_atuais ?? [];
        $resultado = [];

        foreach ($this->dados_solicitados ?? [] as $campo => $valor) {
            if (! isset($rotulos[$campo])) {
                continue;
            }

            $formatar = static function ($v) use ($campo): string {
                if (in_array($campo, ['por_transacao', 'diario', 'noturno', 'limite_centavos'], true)) {
                    return 'R$ '.number_format((int) $v / 100, 2, ',', '.');
                }
                if (is_bool($v)) {
                    return $v ? 'Sim' : 'Não';
                }

                return match ($v) {
                    'ATIVA' => 'Ativa', 'BLOQUEADA' => 'Bloqueada', 'ENCERRADA' => 'Encerrada',
                    'FISICO' => 'Físico', 'VIRTUAL' => 'Virtual', 'DEBITO' => 'Débito', 'CREDITO' => 'Crédito',
                    default => (string) ($v ?? '—'),
                };
            };
            $resultado[] = ['campo' => $campo, 'label' => $rotulos[$campo], 'antes' => $formatar($atuais[$campo] ?? null), 'depois' => $formatar($valor)];
        }

        return $resultado;
    }

    public function registrarHistorico(string $evento, User $autor, string $mensagem): void
    {
        $historico = $this->historico ?? [];
        $historico[] = [
            'evento' => $evento, 'autor_id' => $autor->id, 'autor_nome' => $autor->name,
            'status' => $this->decisao ?? $this->status, 'mensagem' => $mensagem,
            'registrado_em' => now()->toIso8601String(),
        ];
        $this->historico = $historico;
    }

    public function conta(): BelongsTo
    {
        return $this->belongsTo(Conta::class);
    }

    public function cartao(): BelongsTo
    {
        return $this->belongsTo(Cartao::class);
    }

    public function decisor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decidida_por')->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function atendente(): BelongsTo
    {
        return $this->belongsTo(User::class, 'atendente_id');
    }
}
