<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Uma chave de idempotência da API pública, com a resposta que ela já produziu.
 *
 * §3.2 de docs/plataforma/api/padrao-de-implementacao.md. O comportamento vive no middleware
 * {@see \App\Http\Middleware\Api\ExigeIdempotencia}; aqui ficam só a linha e as duas perguntas
 * que o middleware faz a ela.
 */
class ApiIdempotencia extends Model
{
    protected $table = 'api_idempotencias';

    protected $fillable = [
        'account_id',
        'endpoint',
        'chave',
        'payload_hash',
        'status_http',
        'corpo',
        'expira_em',
    ];

    protected $casts = [
        'expira_em' => 'datetime',
        'status_http' => 'integer',
    ];

    public function conta(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'account_id');
    }

    /** Já respondeu alguma coisa? Enquanto não, a chamada original ainda está em voo. */
    public function respondida(): bool
    {
        return $this->corpo !== null && $this->status_http !== null;
    }

    public function vencida(): bool
    {
        return $this->expira_em !== null && $this->expira_em->isPast();
    }
}
