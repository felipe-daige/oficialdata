<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EprocDistribuicaoColeta extends Model
{
    protected $table = 'eproc_distribuicao_coletas';

    protected $guarded = ['id'];

    protected $casts = [
        'dia' => 'date', 'iniciada_em' => 'datetime', 'finalizada_em' => 'datetime', 'ultima_completa_em' => 'datetime',
        'total_declarado' => 'integer', 'total_gravado' => 'integer', 'partes_gravadas' => 'integer', 'tentativas' => 'integer',
    ];
}
