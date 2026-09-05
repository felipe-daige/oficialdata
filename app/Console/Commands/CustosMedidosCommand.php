<?php

namespace App\Console\Commands;

use App\Services\Consultas\FonteRegistry;
use Illuminate\Console\Command;

/**
 * Lê o custo REAL de cada fonte nos logs e imprime a tabela pronta para `advocacia.custo_provedor`.
 *
 * 🔴 **Não escreve o config.** O número que sai daqui vira preço de cliente no plano AO CUSTO, e
 * preço que se atualiza sozinho a partir de log é preço que ninguém revisou: uma chamada cara
 * isolada (retentativa, endpoint errado, smoke de fonte nova) remarcaria a fatura de quem paga
 * R$ 3.000/mês sem passar por revisão. O comando MEDE; a decisão continua sendo um commit.
 *
 * A fonte do número é o `header.price` que a própria InfoSimples devolve em cada resposta e que
 * `InfoSimplesProvider` já registra no log `InfoSimples consulta`. Chamada não faturada volta
 * `price: "0.0"` e é ignorada — incluí-la puxaria a média para baixo e venderia abaixo do custo.
 *
 * Agrega pelo MAIOR preço visto, não pela média: o custo do mês que vem pode ser o do pior caso, e
 * errar para cima perde margem enquanto errar para baixo vende no prejuízo.
 */
class CustosMedidosCommand extends Command
{
    protected $signature = 'advocacia:custos-medidos
                            {--min=1 : Chamadas pagas mínimas para a fonte entrar na tabela}';

    protected $description = 'Mede o custo real por fonte nos logs (header.price) e imprime o bloco de advocacia.custo_provedor';

    public function handle(FonteRegistry $registry): int
    {
        $porSlug = [];

        foreach ($this->arquivos() as $arquivo) {
            foreach ($this->linhas($arquivo) as $linha) {
                if (! str_contains($linha, 'InfoSimples consulta')) {
                    continue;
                }

                if (! preg_match('/"slug":"([^"]*)"/', $linha, $s)) {
                    continue;
                }

                if (! preg_match('/"price":"?([0-9.]+)"?/', $linha, $p)) {
                    continue;
                }

                $preco = (float) $p[1];

                // `0.0` é chamada NÃO faturada (erro na origem, cache do provedor). Não é custo
                // zero da fonte: é ausência de cobrança naquela tentativa.
                if ($preco <= 0) {
                    continue;
                }

                $slug = $s[1];
                $porSlug[$slug]['max'] = max($porSlug[$slug]['max'] ?? 0.0, $preco);
                $porSlug[$slug]['n'] = ($porSlug[$slug]['n'] ?? 0) + 1;
            }
        }

        if ($porSlug === []) {
            $this->warn('Nenhuma chamada paga encontrada nos logs retidos.');

            return self::SUCCESS;
        }

        $min = max(1, (int) $this->option('min'));
        $atual = (array) config('advocacia.custo_provedor', []);
        $linhas = [];
        $semChave = [];
        $multiEtapa = [];

        foreach ($porSlug as $slug => $dados) {
            if ($dados['n'] < $min) {
                continue;
            }

            $chave = $registry->chavePorSlug($slug, 'infosimples');

            if ($chave === null) {
                $semChave[$slug] = $dados;

                continue;
            }

            // 🔴 Fonte de MAIS DE UMA chamada não pode entrar: o `header.price` medido aqui é o de
            // UMA etapa, e ela custa pedido + N conferências (+ download). Publicar esse número
            // como custo venderia a R$ 0,26 uma certidão que consome três chamadas — o mesmo erro
            // que fez `certidao_tjsp` e companhia terem preço próprio de R$ 2,00 em vez do R$ 1,00
            // das single-call. Elas seguem no preço fixo do plano, que cobre o ciclo inteiro.
            $fonte = $registry->get($chave);

            // `FontePaginada` NÃO entra nesta lista: a consulta base é uma chamada só, e a página
            // extra tem preço próprio (`advocacia.paginacao.preco_pagina_adicional`), cobrado à
            // parte depois do usuário aceitar. Tratá-la como multi-etapa tiraria o TJSP da tabela.
            if ($fonte instanceof \App\Services\Consultas\Contracts\FonteDuasEtapas
                || $fonte instanceof \App\Services\Consultas\Contracts\FontePrecoDinamico) {
                $multiEtapa[$chave] = $dados + ['slug' => $slug];

                continue;
            }

            $linhas[$chave] = [
                'custo' => $dados['max'],
                'n' => $dados['n'],
                'slug' => $slug,
                // Fonte cujo custo medido difere do que o config afirma: é ela que remarca preço.
                'config' => $atual[$chave] ?? null,
            ];
        }

        ksort($linhas);

        $this->info('Custo medido por fonte ('.count($linhas).' fontes, '.$min.'+ chamadas pagas):');
        $this->newLine();

        $this->table(
            ['fonte', 'slug', 'chamadas', 'medido', 'no config', 'situação'],
            array_map(fn (string $chave, array $d) => [
                $chave,
                $d['slug'],
                $d['n'],
                'R$ '.number_format($d['custo'], 2, ',', '.'),
                $d['config'] === null ? '—' : 'R$ '.number_format((float) $d['config'], 2, ',', '.'),
                match (true) {
                    $d['config'] === null => 'FALTA',
                    abs((float) $d['config'] - $d['custo']) < 0.005 => 'ok',
                    default => 'DIVERGE',
                },
            ], array_keys($linhas), $linhas),
        );

        $this->newLine();
        $this->line('Bloco para config/advocacia.php → custo_provedor:');
        $this->newLine();

        foreach ($linhas as $chave => $d) {
            $this->line(sprintf(
                "        '%s' => %.2f, // %d chamada(s) paga(s)",
                $chave,
                $d['custo'],
                $d['n'],
            ));
        }

        if ($multiEtapa !== []) {
            $this->newLine();
            $this->warn('Fontes de MAIS DE UMA chamada ('.count($multiEtapa).') — ficam fora da tabela de custo:');

            foreach ($multiEtapa as $chave => $dados) {
                $this->line(sprintf('  %s — R$ %s por ETAPA em %d chamada(s)', $chave, number_format($dados['max'], 2, ',', '.'), $dados['n']));
            }
        }

        if ($semChave !== []) {
            $this->newLine();
            $this->warn('Slugs sem fonte no registry ('.count($semChave).') — não viram linha de preço:');

            foreach ($semChave as $slug => $dados) {
                $this->line(sprintf('  %s — R$ %s em %d chamada(s)', $slug, number_format($dados['max'], 2, ',', '.'), $dados['n']));
            }
        }

        return self::SUCCESS;
    }

    /** Logs retidos, do mais novo ao mais antigo. Inclui os rotacionados em .gz. */
    private function arquivos(): array
    {
        return array_merge(
            glob(storage_path('logs/*.log')) ?: [],
            glob(storage_path('logs/*.gz')) ?: [],
        );
    }

    /** @return iterable<string> */
    private function linhas(string $arquivo): iterable
    {
        // `gzopen` lê os dois formatos: em arquivo não comprimido ele se comporta como fopen, então
        // não há dois caminhos de leitura para manter.
        $handle = @gzopen($arquivo, 'rb');

        if ($handle === false) {
            return;
        }

        while (($linha = gzgets($handle)) !== false) {
            yield $linha;
        }

        gzclose($handle);
    }
}
