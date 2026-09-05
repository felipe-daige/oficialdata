<?php

namespace App\Services\Provedores;

use App\Services\Advocacia\CatalogoFontesAvulsas;
use Illuminate\Support\Facades\DB;

/**
 * Margem REAL por fonte: o que o cliente pagou menos o que o fornecedor cobrou de nós.
 *
 * 🔴 Até aqui a margem só existia como INTENÇÃO na tabela de preço — ninguém tinha medido. E os
 * dois lados podem divergir: o preço de venda é fixado uma vez, enquanto o custo varia por chamada
 * (emolumento por município), por tentativa (retry faturado que não entregou) e por erro pago
 * (606/607/619/620 cobram sem servir ao cliente).
 *
 * **Como a receita é atribuída, e por que o rateio é declarado:**
 * `credit_transactions` registra o débito do lote INTEIRO e não preenche `source_id` para
 * `consulta_lote`, então a receita não vem de lá. Ela vem de `consulta_lotes.creditos_cobrados`:
 *
 * - lote de fonte ÚNICA → atribuição EXATA;
 * - lote com várias fontes → rateio proporcional ao preço de tabela de cada uma, normalizado para
 *   somar exatamente o que foi cobrado.
 *
 * O rateio é aproximação, e a tela diz isso: `lotes_rateados` volta em cada linha para que ninguém
 * tome uma margem estimada por medição. Atribuir o lote inteiro à primeira fonte seria pior — daria
 * a UMA fonte todo o lucro e a outra pareceria prejuízo puro.
 */
class MargemFonteService
{
    public function __construct(private CatalogoFontesAvulsas $catalogo) {}

    /**
     * @return list<array{
     *   fonte: string, rotulo: string, chamadas: int, custo: float, custo_medido: bool,
     *   receita: float, margem: ?float, margem_pct: ?float, lotes_rateados: int
     * }>
     */
    public function porFonte(\DateTimeInterface $de, \DateTimeInterface $ate): array
    {
        $custos = $this->custoPorFonte($de, $ate);
        $receitas = $this->receitaPorFonte($de, $ate);

        // União das duas pontas: fonte que custou e não rendeu é o achado mais valioso da tela, e
        // sumiria num INNER JOIN mental. Fonte que rendeu sem custo também aparece — é o caso da
        // fonte grátis (minhareceita) e de dado servido do cache.
        $chaves = array_unique(array_merge(array_keys($custos), array_keys($receitas)));

        $linhas = [];
        foreach ($chaves as $chave) {
            $custo = round($custos[$chave]['custo'] ?? 0, 2);
            $receita = round($receitas[$chave]['receita'] ?? 0, 2);
            $margem = round($receita - $custo, 2);

            $chamadas = (int) ($custos[$chave]['chamadas'] ?? 0);

            // 🔴 Custo ZERO não é custo BARATO — quase sempre é custo que ainda não foi medido.
            // O ledger só começou a gravar em 2026-08-22, e uma venda anterior a isso tem receita
            // conhecida e custo ausente. Publicar isso como "margem de 100%" seria a tela mentindo
            // no número que mais importa: alguém decidiria preço achando que a fonte é lucro puro.
            // Enquanto não houver uma chamada registrada, a margem é NULA e a tela diz "não medido".
            $medido = $chamadas > 0;

            $linhas[] = [
                'fonte' => $chave,
                'rotulo' => $this->rotuloDe($chave),
                'chamadas' => $chamadas,
                'custo' => $custo,
                'custo_medido' => $medido,
                'receita' => $receita,
                'margem' => $medido ? $margem : null,
                // Percentual sobre a RECEITA (margem bruta), não sobre o custo. Sem receita não há
                // percentual: dividir por zero viraria "infinito%" numa tela de dinheiro.
                'margem_pct' => ($medido && $receita > 0) ? round($margem / $receita * 100, 1) : null,
                'lotes_rateados' => (int) ($receitas[$chave]['rateados'] ?? 0),
            ];
        }

        // Pior margem primeiro: a tela existe para achar o que dá prejuízo, não para elogiar o que
        // dá lucro. Linha sem custo medido vai para o FIM — ela não é boa nem má notícia, é
        // ausência de informação, e ocupar o topo esconderia o prejuízo real.
        usort($linhas, function ($a, $b) {
            if ($a['custo_medido'] !== $b['custo_medido']) {
                return $a['custo_medido'] ? -1 : 1;
            }

            return ($a['margem'] ?? 0) <=> ($b['margem'] ?? 0);
        });

        return $linhas;
    }

