<?php

namespace App\Support\Reports;

use App\Support\PdfReport;

/**
 * PDFs em formato de parecer, com capa opcional e cabeçalho/rodapé corridos.
 * Relatórios vendáveis usam comCapa=false; outros exports preservam a capa por padrão.
 *
 * Não estende `reports.layout`: a capa sangra até a borda do papel (`@page :first` sem margem) e o
 * cabeçalho/rodapé só começam na página 2, coisas que o layout compartilhado não faz.
 *
 * 🔴 Três armadilhas do dompdf 3.1 medidas na construção:
 * - `background: <cor> url('data:...')` no SHORTHAND quebra o parser de CSS e descarta em
 *   silêncio TODAS as regras seguintes. Imagem de fundo vai em `background-image` separado.
 * - O dompdf só conhece normal/bold por família. Peso intermediário vira família própria
 *   (`InterSemi`, `InterXB`) com os dois pesos apontando para o mesmo arquivo — senão um `<b>`
 *   dentro dela cai em Times-Bold.
 * - `position:fixed` só repete em toda página se for filho DIRETO do `<body>`; dentro de outro
 *   bloco aparece numa página só.
 */
final class ParecerPdf
{
    /** Navy e linha da grade da marca (amostrados do OG `oficialdata-consulte-monitore-og.png`). */
    public const NAVY = '#061122';

    public const AMBAR = '#f8d85a';

    private const FONTES = [
        'Inter' => ['normal' => 'Inter-Regular.ttf', 'bold' => 'Inter-Bold.ttf'],
        'InterSemi' => ['normal' => 'Inter-SemiBold.ttf', 'bold' => 'Inter-SemiBold.ttf'],
        'InterXB' => ['normal' => 'Inter-ExtraBold.ttf', 'bold' => 'Inter-ExtraBold.ttf'],
    ];

    /**
     * Renderiza, numera as páginas do miolo e devolve os bytes.
     *
     * O total de páginas só existe depois do render, por isso a numeração é desenhada pelo
     * `page_script` e não pelo HTML (o `counter(pages)` deste build resolve 0).
     */
    public static function render(string $view, array $dados, int $paginasAnexas = 0): string
    {
        // Fontes, chroot e cache da Inter: `PdfReport::comFontes`.
        $pdf = PdfReport::render($view, $dados);
        $pdf->render();

        $comCapa = $dados['comCapa'] ?? true;

        // `$paginasAnexas`: originais juntados depois (AnexosPdf) entram no total do "N / total".
        $pdf->getDomPDF()->getCanvas()->page_script(function (int $pagina, int $total, $canvas, $metricas) use ($paginasAnexas, $comCapa) {
            if ($pagina === 1 && $comCapa) {
                return; // capa
            }
            $fonte = $metricas->getFont('Inter');
            $texto = $pagina.' / '.($total + $paginasAnexas);
            $tamanho = 9;
            $largura = $metricas->getTextWidth($texto, $fonte, $tamanho);
            // Alinhado à margem direita do miolo (20mm = 56,7pt) e à linha do rodapé fixo.
            $canvas->text(595.28 - 56.7 - $largura, 842 - 40, $texto, $fonte, $tamanho, [0.42, 0.46, 0.53]);
        });

        return $pdf->output();
    }

    /** As @font-face da Inter, por caminho local (o dompdf roda com `isRemoteEnabled` desligado). */
    public static function fontesCss(): string
    {
        $dir = public_path('binary_files/fonts/');
        $css = '';
        foreach (self::FONTES as $familia => $pesos) {
            foreach ($pesos as $peso => $arquivo) {
                $css .= "@font-face{font-family:'{$familia}';src:url('{$dir}{$arquivo}') format('truetype');font-weight:{$peso};font-style:normal}\n";
            }
        }

        return $css;
    }

    /** Fundo da capa escura (aprovada na proposta do Filipe, 16/12/2026; em todo PDF desde 18/12). */
    public const CAPA = '#0b1730';

    /**
     * Símbolo OD branco a 8% de opacidade, para a marca d'água da capa escura. O dompdf não tem
     * `opacity` confiável, então a transparência vai no próprio PNG. Gerado do símbolo branco da
     * marca (`binary_files/logo`), uma vez por processo.
     */
    public static function marcaDaguaDataUri(): string
    {
        static $uri = null;
        if ($uri !== null) {
            return $uri;
        }

        $origem = @imagecreatefrompng(public_path('binary_files/logo/oficialdata-symbol-white.png'));
        if ($origem === false) {
            return $uri = '';
        }
        $lado = 384;
        $img = imagecreatetruecolor($lado, $lado);
        imagealphablending($img, false);
        imagesavealpha($img, true);
        imagefill($img, 0, 0, imagecolorallocatealpha($img, 255, 255, 255, 127));
        imagecopyresampled($img, $origem, 0, 0, 0, 0, $lado, $lado, imagesx($origem), imagesy($origem));
        for ($x = 0; $x < $lado; $x++) {
            for ($y = 0; $y < $lado; $y++) {
                $alfa = (imagecolorat($img, $x, $y) >> 24) & 0x7F;
                if ($alfa < 127) {
                    imagesetpixel($img, $x, $y, imagecolorallocatealpha($img, 255, 255, 255, 127 - (int) round((127 - $alfa) * 0.08)));
                }
            }
        }
        ob_start();
        imagepng($img);
        $png = (string) ob_get_clean();
        imagedestroy($img);
        imagedestroy($origem);

        return $uri = 'data:image/png;base64,'.base64_encode($png);
    }

    /** Ladrilho da grade de planta da marca: 24px navy com uma linha de 1px no topo e à esquerda. */
    public static function gradeDataUri(): string
    {
        static $uri = null;
        if ($uri !== null) {
            return $uri;
        }

        $lado = 24;
        $img = imagecreatetruecolor($lado, $lado);
        imagefill($img, 0, 0, imagecolorallocate($img, 0x06, 0x11, 0x22));
        $linha = imagecolorallocate($img, 0x0E, 0x27, 0x42);
        imageline($img, 0, 0, $lado - 1, 0, $linha);
        imageline($img, 0, 0, 0, $lado - 1, $linha);
        ob_start();
        imagepng($img);
        $png = (string) ob_get_clean();
        imagedestroy($img);

        return $uri = 'data:image/png;base64,'.base64_encode($png);
    }
}
