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

    /** `NNNNNNN-DD.AAAA.J.TR.OOOO`; o que não tiver 20 dígitos volta como veio. */
    public function numeroFormatado(): string
    {
        $n = (string) $this->numero_cnj;

        return preg_match('/^(\d{7})(\d{2})(\d{4})(\d)(\d{2})(\d{4})$/', $n, $m)
            ? "{$m[1]}-{$m[2]}.{$m[3]}.{$m[4]}.{$m[5]}.{$m[6]}"
            : $n;
    }
}
