<?php

namespace App\Services\Consultas\Cartorio;

use Symfony\Component\Process\Process;

/** Cópia opcional de leitura; nunca substitui o PDF original arquivado do RI Digital. */
class MatriculaCopiaLeitura
{
    public const PARAMETRO = 'remover_tarja_consulta';

    public const ERRO = 'Não foi possível identificar e remover com segurança a tarja deste PDF. O original continua disponível sem a opção remover_tarja_consulta.';

    // SHA-256 dos pixels ALFA das duas imagens públicas sobrepostas (contorno e preenchimento),
    // medidos no VM031239928. Dimensão/posição, sozinhas, nunca autorizam apagar uma imagem.
    private const MASCARAS = [
        '1a2c0bf8ce361dbe2529a4c6282b58fb370aaebc94752e619ccb39a2c9b8d888',
        '497b6eac7bd979e79904d860e7e9e28197f2dcb971effebf1c87e3691139e806',
    ];

    public static function aceitaFonte(string $fonte): bool
    {
        return in_array($fonte, ['registradores_matricula', 'registradores_matricula_direta'], true);
    }

    /** Arquivo temporário privado; quem recebe deve apagá-lo após enviar a resposta. */
    public function gerar(string $original): ?string
    {
        if (! is_file($original) || filesize($original) > 64 * 1024 * 1024) {
            return null;
        }

        $bytes = file_get_contents($original);
        if (! str_starts_with($bytes, '%PDF-') || preg_match('#/ByteRange\s*\[#', $bytes)) {
            return null;
        }
        unset($bytes);

        $tmp = tempnam(sys_get_temp_dir(), 'matricula-leitura-');
        if ($tmp === false) {
            return null;
        }

        $manter = false;
        try {
            // A origem usa AES-256 com senha de abertura vazia. O Poppler já instalado lê esse
            // documento; Cairo normaliza seus objetos sem rasterizar a página inteira.
            $processo = new Process(['pdftocairo', '-pdf', $original, $tmp]);
            $processo->setTimeout(45)->run();
            clearstatcache(true, $tmp);
            if (! $processo->isSuccessful() || filesize($tmp) > 32 * 1024 * 1024) {
                return null;
            }

            $pdf = file_get_contents($tmp);
            $copia = $this->semTarja($pdf);
            if ($copia === null || file_put_contents($tmp, $copia) !== strlen($copia)) {
                return null;
            }
            chmod($tmp, 0600);
            $manter = true;

            return $tmp;
        } catch (\Throwable $e) {
            report($e);

            return null;
        } finally {
            if (! $manter && is_file($tmp)) {
                unlink($tmp);
            }
        }
    }

    /**
     * Só aceita a saída do Cairo e as duas máscaras conhecidas. Substitui os XObjects
     * da tarja por Forms vazios. Conteúdo do registro, ONR, CNM e rodapé não são selecionados.
     */
    private function semTarja(string $pdf): ?string
    {
        if (! preg_match('#startxref\s+(\d+)\s+%%EOF\s*$#', $pdf, $fim)) {
            return null;
        }
        $xref = (int) $fim[1];
        $tabela = substr($pdf, $xref);
        $indice = $this->indice($tabela);
        if ($indice === null) {
            return null;
        }
        [$offsets, $total, $trailer] = $indice;
        if (! preg_match('#/Root\s+(\d+\s+0\s+R)\b#', $trailer, $raiz)) {
            return null;
        }

        $objetos = [];
        // O próprio objeto XRef fica em $xref e não é conteúdo do documento.
        $offsets = array_filter($offsets, fn ($offset) => $offset < $xref);
        asort($offsets);
        $ids = array_keys($offsets);
        foreach ($ids as $i => $id) {
            $inicio = $offsets[$id];
            $proximo = isset($ids[$i + 1]) ? $offsets[$ids[$i + 1]] : $xref;
            if ($inicio < 0 || $proximo <= $inicio || $proximo > $xref) {
                return null;
            }
            $objeto = substr($pdf, $inicio, $proximo - $inicio);
            $objeto = rtrim($objeto);
            if (! preg_match('#^'.$id.' 0 obj\s*#', $objeto, $cabecalho) || ! str_ends_with($objeto, 'endobj')) {
                return null;
            }
            $objetos[$id] = substr($objeto, strlen($cabecalho[0]), -6);
        }

        $trocas = [];
        $achadas = [];
        foreach ($objetos as $id => $corpo) {
            $dict = strstr($corpo, 'stream', true) ?: $corpo;
            if (! preg_match('#/Subtype\s*/Image\b#', $dict)
                || ! preg_match('#/Width\s+800\b#', $dict)
                || ! preg_match('#/Height\s+200\b#', $dict)
                || ! preg_match('#/SMask\s+(\d+)\s+0\s+R#', $dict, $mascara)) {
                continue;
            }
            $pixels = $this->pixelsMascara($objetos, (int) $mascara[1]);
            $hash = $pixels === null ? '' : hash('sha256', $pixels);
            if (! in_array($hash, self::MASCARAS, true)) {
                continue;
            }
            $achadas[$hash] = true;
            $trocas[$id] = "<< /Type /XObject /Subtype /Form /BBox [0 0 1 1] /Resources << >> /Length 0 >>\nstream\n\nendstream";
        }
        if (count($achadas) !== count(self::MASCARAS)) {
            return null;
        }

        // Atualização incremental: nenhuma outra imagem, stream ou posição é reescrita.
        $saida = $pdf."\n";
        $novosOffsets = [];
        ksort($trocas);
        foreach ($trocas as $id => $corpo) {
            $novosOffsets[$id] = strlen($saida);
            $saida .= "{$id} 0 obj\n{$corpo}\nendobj\n";
        }
        $novoXref = strlen($saida);
        $saida .= "xref\n";
        foreach ($novosOffsets as $id => $offset) {
            $saida .= "{$id} 1\n".sprintf('%010d 00000 n ', $offset)."\n";
        }
        $info = preg_match('#/Info\s+(\d+\s+0\s+R)\b#', $trailer, $meta) ? ' /Info '.$meta[1] : '';
        $saida .= 'trailer'."\n<< /Size {$total} /Root {$raiz[1]}{$info} /Prev {$xref} >>\nstartxref\n{$novoXref}\n%%EOF\n";

        return $saida;
    }

