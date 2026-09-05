<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Uma consulta pendurada: a origem não entregou, o provedor não faturou, o dinheiro está retido e
 * o sistema vai retestar sozinho. Spec: docs/plataforma/camada-consultas/saude-fontes.md.
 */
class ConsultaPendencia extends Model
{
    public const STATUS_AGUARDANDO = 'aguardando';

    /** Entregue no reteste: a cobrança retida vira definitiva. */
    public const STATUS_ENTREGUE = 'entregue';

    /** Desistiu (escada esgotada, código permanente ou re-falha faturada): estorna. */
    public const STATUS_ESTORNADA = 'estornada';

    /** Encerrada pelo admin sem estorno (ex.: entregou por outro caminho). */
    public const STATUS_CANCELADA = 'cancelada';

    public const TIPO_CONSULTA_CNPJ = 'consulta_cnpj';

    protected $table = 'consulta_pendencias';

    protected $fillable = [
        'user_id', 'tipo', 'referencia_id', 'fonte', 'alvo_tipo', 'alvo_id', 'alvo_documento',
        'status', 'tentativas', 'proximo_reteste_em', 'expira_em', 'valor_retido',
        'ultimo_codigo', 'ultima_mensagem', 'motivo_encerramento', 'encerrada_em', 'notificada_em',
    ];

    protected $casts = [
        'proximo_reteste_em' => 'datetime',
        'expira_em' => 'datetime',
        'encerrada_em' => 'datetime',
        'notificada_em' => 'datetime',
        'valor_retido' => 'decimal:2',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function lote(): BelongsTo
    {
        return $this->belongsTo(ConsultaLote::class, 'referencia_id');
    }

    public function scopeAguardando(Builder $q): Builder
    {
        return $q->where('status', self::STATUS_AGUARDANDO);
    }

    /** Pendências cuja hora de retestar chegou. */
    public function scopeVencidas(Builder $q): Builder
    {
        return $q->aguardando()->where('proximo_reteste_em', '<=', now());
    }

    public function scopeExpiradas(Builder $q): Builder
    {
        return $q->aguardando()->whereNotNull('expira_em')->where('expira_em', '<=', now());
    }

    public function encerrada(): bool
    {
        return $this->status !== self::STATUS_AGUARDANDO;
    }

    /**
     * Minutos até o próximo reteste desta tentativa, pela escada global.
     * Passou do fim da escada → null (o chamador trata como falha conclusiva).
     */
    public static function minutosDaTentativa(int $tentativa): ?int
    {
        $escada = (array) config('consultas.saude.backoff_minutos', [5, 30, 60, 120, 240, 480, 960, 1920]);

        return $escada[$tentativa] ?? null;
    }

    /** Duração total da escada, em minutos — o teto uniforme de retenção. */
    public static function tetoMinutos(): int
    {
        return (int) array_sum((array) config('consultas.saude.backoff_minutos', [5, 30, 60, 120, 240, 480, 960, 1920]));
    }
}
