<?php

namespace App\Services\Api;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Quanto tempo uma consulta REALMENTE leva — medido, nunca estimado.
 *
 * A invariante 7 do padrão manda publicar `null` onde não houve medição, e a doc escreve "não
 * medido". Isso é honesto e é inútil para quem vai integrar: o cliente precisa dimensionar timeout
 * e fila do lado dele, e "não medido" não dimensiona nada. Este serviço fecha a lacuna com o dado
 * que já existe, em vez de com um número escolhido a dedo.
 *
 * 🔴 **A medida é a que o CLIENTE sente**, não a da chamada ao provedor: do `POST` aceito até o lote
 * fechar (`created_at` → `processado_em`). É o intervalo em que ele fica perguntando pelo protocolo,
 * e inclui fila, throttle e retry — que são justamente o que faz a espera real divergir do tempo de
 * resposta da origem.
 *
 * 🔴 **Só lote de `origem = api`.** A tela dispara várias fontes num lote e fecha quando a ÚLTIMA
 * termina; misturar os dois faria a latência publicada de uma fonte rápida carregar a espera de uma
 * lenta que viajou junto.
 *
 * ⚠️ **Poucas amostras não viram percentil.** Abaixo do mínimo devolve `null` — publicar um p95
 * tirado de três execuções é inventar SLA com cara de medição, que é pior que admitir que não se
 * mediu.
 */
class LatenciaFonteService
{
    /**
     * Amostras mínimas para publicar. Vinte é o menor número em que o p95 deixa de ser "a pior das
     * poucas que eu vi": com menos, um único lote lento vira o percentil inteiro.
     */
    private const MINIMO_AMOSTRAS = 20;

    /** Janela de observação. Latência de três meses atrás não descreve a origem de hoje. */
    private const JANELA_DIAS = 30;

    /**
     * p50 e p95, em segundos, das consultas desta fonte feitas por API.
     *
     * @return array{latencia_p50_s: int|null, latencia_p95_s: int|null, amostras: int}
     */
    public function medir(string $chaveFonte): array
    {
        return $this->percentis("api:latencia:{$chaveFonte}", $chaveFonte, fn ($q) => $q
            // 🔴 O lote da API tem UMA fonte, e é por isso que o `@>` responde a pergunta
            // certa. Num lote de várias, este filtro acharia o lote pela fonte e atribuiria
            // a ela a espera da mais lenta do grupo.
            ->whereRaw('fontes_selecionadas @> ?::jsonb', [json_encode([$chaveFonte])])
            // 🔴 E a busca processual nacional É um lote de várias (todos os tribunais, 11/11/2026):
            // sem isto, a busca de dezenas de minutos virava a latência do endpoint do TJMG.
            ->whereRaw("(resultado_resumo->'busca_nacional') is null"));
    }

    /**
     * p50 e p95 de uma API multi-fonte pela marca do lote (`resultado_resumo.api_slug`). Só a busca
     * REAL: o resultado guardado (`reaproveitado_de`) fecha na hora e puxaria o percentil para zero.
     *
     * @return array{latencia_p50_s: int|null, latencia_p95_s: int|null, amostras: int}
     */
    public function medirApi(string $slug): array
    {
        return $this->percentis("api:latencia:api:{$slug}", $slug, fn ($q) => $q
            ->whereRaw("resultado_resumo->>'api_slug' = ?", [$slug])
            ->whereRaw("(resultado_resumo->'reaproveitado_de') is null"));
    }

    /**
     * @param  \Closure(\Illuminate\Database\Query\Builder): \Illuminate\Database\Query\Builder  $filtro
     * @return array{latencia_p50_s: int|null, latencia_p95_s: int|null, amostras: int}
     */
    private function percentis(string $chaveCache, string $rotulo, \Closure $filtro): array
    {
        $vazio = ['latencia_p50_s' => null, 'latencia_p95_s' => null, 'amostras' => 0];

        try {
            // Cache de 1 h: isto alimenta a página de documentação e o orçamento, que são lidos com
            // frequência, e o percentil de 30 dias não muda de minuto a minuto.
            return Cache::remember($chaveCache, 3600, function () use ($filtro, $vazio) {
                $consulta = DB::table('consulta_lotes')
                    ->selectRaw('count(*) as amostras')
                    // `percentile_cont` interpola entre as duas amostras vizinhas — o percentil
                    // "de verdade". `percentile_disc` devolveria sempre um valor observado, o que
                    // com poucas amostras faz o p95 saltar em degraus.
                    ->selectRaw('percentile_cont(0.50) within group (order by extract(epoch from (processado_em - created_at))) as p50')
                    ->selectRaw('percentile_cont(0.95) within group (order by extract(epoch from (processado_em - created_at))) as p95')
                    ->where('origem', 'api')
                    ->whereNotNull('processado_em')
                    // Guard contra duração negativa. Não deveria existir (`processado_em` é
                    // `now()` no fechamento), mas `percentile_cont` não julga o que recebe: uma
                    // linha torta — lote reprocessado, relógio fora de hora, carga manual —
                    // publicaria uma latência NEGATIVA na documentação, e ninguém revisa um
                    // número que a página gerou sozinha.
                    ->whereRaw('processado_em >= created_at')
                    ->where('created_at', '>=', now()->subDays(self::JANELA_DIAS));
                $linha = $filtro($consulta)->first();

                $amostras = (int) ($linha->amostras ?? 0);

                if ($amostras < self::MINIMO_AMOSTRAS) {
                    // ⚠️ `array_merge`, não `+`: `$vazio` já traz `amostras => 0`, e o `+` não
                    // sobrescreve chave existente — a contagem sairia sempre zero e esconderia
                    // de quem depura quantas amostras ainda faltam para a doc publicar o número.
                    return array_merge($vazio, ['amostras' => $amostras]);
                }

                return [
                    // Arredonda para CIMA: o cliente dimensiona timeout com este número, e um
                    // segundo a menos vira timeout dele numa consulta que teria respondido.
                    'latencia_p50_s' => (int) ceil((float) $linha->p50),
                    'latencia_p95_s' => (int) ceil((float) $linha->p95),
                    'amostras' => $amostras,
                ];
            });
        } catch (\Throwable $e) {
            // Documentação nunca cai por causa de telemetria. Sem medição, a página volta a dizer
            // "não medido" — que é a verdade.
            Log::warning('Falha ao medir latência da fonte (ignorada)', [
                'fonte' => $rotulo,
                'erro' => $e->getMessage(),
            ]);

            return $vazio;
        }
    }
}
