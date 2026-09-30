<?php

namespace App\Models;

use App\Support\Oab;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** OAB que a conta acompanha — docs/produtos/monitoramento-processos/djen-monitoramento-por-oab.md §F3. */
class OabMonitorada extends Model
{
    protected $table = 'oabs_monitoradas';

    protected $fillable = ['user_id', 'numero', 'uf', 'titular_nome', 'estados', 'estados_sugeridos', 'status',
        'backfill_concluido_em', 'ultima_varredura_em', 'carteira_buscada_em'];

    protected $casts = ['estados' => 'array', 'estados_sugeridos' => 'array', 'backfill_concluido_em' => 'datetime',
        'ultima_varredura_em' => 'datetime', 'carteira_buscada_em' => 'datetime'];

    public function oab(): Oab
    {
        return Oab::de($this->uf.$this->numero);
    }

    public function processos(): BelongsToMany
    {
        return $this->belongsToMany(Processo::class, 'oab_processos')->withPivot('origem', 'primeira_vez_em')->withTimestamps();
    }

    public function comunicacoes(): HasMany
    {
        return $this->hasMany(DjenComunicacao::class);
    }

    /**
     * Põe o processo na carteira desta OAB. Direto na tabela, NUNCA via `processos()`: a relação
     * herda o escopo global que esconde processo arquivado, e o pivô "sumido" seria re-inserido
     * contra o unique. `djen` + `tribunal` = `ambos`.
     */
    public function vincular(int $processoId, string $origem): void
    {
        $atual = \Illuminate\Support\Facades\DB::table('oab_processos')->where('oab_monitorada_id', $this->id)->where('processo_id', $processoId)->value('origem');

        if ($atual === null) {
            \Illuminate\Support\Facades\DB::table('oab_processos')->insert(['oab_monitorada_id' => $this->id, 'processo_id' => $processoId,
                'origem' => $origem, 'primeira_vez_em' => now(), 'created_at' => now(), 'updated_at' => now()]);
        } elseif ($atual !== $origem && $atual !== 'ambos') {
            \Illuminate\Support\Facades\DB::table('oab_processos')->where('oab_monitorada_id', $this->id)->where('processo_id', $processoId)
                ->update(['origem' => 'ambos', 'updated_at' => now()]);
        }
    }
}
