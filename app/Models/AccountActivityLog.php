<?php

namespace App\Models;

use App\Support\TrilhaConta;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * Uma linha da trilha da conta: quem fez o quê, quando, de onde.
 *
 * Nasceu só para eventos de equipe (convite, papel, remoção) e hoje recebe também navegação,
 * download, consumo e tentativa barrada, gravados pelo `RegistrarAtividadeConta`. O vocabulário
 * (verbo, grupo, cor, frase) mora em `App\Support\TrilhaConta` — aqui ficam só o acesso ao dado
 * e os filtros.
 *
 * Sem `updated_at` de propósito: trilha é append-only. Linha que muda depois não é trilha.
 */
class AccountActivityLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'account_id', 'actor_user_id', 'acao', 'subject_type', 'subject_id',
        'detalhes', 'ip', 'created_at',
    ];

    protected function casts(): array
    {
        return ['detalhes' => 'array', 'created_at' => 'datetime'];
    }

    /** Autoria gravada na criação do lote, conferida contra a conta que possui o lote. */
    public static function autoriaDasConsultas(): QueryBuilder
    {
        return DB::table('account_activity_logs as a')
            ->join('accounts as conta', 'conta.id', '=', 'a.account_id')
            ->join('consulta_lotes as origem', fn ($j) => $j->on('origem.id', '=', 'a.subject_id')->on('origem.user_id', '=', 'conta.owner_user_id'))
            ->where('a.subject_type', ConsultaLote::class)
            ->where('a.acao', TrilhaConta::CONSULTA_CRIADA)->whereNotNull('a.actor_user_id');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function ator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }

    public function scopeDaConta(Builder $query, int $accountId): Builder
    {
        return $query->where('account_id', $accountId);
    }

    public function scopeDoAtor(Builder $query, ?int $userId): Builder
    {
        return $userId === null ? $query : $query->where('actor_user_id', $userId);
    }

    /**
     * Filtra pelo grupo da tela (Páginas, Downloads, Consumo, Alterações, Equipe). O de/para
     * vive em `TrilhaConta` e é resolvido para uma lista de `acao` — assim o `WHERE` casa o
     * índice `(account_id, acao, created_at)` em vez de varrer e classificar em PHP.
     */
    public function scopeDoGrupo(Builder $query, ?string $grupo): Builder
    {
        if ($grupo === null || ! array_key_exists($grupo, TrilhaConta::GRUPOS)) {
            return $query;
        }

        return TrilhaConta::ehCatchAll($grupo)
            ? $query->whereNotIn('acao', TrilhaConta::acoesForaDoGrupo($grupo))
            : $query->whereIn('acao', TrilhaConta::acoesDoGrupo($grupo));
    }

    public function scopeDesde(Builder $query, ?\DateTimeInterface $inicio): Builder
    {
        return $inicio === null ? $query : $query->where('created_at', '>=', $inicio);
    }
}
