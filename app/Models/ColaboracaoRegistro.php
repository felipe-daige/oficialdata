<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ColaboracaoRegistro extends Model
{
    protected $table = 'colaboracao_registros';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['dados' => 'array'];
    }

    public function autor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'autor_id');
    }
}
