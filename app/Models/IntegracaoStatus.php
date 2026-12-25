<?php

namespace App\Models;

use App\Support\Consultas\FontesRetiradas;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;

/**
 * Status de disponibilidade de uma integração externa (fonte de consulta ou serviço de
 * plataforma). Editado manualmente pelo operador admin; exibido read-only em /app/status.
 * "Problema" = qualquer status != operacional.
 */
class IntegracaoStatus extends Model
{
    public const STATUS_OPERACIONAL = 'operacional';

    public const STATUS_DEGRADADO = 'degradado';

    public const STATUS_FORA = 'fora';

    public const STATUS_MANUTENCAO = 'manutencao';

    public const GRUPO_CONSULTAS = 'consultas';

    public const GRUPO_PLATAFORMA = 'plataforma';

    /** Quem escreveu o status atual — ver docs/plataforma/camada-consultas/saude-fontes.md. */
    public const ORIGEM_MANUAL = 'manual';

    public const ORIGEM_AUTO = 'auto';

    public const ORIGEM_ENV = 'env';

    protected $table = 'integracao_statuses';

    protected $fillable = [
        'chave', 'nome', 'grupo', 'familia', 'ordem', 'status', 'mensagem', 'atualizado_por',
        'origem', 'motivo_auto', 'detectado_em', 'fixado_ate', 'previsao_disponibilidade_em', 'limiares',
    ];

    /**
     * Sobrepõe, EM MEMÓRIA, o estado das fontes pausadas por env (`CONSULTAS_FONTES_PAUSADAS`).
     *
     * A pausa por env já bloqueia a venda (`FonteRegistry::indisponivel`), mas não escreve no banco
     * — e sem este overlay a fonte apareceria "Operacional" em /app/status enquanto ninguém
     * consegue consultá-la. Não persiste de propósito: reabrir a fonte no env tem de refletir na
     * hora, sem deploy nem backfill.
     *
     * @param  \Illuminate\Support\Collection<int, static>  $linhas
     * @return \Illuminate\Support\Collection<int, static>
     */
    public static function aplicarPausaPorEnv(\Illuminate\Support\Collection $linhas): \Illuminate\Support\Collection
    {
        $pausadas = (array) config('consultas.fontes_pausadas', []);
        $mapaPausado = self::mapaPausado();
        if ($pausadas === [] && $mapaPausado === []) {
            return $linhas;
        }

        foreach ($linhas as $linha) {
            if (in_array($linha->chave, $mapaPausado, true)) {
                $linha->status = self::STATUS_MANUTENCAO;
                $linha->origem = self::ORIGEM_ENV;
                $linha->mensagem = 'Mapa por localização ainda não liberado para consulta.';
                $linha->syncOriginal();

                continue;
            }

            if (! in_array($linha->chave, $pausadas, true)) {
                continue;
            }

            $linha->status = self::STATUS_FORA;
            $linha->origem = self::ORIGEM_ENV;
            $linha->motivo_auto = 'Pausada por configuração operacional (CONSULTAS_FONTES_PAUSADAS).';
            $linha->mensagem ??= 'A fonte oficial está temporariamente indisponível.';
            // `syncOriginal` evita que um save acidental persista o overlay como decisão real.
            $linha->syncOriginal();
        }

        return $linhas;
    }

    /**
     * A fonte está sob o overlay de `aplicarPausaPorEnv`. Escrever status ou devolver ao automático
     * nela converteria a pausa temporária numa decisão manual que o automático nunca reabre.
     */
    public static function pausadaPorEnv(string $chave): bool
    {
        return in_array($chave, (array) config('consultas.fontes_pausadas', []), true)
            || in_array($chave, self::mapaPausado(), true);
    }

    /** @return list<string> técnicas do mapa ONR fechadas na config */
    private static function mapaPausado(): array
    {
        $chaves = [];
        foreach ((array) config('onr_mapa.observacoes.onr_mapa', []) as $item) {
            if (! config('onr_mapa.ativo', false) || ! $item['habilitada']) {
                $chaves[] = $item['chave'];
            }
        }

        return $chaves;
    }

