<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * O parecer do analista sobre UMA pessoa e o que o dono do produto decidiu dele.
 *
 * 🔴 `texto` e `mensagem_proposta` são prosa sobre uma pessoa nomeada e entram na exportação LGPD
 * dela: escrever assumindo que o titular pode ler. Nada aqui é enviado sozinho — `decisao`
 * nasce `pendente` e só um humano a muda.
 */
class ParecerUso extends Model
{
    protected $table = 'pareceres_uso';

    public const PENDENTE = 'pendente';

    public const APROVADO = 'aprovado';

    public const RECUSADO = 'recusado';

    /** Aprovado com a mensagem reescrita pelo dono do produto. */
    public const EDITADO = 'editado';

    public const ACAO_CREDITO = 'credito';

    public const ACAO_CONVERSA = 'conversa';

    public const ACAO_CONSERTO = 'conserto';

    public const ACAO_NENHUMA = 'nenhuma';

    public const ACOES = [self::ACAO_CREDITO, self::ACAO_CONVERSA, self::ACAO_CONSERTO, self::ACAO_NENHUMA];

    protected $fillable = [
        'user_id', 'estado', 'modelo', 'tokens_entrada', 'tokens_saida', 'custo_brl', 'texto',
        'acao_proposta', 'valor_proposto', 'mensagem_proposta', 'decisao', 'decidido_por',
        'decidido_em', 'creditado_em', 'gasto_em_14d', 'avisado_em',
    ];

    protected function casts(): array
    {
        return [
            'custo_brl' => 'float',
            'valor_proposto' => 'float',
            'gasto_em_14d' => 'float',
            'decidido_em' => 'datetime',
            'creditado_em' => 'datetime',
            'avisado_em' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
