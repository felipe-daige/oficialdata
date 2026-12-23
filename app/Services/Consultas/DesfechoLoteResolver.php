<?php

namespace App\Services\Consultas;

use App\Models\ConsultaLote;
use Illuminate\Support\Facades\DB;

/**
 * Desfecho REAL de um lote de consulta, medido por FONTE — não pelo `consulta_lotes.status`
 * nem pelo `consulta_resultados.status`.
 *
 * 🔴 Por que a coluna `status` não serve:
 *
 *  1. `consulta_lotes.status` nunca vale 'erro'. O `FecharLoteService` grava CONCLUIDO em todo
 *     fechamento, inclusive quando o lote não entregou fonte nenhuma e o dinheiro foi estornado
 *     inteiro. "Finalizado" ali significa apenas "o batch terminou".
 *  2. `consulta_resultados.status` é STICKY em 'sucesso': `PersistenciaCnpj::statusResolvido()`
 *     só deixa o placeholder `pendente` ceder, então a primeira fonte que entrega trava a linha
 *     em verde e as falhas seguintes ficam invisíveis. No lote #433 a ÚNICA fonte pedida
 *     (`cnd_estadual`) falhou com 620 e o histórico exibia "1 disponível".
 *
 * A leitura honesta é a mesma da trilha do operador (`TrilhaConsultasService`): a fonte aparece
 * em até três lugares e nenhum é completo sozinho —
 *   · `consultas_realizadas` lista quem chegou ao fim (mistura ITEM com FONTE, daí o filtro pelo
 *     catálogo do registry);
 *   · `_fontes_meta` guarda o desfecho por fonte, mas só existe a partir de 2026-08-30 e também
 *     registra fonte que voltou `retry`/`fatal` — status não-entregue conta como FALHA;
 *   · `_fontes_erro` guarda quem falhou sem produzir bloco.
 *
 * Fonte que aparece entregue e falha ao mesmo tempo (reconsulta que deu certo depois) conta como
 * entregue: `bool_or`. A persistência já limpa `_fontes_erro[chave]` nesse caso — o `bool_or` é a
 * rede.
 */
class DesfechoLoteResolver
{
    /** Terminal, tudo que se pediu saiu. */
    public const FINALIZADO = 'finalizado';

    /** Terminal, saiu parte: alguma fonte entregou e alguma falhou. */
    public const PARCIAL = 'parcial';

    /** Terminal, não saiu nada: toda fonte falhou, ou o lote expirou sem entregar. */
    public const ERRO = 'erro';

    /** Ainda dentro da janela prevista. */
    public const PROCESSANDO = 'processando';

    public const PENDENTE = 'pendente';

    /**
     * Statuses de `_fontes_meta` que representam RESPOSTA da origem. Espelha o `entregouResposta`
     * de `PersistenciaCnpj::persistirBloco()` — menos `erro_participante`, que é a origem
     * recusando o alvo (608/620) e do ponto de vista de quem pagou é falha, não desfecho.
     */
    private const META_ENTREGUE = ['sucesso', 'nao_encontrado', 'indeterminado'];

    public function __construct(private FonteRegistry $registry) {}

    /**
     * Janela em minutos além da qual um lote preso em pendente/processando deixa de ser
     * "aguardando" e vira erro. Config: `consultas.lote.stale_minutos`.
     */
    public function janelaMinutos(): int
    {
        return max(1, (int) config('consultas.lote.stale_minutos', 20));
    }

    /**
     * O lote passou da janela sem chegar a um estado terminal?
     */
    public function expirado(ConsultaLote $lote): bool
    {
        if (ConsultaLote::isSuccessfulStatus($lote->status) || $lote->status === ConsultaLote::STATUS_ERRO) {
            return false;
        }

        if (isset($lote->resultado_resumo['espera_teto'])) {
            return false;
        }
        $liberado = data_get($lote->resultado_resumo, 'documento_parceiro.liberado_em');
        $inicio = $liberado ? \Illuminate\Support\Carbon::parse($liberado) : $lote->created_at;

        return $inicio !== null && $inicio->lt(now()->subMinutes($this->janelaMinutosDe($lote)));
    }

