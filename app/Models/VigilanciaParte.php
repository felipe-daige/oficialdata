<?php

namespace App\Models;

use App\Support\Documento;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Assinatura de vigilância de uma PARTE: procura processo NOVO contra ela.
 *
 * Produto do meio entre os dois que já existem:
 *
 *   Monitoramento de processo — "o que aconteceu no processo X?"  (1 processo, R$/processo/mês)
 *   Busca por CPF/CNPJ        — "que processos ela tem hoje?"     (1 parte, avulsa)
 *   **Vigilância da parte**   — "entrou ação NOVA contra ela?"    (1 parte, recorrente)
 *
 * É o que o advogado mais quer: descobrir a ação **antes da citação**. Quem só monitora processo
 * conhecido não descobre o desconhecido — e é o desconhecido que gera revelia.
 *
 * ⚠️ **Vigilância é amostragem declarada, não promessa de completude.** A relação da parte não é
 * ordenada por movimentação (medido) e a paginação é instável (5 dos 25 da página 2 também vinham
 * na 1). Ler a página 1 não garante ver o processo novo; varrer N páginas não garante enumerar
 * tudo. A tela diz isso — "vigilância parcial explicada" é produto, "vigilância total" que não é
 * total é processo perdido.
 *
 * Spec: docs/verticais/advocacia/feats/vigilancia-da-parte.md
 */
class VigilanciaParte extends Model
{
    protected static function booted(): void
    {
        // Quem ativou (ou reativou) a vigilância, para a trilha admin: a requisição do membro roda como dono.
        static::saved(function (self $vigilancia) {
            if (($vigilancia->status ?? self::STATUS_ATIVA) === self::STATUS_ATIVA && ($vigilancia->wasRecentlyCreated || $vigilancia->wasChanged('status'))) {
                \App\Support\Trilha\AutoriaMonitoramento::registrar($vigilancia);
            }
        });
    }

    use HasFactory;

    protected $table = 'vigilancias_parte';

    public const STATUS_ATIVA = 'ativa';

    public const STATUS_PAUSADA = 'pausada';

    public const STATUS_CANCELADA = 'cancelada';

    /** Teto duro de páginas por varredura, independente do que o usuário peça. */
    public const PAGINAS_MAX = 3;

    protected $fillable = [
        'user_id', 'participante_id', 'cliente_id', 'tribunal', 'grau', 'status',
        'frequencia_dias', 'paginas_por_varredura', 'proxima_pagina', 'paginas_conhecidas',
        'preco_mensal', 'proxima_varredura_em', 'ultima_varredura_em', 'cobrado_ate',
        'pausada_motivo', 'varreduras_total', 'inclusa_plano', 'cobranca_por_verificacao',
        'inicio_vigilancia_em', 'tjsp_ultima_tentativa_em', 'tjsp_ultima_valida_em', 'tjsp_ultima_completa_em',
        'tjmt_coleta', 'certidao_estado',
    ];

    protected $casts = [
        'tjmt_coleta' => 'array',
        'certidao_estado' => 'array',
        'inclusa_plano' => 'boolean',
        'cobranca_por_verificacao' => 'boolean',
        'inicio_vigilancia_em' => 'datetime',
        'tjsp_ultima_tentativa_em' => 'datetime',
        'tjsp_ultima_valida_em' => 'datetime',
        'tjsp_ultima_completa_em' => 'datetime',
        'grau' => 'integer',
        'frequencia_dias' => 'integer',
        'paginas_por_varredura' => 'integer',
        'proxima_pagina' => 'integer',
        'paginas_conhecidas' => 'integer',
        'varreduras_total' => 'integer',
        'preco_mensal' => 'decimal:2',
        'proxima_varredura_em' => 'datetime',
        'ultima_varredura_em' => 'datetime',
        'cobrado_ate' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function ultimaExecucaoTjsp(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(VigilanciaExecucao::class, 'vigilancia_id')->latestOfMany();
    }

    public function participante(): BelongsTo
    {
        return $this->belongsTo(Participante::class);
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }

    /** Chave canônica da parte, a mesma do acervo (`participante:12` / `cliente:5`). */
    public function chaveParte(): string
    {
        return $this->participante_id
            ? 'participante:'.$this->participante_id
            : 'cliente:'.$this->cliente_id;
    }

    public function documento(): ?string
    {
        $parte = $this->participante ?? $this->cliente;

        $documento = Documento::normalizar((string) ($parte->documento ?? ''));

        return $documento !== '' ? $documento : null;
    }

    public function nomeDaParte(): string
    {
        $parte = $this->participante ?? $this->cliente;

        return trim((string) ($parte->razao_social ?? ''))
            ?: (trim((string) ($parte->nome ?? '')) ?: (string) ($parte->documento ?? '-'));
    }

    /**
     * Página que esta varredura deve pedir, avançando o rodízio.
     *
     * Rodízio e não sempre-a-1: a página 1 não concentra o que mudou (a relação não é ordenada por
     * movimentação), então voltar sempre a ela cegaria a vigilância para o resto da relação. Não é
     * enumeração — é amostragem, e está declarado como tal na tela.
     */
    public function paginaDaVez(): int
    {
        return max(1, $this->proxima_pagina);
    }

    /**
     * Avança o rodízio, dando a volta quando chega ao fim do que se conhece da relação.
     *
     * O passo é **1 página por varredura**, não `paginas_por_varredura`: a varredura lê uma página
     * de cada vez, e usar o teto como passo faria o rodízio pular — com teto 3 e relação de 10
     * páginas, visitaria 1,4,7,10,1… e as páginas 2,3,5,6,8,9 jamais seriam lidas. Num produto
     * cujo valor inteiro é "não perder processo novo", isso cegaria 60% da relação em silêncio.
     *
     * `paginas_por_varredura` continua sendo o TETO de custo (quantas chamadas uma varredura pode
     * fazer), não o salto do rodízio.
     */
    public function avancarPagina(): int
    {
        $teto = max(1, (int) ($this->paginas_conhecidas ?: 1));
        $proxima = $this->paginaDaVez() + 1;

        return $proxima > $teto ? 1 : $proxima;
    }
}
