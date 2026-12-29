<?php

namespace App\Support\Pdf;

use App\Support\HoraBr;
use App\Support\Reports\AnexosPdf;
use App\Support\Reports\MarcaCliente;
use Carbon\CarbonImmutable;
use Dompdf\Canvas;
use Dompdf\Css\Stylesheet;
use Dompdf\Dompdf;
use Dompdf\FontMetrics;
use Dompdf\Frame;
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
     * Uma folha pode trazer a própria `vista` e os próprios `estilos` (um documento dentro de outro),
     * `anexos` que entram logo depois da parte dela, `rodape` no lugar de "Emitido em" e `parte`: a
     * página em que a folha começa chega às views em `$paginaDe[nome]`, já na medição final. Dentro de uma
     * folha em fluxo, o elemento com `data-parte="nome"` entra do mesmo jeito, com a página em que ele caiu.
     *
     * @param  list<string>  $anexos  Caminhos absolutos autorizados pelo chamador (AnexosPdf::caminho).
     * @param  ?string  $senha  Senha de abertura. A parte única sai cifrada pelo dompdf; o documento juntado, pelo qpdf
     *                          depois da junção, que não preserva a cifra das partes.
     * @return string Bytes do PDF, com os anexos originais ao final, na ordem dada.
     */
    public static function render(
        string $view,
        array $dados = [],
        ?MarcaCliente $marca = null,
        array $anexos = [],
        ?int $paginasPorParte = null,
        ?string $senha = null,
    ): string {
        $paginas = $dados['paginas'] ?? [[]];
        unset($dados['paginas']);
        $quantidade = count($paginas);
        $paginasPorParte ??= $quantidade;
        if ($quantidade === 0 || $paginasPorParte < 1) {
            throw new InvalidArgumentException('Informe pelo menos uma página por documento e por parte.');
        }

        $contagem = [];
        foreach ([...$anexos, ...array_merge(...array_map(static fn (array $p) => $p['anexos'] ?? [], $paginas))] as $arquivo) {
            if (! str_starts_with($arquivo, '/') || ! is_file($arquivo)) {
                throw new InvalidArgumentException('O anexo precisa ser um arquivo local com caminho absoluto.');
            }
            $contagem[$arquivo] ??= AnexosPdf::paginas($arquivo)
                ?: throw new RuntimeException('Não foi possível contar as páginas de um anexo.');
        }
        $depois = static fn (array $bloco) => array_merge(...array_map(static fn (array $p) => $p['anexos'] ?? [], $bloco));
        $somar = static fn (array $arquivos) => array_sum(array_map(static fn (string $a) => $contagem[$a], $arquivos));
        $paginasAnexas = $somar($anexos) + $somar($depois($paginas));

        $dados = [
            'conteudo' => $view,
            'emitidoEm' => CarbonImmutable::instance($dados['emitidoEm'] ?? now())->setTimezone(HoraBr::FUSO),
            'marcaCliente' => $marca?->cabecalho,
            'logoOficial' => self::logoOficial(),
        ] + $dados;

        $blocos = self::blocos($paginas, $paginasPorParte);
        $dados['anexas'] = $paginasAnexas;
        $unicaParte = count($blocos) === 1;
        // Página em que começa cada folha marcada com 'parte' => nome, e a dos anexos do fim: o índice e as
        // remissões ("Pág. 6") de uma folha anterior leem daqui.
        $dados['paginaDe'] = [];
        $inicio = 1;
        foreach ($blocos as $bloco) {
            foreach ($bloco as $j => $pagina) {
                if (isset($pagina['parte'])) {
                    $dados['paginaDe'][$pagina['parte']] = $inicio + $j;
                }
            }
            if (! $unicaParte && ! empty($bloco[0]['fluxo'])) {
                $marcas = [];
                [, $n] = self::parte($dados, $bloco, $inicio, 0, medir: true, marcas: $marcas);
                $dados['paginaDe'] += array_map(static fn (int $p) => $inicio + $p - 1, $marcas);
                $inicio += $n;
                gc_collect_cycles();
            } else {
                $inicio += count($bloco);
            }
            $inicio += $somar($depois($bloco));
        }
        $total = $inicio - 1 + $somar($anexos);
        $dados['paginaDe']['anexos'] = $inicio;

        if ($unicaParte && $paginasAnexas === 0) {
            return self::parte($dados, $blocos[0], 1, $total, unicaParte: true, senha: $senha)[0];
        }

        $dir = sys_get_temp_dir().'/documento-'.bin2hex(random_bytes(12));
        File::makeDirectory($dir, 0700);
        try {
            $partes = [];
            $primeira = 1;
            foreach ($blocos as $i => $bloco) {
                $arquivo = $dir.'/parte-'.$i.'.pdf';
                [$pdf, $n] = self::parte($dados, $bloco, $primeira, $total, unicaParte: $unicaParte);
                $primeira += $n + $somar($depois($bloco));
                if (File::put($arquivo, $pdf) !== strlen($pdf)) {
                    throw new RuntimeException('Falha ao gravar uma parte do PDF.');
                }
                array_push($partes, $arquivo, ...$depois($bloco));
                unset($pdf);
                gc_collect_cycles();
            }

            if ($unicaParte) {
                $total = $primeira - 1 + $somar($anexos);
            }

            // Uma falha de junção não pode entregar um documento incompleto com total incorreto.
            $saida = $dir.'/final.pdf';
            (new Process(['pdfunite', ...$partes, ...$anexos, $saida]))->setTimeout(120)->mustRun();

            $info = (new Process(['pdfinfo', $saida]))->setTimeout(30)->mustRun();
            if (! preg_match('/^Pages:\s+(\d+)/m', $info->getOutput(), $m) || (int) $m[1] !== $total) {
                throw new RuntimeException('A quantidade de páginas mudou ao juntar as partes do PDF.');
            }
            if ($senha !== null) {
                // Mesma regra da parte única: quem recebe abre e imprime; a senha de dono é aleatória e descartada.
                // O pdfunite deixa o /Size do trailer fora de conta: o qpdf avisa (saída 3) e grava certo.
                $cifrado = $dir.'/cifrado.pdf';
                (new Process(['qpdf', '--warning-exit-0', '--encrypt', '--user-password='.$senha, '--owner-password=dono-'.bin2hex(random_bytes(16)),
                    '--bits=256', '--print=full', '--modify=none', '--extract=n', '--', $saida, $cifrado]))->setTimeout(120)->mustRun();
                $saida = $cifrado;
            }

            return File::get($saida);
        } finally {
            File::deleteDirectory($dir);
        }
    }

    /**
     * A logo sem transparência, sobre o branco da página. O PNG com canal alfa custava ao dompdf um laço por
     * pixel em cada parte: 0,7 s de CPU por documento, mais que o resto de um comprovante de uma página.
     */
    private static function logoOficial(): string
    {
        static $uri;
        if ($uri === null) {
            $origem = imagecreatefromstring(File::get(public_path('binary_files/logo/oficialdata-pdf.png')));
            $plana = imagecreatetruecolor(imagesx($origem), imagesy($origem));
            imagefill($plana, 0, 0, imagecolorallocate($plana, 255, 255, 255));
            imagecopy($plana, $origem, 0, 0, 0, 0, imagesx($origem), imagesy($origem));
            ob_start();
            imagepng($plana, null, 9);
            $uri = 'data:image/png;base64,'.base64_encode((string) ob_get_clean());
        }

        return $uri;
    }

    private static function blocos(array $paginas, int $limite): array
    {
        $blocos = [];
        $fixas = [];
        foreach ($paginas as $pagina) {
            $outra = $fixas && ($pagina['vista'] ?? null) !== ($fixas[0]['vista'] ?? null);
            if ($fixas && (! empty($pagina['fluxo']) || count($fixas) === $limite || $outra)) {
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
        ?string $senha = null,
        array &$marcas = [],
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
            if ($fluxo) {
                $dom->setCallbacks(self::callbacks($marcas));
            }
            // Uma folha em fluxo pode vir em trechos: cada um é um DOM próprio, desenhado no mesmo canvas a partir de
            // uma página nova. Só o trecho da vez fica na memória, e o documento sai numa passada só.
            foreach ($fluxo ? ($paginas[0]['trechos'] ?? [$paginas[0]]) : [null] as $i => $trecho) {
                if ($i > 0) {
                    $inicio = $primeira + $dom->getCanvas()->get_page_count();
                    $dom->getCanvas()->new_page();
                    $dom->setCss(new Stylesheet($dom));
                    gc_collect_cycles();
                }
                $dom->loadHtml(view('pdf._pagina', [
                    'paginas' => $trecho === null ? $paginas : [$trecho],
                    'primeira' => $inicio ?? $primeira,
                ] + compact('totalPaginas', 'fluxo') + $dados)->render(), 'UTF-8');
                $dom->render();
            }
            $canvas = $dom->getCanvas();
            $quantidade = $canvas->get_page_count();
            if ($medir) {
                return ['', $quantidade];
            }
            if ($fluxo) {
                // Uma parte isolada já conhece a contagem real sem uma segunda renderização.
                $total = $unicaParte ? $quantidade + $dados['anexas'] : $totalPaginas;
                self::rodape($canvas, $dados, $primeira, $total, $paginas[0]['rodape'] ?? null);
            } elseif ($quantidade !== count($paginas)) {
                throw new RuntimeException("Conteúdo excedeu a área útil do PDF na parte iniciada na página {$primeira}.");
            }

            if ($senha !== null) {
                // A senha de dono é aleatória e descartada: quem recebe abre e imprime, sem tirar a proteção.
                $canvas->get_cpdf()->setEncryption($senha, 'dono-'.bin2hex(random_bytes(16)), ['print']);
            }

            return [$dom->output(), $quantidade];
        } finally {
            ConfiguracaoDompdf::restaurar();
        }
    }

    /**
     * Listas em fluxo:
     * - a faixa de grupo (`data-continua`) que o dompdf repete no alto da página seguinte, junto do `thead`,
     *   ganha ", Continuação" logo depois do texto. As páginas são desenhadas em ordem, então a primeira faixa
     *   de cada chave é a original e as seguintes são as cópias;
     * - a primeira página de cada elemento com `data-parte` vai para `$marcas`;
     * - o cabeçalho fixo da lista (`data-cabecalho-lista`) só aparece nas páginas que têm a lista (`data-lista`).
     *
     * @return list<array{event: string, f: \Closure}>
     */
    private static function callbacks(array &$marcas): array
    {
        $vistas = [];
        $comLista = false;
        $marcado = static fn (Frame $frame, string $atributo) => ($no = $frame->get_node()) instanceof \DOMElement && $no->hasAttribute($atributo);

        return [
            ['event' => 'begin_page_render', 'f' => static function (Frame $pagina) use (&$comLista, $marcado) {
                $pilha = [$pagina];
                $comLista = false;
                while (! $comLista && $pilha) {
                    $frame = array_pop($pilha);
                    $comLista = $marcado($frame, 'data-lista');
                    array_push($pilha, ...iterator_to_array($frame->get_children(), false));
                }
            }],
            ['event' => 'begin_frame', 'f' => static function (Frame $frame, Canvas $canvas) use (&$comLista, &$marcas, $marcado) {
                if ($marcado($frame, 'data-parte')) {
                    $marcas[$frame->get_node()->getAttribute('data-parte')] ??= $canvas->get_page_number();
                }
                if (! $comLista && $marcado($frame, 'data-cabecalho-lista')) {
                    $frame->get_style()->visibility = 'hidden';
                }
            }],
            ['event' => 'end_frame', 'f' => static function (Frame $frame, Canvas $canvas, FontMetrics $fontes) use (&$vistas, $marcado) {
                if (! $marcado($frame, 'data-continua')) {
                    return;
                }
                $chave = $frame->get_node()->getAttribute('data-continua');
                if (! isset($vistas[$chave])) {
                    $vistas[$chave] = true;

                    return;
                }
                $texto = $frame->get_first_child();
                while ($texto && ! $texto->is_text_node()) {
                    $texto = $texto->get_next_sibling();
                }
                if ($texto) {
                    $estilo = $texto->get_style();
                    [$x, $y] = $texto->get_position();
                    $x += $fontes->getTextWidth($texto->get_text(), $estilo->font_family, $estilo->font_size);
                    $canvas->text($x, $y, ', Continuação', $estilo->font_family, $estilo->font_size, $estilo->color);
                }
            }],
        ];
    }

    /** A régua é em px a 96 dpi e o canvas usa pontos. O original do órgão nunca entra no canvas. */
    private static function rodape(Canvas $canvas, array $dados, int $primeira, int $total, ?string $texto): void
    {
        $emissao = $texto ?? 'Emitido em '.$dados['emitidoEm']->format('d/m/Y \à\s H:i');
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
