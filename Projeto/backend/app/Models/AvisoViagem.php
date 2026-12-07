<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class AvisoViagem extends Model
{
    public const STATUS_ATIVO = 'ATIVO';

    public const STATUS_CANCELADO = 'CANCELADO';

    public const STATUS_EXPIRADO = 'EXPIRADO';

    protected $table = 'avisos_viagem';

    protected $fillable = ['conta_id', 'cartao_id', 'data_inicio', 'data_fim', 'localidades', 'status', 'cancelado_em', 'historico'];

    protected $appends = ['situacao', 'pode_alterar'];

    protected function casts(): array
    {
        return [
            'data_inicio' => 'date',
            'data_fim' => 'date',
            'localidades' => 'array',
            'cancelado_em' => 'datetime',
            'historico' => 'array',
        ];
    }

    public function conta(): BelongsTo
    {
        return $this->belongsTo(Conta::class);
    }

    public function cartao(): BelongsTo
    {
        return $this->belongsTo(Cartao::class);
    }

    public function getSituacaoAttribute(): string
    {
        if ($this->status !== self::STATUS_ATIVO) {
            return $this->status;
        }

        $hoje = now()->toDateString();
        if ($this->data_fim->toDateString() < $hoje) {
            return self::STATUS_EXPIRADO;
        }

        return $this->data_inicio->toDateString() > $hoje ? 'AGENDADO' : self::STATUS_ATIVO;
    }

    public function getPodeAlterarAttribute(): bool
    {
        return in_array($this->situacao, [self::STATUS_ATIVO, 'AGENDADO'], true);
    }

    public function getHistoricoAttribute(?string $historico): array
    {
        if ($historico !== null) {
            return json_decode($historico, true, flags: JSON_THROW_ON_ERROR);
        }
        if (! $this->exists || ! $this->created_at) {
            return [];
        }

        $eventos = [$this->evento('CRIADO', $this->created_at)];
        if ($this->cancelado_em) {
            $eventos[] = $this->evento('CANCELADO', $this->cancelado_em);
        }

        return $eventos;
    }

    public function registrarHistorico(string $acao, array $historico): void
    {
        $this->historico = [...$historico, $this->evento($acao, now())];
    }

    private function evento(string $acao, Carbon $data): array
    {
        return [
            'acao' => $acao,
            'registrado_em' => $data->toIso8601String(),
            'cartao_final' => substr($this->cartao->numero_mascarado, -4),
            'localidades' => $this->localidades,
            'data_inicio' => $this->data_inicio->toDateString(),
            'data_fim' => $this->data_fim->toDateString(),
        ];
    }

    public function cobre(string $localidade, ?string $data = null): bool
    {
        $data = $data ?? now()->toDateString();

        $normalizar = fn (string $valor) => Str::upper(Str::ascii(trim($valor)));

        return $this->status === self::STATUS_ATIVO
            && $data >= $this->data_inicio->toDateString()
            && $data <= $this->data_fim->toDateString()
            && in_array($normalizar($localidade), array_map($normalizar, $this->localidades ?? []), true);
    }
}
