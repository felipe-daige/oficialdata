<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Um pedido digitado ao assistente, já mascarado (`MascararDocumento`). Append-only: só `created_at`.
 * É o corpus que mostra qual solução pronta falta; quem grava passa por `RegistrarPedido`.
 */
class AssistentePedido extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'assistente_pedidos';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['lacunas' => 'array', 'converteu' => 'boolean', 'desistiu' => 'boolean'];
    }

    /** Quem digitou (o ator, não o dono da conta). */
    public function ator(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class, 'ator_id');
    }

    /**
     * Analytics de cliente real: tira o que a equipe (admin) digitou testando. A tela tem a opção de
     * incluir a equipe; o padrão é sem ela, porque o piloto nasceu só de admin e contaminava a contagem.
     */
    public function scopeSemEquipe($query)
    {
        return $query->whereNotIn('ator_id', User::query()->where('is_admin', true)->select('id'));
    }
}
