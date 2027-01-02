<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Uma movimentação processual observada.
 *
 * ⚠️ O docblock antigo dizia "a fonte devolve apenas as 5 últimas". Isso valia enquanto a origem
 * era a InfoSimples; desde 2026-09-01 o e-SAJ público devolve o PROCESSO INTEIRO numa captura, e a
 * porta do eproc devolve os 10 últimos eventos declarando a janela. A profundidade agora é
 * propriedade da ORIGEM, não uma constante do produto — ver `Processo::extras['janela_movimentacoes']`.
 *
 * Spec do classificador de tier: docs/produtos/monitoramento-processos/filtro-movimentacoes.md
 */
class ProcessoMovimentacao extends Model
{
    use HasFactory;

    protected $table = 'processo_movimentacoes';

    /** Acorda o cliente: gera prazo ou encerra fase. E-mail no mesmo dia. */
    public const TIER_CRITICO = 'CRITICO';

    /** Informa: entra no digest diário e no resumo semanal, não dispara e-mail imediato. */
    public const TIER_RELEVANTE = 'RELEVANTE';

    /** Ruído administrativo: aparece na timeline, nunca notifica. 43% do corpus medido. */
    public const TIER_RUIDO = 'RUIDO';

    protected $fillable = [
        // 🔴 `teor` fica FORA do hash de propósito — ver `hashDe()`. A identidade do ato é o que o
        // tribunal publicou (data + descrição); o teor é enriquecimento que pode chegar depois.
        'processo_id', 'data', 'texto', 'teor', 'hash', 'tier', 'rotulo',
        'historica', 'prazo_inicio_em', 'detectada_em', 'notificada_em', 'vespera_avisada_em',
    ];

    protected $casts = [
        'historica' => 'boolean',
        'data' => 'date',
        'prazo_inicio_em' => 'date',
        'detectada_em' => 'datetime',
        'notificada_em' => 'datetime',
        'vespera_avisada_em' => 'datetime',
    ];

    /**
     * Hash de deduplicação: sha1 de `data|texto` com o texto normalizado (espaços colapsados,
     * trim). Idempotência é requisito, não otimização — a paginação instável do e-SAJ devolve o
     * mesmo processo duas vezes na mesma varredura (medido: 5 dos 25 da página 2 também estavam
     * na página 1), e sem isto o usuário receberia o mesmo alerta duplicado.
     */
    public static function hashDe(string $data, string $texto): string
    {
        return sha1($data.'|'.preg_replace('/\s+/u', ' ', trim($texto)));
    }

    /**
     * Texto para reconhecer o MESMO ato republicado com outra grafia: sem acento, caixa, pontuação
     * e marcador ordinal ("1ª" = "1"). Não substitui o hash — mudar `hashDe()` tornaria todo ato
     * conhecido "novo". Usado só para barrar duplicata no mesmo processo e na mesma data.
     *
     * Caso real (18/11/2026): o eproc do TJMG trocou "(BHE 1ª V.Fe.Tr.E J)" por "(BHE 1 V.Fe.Tr.E J)"
     * em 5 distribuições antigas, e o ato de fevereiro saiu no WhatsApp como novidade.
     */
    public static function textoComparavel(string $texto): string
    {
        $texto = str_replace(['ª', 'º', '°'], '', $texto);
        $texto = mb_strtolower(\Illuminate\Support\Str::ascii($texto));

        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', $texto));
    }

    /**
     * Folga entre a criação do processo e o `detectada_em` das movimentações da MESMA captura.
     *
     * `gravarUm()` estampa `primeira_vez_em = now()` antes de percorrer as movimentações, e cada
     * uma delas chama `now()` de novo — então a movimentação da descoberta nasce alguns
     * MILISSEGUNDOS depois do processo, e um `>` cru marcaria a linha de base inteira como
     * novidade posterior. Cinco minutos separam com folga sem risco de falso negativo: a captura
     * seguinte do mesmo processo vem na varredura, que é diária no mínimo.
     */
    public const TOLERANCIA_DESCOBERTA_MINUTOS = 5;

    /**
     * Esta movimentação chegou FORA de qualquer cobertura que o usuário já pagou — a fronteira
     * comercial do produto, e o que fica travado na tela em processo sem assinatura.
     *
     * A conta é do processo, que é dono das janelas pagas: `Processo::foraDaCobertura()` tem a
     * regra e o porquê das duas bordas. Espelhado em SQL por `scopeForaDaCobertura()` — as duas
     * formas existem porque a timeline decide por objeto e a listagem conta por subquery.
     */
    public function foraDaCobertura(Processo $processo): bool
    {
        return ! $this->historica && $processo->foraDaCobertura($this->detectada_em);
    }

    /**
     * Idem, em SQL. Correlaciona com `processos` — serve dentro de `withCount`/`whereHas`, onde a
     * tabela do dono já está no escopo da subquery.
     *
     * @param  \Illuminate\Database\Eloquent\Builder<self>  $query
     * @return \Illuminate\Database\Eloquent\Builder<self>
     */
    public function scopeForaDaCobertura($query)
    {
        return $query->novas()->whereRaw(
            "processo_movimentacoes.detectada_em > processos.primeira_vez_em + interval '"
                .self::TOLERANCIA_DESCOBERTA_MINUTOS." minutes'",
        )->whereRaw(
            '(processos.monitorado_ate is null'
                .' or processo_movimentacoes.detectada_em > processos.monitorado_ate)',
        );
    }

    /** A consulta de atos precisa ter a linha de processos no escopo. */
    public function scopeVisiveisNoEstudio($query)
    {
        return $query->where(fn ($q) => $q->where('processos.monitorado', true)
            ->orWhere('tier', self::TIER_RUIDO)
            ->orWhereNull('detectada_em')->orWhereNull('processos.primeira_vez_em')
            ->orWhereNot(fn ($q) => $q->foraDaCobertura()));
    }

    /** Atos surgidos após a linha de base; leitura e notificação são critérios separados. */
    public function scopeNovas($query)
    {
        return $query->where($this->qualifyColumn('historica'), false);
    }

    public function processo(): BelongsTo
    {
        return $this->belongsTo(Processo::class);
    }
}
