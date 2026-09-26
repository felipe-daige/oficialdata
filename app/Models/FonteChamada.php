<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Uma chamada a uma origem externa e QUANTO ELA DEMOROU — faturada ou não, respondida ou não.
 *
 * Irmã do {@see ProvedorCusto} (mesmo escritor, o `ProviderObservado`), mas com outro recorte: o
 * ledger de custo só recebe o que custou, e aqui entra tudo, porque a chamada que estourou em
 * timeout é justamente a que mais pesa na espera do cliente. Append-only, sem `updated_at`.
 */
class FonteChamada extends Model
{
    public const UPDATED_AT = null;

    /** A chamada estourou em exceção antes de haver resposta (timeout de transporte, DNS, TLS). */
    public const STATUS_EXCECAO = 'excecao';

    protected $table = 'fonte_chamadas';

    protected $fillable = [
        'provedor', 'slug', 'fonte_chave', 'status', 'code', 'duracao_ms',
        'consulta_lote_id', 'origem', 'created_at',
    ];

    protected $casts = [
        'code' => 'integer',
        'duracao_ms' => 'integer',
        'consulta_lote_id' => 'integer',
        'created_at' => 'datetime',
    ];
}
