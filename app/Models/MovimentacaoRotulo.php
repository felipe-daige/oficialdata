<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * Fila de triagem e overrides de classificação de movimentação.
 *
 * Guarda DUAS coisas, distinguidas por `origem`:
 *  - `triagem`     — reclassificação feita pelo admin, vence o seed em PHP (correção sem deploy);
 *  - `desconhecido`— rótulo que nenhum padrão do seed reconheceu. Notificou como RELEVANTE
 *                    (fail-open) e espera classificação humana.
 *
 * Por que tabela e não só constante: o vocabulário é POR TRIBUNAL. O corpus do TJSP tem 109
 * rótulos; cada tribunal novo trazido pela expansão (docs/produtos/monitoramento-processos/expansao-tribunais.md)
 * traz o seu. Sem esta fila, tribunal novo exigiria deploy do time de monitoramento a cada rótulo
 * inédito — acoplando dois trabalhos que devem correr em paralelo.
 */
class MovimentacaoRotulo extends Model
{
    protected $table = 'movimentacao_rotulos';

    protected $fillable = [
        'rotulo', 'tier', 'origem', 'exemplo_texto', 'visto_count', 'primeiro_visto_em',
    ];

    protected $casts = [
        'visto_count' => 'integer',
        'primeiro_visto_em' => 'datetime',
    ];

    private const CACHE_KEY = 'movimentacao_rotulos:overrides';

    /**
     * Tier definido pelo admin para este rótulo, ou null se não houver override.
     *
     * Cacheado porque o classificador roda uma vez por movimentação — uma varredura de 40 páginas
     * são 5.000 movimentações, e uma query por item derrubaria a varredura.
     */
    public static function tierDe(string $rotulo): ?string
    {
        $mapa = Cache::remember(
            self::CACHE_KEY,
            300,
            fn () => self::query()->where('origem', 'triagem')->pluck('tier', 'rotulo')->all(),
        );

        return $mapa[$rotulo] ?? null;
    }

    /**
     * Mascara identificador de terceiro (CPF, RG, matrícula, número de processo) num texto livre.
     *
     * Fonte única do mascaramento do exemplo. Vale para a ESCRITA, não só para a exibição: o
     * exemplo existe para RECONHECER o tipo de ato, nunca para identificar a parte, então o dado
     * pessoal não tem por que chegar ao banco. Mascarar só na view deixava o CPF cru em repouso —
     * exportável, logável e fora do alcance de quem revisa a tela.
     */
    public static function mascararDocumentos(?string $texto): string
    {
        return (string) preg_replace('/\d[\d.\-\/]{4,}\d/', '•••', (string) $texto);
    }

    /**
     * Registra (ou conta de novo) um rótulo que o seed não reconheceu.
     *
     * Best-effort de propósito: falhar aqui NÃO pode derrubar a classificação nem a varredura —
     * a fila de triagem é observabilidade, e a movimentação já foi classificada como RELEVANTE
     * pelo fail-open antes desta chamada.
     */
    public static function registrarDesconhecido(string $rotulo, string $exemplo): void
    {
        if ($rotulo === '') {
            return;
        }

        try {
            $linha = self::firstOrCreate(
                ['rotulo' => $rotulo],
                [
                    'tier' => ProcessoMovimentacao::TIER_RELEVANTE,
                    'origem' => 'desconhecido',
                    // Mascara ANTES de persistir: o corte de 500 chars limita volume, não exposição.
                    'exemplo_texto' => mb_substr(self::mascararDocumentos($exemplo), 0, 500),
                    'visto_count' => 0,
                    'primeiro_visto_em' => now(),
                ],
            );

            $linha->increment('visto_count');
        } catch (\Throwable $e) {
            report($e);
        }
    }

    public static function limparCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    protected static function booted(): void
    {
        // Override do admin só vale se o cache acompanhar — sem isto, reclassificar na tela
        // levaria até 5 minutos para surtir efeito, e o admin acharia que o botão não funciona.
        static::saved(fn () => self::limparCache());
        static::deleted(fn () => self::limparCache());
    }
}
