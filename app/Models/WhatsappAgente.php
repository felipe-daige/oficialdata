<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Override explícito de acesso ao inbox de WhatsApp — não é a lista completa de agentes.
 *
 * Quem tem `is_admin` ou `perfil=marketing` já acessa por padrão ({@see \App\Models\User::podeAcessarWhatsapp()}).
 * Uma linha aqui SOBRESCREVE esse padrão nos dois sentidos: `ativo=false` revoga um
 * admin/marketing específico, `ativo=true` libera alguém fora do padrão (ex.: perfil cliente
 * que também atende suporte). Sem linha = vale só o padrão.
 */
class WhatsappAgente extends Model
{
    protected $table = 'whatsapp_agentes';

    protected $guarded = [];

    protected $casts = [
        'ativo' => 'boolean',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function concedidoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'concedido_por');
    }
}
