<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Marco de saldo conferido na origem. O saldo corrente NÃO mora aqui — é derivado
 * ({@see \App\Services\Provedores\SaldoProvedorService}).
 */
class ProvedorSaldo extends Model
{
    public const TIPO_RECARGA = 'recarga';

    public const TIPO_CONFERENCIA = 'conferencia';

    public const TIPO_AJUSTE = 'ajuste';

    /**
     * Pagamento de ASSINATURA do provedor — outro eixo, não um marco de saldo.
     *
     * 🔴 Linha de mensalidade NÃO é ponto de partida de cálculo de saldo: `saldo_reais` aqui é o
     * VALOR PAGO (R$ 40,00 do bot do Telegram), não o que sobrou na conta de lá. Lida como marco,
     * ela diria que o caixa do provedor foi conferido em R$ 40 no dia do pagamento — por isso
     * {@see ultimoDe()} a exclui.
     */
    public const TIPO_MENSALIDADE = 'mensalidade';

    /**
     * Pagamento de provedor PÓS-PAGO (Sollos, 2026-10-07): o acerto de uma competência mensal.
     * `saldo_reais` = valor pago; `valido_ate` = último instante da competência que o pagamento
     * quita (é o que diz "o mês X está pago"). Como a mensalidade, NÃO é marco de saldo.
     */
    public const TIPO_ACERTO_POS_PAGO = 'acerto_pos_pago';

    protected $fillable = [
        'provedor', 'saldo_reais', 'tipo', 'divergencia_reais',
        'registrado_por_user_id', 'observacao', 'referencia_em', 'valido_ate',
    ];

    protected function casts(): array
    {
        return [
            'saldo_reais' => 'decimal:2',
            'divergencia_reais' => 'decimal:2',
            'referencia_em' => 'datetime',
            'valido_ate' => 'datetime',
        ];
    }

    public function registradoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registrado_por_user_id');
    }

    /**
     * O marco mais recente de um provedor — o ponto de partida do cálculo.
     *
     * 🔴 Mensalidade fica FORA: ela não é saldo. Sem este filtro, registrar o pagamento de R$ 40
     * do bot zeraria o marco de qualquer provedor que também tenha saldo pré-pago, e a tela
     * passaria a estimar o caixa a partir do valor de uma fatura.
     */
    public static function ultimoDe(string $provedor): ?self
    {
        return static::where('provedor', $provedor)
            ->whereNotIn('tipo', [self::TIPO_MENSALIDADE, self::TIPO_ACERTO_POS_PAGO])
            ->latest('referencia_em')
            ->first();
    }

    /** O último pagamento de assinatura registrado para o provedor. */
    public static function ultimaMensalidadeDe(string $provedor): ?self
    {
        return static::where('provedor', $provedor)
            ->where('tipo', self::TIPO_MENSALIDADE)
            ->latest('referencia_em')
            ->first();
    }
}