    /**
     * Rótulo da família (subgrupo do catálogo). Vem de `advocacia.grupos`; 'plataforma' é nosso.
     * Família desconhecida cai em "Outras" em vez de sumir da tela.
     */
    public function getFamiliaLabelAttribute(): string
    {
        if ($this->familia === 'plataforma') {
            return 'Plataforma';
        }

        return (string) config("advocacia.grupos.{$this->familia}.label", 'Outras');
    }

    protected $casts = [
        'detectado_em' => 'datetime',
        'fixado_ate' => 'datetime',
        'previsao_disponibilidade_em' => 'date',
        'limiares' => 'array',
    ];

    /** Limiares que o admin pode sobrepor por fonte (chaves de `config('consultas.saude.*')`). */
    public const LIMIARES_EDITAVEIS = [
        'alvos_para_fora',
        'janela_fora_segundos',
        'falhas_para_degradado',
        'janela_degradado_segundos',
        'cooldown_alvo_segundos',
    ];

    public function eventos(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(FonteSaudeEvento::class, 'chave', 'chave');
    }

    /** O pin do admin está valendo agora? */
    public function fixado(): bool
    {
        return $this->fixado_ate !== null && $this->fixado_ate->isFuture();
    }

    /**
     * O breaker automático pode gravar `$novoStatus` nesta linha?
     *
     * Precedência (docs/plataforma/camada-consultas/saude-fontes.md) é ASSIMÉTRICA de propósito:
     *
     * - **Pin (`fixado_ate` no futuro)** trava as duas direções. É o "não quero a máquina aqui"
     *   explícito do admin.
     * - **Linha fechada à mão** (`fora`/`manutencao` com `origem = manual`) nunca é REABERTA pelo
     *   automático: o admin fechou por um motivo que o breaker não conhece (contrato, cobrança,
     *   dado ruim conhecido), e um `200` isolado não invalida esse motivo.
     * - **Linha operacional escrita à mão** ainda pode ser FECHADA pelo automático. Um "está tudo
     *   bem" digitado ontem não vale mais que a origem caindo agora — continuar vendendo fonte
     *   morta é o pior desfecho possível, e foi exatamente o incidente que originou esta feature.
     *
     * Sem a assimetria, qualquer edição manual antiga desligaria a automação naquela fonte para
     * sempre, em silêncio.
     */
    public function aceitaEscritaAutomatica(string $novoStatus): bool
    {
        if ($this->fixado_ate !== null && $this->fixado_ate->isFuture()) {
            return false;
        }

        $reabrindo = $novoStatus === self::STATUS_OPERACIONAL;
        $fechadaAMao = $this->origem === self::ORIGEM_MANUAL && $this->status !== self::STATUS_OPERACIONAL;

        return ! ($reabrindo && $fechadaAMao);
    }

    /** Rótulo de quem decidiu o status atual (para o console do admin). */
    public function getOrigemLabelAttribute(): string
    {
        return [
            self::ORIGEM_MANUAL => 'Definido pelo admin',
            // "Controle automático" e não "Detecção automática": o badge diz QUEM manda na linha,
            // não que algo foi detectado — casa com o painel e com o botão de devolver o controle.
            self::ORIGEM_AUTO => 'Controle automático',
            self::ORIGEM_ENV => 'Pausada por configuração',
        ][$this->origem] ?? 'Desconhecida';
    }

    /** @return list<string> */
    public static function statusesValidos(): array
    {
        return [self::STATUS_OPERACIONAL, self::STATUS_DEGRADADO, self::STATUS_FORA, self::STATUS_MANUTENCAO];
    }

    /**
     * Rótulos suaves por valor — fonte única do texto exibido. O `<select>` do admin usava
     * `ucfirst($status)` e mostraria "Degradado"/"Fora", contradizendo a tela do usuário.
     *
     * @return array<string, string>
     */
    public static function statusLabels(): array
    {
        return [
            self::STATUS_OPERACIONAL => 'Operacional',
            self::STATUS_DEGRADADO => 'Instável no momento',
            self::STATUS_FORA => 'Indisponível no momento',
            self::STATUS_MANUTENCAO => 'Em manutenção',
        ];
    }

