<?php

namespace App\Services\Relatorios\Conhecer;

use App\Support\LogoMiniatura;
use App\Support\LogoPdf;
use App\Support\LogoTribunal;
use App\Support\Pdf\OrigemComprovante;
use App\Support\Reports\IconePdf;

/**
 * Os desenhos do PDF do Conhecer como imagem pronta: o dompdf não pinta degradê nem escala SVG pelo viewBox, e
 * PNG transparente custa a ele um laço por pixel. Por isso a figura sai daqui já montada sobre o branco da página.
 */
final class DesenhoConhecer
{
    /** Tela de cada figura a 1x. As fatias em public/images/relatorios têm o dobro e já vêm no lugar. */
    public const FIGURA = ['PJ' => ['pasta' => 'empresa', 'largura' => 222, 'altura' => 470, 'centro' => 119, 'passo' => 56],
        'PF' => ['pasta' => 'pessoa', 'largura' => 222, 'altura' => 431, 'centro' => 95, 'passo' => 49]];

    /** Tom => [fundo, traço]. */
    public const TONS = ['ok' => ['#dfe9ff', '#1a4fd0'], 'conferir' => ['#ffc62e', '#0e1a2b'], 'sem' => ['#41526e', '#ffffff'], 'parar' => ['#c9362a', '#ffffff']];

    private const SINAIS = [
        'ok' => '<path d="M5 12.5L9.5 17L19 7.5"/>',
        'conferir' => '<path d="M12 6.5V13M12 17V17.1"/>',
        'sem' => '<path d="M4 4L20 20M8.5 5.6A9 9 0 0 1 21 12M5.5 8.5A9 9 0 0 0 15.5 20.3"/>',
        'parar' => '<path d="M7 7L17 17M17 7L7 17"/>',
        'lupa' => '<circle cx="10.5" cy="10.5" r="6.5"/><path d="M15.5 15.5L20.5 20.5"/>',
    ];

    /** Os desenhos de public/js/estudio-familias.js; `pingo` é o ponto âmbar da marca. */
    private const CATEGORIAS = [
        'identidade' => '<rect x="3" y="5" width="18" height="14" rx="2.5"/><path d="M5.8 16c.6-2.4 4.8-2.4 5.4 0M14.5 10.5H18M14.5 14H18"/><circle pingo cx="8.5" cy="10.2" r="2"/>',
        'vinculos' => '<path d="M12 8.5v3.700M6.500 15v-1.300a1.500 1.500 0 0 1 1.500-1.500h8a1.500 1.500 0 0 1 1.500 1.500V15"/><rect x="3.500" y="15" width="6" height="6" rx="1.600"/><rect x="14.500" y="15" width="6" height="6" rx="1.600"/><circle pingo cx="12" cy="5.6" r="3"/>',
        'dividas' => '<rect x="3" y="6" width="18" height="12" rx="2.5"/><path d="M6.5 12h.1M17.5 12h.1"/><circle pingo cx="12" cy="12" r="2.5"/>',
        'processos' => '<path d="M12 7.5V20M8 20h8M5 9.5h14M5 9.5L2.5 15h5ZM19 9.5L16.5 15h5Z"/><circle pingo cx="12" cy="5" r="2.3"/>',
        'trabalhista' => '<path d="M11 21H7a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h7l5 5v3M14 3v5h5M8.5 12h4M8.5 16h2"/><circle pingo cx="16.8" cy="17" r="3"/>',
        'integridade' => '<path d="M12 3l8 3v6c0 4.8-3.3 7.5-8 9c-4.7-1.5-8-4.2-8-9V6ZM12 11.6v4.6"/><circle pingo cx="12" cy="8.5" r="1.35"/>',
    ];

    /**
     * A figura fatiada, uma parte por pergunta, já sobre o branco.
     *
     * @param  list<string>  $tons  o tom das seis partes, de cima para baixo
     */
    public static function figura(string $tipoPessoa, array $tons): string
    {
        ['pasta' => $pasta, 'largura' => $w, 'altura' => $h, 'passo' => $passo] = self::FIGURA[$tipoPessoa];
        $tela = imagecreatetruecolor($w * 2, $h * 2);
        imagefill($tela, 0, 0, imagecolorallocate($tela, 255, 255, 255));
        $por = function (string $nome, int $descer = 0) use ($tela, $pasta, $w, $h) {
            $fatia = imagecreatefrompng(public_path("images/relatorios/{$pasta}/{$nome}.png"));
            imagepalettetotruecolor($fatia);
            imagecopy($tela, $fatia, 0, $descer, 0, 0, $w * 2, $h * 2 - $descer);
        };
        $por('chao');
        $partes = $pasta === 'empresa' ? ['topo', 'andar', 'andar', 'andar', 'andar', 'terreo'] : array_keys(self::CATEGORIAS);
        foreach (array_reverse($tons, true) as $i => $tom) {
            // Os quatro andares do meio são o mesmo desenho, descido.
            $por($partes[$i].'-'.$tom, $partes[$i] === 'andar' ? ($i - 1) * $passo * 2 : 0);
        }
        ob_start();
        imagepng($tela, null, 6);

        return 'data:image/png;base64,'.base64_encode((string) ob_get_clean());
    }

