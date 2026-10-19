<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RadarDistribuicaoAchado extends Model
{
    protected $table = 'radar_distribuicao_achados';

    protected $guarded = ['id'];

    public $timestamps = false;

    protected $casts = ['achado_em' => 'datetime', 'notificado_em' => 'datetime'];

    public function radar(): BelongsTo
    {
        return $this->belongsTo(RadarDistribuicao::class, 'radar_id');
    }

    public function distribuicao(): BelongsTo
    {
        return $this->belongsTo(EprocDistribuicao::class, 'eproc_distribuicao_id');
    }
}
