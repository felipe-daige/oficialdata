<?php

namespace App\Console\Commands;

use App\Services\Advocacia\CatalogoPecaComercial;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * Gera a peça comercial do catálogo de consultas — o HTML que vira o PDF mandado ao cliente.
 *
 * ## Por que para aqui, e não sai com o PDF na mão
 *
 * O PDF é impresso pelo **Google Chrome do contêiner de RPA** (`oficialdata-rpa-1`), e o Laravel
 * não tem como executá-lo: são contêineres irmãos, sem socket do Docker entre eles. O que os liga
 * é o volume `app_storage` — `storage/` aqui é `/dados` lá —, então este comando escreve o HTML
 * nesse terreno comum e imprime a linha de impressão para quem tem shell no host.
 *
 * 🔴 **Chrome, e não dompdf, e a escolha é do desenho.** Todo o resto dos relatórios sai pelo
 * dompdf, que não implementa flex, grid nem `@font-face` embutida — com ele esta peça seria a
 * mesma tabela cinza dos outros PDFs. O Chrome imprime CSS de verdade, e é o mesmo binário que já
 * imprime o Portal da Transparência em `src/portal-transparencia.js`.
 *
 * ⚠️ A impressão roda como PROCESSO À PARTE (um node avulso, `catalogo-comercial-imprimir.js`),
 * fora do servidor de RPA: não pega lane da fila (`src/fila.js`) e não disputa navegador com ONR,
 * CND Federal ou CNDT, que são chamadas pagas com janela apertada.
 *
 * 🔴 O `--print-to-pdf` do CLI ficou pelo caminho porque ele NÃO sabe numerar página: só existe o
 * `--no-pdf-header-footer`, que desliga, e nenhum jeito de ligar com conteúdo próprio. Cabeçalho e
 * rodapé exigem `page.pdf({ displayHeaderFooter })`, que só existe pelo protocolo — daí o
 * puppeteer, que já está instalado no contêiner.
 *
 * Dados: {@see CatalogoPecaComercial}. Desenho: `resources/views/reports/catalogo-comercial.blade.php`.
 */
class CatalogoPdfCommand extends Command
{
    protected $signature = 'catalogo:pdf'
        .' {--saida= : caminho do HTML (padrão: storage/app/catalogo/catalogo-consultas-AAAAMMDD.html)}'
        .' {--sem-preco : versão de prospecção, sem nenhum valor no papel}';

    protected $description = 'Monta o catálogo comercial de consultas em HTML, pronto para o Chrome imprimir em A4';

    public function handle(CatalogoPecaComercial $servico): int
    {
        $peca = $servico->montar(comPreco: ! $this->option('sem-preco'));

        if ($peca['total'] === 0) {
            $this->error('Nenhuma fonte vendável no catálogo — não há peça a gerar.');

            return self::FAILURE;
        }

        $destino = $this->destino();
        File::ensureDirectoryExists(dirname($destino));
        File::put($destino, view('reports.catalogo-comercial', ['peca' => $peca])->render());

        // O impressor viaja JUNTO do HTML, e a cada geração. Ele roda no contêiner de RPA, cuja
        // imagem não é reconstruída por causa do catálogo — copiá-lo daqui é o que garante que o
        // que imprime é a versão do repositório, e não a de um build antigo.
        File::copy(
            resource_path('views/reports/catalogo-comercial-imprimir.js'),
            dirname($destino).'/imprimir.js',
        );

        $this->linhaResumo($peca, $destino);

        return self::SUCCESS;
    }

    private function destino(): string
    {
        $saida = trim((string) $this->option('saida'));

        if ($saida !== '') {
            return str_starts_with($saida, '/') ? $saida : base_path($saida);
        }

        // A pasta vem do `CatalogoComercialArquivo`, que é quem a rota de download também consulta:
        // um caminho escrito à mão aqui e lido lá divergiria em silêncio.
        return \App\Support\CatalogoComercialArquivo::pasta()
            .'/catalogo-consultas-'.now()->format('Ymd').'.html';
    }

    /**
     * @param  array<string, mixed>  $peca
     */
    private function linhaResumo(array $peca, string $destino): void
    {
        $this->info($peca['com_preco']
            ? sprintf(
                '%d fontes em %d categorias · manchete: %d a R$ %s',
                $peca['total'],
                count($peca['grupos']),
                $peca['manchete']['total'],
                number_format($peca['manchete']['preco'], 2, ',', '.'),
            )
            : sprintf(
                '%d fontes em %d categorias · %d órgãos · sem preço',
                $peca['total'],
                count($peca['grupos']),
                $peca['orgaos'],
            ));

        $this->line('HTML: '.$destino.sprintf(' (%s)', $this->tamanho($destino)));

        // O caminho muda de nome entre os dois contêineres, e escrever o de lá é o que evita a
        // pescaria de path na hora de imprimir: `storage/` aqui é `/dados` no RPA.
        $noRpa = str_replace(storage_path(), '/dados', $destino);
        $pdf = preg_replace('/\.html$/', '.pdf', $noRpa);

        $this->newLine();
        $this->line('Imprimir (no host, fora da fila do RPA):');
        $this->line(sprintf(
            '  docker exec -e NODE_PATH=/app/node_modules oficialdata-rpa-1 \\'
            ."\n".'    node %s/imprimir.js %s %s',
            dirname($noRpa),
            $noRpa,
            $pdf,
        ));
    }

    private function tamanho(string $caminho): string
    {
        $bytes = File::size($caminho);

        return $bytes > 1048576
            ? number_format($bytes / 1048576, 1, ',', '.').' MB'
            : number_format($bytes / 1024, 0, ',', '.').' KB';
    }
}
