<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Um processo da lista pública de distribuição do eproc (índice por nome de parte). */
class EprocDistribuicao extends Model
{
    protected $table = 'eproc_distribuicoes';

    protected $guarded = ['id'];

    protected $casts = ['distribuido_em' => 'datetime', 'dia_lista' => 'date', 'grau' => 'integer'];

    public function partes(): HasMany
    {
        return $this->hasMany(EprocDistribuicaoParte::class, 'eproc_distribuicao_id');
    }
}
