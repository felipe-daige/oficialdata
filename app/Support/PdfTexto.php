<?php

namespace App\Support;

use Illuminate\Support\Facades\Process;

/**
 * Bytes de PDF → texto pelo `pdftotext -layout` (dependência: poppler-utils).
 * A receita produtiva inclui o binário; verificar sua presença ao rodar em outra imagem de teste.
 * Falha devolve string vazia — quem lê decide o que isso vale.
 */
class PdfTexto
{
    public function extrair(string $pdf): string
    {
        if (! str_starts_with($pdf, '%PDF')) {
            return '';
        }

        $arquivo = tempnam(sys_get_temp_dir(), 'pdftexto');

        try {
            file_put_contents($arquivo, $pdf);
            $resultado = Process::timeout(30)->run(['pdftotext', '-layout', $arquivo, '-']);

            return $resultado->successful() ? $resultado->output() : '';
        } finally {
            @unlink($arquivo);
        }
    }
}
