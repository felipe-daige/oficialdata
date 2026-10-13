<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ColaboracaoAssunto extends Model
{
    protected $table = 'colaboracao_assuntos';

    protected $guarded = ['id'];

    public const STATUS = ['pendente' => 'Pendente', 'em_andamento' => 'Em andamento', 'em_revisao' => 'Em revisão', 'concluida' => 'Concluída', 'cancelada' => 'Cancelada'];

    public const PRIORIDADES = ['normal' => 'Normal', 'alta' => 'Alta', 'urgente' => 'Urgente'];

    protected function casts(): array
    {
        return ['prazo' => 'date', 'concluido_em' => 'datetime'];
    }

    public function criador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'criado_por');
    }

    public function responsavel(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsavel_id');
    }

    public function registros(): HasMany
    {
        return $this->hasMany(ColaboracaoRegistro::class, 'assunto_id');
    }

    public function atrasada(): bool
    {
        return $this->tipo === 'tarefa' && $this->prazo !== null && $this->prazo->toDateString() < today('America/Sao_Paulo')->toDateString()
            && ! in_array($this->status, ['concluida', 'cancelada'], true);
    }
}
