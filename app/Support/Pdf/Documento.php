<?php

namespace App\Support\Pdf;

use App\Support\HoraBr;
use App\Support\Reports\AnexosPdf;
use App\Support\Reports\MarcaCliente;
use Carbon\CarbonImmutable;
use Dompdf\Canvas;
use Dompdf\Dompdf;
use Dompdf\FontMetrics;
use Illuminate\Support\Facades\File;
use InvalidArgumentException;
use RuntimeException;
use Symfony\Component\Process\Process;

final class Documento
{
    /**
     * As folhas fixas têm uma página cada. Uma folha com fluxo=true ocupa uma parte própria
     * e pode crescer. Só ela precisa ser medida antes de imprimir as outras partes.
     *
     * @param  list<string>  $anexos  Caminhos absolutos autorizados pelo chamador (AnexosPdf::caminho).
     * @return string Bytes do PDF, com os anexos originais ao final, na ordem dada.
     */
    public static function render(
        string $view,
        array $dados = [],
        ?MarcaCliente $marca = null,
        array $anexos = [],
        ?int $paginasPorParte = null,
    ): string {
        $paginas = $dados['paginas'] ?? [[]];
        unset($dados['paginas']);
        $quantidade = count($paginas);
        $paginasPorParte ??= $quantidade;
        if ($quantidade === 0 || $paginasPorParte < 1) {
            throw new InvalidArgumentException('Informe pelo menos uma página por documento e por parte.');
        }

        $paginasAnexas = 0;
        foreach ($anexos as $arquivo) {
            if (! str_starts_with($arquivo, '/') || ! is_file($arquivo)) {
                throw new InvalidArgumentException('O anexo precisa ser um arquivo local com caminho absoluto.');
            }
            $contagem = AnexosPdf::paginas($arquivo);
            if (! $contagem) {
                throw new RuntimeException('Não foi possível contar as páginas de um anexo.');
            }
            $paginasAnexas += $contagem;
        }

        $dados = [
            'conteudo' => $view,
            'emitidoEm' => CarbonImmutable::instance($dados['emitidoEm'] ?? now())->setTimezone(HoraBr::FUSO),
            'marcaCliente' => $marca?->cabecalho,
            'logoOficial' => 'data:image/png;base64,'.base64_encode(File::get(public_path('binary_files/logo/oficialdata-pdf.png'))),
        ] + $dados;

        $blocos = self::blocos($paginas, $paginasPorParte);
        $dados['anexas'] = $paginasAnexas;
        $unicaParte = count($blocos) === 1;
        $proprias = 0;
        // Página em que começa cada parte marcada com 'parte' => nome, e a dos anexos: o índice e as
        // remissões ("Pág. 6") de uma folha anterior leem daqui.
        $dados['paginaDe'] = [];
        foreach ($blocos as $bloco) {
            if (isset($bloco[0]['parte'])) {
                $dados['paginaDe'][$bloco[0]['parte']] = $proprias + 1;
            }
            if (! $unicaParte && ! empty($bloco[0]['fluxo'])) {
                [, $n] = self::parte($dados, $bloco, $proprias + 1, 0, medir: true);
                $proprias += $n;
                gc_collect_cycles();
            } else {
                $proprias += count($bloco);
            }
        }
        $total = $proprias + $paginasAnexas;
        $dados['paginaDe']['anexos'] = $proprias + 1;

        if ($unicaParte && $anexos === []) {
            return self::parte($dados, $blocos[0], 1, $total, unicaParte: true)[0];
        }

        $dir = sys_get_temp_dir().'/documento-'.bin2hex(random_bytes(12));
        File::makeDirectory($dir, 0700);
        try {
            $partes = [];
            $primeira = 1;
            foreach ($blocos as $i => $bloco) {
                $arquivo = $dir.'/parte-'.$i.'.pdf';
                [$pdf, $n] = self::parte($dados, $bloco, $primeira, $total, unicaParte: $unicaParte);
                $primeira += $n;
                if (File::put($arquivo, $pdf) !== strlen($pdf)) {
                    throw new RuntimeException('Falha ao gravar uma parte do PDF.');
                }
                $partes[] = $arquivo;
                unset($pdf);
                gc_collect_cycles();
            }

            if ($unicaParte) {
                $total = $primeira - 1 + $paginasAnexas;
            }

            // Uma falha de junção não pode entregar um documento incompleto com total incorreto.
            $saida = $dir.'/final.pdf';
            (new Process(['pdfunite', ...$partes, ...$anexos, $saida]))->setTimeout(120)->mustRun();

            $info = (new Process(['pdfinfo', $saida]))->setTimeout(30)->mustRun();
            if (! preg_match('/^Pages:\s+(\d+)/m', $info->getOutput(), $m) || (int) $m[1] !== $total) {
                throw new RuntimeException('A quantidade de páginas mudou ao juntar as partes do PDF.');
            }

            return File::get($saida);
        } finally {
            File::deleteDirectory($dir);
        }
    }

