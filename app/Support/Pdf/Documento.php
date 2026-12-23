<?php

namespace App\Support\Pdf;

use App\Support\HoraBr;
use App\Support\Reports\AnexosPdf;
use App\Support\Reports\MarcaCliente;
use Carbon\CarbonImmutable;
use Dompdf\Dompdf;
use Illuminate\Support\Facades\File;
use InvalidArgumentException;
use RuntimeException;
use Symfony\Component\Process\Process;

final class Documento
{
    /**
     * Cada item de $dados['paginas'] alimenta uma folha da view. Assim, a primeira parte
     * já conhece o total sem uma segunda renderização nem manter os DOMs em memória.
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

        $total = $quantidade;
        foreach ($anexos as $arquivo) {
            if (! str_starts_with($arquivo, '/') || ! is_file($arquivo)) {
                throw new InvalidArgumentException('O anexo precisa ser um arquivo local com caminho absoluto.');
            }
            $contagem = AnexosPdf::paginas($arquivo);
            if (! $contagem) {
                throw new RuntimeException('Não foi possível contar as páginas de um anexo.');
            }
            $total += $contagem;
        }

        $dados = [
            'conteudo' => $view,
            'totalPaginas' => $total,
            'emitidoEm' => CarbonImmutable::instance($dados['emitidoEm'] ?? now())->setTimezone(HoraBr::FUSO),
            'marcaCliente' => $marca?->cabecalho,
            'logoOficial' => 'data:image/png;base64,'.base64_encode(File::get(public_path('binary_files/logo/oficialdata-pdf.png'))),
        ] + $dados;

        if ($quantidade <= $paginasPorParte && $anexos === []) {
            return self::parte($dados, $paginas, 1);
        }

        $dir = sys_get_temp_dir().'/documento-'.bin2hex(random_bytes(12));
        File::makeDirectory($dir, 0700);
        try {
            $partes = [];
            for ($inicio = 0; $inicio < $quantidade; $inicio += $paginasPorParte) {
                $arquivo = $dir.'/parte-'.$inicio.'.pdf';
                $bloco = array_slice($paginas, $inicio, $paginasPorParte);
                $pdf = self::parte($dados, $bloco, $inicio + 1);
                if (File::put($arquivo, $pdf) !== strlen($pdf)) {
                    throw new RuntimeException('Falha ao gravar uma parte do PDF.');
                }
                $partes[] = $arquivo;
                unset($pdf);
                gc_collect_cycles();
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

    private static function parte(array $dados, array $paginas, int $primeira): string
    {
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
            $dom->loadHtml(view('pdf._pagina', compact('paginas', 'primeira') + $dados)->render(), 'UTF-8');
            $dom->render();
            if ($dom->getCanvas()->get_page_count() !== count($paginas)) {
                throw new RuntimeException("Conteúdo excedeu a área útil do PDF na parte iniciada na página {$primeira}.");
            }

            return $dom->output();
        } finally {
            ConfiguracaoDompdf::restaurar();
        }
    }
}