    /**
     * A janela de "travado" DESTE lote. A busca processual nacional da API roda em cadeia de fatias
     * e leva mais que a janela padrão; fechá-la no meio estornaria tribunal que ainda ia rodar.
     */
    public function janelaMinutosDe(ConsultaLote $lote): int
    {
        if (($lote->resultado_resumo['api_slug'] ?? null) === \App\Services\Api\EspecificacaoBuscaProcessualNacional::SLUG) {
            // Pior caso da cadeia: cada fatia pode levar o `retry_after` inteiro (job morto e
            // re-reservado) antes da próxima começar. A busca de CNPJ tem ~10 fatias.
            $fatias = max(1, (int) ($lote->resultado_resumo['busca_nacional']['fatias'] ?? 1));
            $porFatia = (int) ceil((int) config('queue.connections.database.retry_after', 90) / 60);

            // Busca que espera outra da mesma conta: uma janela por busca na frente.
            $naFrente = max(0, (int) ($lote->resultado_resumo['busca_nacional']['posicao_fila'] ?? 0));

            return max($this->janelaMinutos(), (int) config('api.busca_nacional.janela_lote_minutos', 90), $fatias * $porFatia + 10) * ($naFrente + 1);
        }

        // Lote em cadeia de fatias fora da API (consulta de processos da Ficha, 13/12/2026): a mesma janela da busca
        // nacional, senão o vigia fecharia em 20 min uma busca que leva 25 de mediana.
        if (($fatias = (int) ($lote->resultado_resumo['cadeia_fatias'] ?? 0)) > 0) {
            $porFatia = (int) ceil((int) config('queue.connections.database.retry_after', 90) / 60);

            return max($this->janelaMinutos(), (int) config('api.busca_nacional.janela_lote_minutos', 90), $fatias * $porFatia + 10);
        }

        // Lote da API que esperou a vez da conta (`VagaApiConta`): a janela conta da chegada, então
        // cresce com quem estava na frente. Sem isto, quem espera seria devolvido por esperar.
        $espera = $lote->resultado_resumo['api_espera'] ?? null;
        $janela = is_array($espera) ? self::janelaEsperaApi((int) ($espera['posicao'] ?? 1)) : $this->janelaMinutos();

        // A fila até a primeira execução e o fechamento precisam caber além dos 30 min do CIB.
        return in_array('cib_imovel', (array) $lote->fontes_selecionadas, true)
            ? $janela + self::folgaCib()
            : $janela;
    }

    public static function folgaCib(): int
    {
        return max(1, (int) config('consultas.cib.espera_total_minutos', 30))
            + (int) ceil(max(1, (int) config('consultas.cib.release_segundos', 30)) / 60);
    }

    /**
     * Minutos que um lote da API na posição `$posicao` da espera pode levar desde a chegada: uma
     * janela normal por "onda" de `api.em_voo.por_conta` lotes na frente, mais a dele.
     */
    public static function janelaEsperaApi(int $posicao): int
    {
        $janela = max(1, (int) config('consultas.lote.stale_minutos', 20));
        $onda = max(1, (int) config('api.em_voo.por_conta', 5));

        // Posição 1 = o primeiro da espera: só a onda que está rodando na frente dele.
        return $janela * (intdiv(max(0, $posicao - 1), $onda) + 2);
    }

