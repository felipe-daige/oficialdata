<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Um fato observado do uso do produto (docs/plataforma/analista-de-uso.md). Append-only: a tabela
 * só recebe linhas novas, por isso não há `updated_at` e o carimbo é `criado_em`.
 *
 * 🔴 `contexto` nunca recebe documento (CPF/CNPJ) de ninguém — só chaves de fonte, contagens e
 * valores. Quem grava passa por `RegistrarEventoUso`.
 */
class EventoUso extends Model
{
    protected $table = 'eventos_uso';

    public $timestamps = false;

    public const TELA_VISTA = 'tela_vista';

    public const CUSTO_CALCULADO = 'custo_calculado';

    public const CUSTO_SEM_EXECUTAR = 'custo_calculado_sem_executar';

    public const FONTE_MARCADA = 'fonte_marcada';

    public const VISITANTE_COLADO = 'visitante_colado';

    /** O caminho de uma sugestão do Estúdio. `contexto` traz `sugestao` e `alvo` (`p:` ficha, `r:` resultado). */
    public const SUGESTAO_DISPENSADA = 'sugestao_dispensada';

    public const SUGESTOES = ['sugestao_vista', 'sugestao_tocada', self::SUGESTAO_DISPENSADA, 'sugestao_convertida'];

    protected $fillable = [
        'user_id', 'visitante_id', 'sessao_id', 'tipo', 'tela', 'duracao_ms', 'contexto', 'criado_em',
    ];

    protected function casts(): array
    {
        return [
            'contexto' => 'array',
            'criado_em' => 'datetime',
        ];
    }

    /** O "Agora Não" vale 30 dias, para quem clicou e só naquele alvo. */
    public static function sugestoesDispensadas(int $usuario): array
    {
        return self::where('user_id', $usuario)->where('tipo', self::SUGESTAO_DISPENSADA)
            ->where('criado_em', '>=', now()->subDays(30))->get(['contexto'])
            ->map(fn (self $e) => ($e->contexto['sugestao'] ?? '').'|'.($e->contexto['alvo'] ?? ''))
            ->unique()->values()->all();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
