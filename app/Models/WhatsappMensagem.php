<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WhatsappMensagem extends Model
{
    protected $table = 'whatsapp_mensagens';

    protected $guarded = [];

    protected $casts = [
        'from_me' => 'boolean',
        'payload' => 'array',
        'entregue_em' => 'datetime',
        'lida_em' => 'datetime',
    ];

    public function conversa(): BelongsTo
    {
        return $this->belongsTo(WhatsappConversa::class, 'whatsapp_conversa_id');
    }

    public function enviadaPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'enviada_por');
    }
}