    /** O sinal do tom numa bola; "parar" é o octógono da placa. */
    public static function bola(string $tom, ?string $fundo = null, ?string $traco = null, ?string $sinal = null): string
    {
        $fundo ??= self::TONS[$tom][0];
        $forma = $tom === 'parar' ? '<path d="M11.7 0H28.3L40 11.7V28.3L28.3 40H11.7L0 28.3V11.7Z" fill="'.$fundo.'"/>' : '<circle cx="20" cy="20" r="20" fill="'.$fundo.'"/>';

        return self::svg(40, 40, $forma.self::traco(self::SINAIS[$sinal ?? $tom], $traco ?? self::TONS[$tom][1], 8, 8, '2.4'));
    }

    /** Só o sinal, para etiqueta e célula. */
    public static function sinal(string $tom, string $cor): string
    {
        return self::svg(24, 24, self::traco(self::SINAIS[$tom], $cor, 0, 0, $tom === 'conferir' ? '4' : '2.6'));
    }

    public static function categoria(string $parte): string
    {
        return self::svg(40, 42, '<rect x="0" y="4" width="40" height="38" rx="11" ry="11" fill="#143a9c"/><rect x="0" y="0" width="40" height="38" rx="11" ry="11" fill="#3468e6"/>'
            .self::traco(self::CATEGORIAS[$parte] ?? self::CATEGORIAS['trabalhista'], '#ffffff', 8, 7, '2'));
    }

    /** Ligações tracejadas da cadeia. @param  list<array{0: float, 1: float, 2: float, 3: float}>  $linhas */
    public static function ligacoes(int $largura, int $altura, array $linhas): string
    {
        return self::svg($largura, $altura, implode('', array_map(fn (array $l) => vsprintf(
            '<path d="M%.1F %.1FL%.1F %.1F" fill="none" stroke="#2f62b5" stroke-width="2" stroke-dasharray="6 5"/>', $l), $linhas)));
    }

    /** Marca da fonte: a do órgão, a bandeira das listas sem marca local ou um desenho nosso. */
    public static function logo(string $chave): string
    {
        return match ($chave) {
            'ue_sancoes' => self::svg(48, 32, '<rect x="0" y="0" width="48" height="32" fill="#003399"/>'.implode('', array_map(
                fn (int $i) => sprintf('<circle cx="%.1F" cy="%.1F" r="1.7" fill="#ffcc00"/>', 24 + 10 * sin($i * M_PI / 6), 16 - 10 * cos($i * M_PI / 6)), range(0, 11)))),
            'uk_sancoes' => self::svg(48, 32, '<rect x="0" y="0" width="48" height="32" fill="#012169"/><path d="M0 0L48 32M48 0L0 32" stroke="#ffffff" stroke-width="6" fill="none"/>'
                .'<path d="M0 0L48 32M48 0L0 32" stroke="#c8102e" stroke-width="2.4" fill="none"/><path d="M24 0V32M0 16H48" stroke="#ffffff" stroke-width="10" fill="none"/>'
                .'<path d="M24 0V32M0 16H48" stroke="#c8102e" stroke-width="6" fill="none"/>'),
            'pep_cgu' => self::svg(24, 24, self::traco('<path d="M3 9L12 4L21 9ZM5 12V18M9.7 12V18M14.3 12V18M19 12V18M3 20.5H21"/>', '#1a4fd0', 0, 0, '2')),
            // O símbolo do CJF não tem miniatura de PDF; a Justiça Federal tem.
            default => (str_contains($chave, 'trf') && ! preg_match('/trf[56]/', $chave) ? LogoPdf::doArquivo('images/orgaos/justica-federal.png') : null)
                ?? OrigemComprovante::identificar($chave, OrigemComprovante::comercial($chave))['logo']
                ?? self::svg(24, 24, self::traco('<path d="M7 3H14L19 8V21H7ZM14 3V8H19"/>', '#1a4fd0', 0, 0, '2')),
        };
    }