    /**
     * Contagem de fontes entregues/falhas por lote, em UMA query.
     *
     * @param  array<int, int>  $loteIds
     * @return array<int, array{fontes_ok:int, fontes_falha:int}>
     */
    public function contagemPorLote(array $loteIds): array
    {
        $loteIds = array_values(array_unique(array_filter(array_map('intval', $loteIds))));

        if ($loteIds === []) {
            return [];
        }

        $linhas = DB::select(
            'SELECT r.consulta_lote_id AS lote_id, '.$this->selecaoContagem().' '
            .$this->fromContagem().' WHERE r.consulta_lote_id IN ('.implode(',', $loteIds).') '
            .'GROUP BY r.consulta_lote_id'
        );

        $out = [];
        foreach ($linhas as $linha) {
            $out[(int) $linha->lote_id] = [
                'fontes_ok' => (int) $linha->fontes_ok,
                'fontes_falha' => (int) $linha->fontes_falha,
            ];
        }

        return $out;
    }

    /**
     * Desfecho de um lote já carregado, dado o agregado de fontes vindo de `contagemPorLote()`.
     *
     * @param  array{fontes_ok:int, fontes_falha:int}|null  $contagem
     * @return array{codigo:string, fontes_ok:int, fontes_falha:int, expirado:bool}
     */
    public function paraLote(ConsultaLote $lote, ?array $contagem = null): array
    {
        $ok = (int) ($contagem['fontes_ok'] ?? 0);
        $falha = (int) ($contagem['fontes_falha'] ?? 0);
        $expirado = $this->expirado($lote);

        $codigo = match (true) {
            // Erro explícito do lote (hoje só o expirador escreve) manda em tudo.
            $lote->status === ConsultaLote::STATUS_ERRO => self::ERRO,
            // Preso além da janela: não interessa o que já saiu, ninguém mais vai mexer nele.
            $expirado => $ok > 0 ? self::PARCIAL : self::ERRO,
            ! ConsultaLote::isSuccessfulStatus($lote->status) => $lote->status === ConsultaLote::STATUS_PROCESSANDO
                ? self::PROCESSANDO
                : self::PENDENTE,
            $falha > 0 && $ok > 0 => self::PARCIAL,
            $falha > 0 => self::ERRO,
            // Lote fechado que não registrou fonte nenhuma: o batch terminou sem entregar.
            // É o desfecho do #423 (worker sem `queue:restart`), que fechava em 0s cobrando.
            $ok === 0 => self::ERRO,
            default => self::FINALIZADO,
        };

        return [
            'codigo' => $codigo,
            'fontes_ok' => $ok,
            'fontes_falha' => $falha,
            'expirado' => $expirado,
        ];
    }

    /**
     * `SELECT` das contagens. Exposto para o controller reusar no LATERAL do filtro/KPI —
     * a regra de "o que conta como fonte entregue" precisa existir num lugar só.
     */
    public function selecaoContagem(): string
    {
        return 'count(*) FILTER (WHERE d.entregue) AS fontes_ok, '
            .'count(*) FILTER (WHERE NOT d.entregue) AS fontes_falha';
    }