    /** Tabela clássica ou stream XRef do Cairo; só imagens/streams diretos podem ser alterados. */
    private function indice(string $tabela): ?array
    {
        $offsets = [];
        if (preg_match('#^xref\s+0 (\d+)\s*\n(.*?)trailer\s*(<<.*?>>)\s*startxref#s', $tabela, $p)) {
            $entradas = preg_split('/\r?\n/', trim($p[2]));
            if (count($entradas) !== (int) $p[1]) {
                return null;
            }
            foreach ($entradas as $id => $entrada) {
                if (! preg_match('/^(\d{10}) (\d{5}) ([nf])\s*$/', $entrada, $item)) {
                    return null;
                }
                if ($item[3] === 'n') {
                    if ($item[2] !== '00000') {
                        return null;
                    }
                    $offsets[$id] = (int) $item[1];
                }
            }

            return [$offsets, (int) $p[1], $p[3]];
        }
        if (! preg_match('#^\d+ 0 obj\s*(<<.*?>>)\s*stream\r?\n#s', $tabela, $p)
            || ! preg_match('#/Type\s*/XRef\b#', $p[1])
            || ! preg_match('#/Size\s+(\d+)\b#', $p[1], $size)
            || ! preg_match('#/W\s*\[\s*(\d+)\s+(\d+)\s+(\d+)\s*\]#', $p[1], $w)
            || ! preg_match('#/Length\s+(\d+)\b#', $p[1], $length)
            || str_contains($p[1], '/Index') || str_contains($p[1], '/DecodeParms')) {
            return null;
        }
        $larguras = array_map('intval', array_slice($w, 1));
        if (min($larguras) < 1 || max($larguras) > 4 || (int) $size[1] > 100000) {
            return null;
        }
        $bytes = @gzuncompress(substr($tabela, strlen($p[0]), (int) $length[1]), 1200000);
        $passo = array_sum($larguras);
        if (! is_string($bytes) || strlen($bytes) !== (int) $size[1] * $passo) {
            return null;
        }
        $pos = 0;
        for ($id = 0; $id < (int) $size[1]; $id++) {
            $campos = [];
            foreach ($larguras as $largura) {
                $valor = 0;
                for ($j = 0; $j < $largura; $j++) {
                    $valor = ($valor << 8) | ord($bytes[$pos++]);
                }
                $campos[] = $valor;
            }
            if ($campos[0] === 1 && $campos[2] === 0) {
                $offsets[$id] = $campos[1];
            } elseif (! in_array($campos[0], [0, 2], true)) {
                return null;
            }
        }

        return [$offsets, (int) $size[1], $p[1]];
    }

    /** A máscara tem tamanho fixo de 160 kB; não descompacta streams arbitrários do registro. */
    private function pixelsMascara(array $objetos, int $id): ?string
    {
        $corpo = $objetos[$id] ?? '';
        if (! preg_match('#^(.*?)stream\r?\n#s', $corpo, $cabecalho)
            || ! preg_match('#/Width\s+800\b#', $cabecalho[1])
            || ! preg_match('#/Height\s+200\b#', $cabecalho[1])
            || ! preg_match('#/BitsPerComponent\s+8\b#', $cabecalho[1])
            || ! preg_match('#/Filter\s*/FlateDecode\b#', $cabecalho[1])
            || ! preg_match('#/Length\s+(\d+)(?:\s+0\s+R)?\b#', $cabecalho[1], $length)) {
            return null;
        }
        $tamanho = str_ends_with($length[0], 'R') ? (int) ($objetos[(int) $length[1]] ?? 0) : (int) $length[1];
        if ($tamanho < 1 || $tamanho > 200000) {
            return null;
        }
        $bytes = substr($corpo, strlen($cabecalho[0]), $tamanho);
        $pixels = @gzuncompress($bytes, 160000);

        return is_string($pixels) && strlen($pixels) === 160000 ? $pixels : null;
    }
}
