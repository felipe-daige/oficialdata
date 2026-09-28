<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pedido LGPD de quem aparece como sócio na página pública de um CNPJ (`/consulta/{cnpj}`).
 * Só o status `aceita` esconde o sócio — ver `App\Services\Publico\RemocaoSocioPublico`.
 */
class ConsultaPublicaRemocao extends Model
{
    protected $table = 'consulta_publica_remocoes';

    public const PENDENTE = 'pendente';

    public const ACEITA = 'aceita';

    public const RECUSADA = 'recusada';

    protected $fillable = [
        'cnpj',
        'nome_socio',
        'nome_canonico',
        'solicitante_nome',
        'solicitante_email',
        'relacao',
        'mensagem',
        'status',
        'resposta',
        'decidido_por',
        'decidido_em',
        'ip',
        'user_agent',
    ];

    protected function casts(): array
    {
        return ['decidido_em' => 'datetime'];
    }

    public function decisor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decidido_por');
    }
}