    /** O endereço da mesma marca, para a tela pedir a imagem só quando ela aparece. Sem arquivo, o desenho de `logo`. */
    public static function endereco(string $chave): string
    {
        $codigo = config("orgaos.por_fonte.{$chave}");
        $arquivo = match (true) {
            in_array($chave, ['ue_sancoes', 'uk_sancoes', 'pep_cgu'], true) || OrigemComprovante::comercial($chave) => null,
            str_contains($chave, 'trf') && ! preg_match('/trf[56]/', $chave) => 'images/orgaos/pdf/justica-federal.jpg',
            default => (is_string($codigo) ? config("orgaos.marcas.{$codigo}.logo") : null) ?? LogoTribunal::para(null, $chave)['logo'] ?? null,
        };

        return $arquivo !== null && is_file(public_path($arquivo)) ? '/'.LogoMiniatura::caminho($arquivo) : self::logo($chave);
    }

    /** Quantas linhas o texto ocupa na largura, medido na letra do PDF. */
    public static function linhas(string $texto, float $largura, float $px, string $peso = 'Regular'): int
    {
        return count(self::quebrar($texto, $largura, $px, $peso));
    }

    /** O texto no espaço dado; o que passa vira reticências. */
    public static function cabe(string $texto, float $largura, float $px, string $peso = 'Regular', int $linhas = 1): string
    {
        $quebrado = self::quebrar($texto, $largura, $px, $peso);
        if (count($quebrado) <= $linhas) {
            return $texto;
        }
        $ultima = $quebrado[$linhas - 1].' '.$quebrado[$linhas];
        while ($ultima !== '' && self::largura($ultima.'…', $px, $peso) > $largura) {
            $ultima = mb_substr($ultima, 0, -1);
        }

        return implode(' ', [...array_slice($quebrado, 0, $linhas - 1), rtrim($ultima, ' ,.').'…']);
    }

    /** @return list<string> */
    private static function quebrar(string $texto, float $largura, float $px, string $peso): array
    {
        $linhas = [''];
        foreach (preg_split('/\s+/u', trim($texto)) ?: [] as $palavra) {
            // Palavra maior que a linha é partida aqui: o dompdf não a partiria e ela sairia da página.
            while (self::largura($palavra, $px, $peso) > $largura) {
                $n = mb_strlen($palavra);
                while ($n > 1 && self::largura(mb_substr($palavra, 0, $n), $px, $peso) > $largura) {
                    $n--;
                }
                array_splice($linhas, end($linhas) === '' ? -1 : count($linhas), 1, [mb_substr($palavra, 0, $n), '']);
                $palavra = mb_substr($palavra, $n);
            }
            $i = array_key_last($linhas);
            if ($linhas[$i] === '' || self::largura($linhas[$i].' '.$palavra, $px, $peso) <= $largura) {
                $linhas[$i] = trim($linhas[$i].' '.$palavra);
            } else {
                $linhas[] = $palavra;
            }
        }

        return $linhas;
    }

    public static function largura(string $texto, float $px, string $peso): float
    {
        // Medido em corpo grande e reduzido: em corpo pequeno a GD arredonda cada letra. Folga de 2%.
        $caixa = imagettfbbox(75, 0, public_path("binary_files/fonts/Archivo-{$peso}.ttf"), $texto);

        return ($caixa[2] - $caixa[0]) / 100 * $px * 1.02;
    }

    /** Os arcos viram curvas: o desenhista do dompdf perde o ponto depois de um arco. */
    private static function traco(string $desenho, string $cor, int $x, int $y, string $espessura): string
    {
        $desenho = (string) preg_replace_callback('/ d="([^"]+)"/', fn ($m) => ' d="'.IconePdf::semArco($m[1]).'"', $desenho);

        return '<g transform="translate('.$x.' '.$y.')" fill="none" stroke="'.$cor.'" stroke-width="'.$espessura.'" stroke-linecap="round" stroke-linejoin="round">'
            .str_replace(' pingo ', ' fill="#ffc62e" stroke="none" ', $desenho).'</g>';
    }

    private static function svg(int $largura, int $altura, string $desenho): string
    {
        return 'data:image/svg+xml;base64,'.base64_encode('<?xml version="1.0" encoding="UTF-8"?><svg xmlns="http://www.w3.org/2000/svg" width="'.$largura.'" height="'.$altura
            .'" viewBox="0 0 '.$largura.' '.$altura.'">'.$desenho.'</svg>');
    }
}