    /** @return array<string, array{custo: float, chamadas: int}> */
    private function custoPorFonte(\DateTimeInterface $de, \DateTimeInterface $ate): array
    {
        return DB::table('provedor_custos')
            ->selectRaw('fonte_chave, SUM(custo_reais) AS custo, COUNT(*) AS chamadas')
            ->whereBetween('created_at', [$de, $ate])
            ->whereNotNull('fonte_chave')
            ->groupBy('fonte_chave')
            ->get()
            ->keyBy('fonte_chave')
            ->map(fn ($r) => ['custo' => (float) $r->custo, 'chamadas' => (int) $r->chamadas])
            ->all();
    }

    /** @return array<string, array{receita: float, rateados: int}> */
    private function receitaPorFonte(\DateTimeInterface $de, \DateTimeInterface $ate): array
    {
        $lotes = DB::table('consulta_lotes')
            ->select('id', 'creditos_cobrados', 'fontes_selecionadas')
            ->whereBetween('created_at', [$de, $ate])
            ->where('creditos_cobrados', '>', 0)
            ->get();

        $out = [];
        foreach ($lotes as $lote) {
            $fontes = json_decode((string) $lote->fontes_selecionadas, true);
            $fontes = is_array($fontes) ? array_values(array_filter($fontes, 'is_string')) : [];
            $cobrado = (float) $lote->creditos_cobrados;

            // Lote sem fontes declaradas (plano antigo, escada por tier) não tem como ser atribuído
            // a uma fonte. Fica de fora em vez de ser espalhado por chute — o total do painel
            // mostra a receita cheia à parte.
            if ($fontes === [] || $cobrado <= 0) {
                continue;
            }

            if (count($fontes) === 1) {
                $chave = $fontes[0];
                $out[$chave]['receita'] = ($out[$chave]['receita'] ?? 0) + $cobrado;
                $out[$chave]['rateados'] = $out[$chave]['rateados'] ?? 0;

                continue;
            }

            foreach ($this->ratear($fontes, $cobrado) as $chave => $parte) {
                $out[$chave]['receita'] = ($out[$chave]['receita'] ?? 0) + $parte;
                $out[$chave]['rateados'] = ($out[$chave]['rateados'] ?? 0) + 1;
            }
        }

        return $out;
    }

    /**
     * Divide o cobrado entre as fontes, proporcional ao preço de tabela de cada uma.
     *
     * @param  list<string>  $fontes
     * @return array<string, float>
     */
    private function ratear(array $fontes, float $cobrado): array
    {
        $pesos = [];
        foreach ($fontes as $chave) {
            // `precoDe()` sem alvo devolve o PISO de vitrine em fonte de preço dinâmico. Aqui isso
            // é aceitável: o piso serve de peso relativo, e o total continua exato porque a
            // normalização abaixo distribui o valor realmente cobrado.
            $pesos[$chave] = max(0.0, $this->precoSeguro($chave));
        }

        $total = array_sum($pesos);

        // Nenhum preço conhecido: divide por igual. É o único rateio defensável sem informação —
        // e melhor do que descartar a receita, que faria toda fonte parecer prejuízo.
        if ($total <= 0) {
            $parte = round($cobrado / count($fontes), 2);

            return array_fill_keys($fontes, $parte);
        }

        return array_map(fn ($peso) => round($cobrado * $peso / $total, 2), $pesos);
    }

    private function precoSeguro(string $chave): float
    {
        try {
            return (float) $this->catalogo->precoDe($chave);
        } catch (\Throwable) {
            return 0.0;
        }
    }

    /**
     * Nome humano da fonte. `consultas.fonte_nome` é a MESMA fonte única que a vitrine e o catálogo
     * à la carte usam — um mapa próprio aqui divergiria no dia em que uma fonte fosse renomeada.
     */
    private function rotuloDe(string $chave): string
    {
        return \App\Support\NomeFonte::de($chave);
    }
}
