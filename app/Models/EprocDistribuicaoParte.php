<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EprocDistribuicaoParte extends Model
{
    protected $table = 'eproc_distribuicao_partes';

    protected $guarded = ['id'];

    public $timestamps = false;

    public function distribuicao(): BelongsTo
    {
        return $this->belongsTo(EprocDistribuicao::class, 'eproc_distribuicao_id');
    }
}
