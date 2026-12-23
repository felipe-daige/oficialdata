<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Um pedido do Dossiê do Caso. Ver `database/migrations/…_create_dossie_pedidos_table.php`.
 *
 * Com a leitura por IA o pedido passa por `revisao`: o texto fica em `opcoes.ia` até o usuário
 * revisar (ou mandar gerar sem revisar), e só então volta para a fila e vira PDF.
 */
class DossiePedido extends Model
{
    public const STATUS_FILA = 'fila';

    public const STATUS_PROCESSANDO = 'processando';

    public const STATUS_REVISAO = 'revisao';

    public const STATUS_PRONTO = 'pronto';

    public const STATUS_ERRO = 'erro';

    /** Estados em que um novo pedido para a mesma investigação seria trabalho repetido. */
    public const ABERTOS = [self::STATUS_FILA, self::STATUS_PROCESSANDO, self::STATUS_REVISAO];

    protected $fillable = [
        'user_id', 'investigacao_id', 'status', 'opcoes', 'arquivo_path',
        'hash_doc', 'paginas', 'bytes', 'custo_reais', 'erro', 'iniciado_em', 'concluido_em',
    ];

    protected $casts = [
        'opcoes' => 'array',
        'custo_reais' => 'decimal:2',
        'iniciado_em' => 'datetime',
        'concluido_em' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function investigacao(): BelongsTo
    {
        return $this->belongsTo(Investigacao::class);
    }

    public function pronto(): bool
    {
        return $this->status === self::STATUS_PRONTO && filled($this->arquivo_path);
    }

    public function aberto(): bool
    {
        return in_array($this->status, self::ABERTOS, true);
    }

    /** O que o usuário lê enquanto espera — e depois, no histórico. */
    public function rotuloStatus(): string
    {
        return match ($this->status) {
            self::STATUS_FILA => 'Na Fila',
            self::STATUS_PROCESSANDO => 'Montando o Dossiê',
            self::STATUS_REVISAO => 'Aguardando a Revisão da Leitura com IA',
            self::STATUS_PRONTO => 'Pronto',
            default => 'Falhou',
        };
    }
}
