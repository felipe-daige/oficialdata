<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Uma vez em que a pessoa apareceu num pedido da Ficha: o papel (vendedor, co_dono, conjuge, dono_anterior,
 * inquilino, fiador, pessoa), de onde veio (`informado` ou `matricula`) e o que foi consultado naquela vez.
 */
class FichaPessoaPedido extends Model
{
    protected $fillable = ['ficha_pessoa_id', 'ficha_pedido_id', 'papel', 'origem', 'vinculo', 'consultas'];

    protected function casts(): array
    {
        return ['consultas' => 'array'];
    }

    public function pessoa(): BelongsTo
    {
        return $this->belongsTo(FichaPessoa::class, 'ficha_pessoa_id');
    }

    public function pedido(): BelongsTo
    {
        return $this->belongsTo(FichaPedido::class, 'ficha_pedido_id');
    }
}
