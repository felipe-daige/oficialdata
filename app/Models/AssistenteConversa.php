<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Conversa do assistente. Pertence ao ATOR (`ator_id`, quem fala); `user_id` é o dono da conta, quem paga.
 * Toda leitura passa por `doAtor()` — nunca por `user_id`, senão membros leriam a conversa uns dos outros.
 */
class AssistenteConversa extends Model
{
    protected $table = 'assistente_conversas';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['encerrada_em' => 'datetime', 'arquivada_em' => 'datetime'];
    }

    public function scopeDoAtor(Builder $query, int $atorId): Builder
    {
        return $query->where('ator_id', $atorId);
    }

    /** Visíveis na lista: a pessoa não arquivou. Arquivar esconde; não apaga nada. */
    public function scopeNaoArquivada(Builder $query): Builder
    {
        return $query->whereNull('arquivada_em');
    }

    public function mensagens(): HasMany
    {
        return $this->hasMany(AssistenteMensagem::class, 'conversa_id');
    }
}