    /**
     * `FROM` que explode cada resultado do lote em uma linha por FONTE, com o veredito da fonte.
     * Usa `r` como alias de `consulta_resultados` — quem chama filtra por `r.consulta_lote_id`.
     */
    public function fromContagem(): string
    {
        $catalogo = $this->catalogoSql();
        $aliases = $this->aliasesSql();
        $entregue = "'".implode("','", self::META_ENTREGUE)."'";

        return "
            FROM consulta_resultados r
            CROSS JOIN LATERAL (
                SELECT chave, bool_or(entregue) AS entregue
                FROM (
                    SELECT chave, entregue, prio,
                           max(prio) OVER (PARTITION BY chave) AS top,
                           max(prio) OVER () AS top_linha
                    FROM (
                        -- Prioridade 2 = veredito EXPLÍCITO da fonte. `_fontes_meta` também
                        -- registra fonte que voltou retry/fatal, então só os statuses de resposta
                        -- contam como entrega.
                        SELECT m.key AS chave,
                               coalesce(m.value->>'status', 'sucesso') IN ({$entregue}) AS entregue,
                               2 AS prio
                        FROM jsonb_each(
                            CASE WHEN jsonb_typeof(r.resultado_dados->'_fontes_meta') = 'object'
                                 THEN r.resultado_dados->'_fontes_meta' ELSE '{}'::jsonb END) AS m

                        UNION ALL

                        SELECT k, false, 2
                        FROM jsonb_object_keys(
                            CASE WHEN jsonb_typeof(r.resultado_dados->'_fontes_erro') = 'object'
                                 THEN r.resultado_dados->'_fontes_erro' ELSE '{}'::jsonb END) AS k

                        UNION ALL

                        -- Prioridade 1 = pista, não veredito. `consultas_realizadas` lista a fonte
                        -- que RODOU, inclusive a que voltou `retry`, e mistura item de cadastro
                        -- com fonte (daí o filtro pelo catálogo). Só vale onde não há veredito:
                        -- sem a precedência, a fonte com `_fontes_meta.status = retry` aparecia
                        -- aqui como entregue e o `bool_or` pintava a falha de verde.
                        --
                        -- Nessa faixa (linha anterior ao `_fontes_meta`) o desfecho possível é o
                        -- da LINHA. O lote #455 tinha `consultas_realizadas` com a certidão que o
                        -- TJSP recusou por falta de RG: contá-la como entregue punha
                        -- '1 disponível' ao lado de '1 com falha' na mesma célula.
                        SELECT coalesce(a.fonte, cr.chave), r.status = 'sucesso', 1
                        FROM jsonb_array_elements_text(
                            CASE WHEN jsonb_typeof(r.resultado_dados->'consultas_realizadas') = 'array'
                                 THEN r.resultado_dados->'consultas_realizadas' ELSE '[]'::jsonb END) AS cr(chave)
                        LEFT JOIN ({$aliases}) AS a(alias, fonte) ON a.alias = cr.chave
                        WHERE coalesce(a.fonte, cr.chave) IN ({$catalogo})
                        UNION ALL

                        -- Prioridade 0 = a LINHA, e nada mais. Resultado persistido e datado que
                        -- não deixou rastro por fonte em lugar nenhum ainda é entrega: alguma
                        -- coisa foi gravada. Só vale quando NENHUMA outra evidência existe
                        -- (`top_linha = 0`), então nunca dilui um veredito explícito.
                        SELECT '__linha__', r.status = 'sucesso', 0
                        WHERE r.consultado_em IS NOT NULL
                    ) u(chave, entregue, prio)
                    WHERE chave IS NOT NULL AND chave <> ''
                ) t
                WHERE prio = top AND (prio > 0 OR top_linha = 0)
                GROUP BY chave
            ) d";
    }

    /**
     * Contagem correlacionada de fontes ENTREGUES do lote da query externa (`consulta_lotes.id`).
     * Existe para o filtro e os KPIs do histórico lerem a MESMA regra que a coluna da tabela —
     * filtrar por `consulta_lotes.status` mostrava zero lote em erro enquanto a tela pintava
     * vários de vermelho.
     */
    public function sqlFontesOk(): string
    {
        return '(SELECT count(*) FILTER (WHERE d.entregue) '.$this->fromContagem()
            .' WHERE r.consulta_lote_id = consulta_lotes.id)';
    }

    /** Gêmea de `sqlFontesOk()` para as fontes que falharam. */
    public function sqlFontesFalha(): string
    {
        return '(SELECT count(*) FILTER (WHERE NOT d.entregue) '.$this->fromContagem()
            .' WHERE r.consulta_lote_id = consulta_lotes.id)';
    }

