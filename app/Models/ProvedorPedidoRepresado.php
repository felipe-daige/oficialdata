<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Um pedido que o cliente fez, o sistema aceitou, e que **não foi protocolado porque a NOSSA conta
 * no provedor está sem crédito**. Não é erro do cliente nem falha da origem: é caixa nosso.
 *
 * A distinção importa para o produto. Tratar isso como falha faria o cliente refazer o pedido (e
 * falhar de novo, gastando outra chamada paga a cada tentativa); tratar como fila deixa o pedido
 * de pé, avisa o cliente que a emissão está pendente e devolve ao admin a única ação que resolve —
 * depositar crédito e mandar processar.
 *
 * Sem reteste automático por desenho: ver a migration.
 */
class ProvedorPedidoRepresado extends Model
{
    /** Esperando o admin colocar crédito no provedor. Estado inicial e o único que o botão processa. */
    public const STATUS_AGUARDANDO = 'aguardando_credito';

    /** Reservado por um processamento em curso — impede duas rodadas simultâneas do mesmo pedido. */
    public const STATUS_PROCESSANDO = 'processando';

    /** Protocolado no provedor: `numero_pedido` preenchido e emolumento pago. Não reprocessar. */
    public const STATUS_CONCLUIDO = 'concluido';

    /** Falhou por motivo que não é saldo (matrícula inexistente, cartório inativo...). */
    public const STATUS_FALHOU = 'falhou';

    /** Encerrado por decisão humana (cliente desistiu, pedido duplicado). */
    public const STATUS_CANCELADO = 'cancelado';

    public const PROVEDOR_RI_DIGITAL = 'ri_digital';

    protected $table = 'provedor_pedidos_represados';

    protected $fillable = [
        'provedor', 'operacao', 'user_id', 'referencia_tipo', 'referencia_id', 'payload',
        'descricao', 'custo_estimado', 'status', 'tentativas', 'ultimo_codigo', 'ultima_mensagem',
        'numero_pedido', 'processado_em', 'notificado_usuario_em',
    ];

    protected $casts = [
        'payload' => 'array',
        'custo_estimado' => 'decimal:2',
        'processado_em' => 'datetime',
        'notificado_usuario_em' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeAguardando(Builder $q): Builder
    {
        return $q->where('status', self::STATUS_AGUARDANDO);
    }

    public function scopeDoProvedor(Builder $q, string $provedor): Builder
    {
        return $q->where('provedor', $provedor);
    }

    /**
     * Já protocolado? A checagem é por `numero_pedido`, não por status: se o protocolo existe, o
     * emolumento saiu da nossa conta, e reprocessar cobraria de novo — o modo mais caro de errar
     * nesta feature.
     */
    public function jaProtocolado(): bool
    {
        return trim((string) $this->numero_pedido) !== '';
    }
}
