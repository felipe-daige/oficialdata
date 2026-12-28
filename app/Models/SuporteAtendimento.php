<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SuporteAtendimento extends Model
{
    public const EM_ANDAMENTO = 'em_andamento';

    public const RESPONDEMOS = 'respondemos';

    public const RESOLVIDO = 'resolvido';

    protected $table = 'suporte_atendimentos';

    protected $fillable = ['user_id', 'titular_id', 'consulta_lote_id', 'categoria', 'assunto', 'status', 'resolvido_por', 'resolvido_em'];

    protected $casts = ['resolvido_por' => 'integer', 'resolvido_em' => 'datetime'];

    public function mensagens(): HasMany
    {
        return $this->hasMany(SuporteMensagem::class, 'atendimento_id');
    }
}