    /**
     * Traduz um código de desfecho no `WHERE` equivalente. Espelha `paraLote()` — mudou lá,
     * muda aqui, senão o filtro deixa de casar com o badge.
     *
     * @param  \Illuminate\Database\Eloquent\Builder<ConsultaLote>  $query
     */
    public function aplicarFiltro($query, string $codigo): void
    {
        $ok = $this->sqlFontesOk();
        $falha = $this->sqlFontesFalha();
        $limite = now()->subMinutes($this->janelaMinutos());
        $terminais = ConsultaLote::successfulStatuses();

        // "Ainda pode andar": não é terminal, não deu erro e está dentro da janela.
        $emCurso = fn ($q) => $q->whereNotIn('consulta_lotes.status', $terminais)
            ->where('consulta_lotes.status', '!=', ConsultaLote::STATUS_ERRO)
            ->where('consulta_lotes.created_at', '>=', $limite);

        match ($codigo) {
            self::PENDENTE => $query->where(fn ($q) => $emCurso($q)
                ->where('consulta_lotes.status', ConsultaLote::STATUS_PENDENTE)),

            self::PROCESSANDO => $query->where(fn ($q) => $emCurso($q)
                ->where('consulta_lotes.status', ConsultaLote::STATUS_PROCESSANDO)),

            self::PARCIAL => $query
                ->where('consulta_lotes.status', '!=', ConsultaLote::STATUS_ERRO)
                ->where(fn ($q) => $q
                    ->whereIn('consulta_lotes.status', $terminais)
                    ->orWhere('consulta_lotes.created_at', '<', $limite))
                ->whereRaw("{$ok} > 0")
                ->whereRaw("{$falha} > 0"),

            self::FINALIZADO => $query
                ->whereIn('consulta_lotes.status', $terminais)
                ->whereRaw("{$ok} > 0")
                ->whereRaw("{$falha} = 0"),

            self::ERRO => $query->where(fn ($q) => $q
                ->where('consulta_lotes.status', ConsultaLote::STATUS_ERRO)
                // Expirou sem entregar nada.
                ->orWhere(fn ($expirado) => $expirado
                    ->whereNotIn('consulta_lotes.status', $terminais)
                    ->where('consulta_lotes.created_at', '<', $limite)
                    ->whereRaw("{$ok} = 0"))
                // Fechou sem entregar fonte nenhuma (toda fonte falhou, ou nenhuma rodou).
                ->orWhere(fn ($vazio) => $vazio
                    ->whereIn('consulta_lotes.status', $terminais)
                    ->whereRaw("{$ok} = 0"))),

            default => null,
        };
    }

    /**
     * Tabela `VALUES (sub-atributo, fonte)` a partir de `Fonte::fornece()`.
     *
     * 🔴 `consultas_realizadas` guarda o que a fonte FORNECE, não a chave dela. A `CadastroFonte`
     * grava `situacao_cadastral`, `endereco`, `cnaes`, `qsa`… e nenhum desses nomes está no
     * catálogo — o lote de cadastro puro (anterior ao `_fontes_meta`, 2026-08-30) media zero
     * fonte entregue e seria pintado de ERRO tendo entregue tudo. Foi o lote #438.
     */
    private function aliasesSql(): string
    {
        $linhas = [];

        foreach ($this->registry->todas() as $chave => $fonte) {
            if (! preg_match('/^[a-z0-9_]+$/', (string) $chave)) {
                continue;
            }

            foreach ($fonte->fornece() as $sub) {
                if ($sub !== $chave && preg_match('/^[a-z0-9_]+$/', (string) $sub)) {
                    $linhas[$sub] = "('{$sub}','{$chave}')";
                }
            }
        }

        // Sem alias, uma `VALUES` vazia é erro de sintaxe: devolve uma linha que não casa com nada.
        return $linhas === [] ? "VALUES ('','')" : 'VALUES '.implode(',', $linhas);
    }

    /**
     * Lista de chaves do catálogo para o `IN` — mesma defesa do `TrilhaConsultasService`:
     * registry vazio vira `NULL`, que casa com nada (sem catálogo, `consultas_realizadas` não
     * prova fonte alguma) em vez de estourar `IN ()`.
     */
    private function catalogoSql(): string
    {
        $chaves = collect(array_keys($this->registry->todas()))
            ->filter(fn ($chave) => (bool) preg_match('/^[a-z0-9_]+$/', (string) $chave));

        return $chaves->isEmpty() ? 'NULL' : "'".$chaves->implode("','")."'";
    }
}
