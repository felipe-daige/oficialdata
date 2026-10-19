<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Radar de distribuição: tema (classe/assunto) + região (localidade/órgão) lidos do índice da
 * Lista de Distribuição do eproc. Avisa só o processo distribuído depois de `desde`.
 * Doc: docs/produtos/monitoramento-processos/radar-distribuicao.md
 */
class RadarDistribuicao extends Model
{
    protected $table = 'radares_distribuicao';

    protected $guarded = ['id'];

    protected $casts = [
        'classes' => 'array', 'assuntos' => 'array', 'localidades' => 'array', 'graus' => 'array',
        'ativo' => 'boolean', 'desde' => 'datetime', 'ultima_varredura_em' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function achados(): HasMany
    {
        return $this->hasMany(RadarDistribuicaoAchado::class, 'radar_id');
    }

    /** @return array{classes: list<string>, assuntos: list<string>, localidades: list<string>, orgao_contem: ?string, graus: list<int>} */
    public function filtros(): array
    {
        return [
            'classes' => $this->classes ?? [],
            'assuntos' => $this->assuntos ?? [],
            'localidades' => $this->localidades ?? [],
            'orgao_contem' => $this->orgao_contem,
            'graus' => array_map('intval', $this->graus ?? [1]),
        ];
    }
}
