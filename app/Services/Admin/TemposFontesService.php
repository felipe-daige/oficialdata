<?php

namespace App\Services\Admin;

use App\Models\CertidaoPedido;
use App\Models\FonteChamada;
use App\Models\PesquisaPreviaPedido;
use App\Services\Consultas\Cartorio\ExpedienteCartorio;
use App\Support\NomeFonte;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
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
     * A mesma leitura de chamadas, limitada ao conjunto de chaves e às últimas 24 h.
     * Um timeout deixa o snapshot de saúde disponível sem os indicadores.
     *
     * @param  list<string>  $chaves
     * @return array<string, array{total: int, ok: int, falhas: int, tempo_mediano_s: ?float}>|null
     */
    public function ultimas24h(array $chaves, CarbonImmutable $agora): ?array
    {
        try {
            return DB::transaction(function () use ($chaves, $agora) {
                $timeout = DB::selectOne("select current_setting('statement_timeout') as valor")->valor;
                DB::statement("set local statement_timeout = '200ms'");
                $respondeu = "(status is null or status not in ('".implode("','", self::SEM_RESPOSTA)."'))";
                $linhas = DB::table('fonte_chamadas')->whereIn('fonte_chave', $chaves)
                    ->whereBetween('created_at', [$agora->subDay(), $agora])
                    ->whereRaw("status is distinct from 'nao_aplicavel'")
                    ->select('fonte_chave')
                    ->selectRaw("count(*) as total, count(*) filter (where {$respondeu}) as ok")
                    ->selectRaw("percentile_cont(0.5) within group (order by duracao_ms) filter (where {$respondeu}) as mediana")
                    ->groupBy('fonte_chave')->get();
                DB::selectOne("select set_config('statement_timeout', ?, true)", [$timeout]);

                return $linhas->mapWithKeys(fn (object $linha) => [$linha->fonte_chave => [
                    'total' => (int) $linha->total,
                    'ok' => (int) $linha->ok,
                    'falhas' => (int) $linha->total - (int) $linha->ok,
                    'tempo_mediano_s' => $linha->mediana !== null ? round($linha->mediana / 1000, 3) : null,
                ]])->all();
            });
        } catch (QueryException $e) {
            if ((string) $e->getCode() !== '57014') {
                throw $e;
            }

            return null;
        }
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

    /** As 3 APIs de matrícula, na ordem da cadeia: achar o imóvel → ler → certidão com fé pública. */
    public const SERVICOS_MATRICULA = [
        'pesquisa_previa_bens' => 'Pesquisa prévia',
        'registradores_matricula' => 'Visualização',
        'registradores_certidao' => 'Inteiro teor',
    ];

    /** Rótulo da linha de pedido sem UF gravada — fica no fim, nunca some da conta. */
    public const SEM_UF = '-';

    /**
     * Tempo de entrega das matrículas POR UF (2026-11-13): "quanto demora no estado X?" é a pergunta
     * que todo cliente faz. Histórico inteiro, não o período da tela: a amostra por UF é pequena e
     * a data da última entrega já diz se o número está velho. O inteiro teor também sai em minutos
     * ÚTEIS, porque o cartório promete "4 horas úteis" e o relógio corrido de um pedido de sexta
     * parece atraso.
     *
     * Serviço com menos de `$minAmostra` entregas na UF vem `null` (a futura doc pública corta aí).
     *
     * @return list<array{uf: string, total: int, servicos: array<string, ?array{entregues: int, mediana_s: int, p90_s: int, ultimo_em: CarbonImmutable, mediana_uteis_min: ?int}>}>
     */
    public function matriculasPorUf(int $minAmostra = 1): array
    {
        $certidoes = DB::select("
            SELECT tipo AS servico, alvo_contexto->>'uf' AS uf, solicitado_em AS inicio, concluido_em AS fim
            FROM certidao_pedidos
            WHERE tipo IN (?, ?) AND estado IN (?, ?)
              AND solicitado_em IS NOT NULL AND concluido_em >= solicitado_em
        ", ['registradores_matricula', 'registradores_certidao', CertidaoPedido::DISPONIVEL, CertidaoPedido::BAIXADA]);

        $pesquisas = DB::select("
            SELECT 'pesquisa_previa_bens' AS servico, uf, enfileirado_em AS inicio, respondido_em AS fim
            FROM pesquisa_previa_pedidos
            WHERE estado IN (?, ?) AND enfileirado_em IS NOT NULL AND respondido_em >= enfileirado_em
        ", [PesquisaPreviaPedido::RESPONDIDO, PesquisaPreviaPedido::VAZIO]);

        // Colunas naive gravadas em UTC (convenção da casa) — parse explícito em UTC.
        $grupos = [];
        foreach (array_merge($certidoes, $pesquisas) as $l) {
            // Só sigla de duas letras vira linha própria; dado sujo ("Mato Grosso") cai em SEM_UF.
            $uf = strtoupper(trim((string) $l->uf));
            $grupos[preg_match('/^[A-Z]{2}$/', $uf) === 1 ? $uf : self::SEM_UF][$l->servico][] = [
                CarbonImmutable::parse($l->inicio, 'UTC'),
                CarbonImmutable::parse($l->fim, 'UTC'),
            ];
        }

        $expediente = ExpedienteCartorio::de((array) config('consultas.registradores.expediente', []));

        $linhas = [];
        foreach ($grupos as $uf => $porServico) {
            $servicos = [];
            $total = 0;
            foreach (array_keys(self::SERVICOS_MATRICULA) as $servico) {
                $pedidos = $porServico[$servico] ?? [];
                $total += count($pedidos);
                if ($pedidos === [] || count($pedidos) < $minAmostra) {
                    $servicos[$servico] = null;

                    continue;
                }

                $segundos = array_map(fn (array $p) => $p[1]->getTimestamp() - $p[0]->getTimestamp(), $pedidos);
                sort($segundos);
                $uteis = null;
                if ($servico === 'registradores_certidao') {
                    $minutos = array_map(fn (array $p) => $expediente->minutosUteisEntre($p[0], $p[1]), $pedidos);
                    sort($minutos);
                    $uteis = (int) round($this->percentil($minutos, 0.5));
                }

                $servicos[$servico] = [
                    'entregues' => count($pedidos),
                    'mediana_s' => (int) round($this->percentil($segundos, 0.5)),
                    'p90_s' => (int) round($this->percentil($segundos, 0.9)),
                    'ultimo_em' => max(array_column($pedidos, 1)),
                    'mediana_uteis_min' => $uteis,
                ];
            }
            $linhas[] = ['uf' => (string) $uf, 'total' => $total, 'servicos' => $servicos];
        }

        usort($linhas, fn ($a, $b) => [$a['uf'] === self::SEM_UF, -$a['total'], $a['uf']]
            <=> [$b['uf'] === self::SEM_UF, -$b['total'], $b['uf']]);

        return $linhas;
    }

    /** Interpolação linear, a mesma do `percentile_cont` do Postgres. Recebe a lista já ordenada. */
    private function percentil(array $ordenados, float $p): float
    {
        $pos = $p * (count($ordenados) - 1);
        $baixo = (int) floor($pos);
        $alto = (int) ceil($pos);

        return $ordenados[$baixo] + ($ordenados[$alto] - $ordenados[$baixo]) * ($pos - $baixo);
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
