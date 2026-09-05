<?php

namespace App\Models;

use App\Support\Documento;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ParticipanteScore extends Model
{
    protected $table = 'participante_scores';

    protected $fillable = [
        'participante_id',
        'cliente_id',
        'user_id',
        'score_cadastral',
        'score_cnd_federal',
        'score_cnd_estadual',
        'score_fgts',
        'score_trabalhista',
        'score_total',
        'score_credito_reforma',
        'classificacao',
        'ultima_consulta_em',
        'proxima_consulta_em',
        'dados_consultados',
    ];

    protected function casts(): array
    {
        return [
            'score_cadastral' => 'integer',
            'score_cnd_federal' => 'integer',
            'score_cnd_estadual' => 'integer',
            'score_fgts' => 'integer',
            'score_trabalhista' => 'integer',
            'score_total' => 'integer',
            'score_credito_reforma' => 'integer',
            'ultima_consulta_em' => 'datetime',
            'proxima_consulta_em' => 'datetime',
            'dados_consultados' => 'array',
        ];
    }

    // Relacionamentos

    public function participante(): BelongsTo
    {
        return $this->belongsTo(Participante::class);
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Entidade pontuada: participante (contraparte) OU cliente (empresa gerida/própria).
     */
    public function alvo(): ?Model
    {
        return $this->participante ?: $this->cliente;
    }

    public function getAlvoTipoAttribute(): string
    {
        return $this->participante_id ? 'participante' : 'cliente';
    }

    public function getAlvoNomeAttribute(): string
    {
        return $this->alvo()?->razao_social ?? 'N/A';
    }

    public function getAlvoNomeFantasiaAttribute(): ?string
    {
        return $this->alvo()?->nome_fantasia;
    }

    public function getAlvoUfAttribute(): ?string
    {
        return $this->alvo()?->uf;
    }

    /**
     * CNPJ formatado do alvo (00.000.000/0000-00). Sem formatar se não tiver 14 dígitos.
     */
    public function getAlvoDocumentoAttribute(): string
    {
        $doc = Documento::normalizar((string) ($this->alvo()?->documento ?? ''));

        if (strlen($doc) !== 14) {
            return $doc;
        }

        return preg_replace('/^(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})$/', '$1.$2.$3/$4-$5', $doc);
    }

    // Acessores

    /**
     * Retorna o label legivel da classificacao.
     */
    public function getClassificacaoLabelAttribute(): string
    {
        return match ($this->classificacao) {
            'baixo' => 'Baixo Risco',
            'medio' => 'Medio Risco',
            'alto' => 'Alto Risco',
            'critico' => 'Risco Critico',
            'inconclusivo' => 'Risco Não Conclusivo',
            default => 'Nao Avaliado',
        };
    }

    /**
     * Retorna a cor CSS para a classificacao.
     */
    public function getClassificacaoCorAttribute(): string
    {
        return match ($this->classificacao) {
            'baixo' => 'green',
            'medio' => 'yellow',
            'alto' => 'orange',
            'critico' => 'red',
            default => 'gray',
        };
    }

    /**
     * Retorna as classes Tailwind para o badge de classificacao.
     */
    public function getClassificacaoBadgeClassAttribute(): string
    {
        return match ($this->classificacao) {
            'baixo' => 'bg-green-100 text-green-700',
            'medio' => 'bg-yellow-100 text-yellow-700',
            'alto' => 'bg-orange-100 text-orange-700',
            'critico' => 'bg-red-100 text-red-700',
            default => 'bg-gray-100 text-gray-700',
        };
    }

    /**
     * Categorias avaliáveis com seus subscores. `score = null` → não avaliado nesta consulta
     * (fonte não consultada / INDETERMINADA).
     */
    public function getScoresDetalhadosAttribute(): array
    {
        $labels = \App\Services\RiskScoreService::categoriaLabels();

        return [
            'cadastral' => [
                'label' => $labels['cadastral'],
                'score' => $this->score_cadastral,
                'avaliado' => $this->score_cadastral !== null,
            ],
            'cnd_federal' => [
                'label' => $labels['cnd_federal'],
                'score' => $this->score_cnd_federal,
                'avaliado' => $this->score_cnd_federal !== null,
            ],
            'cnd_estadual' => [
                'label' => $labels['cnd_estadual'],
                'score' => $this->score_cnd_estadual,
                'avaliado' => $this->score_cnd_estadual !== null,
            ],
            'fgts' => [
                'label' => $labels['fgts'],
                'score' => $this->score_fgts,
                'avaliado' => $this->score_fgts !== null,
            ],
            'trabalhista' => [
                'label' => $labels['trabalhista'],
                'score' => $this->score_trabalhista,
                'avaliado' => $this->score_trabalhista !== null,
            ],
        ];
    }

    /**
     * Motivos de risco derivados dos subscores persistidos, em ordem de gravidade.
     *
     * @return array<int, string>
     */
    public function getMotivosRiscoAttribute(): array
    {
        $dados = is_array($this->dados_consultados) ? $this->dados_consultados : [];
        $motivos = [];

        $situacao = strtoupper(trim((string) ($dados['situacao_cadastral'] ?? '')));
        if (($this->score_cadastral ?? 0) > 0) {
            $motivos[] = [
                'score' => (int) $this->score_cadastral,
                'ordem' => 1,
                'label' => $situacao !== ''
                    ? "Situação cadastral: {$situacao}"
                    : 'Situação cadastral irregular',
            ];
        }

        foreach ([
            ['score_cnd_federal', 'CND Federal positiva', 2],
            ['score_cnd_estadual', 'CND Estadual positiva', 3],
            ['score_fgts', 'FGTS/CRF positivo', 4],
            ['score_trabalhista', 'CNDT positiva', 5],
        ] as [$coluna, $label, $ordem]) {
            if (($this->{$coluna} ?? 0) > 0) {
                $motivos[] = [
                    'score' => (int) $this->{$coluna},
                    'ordem' => $ordem,
                    'label' => $label,
                ];
            }
        }

        usort($motivos, fn (array $a, array $b) => [$b['score'], $a['ordem']] <=> [$a['score'], $b['ordem']]);

        return array_column($motivos, 'label');
    }

    public function getMotivoPrincipalRiscoAttribute(): ?string
    {
        return $this->motivos_risco[0] ?? null;
    }

    /**
     * Motivo legível da conclusão do score — cobre TODAS as classificações, não só as
     * irregulares. Fonte única: reusa motivos_risco (drivers de médio/alto/crítico) e,
     * quando não há irregularidade, explica baixo/inconclusivo/não avaliado.
     */
    public function getMotivoConclusaoAttribute(): string
    {
        $motivos = $this->motivos_risco;
        if ($motivos !== []) {
            return implode(' · ', $motivos);
        }

        return match ($this->classificacao) {
            'baixo' => 'Sem pendências nas fontes consultadas',
            'inconclusivo' => app(\App\Services\RiskScoreService::class)->resumoCobertura([
                'cadastral' => $this->score_cadastral,
                'cnd_federal' => $this->score_cnd_federal,
                'cnd_estadual' => $this->score_cnd_estadual,
                'fgts' => $this->score_fgts,
                'trabalhista' => $this->score_trabalhista,
            ]),
            'nao_avaliado' => 'CNPJ ainda não consultado',
            default => '—',
        };
    }

    /**
     * Verifica se o score esta desatualizado (mais de 30 dias).
     */
    public function isDesatualizado(): bool
    {
        if (! $this->ultima_consulta_em) {
            return true;
        }

        return $this->ultima_consulta_em->diffInDays(now()) > 30;
    }

    // Scopes

    public function scopeDoUsuario($query, int $userId)
    {
        return $query->where('user_id', $userId);
    }

    public function scopeBaixoRisco($query)
    {
        return $query->where('classificacao', 'baixo');
    }

    public function scopeMedioRisco($query)
    {
        return $query->where('classificacao', 'medio');
    }

    public function scopeAltoRisco($query)
    {
        return $query->where('classificacao', 'alto');
    }

    public function scopeCritico($query)
    {
        return $query->where('classificacao', 'critico');
    }

    public function scopeDesatualizados($query)
    {
        return $query->where('ultima_consulta_em', '<', now()->subDays(30));
    }
}
