<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Uma confirmação do lote colado de CNJ: o retrato dos números e da situação que cada um recebeu.
 *
 * É o que a tela de acompanhamento lê para contar a história da lista dias depois — a gaveta
 * sozinha não basta, porque recebe várias colagens e não guarda o que ficou de fora. Cada entrada
 * de `itens` é o item do `conferir` (`numero`, `numero_formatado`, `tribunal`, `grupo`, `motivo`,
 * `preco`) mais `situacao` (uma das constantes abaixo), `processo_id` e `erro`.
 *
 * Spec: docs/produtos/monitoramento-processos/colar-varios-cnj-acompanhamento.md
 */
class ProcessoColagem extends Model
{
    /** Ligado e com a primeira leitura paga ou agendada: o desfecho vem da varredura. */
    public const BUSCANDO = 'buscando';

    /** Ligado de novo, mas já tinha linha de base: não há leitura nova a esperar. */
    public const RELIGADO = 'religado';

    /** Já estava monitorado: só entrou na gaveta. */
    public const JA_MONITORADO = 'ja_monitorado';

    /** Ficou fora da busca na conferência (erro de digitação ou tribunal não atendido). */
    public const FORA = 'fora';

    /** Não ligou ou não cobrou a primeira verificação. */
    public const FALHA = 'falha';

    /** Ligado, mas pausado: o saldo acabou no meio da confirmação. */
    public const PAUSADO_SALDO = 'pausado_saldo';

    protected $table = 'processo_colagens';

    protected $fillable = ['user_id', 'criado_por', 'gaveta_id', 'gaveta_nome', 'itens', 'cobrado', 'confirmada_em'];

    protected $casts = [
        'itens' => 'array',
        'confirmada_em' => 'datetime',
        'cobrado' => 'decimal:2',
    ];

    public function gaveta(): BelongsTo
    {
        return $this->belongsTo(ProcessoGaveta::class, 'gaveta_id');
    }
}
