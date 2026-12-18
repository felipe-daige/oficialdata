<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Pessoa da página Pessoas da Ficha (15/12/2026): um CPF/CNPJ cadastrado ou encontrado em pedido da conta. Só a conta (dono e
 * equipe) vê; o mesmo documento em outra conta é outra pessoa. `user_id` é o dono da conta.
 */
class FichaPessoa extends Model
{
    protected $fillable = ['user_id', 'documento', 'tipo', 'nome', 'nascimento', 'guardar_ate'];

    protected function casts(): array
    {
        return ['nascimento' => 'date', 'guardar_ate' => 'datetime'];
    }

    public function conta(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** Cada vez que a pessoa apareceu num pedido. */
    public function aparicoes(): HasMany
    {
        return $this->hasMany(FichaPessoaPedido::class);
    }
}
