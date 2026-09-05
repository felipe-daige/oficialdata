<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Novidade do produto — o que o foguete da topbar anuncia.
 *
 * Escrita pelo operador em /app/admin/novidades e lida por toda a base: NÃO é per-tenant
 * (ao contrário de App\Models\Alerta). O que é por usuário é a LEITURA (`novidade_leituras`).
 *
 * Rascunho = `publicado_em` nulo. Só publicada aparece no painel e conta no badge.
 */
class Novidade extends Model
{
    public const TIPO_NOVIDADE = 'novidade';

    public const TIPO_MELHORIA = 'melhoria';

    public const TIPO_CORRECAO = 'correcao';

    /**
     * Rótulo e cor por tipo. Hex inline por decisão do design system: classe Tailwind de cor
     * para fundo de badge compila para `oklch()` e não pinta em todo browser.
     * docs/plataforma/design-system/README.md
     *
     * @var array<string, array{rotulo: string, cor: string}>
     */
    public const TIPOS = [
        self::TIPO_NOVIDADE => ['rotulo' => 'Novidade', 'cor' => '#1e4fa0'],
        self::TIPO_MELHORIA => ['rotulo' => 'Melhoria', 'cor' => '#047857'],
        self::TIPO_CORRECAO => ['rotulo' => 'Correção', 'cor' => '#b45309'],
    ];

    /**
     * Janela do badge. Sem ela, quem abre a conta hoje herda o changelog inteiro como "não
     * lido" — 20 itens de urgência falsa no primeiro login. O painel continua listando o
     * histórico recente; o que a janela limita é a CONTAGEM que pede atenção.
     */
    public const JANELA_BADGE_DIAS = 60;

    protected $table = 'novidades';

    protected $fillable = [
        'titulo', 'resumo', 'conteudo', 'tipo', 'url', 'publicado_em', 'criado_por',
    ];

    protected function casts(): array
    {
        return [
            'publicado_em' => 'datetime',
        ];
    }

    public function scopePublicadas(Builder $q): Builder
    {
        return $q->whereNotNull('publicado_em')->where('publicado_em', '<=', now());
    }

    /** Publicadas que ESTE usuário ainda não leu. */
    public function scopeNaoLidasPor(Builder $q, int $userId): Builder
    {
        return $q->publicadas()->whereNotExists(function ($sub) use ($userId) {
            $sub->selectRaw('1')
                ->from('novidade_leituras')
                ->whereColumn('novidade_leituras.novidade_id', 'novidades.id')
                ->where('novidade_leituras.user_id', $userId);
        });
    }

    /**
     * Contagem do badge: não lidas, dentro da janela e publicadas DEPOIS da conta existir.
     * Novidade anterior ao cadastro é história, não aviso.
     */
    public static function badgePara(?User $user): int
    {
        if (! $user) {
            return 0;
        }

        $piso = now()->subDays(self::JANELA_BADGE_DIAS);

        if ($user->created_at && $user->created_at->gt($piso)) {
            $piso = $user->created_at;
        }

        return self::query()->naoLidasPor($user->id)->where('publicado_em', '>=', $piso)->count();
    }

    public function leitores(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'novidade_leituras')->withPivot('lido_em');
    }

    public function criadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'criado_por');
    }

    public function getTipoRotuloAttribute(): string
    {
        return self::TIPOS[$this->tipo]['rotulo'] ?? 'Novidade';
    }

    public function getTipoCorAttribute(): string
    {
        return self::TIPOS[$this->tipo]['cor'] ?? self::TIPOS[self::TIPO_NOVIDADE]['cor'];
    }

    public function getPublicadaAttribute(): bool
    {
        return $this->publicado_em !== null && $this->publicado_em->lte(now());
    }
}
