<?php

namespace App\Services\Admin;

use App\Models\CertidaoPedido;
use App\Models\FonteChamada;
use App\Models\PesquisaPreviaPedido;
use App\Support\NomeFonte;
use Illuminate\Support\Facades\DB;

/**
 * Quanto cada fonte demora — a pergunta que antes se respondia reconstruindo datas de lote à mão.
 *
 * Duas medidas, porque são duas esperas diferentes:
 *
 * 1. **Chamada** (`fonte_chamadas`): o tempo de uma ida e volta à origem. É o que o cliente espera
 *    na tela de processamento.
 * 2. **Entrega** (`certidao_pedidos`, `pesquisa_previa_pedidos`): nas fontes de duas etapas a
 *    chamada só protocola, e o documento chega minutos ou horas depois. A matrícula do lote #774
 *    teve pedido em ~2 min e documento 2 min depois; a do #355, 48 min depois.
 *
 * Mediana e p95 vêm antes da média de propósito: um único timeout de 9 min puxa a média de uma
 * fonte de 2 min para o dobro, e é a mediana que diz "normalmente leva X".
 */
class TemposFontesService
{
    /** Status em que a origem NÃO respondeu: entram na contagem de falhas, nunca na mediana. */
    private const SEM_RESPOSTA = ['retry', 'fatal', FonteChamada::STATUS_EXCECAO];

    /**
     * @return list<array{fonte: string, rotulo: string, no_catalogo: bool, provedor: string, chamadas: int,
     *   respondidas: int, mediana_ms: ?int, media_ms: ?int, p95_ms: ?int, max_ms: ?int, falhas: int, falhas_media_ms: ?int}>
     */
    public function porFonte(int $dias): array
    {
        $semResposta = "status IN ('".implode("','", self::SEM_RESPOSTA)."')";
        $respondida = "(status IS NULL OR NOT {$semResposta})";

        // Chamada fora do catálogo (conferência de lista, saldo, probe) agrupa pelo slug: também é
        // espera, e a leitura de saldo do ONR que levou 5 min no lote #773 era uma delas.
        $linhas = DB::select("
            SELECT
                COALESCE(fonte_chave, slug) AS fonte,
                bool_or(fonte_chave IS NOT NULL) AS no_catalogo,
                min(provedor) AS provedor,
                count(*) AS chamadas,
                count(*) FILTER (WHERE {$respondida}) AS respondidas,
                percentile_cont(0.5) WITHIN GROUP (ORDER BY duracao_ms) FILTER (WHERE {$respondida}) AS mediana,
                avg(duracao_ms) FILTER (WHERE {$respondida}) AS media,
                percentile_cont(0.95) WITHIN GROUP (ORDER BY duracao_ms) FILTER (WHERE {$respondida}) AS p95,
                max(duracao_ms) FILTER (WHERE {$respondida}) AS maximo,
                count(*) FILTER (WHERE {$semResposta}) AS falhas,
                avg(duracao_ms) FILTER (WHERE {$semResposta}) AS falhas_media
            FROM fonte_chamadas
            WHERE created_at >= ?
              AND status IS DISTINCT FROM 'nao_aplicavel'
            GROUP BY COALESCE(fonte_chave, slug)
            ORDER BY percentile_cont(0.5) WITHIN GROUP (ORDER BY duracao_ms) DESC NULLS LAST
        ", [now()->subDays($dias)]);

        return array_map(fn (object $l) => [
            'fonte' => $l->fonte,
            'rotulo' => $l->no_catalogo ? NomeFonte::de($l->fonte) : $l->fonte,
            'no_catalogo' => (bool) $l->no_catalogo,
            'provedor' => $l->provedor,
            'chamadas' => (int) $l->chamadas,
            'respondidas' => (int) $l->respondidas,
            'mediana_ms' => $this->inteiro($l->mediana),
            'media_ms' => $this->inteiro($l->media),
            'p95_ms' => $this->inteiro($l->p95),
            'max_ms' => $this->inteiro($l->maximo),
            'falhas' => (int) $l->falhas,
            'falhas_media_ms' => $this->inteiro($l->falhas_media),
        ], $linhas);
    }

    /**
     * Do pedido ao documento, nas fontes de duas etapas que ENTREGARAM no período. Diferente das
     * chamadas, isto existe para trás: as datas já estavam nos pedidos.
     *
     * @return list<array{fonte: string, rotulo: string, entregues: int, mediana_s: ?int, media_s: ?int, p95_s: ?int, max_s: ?int}>
     */
    public function entregas(int $dias): array
    {
        $desde = now()->subDays($dias);

        $certidoes = DB::select('
            SELECT tipo AS fonte, '.$this->agregadosSegundos('concluido_em - solicitado_em').'
            FROM certidao_pedidos
            WHERE concluido_em >= ? AND solicitado_em IS NOT NULL AND estado IN (?, ?)
            GROUP BY tipo
        ', [$desde, CertidaoPedido::DISPONIVEL, CertidaoPedido::BAIXADA]);

        // A pesquisa prévia sai pela fila do RPA: a chamada da fonte só ENFILEIRA (milissegundos), e a
        // espera real é da fila até a resposta do portal.
        $pesquisas = DB::select('
            SELECT \'pesquisa_previa_bens\' AS fonte, '.$this->agregadosSegundos('respondido_em - enfileirado_em').'
            FROM pesquisa_previa_pedidos
            WHERE respondido_em >= ? AND enfileirado_em IS NOT NULL AND estado IN (?, ?)
            HAVING count(*) > 0
        ', [$desde, PesquisaPreviaPedido::RESPONDIDO, PesquisaPreviaPedido::VAZIO]);

        $linhas = array_map(fn (object $l) => [
            'fonte' => $l->fonte,
            'rotulo' => NomeFonte::de($l->fonte),
            'entregues' => (int) $l->entregues,
            'mediana_s' => $this->inteiro($l->mediana),
            'media_s' => $this->inteiro($l->media),
            'p95_s' => $this->inteiro($l->p95),
            'max_s' => $this->inteiro($l->maximo),
        ], array_merge($certidoes, $pesquisas));

        usort($linhas, fn ($a, $b) => ($b['mediana_s'] ?? 0) <=> ($a['mediana_s'] ?? 0));

        return $linhas;
    }

    private function agregadosSegundos(string $intervalo): string
    {
        $s = "extract(epoch from ({$intervalo}))";

        return "count(*) AS entregues,
                percentile_cont(0.5) WITHIN GROUP (ORDER BY {$s}) AS mediana,
                avg({$s}) AS media,
                percentile_cont(0.95) WITHIN GROUP (ORDER BY {$s}) AS p95,
                max({$s}) AS maximo";
    }

    private function inteiro(mixed $valor): ?int
    {
        return $valor === null ? null : (int) round((float) $valor);
    }
}
