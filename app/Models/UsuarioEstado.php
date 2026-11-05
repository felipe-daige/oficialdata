<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Uma ENTRADA de um usuário num estado de uso (docs/plataforma/analista-de-uso.md). A linha aberta
 * (`saiu_em` nulo) é o estado de hoje; as fechadas são o histórico. Os cinco estados respondem
 * "com quem falar hoje e sobre o quê" — quem os atribui é o `ClassificadorEstados`.
 */
class UsuarioEstado extends Model
{
    protected $table = 'usuario_estados';

    public const ATIVO = 'ativo';

    public const PAROU_POS_FALHA = 'parou_pos_falha';

    public const PAGOU_SALDO_PARADO = 'pagou_saldo_parado';

    public const UMA_VEZ_E_SUMIU = 'uma_vez_e_sumiu';

    public const NUNCA_RODOU = 'nunca_rodou';

    protected $fillable = ['user_id', 'estado', 'entrou_em', 'saiu_em', 'motivo', 'prioridade'];

    protected function casts(): array
    {
        return [
            'entrou_em' => 'datetime',
            'saiu_em' => 'datetime',
            'motivo' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
