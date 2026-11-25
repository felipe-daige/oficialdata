<?php

namespace App\Services\Api\BuscaNacional;

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

/**
 * Certidões trabalhistas (CEAT) que a busca nacional já arquivou, prontas para entrar no fim do PDF.
 *
 * O dompdf não junta PDFs, e juntar por fora (`pdfunite`) perderia a senha que o download pode
 * aplicar. Cada página vira JPEG em tons de cinza (120 dpi, legível), que o dompdf embute sem
 * decodificar: as 65 páginas do lote 1170 dão ~9,5 MB e ~2 s. Os JPEGs moram numa pasta temporária
 * apagada ao fim da requisição; pasta esquecida por queda some na chamada seguinte.
 *
 * Certidão que sumiu do disco, não é PDF ou não converte fica de fora: o relatório nunca cai por ela.
 */
class AnexosCeatBuscaNacional
{
    public const DPI = 120;

    public const QUALIDADE = 65;

    /**
     * Teto de páginas anexadas. Cada página custa ~0,5 MB de memória no dompdf; 100 páginas mais o pior
     * caso de processos (126 MB) ficam abaixo dos 256 MB do site.
     */
    public const MAX_PAGINAS = 100;

    private const RAIZ = 'app/tmp/busca-nacional-anexos';

    /**
     * `omitidas`: certidões que ficaram de fora pelo teto de páginas (seguem no sistema).
     *
     * @return array{diretorio: ?string, certidoes: list<array{chave: string, titulo: string, resultado: ?string, paginas: list<array{caminho: string, largura: int, altura: int}>}>, omitidas?: int}
     */
    public function preparar(ConsultaLote $lote): array
    {
        $certidoes = $this->arquivadas($lote);
        if ($certidoes === []) {
            return ['diretorio' => null, 'certidoes' => []];
        }

        $this->limparEsquecidas();
        $diretorio = storage_path(self::RAIZ.'/'.Str::uuid());
        File::ensureDirectoryExists($diretorio);
        app()->terminating(fn () => File::deleteDirectory($diretorio));

        $saida = [];
        $total = 0;
        $omitidas = 0;
        foreach ($certidoes as $c) {
            if ($total >= self::MAX_PAGINAS) {
                $omitidas++;

                continue;
            }
            $paginas = $this->converter($c['arquivo'], $diretorio.'/'.$c['chave']);
            if ($paginas === []) {
                continue;
            }
            $paginas = array_map(fn (string $p) => self::medida($p), array_slice($paginas, 0, self::MAX_PAGINAS - $total));
            $total += count($paginas);
            $saida[] = ['chave' => $c['chave'], 'titulo' => $c['titulo'], 'resultado' => $c['resultado'], 'paginas' => $paginas];
        }

        return ['diretorio' => $diretorio, 'certidoes' => $saida, 'omitidas' => $omitidas];
    }

    /**
     * CEATs com arquivo no disco, por região e, na mesma região, a eletrônica antes da de processos físicos.
     *
     * @return list<array{chave: string, titulo: string, resultado: ?string, arquivo: string, ordem: array{0: int, 1: int}}>
     */
    private function arquivadas(ConsultaLote $lote): array
    {
        $disco = Storage::disk('local');
        $lista = [];
        foreach (ConsultaResultado::where('consulta_lote_id', $lote->id)->get(['resultado_dados']) as $linha) {
            foreach ((array) $linha->resultado_dados as $chave => $bloco) {
                if (! is_string($chave) || ! is_array($bloco) || preg_match('/^ceat_trt_(digital_)?nacional_trt(\d+)$/', $chave, $m) !== 1) {
                    continue;
                }
                $caminho = (string) ($bloco['comprovante_arquivo'] ?? '');
                if ($caminho === '' || str_contains($caminho, '..') || ! $disco->exists($caminho)) {
                    continue;
                }
                $arquivo = $disco->path($caminho);
                if ((string) @file_get_contents($arquivo, false, null, 0, 4) !== '%PDF') {
                    continue;
                }
                $eletronica = $m[1] !== '';
                $lista[$chave] = [
                    'chave' => $chave,
                    'titulo' => 'TRT'.$m[2].', '.($eletronica ? 'certidão eletrônica' : 'certidão de processos físicos'),
                    'resultado' => is_string($bloco['status'] ?? null) ? $bloco['status'] : null,
                    'arquivo' => $arquivo,
                    'ordem' => [(int) $m[2], $eletronica ? 0 : 1],
                ];
            }
        }
        usort($lista, fn (array $a, array $b) => $a['ordem'] <=> $b['ordem']);

        return array_values($lista);
    }

    /** @return list<string> caminhos dos JPEGs, na ordem das páginas */
    private function converter(string $pdf, string $prefixo): array
    {
        $processo = new Process(['pdftoppm', '-r', (string) self::DPI, '-gray', '-jpeg', '-jpegopt', 'quality='.self::QUALIDADE, $pdf, $prefixo]);
        $processo->setTimeout(30);

        try {
            $processo->run();
        } catch (\Throwable $e) {
            Log::warning('busca nacional: CEAT não convertida para o PDF', ['arquivo' => basename($pdf), 'erro' => $e->getMessage()]);

            return [];
        }

        if (! $processo->isSuccessful()) {
            Log::warning('busca nacional: CEAT não convertida para o PDF', ['arquivo' => basename($pdf), 'erro' => trim($processo->getErrorOutput())]);
        }

        $paginas = glob($prefixo.'-*.jpg') ?: [];
        natsort($paginas);

        return array_values($paginas);
    }

    /**
     * Tamanho de exibição (px do dompdf) que cabe na área útil da página, abaixo da legenda.
     *
     * @return array{caminho: string, largura: int, altura: int}
     */
    private static function medida(string $jpeg): array
    {
        [$w, $h] = @getimagesize($jpeg) ?: [1, 1.414];
        $escala = min(700 / max(1, $w), 850 / max(1, $h));

        return ['caminho' => $jpeg, 'largura' => (int) floor($w * $escala), 'altura' => (int) floor($h * $escala)];
    }

    private function limparEsquecidas(): void
    {
        foreach (glob(storage_path(self::RAIZ.'/*'), GLOB_ONLYDIR) ?: [] as $pasta) {
            if (@filemtime($pasta) < time() - 7200) {
                File::deleteDirectory($pasta);
            }
        }
    }
}