    private static function blocos(array $paginas, int $limite): array
    {
        $blocos = [];
        $fixas = [];
        foreach ($paginas as $pagina) {
            if ($fixas && (! empty($pagina['fluxo']) || count($fixas) === $limite)) {
                $blocos[] = $fixas;
                $fixas = [];
            }
            if (! empty($pagina['fluxo'])) {
                $blocos[] = [$pagina];
            } else {
                $fixas[] = $pagina;
            }
        }
        if ($fixas !== []) {
            $blocos[] = $fixas;
        }

        return $blocos;
    }

    /** @return array{string, int} PDF (vazio na contagem) e número de páginas físicas. */
    private static function parte(
        array $dados,
        array $paginas,
        int $primeira,
        int $totalPaginas,
        bool $medir = false,
        bool $unicaParte = false,
    ): array {
        $fluxo = ! empty($paginas[0]['fluxo']);
        // Cache próprio para que o registro das cinco fontes não altere o dos relatórios anteriores.
        $cache = storage_path('fonts/pdf');
        File::ensureDirectoryExists($cache);

        try {
            $dom = new Dompdf([
                'defaultPaperSize' => 'a4',
                'dpi' => 96,
                'fontHeightRatio' => 0.9,
                'chroot' => [public_path('binary_files/fonts')],
                'fontDir' => $cache,
                'fontCache' => $cache,
                'isFontSubsettingEnabled' => true,
                'isRemoteEnabled' => false,
                'isPhpEnabled' => false,
            ]);
            $dom->loadHtml(view('pdf._pagina', compact('paginas', 'primeira', 'totalPaginas', 'fluxo') + $dados)->render(), 'UTF-8');
            $dom->render();
            $canvas = $dom->getCanvas();
            $quantidade = $canvas->get_page_count();
            if ($medir) {
                return ['', $quantidade];
            }
            if ($fluxo) {
                // Uma parte isolada já conhece a contagem real sem uma segunda renderização.
                $total = $unicaParte ? $quantidade + $dados['anexas'] : $totalPaginas;
                self::rodape($canvas, $dados, $primeira, $total);
            } elseif ($quantidade !== count($paginas)) {
                throw new RuntimeException("Conteúdo excedeu a área útil do PDF na parte iniciada na página {$primeira}.");
            }

            return [$dom->output(), $quantidade];
        } finally {
            ConfiguracaoDompdf::restaurar();
        }
    }

    /** A régua é em px a 96 dpi e o canvas usa pontos. O original do órgão nunca entra no canvas. */
    private static function rodape(Canvas $canvas, array $dados, int $primeira, int $total): void
    {
        $emissao = 'Emitido em '.$dados['emitidoEm']->format('d/m/Y \à\s H:i');
        $comMarca = $dados['marcaCliente'] !== null;
        $canvas->page_script(static function (int $n, int $paginas, Canvas $pagina, FontMetrics $fontes) use ($primeira, $total, $emissao, $comMarca) {
            $fonte = $fontes->getFont('Archivo', 'normal');
            $cor = [69 / 255, 83 / 255, 106 / 255];
            $numero = 'Página '.($primeira + $n - 1).' de '.$total;
            $pagina->line(42, 1058.5 * .75, 553.5, 1058.5 * .75, [220 / 255, 226 / 255, 234 / 255], .75);
            $pagina->text(42, 1075 * .75, $emissao, $fonte, 9, $cor);
            $pagina->text(553.5 - $fontes->getTextWidth($numero, $fonte, 9), 1075 * .75, $numero, $fonte, 9, $cor);
            if ($comMarca) {
                $logo = public_path('binary_files/logo/oficialdata-pdf.png');
                [$w, $h] = getimagesize($logo);
                $largura = 18 * $w / $h;
                $texto = $fontes->getTextWidth('Gerado por', $fonte, 9);
                $x = ($pagina->get_width() - $texto - 3 - $largura) / 2;
                $pagina->text($x, 1075 * .75, 'Gerado por', $fonte, 9, $cor);
                $pagina->image($logo, $x + $texto + 3, 1069 * .75, $largura, 18);
            }
        });
    }
}