    public const CACHE_KEY_PROBLEMAS = 'integracao_status:problemas_count:v2';

    /** Cacheado: a sidebar renderiza em todo full-load. Bust em saved/deleted. */
    public static function problemasCount(): int
    {
        return (int) Cache::remember(self::CACHE_KEY_PROBLEMAS, 60, fn () => static::query()->problemas()->count());
    }

    /** Mapa chave=>status memoizado (FonteSaudeService::estados) — bustado junto. */
    public const CACHE_KEY_ESTADOS = 'fonte_saude:estados';

    /** Overrides de limiar por fonte, memoizados. */
    public const CACHE_KEY_LIMIARES = 'fonte_saude:limiares';

    protected static function booted(): void
    {
        $bust = function () {
            Cache::forget(self::CACHE_KEY_PROBLEMAS);
            // Sem isto o breaker fecharia a fonte e ela seguiria vendável por até 30s — janela
            // curta, mas é exatamente a janela em que se cobra por uma origem já sabidamente fora.
            Cache::forget(self::CACHE_KEY_ESTADOS);
            // Limiar editado na tela precisa valer na próxima chamada, não em 30s.
            Cache::forget(self::CACHE_KEY_LIMIARES);
            // O mapa de estados também é memoizado DENTRO do processo (o cache é `database`, e uma
            // leitura por fonte é N+1 na vitrine). Esquecer só o cache deixaria o worker — que vive
            // horas — decidindo com o estado que ele tinha ao subir.
            \App\Services\Consultas\Saude\FonteSaudeService::esquecerMemo();
        };
        static::saved($bust);
        static::deleted($bust);
    }

    public function scopeGrupo(Builder $q, string $grupo): Builder
    {
        return $q->where('grupo', $grupo);
    }

    /** O histórico continua disponível para auditoria, fora do painel operacional. */
    public function scopeAtuais(Builder $q): Builder
    {
        return $q->whereNotIn('chave', FontesRetiradas::CHAVES);
    }

    public function scopeProblemas(Builder $q): Builder
    {
        return $q->atuais()->where('status', '!=', self::STATUS_OPERACIONAL);
    }

    public function scopeOrdenado(Builder $q): Builder
    {
        return $q->orderBy('grupo')->orderBy('ordem');
    }

    public function getLabelAttribute(): string
    {
        // Rótulos deliberadamente suaves: o usuário final lê isto numa tela de status, e
        // "Degradado"/"Fora do ar" soam como defeito NOSSO quando o que caiu foi o órgão. Os
        // VALORES do banco continuam `degradado`/`fora` (há linhas em produção) — só o texto muda.
        return self::statusLabels()[$this->status] ?? 'Desconhecido';
    }

    public function getEmojiAttribute(): string
    {
        return [
            self::STATUS_OPERACIONAL => '🟢',
            self::STATUS_DEGRADADO => '🟡',
            self::STATUS_FORA => '🔴',
            self::STATUS_MANUTENCAO => '🔵',
        ][$this->status] ?? '⚪';
    }

    /** Cor sólida do status (hex inline — regra do design system, nunca classe Tailwind). */
    public function getCorHexAttribute(): string
    {
        return [
            self::STATUS_OPERACIONAL => '#047857',
            self::STATUS_DEGRADADO => '#b45309',
            self::STATUS_FORA => '#dc2626',
            self::STATUS_MANUTENCAO => '#2563eb',
        ][$this->status] ?? '#9ca3af';
    }

    public function getCorClasseAttribute(): string
    {
        return [
            self::STATUS_OPERACIONAL => 'bg-emerald-100 text-emerald-800',
            self::STATUS_DEGRADADO => 'bg-amber-100 text-amber-800',
            self::STATUS_FORA => 'bg-red-100 text-red-800',
            self::STATUS_MANUTENCAO => 'bg-blue-100 text-blue-800',
        ][$this->status] ?? 'bg-gray-100 text-gray-800';
    }

    public function atualizadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'atualizado_por');
    }
}
