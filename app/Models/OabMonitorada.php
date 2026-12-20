<?php

namespace App\Models;

use App\Support\Oab;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/** OAB que a conta acompanha — docs/produtos/monitoramento-processos/djen-monitoramento-por-oab.md §F3. */
class OabMonitorada extends Model
{
    protected static function booted(): void
    {
        // Quem ativou o monitoramento, para a trilha admin: a requisição do membro roda como dono.
        static::created(fn (self $alvo) => \App\Support\Trilha\AutoriaMonitoramento::registrar($alvo));
    }

    protected $table = 'oabs_monitoradas';

    protected $fillable = ['user_id', 'numero', 'uf', 'complemento', 'titular_nome', 'estados', 'estados_sugeridos', 'status',
        'backfill_concluido_em', 'ultima_varredura_em', 'carteira_buscada_em', 'carteira_tjgo', 'carteira_tjmt'];

    protected $casts = ['estados' => 'array', 'estados_sugeridos' => 'array', 'backfill_concluido_em' => 'datetime',
        'ultima_varredura_em' => 'datetime', 'carteira_buscada_em' => 'datetime', 'carteira_tjgo' => 'array', 'carteira_tjmt' => 'array'];

    public function oab(): Oab
    {
        return Oab::completa($this->uf.$this->numero.($this->complemento ?? ''));
    }

    /** Permite conferir o alvo da continuação sem serializar a inscrição na fila. */
    public function assinaturaCarteira(): string
    {
        return hash('sha256', json_encode([$this->id, $this->user_id, $this->oab()->paraDjen(), $this->estados], JSON_THROW_ON_ERROR));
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
        $linha = fn () => DB::table('oab_processos')->where('oab_monitorada_id', $this->id)->where('processo_id', $processoId);

        // `insertOrIgnore`: backfill e busca no tribunal rodam em workers diferentes e podem vincular
        // o MESMO processo no mesmo instante — checar e depois inserir estourava o unique.
        DB::table('oab_processos')->insertOrIgnore(['oab_monitorada_id' => $this->id, 'processo_id' => $processoId,
            'origem' => $origem, 'primeira_vez_em' => now(), 'created_at' => now(), 'updated_at' => now()]);

        $linha()->where('origem', '!=', $origem)->where('origem', '!=', 'ambos')->update(['origem' => 'ambos', 'updated_at' => now()]);
    }
}
