<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Um documento de cartório pedido (ou recusado por duplicidade) pela nossa conta PJ no RI Digital.
 *
 * Existe para responder UMA pergunta antes de cobrar: "este imóvel já tem pedido vigente?". Ver
 * `RegistroPedidosCartorio` — nada consulta esta tabela direto.
 */
class CartorioDocumentoPedido extends Model
{
    protected $table = 'cartorio_documentos_pedidos';

    /** Pedido aceito pelo portal: emolumento pago, documento vigente na conta. */
    public const ORIGEM_PROTOCOLO = 'protocolo';

    /** O portal recusou porque já havia pedido vigente — não gastou emolumento, mas bloqueia igual. */
    public const ORIGEM_RECUSA = 'recusa';

    protected $fillable = [
        'documento', 'user_id', 'uf', 'municipio', 'municipio_slug', 'cartorio', 'matricula',
        'origem', 'numero_pedido', 'consulta_lote_id', 'observado_em',
    ];

    protected function casts(): array
    {
        return [
            'cartorio' => 'integer',
            'observado_em' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
