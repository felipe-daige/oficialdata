<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Uma mensagem da conversa. Append-only: só `created_at`. `papel`: usuario | assistente | ferramenta. */
class AssistenteMensagem extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'assistente_mensagens';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['payload' => 'array', 'incompleta' => 'boolean'];
    }

    public function conversa(): BelongsTo
    {
        return $this->belongsTo(AssistenteConversa::class, 'conversa_id');
    }
}
