<?php

namespace App\Services\Consultas;

use Illuminate\Support\Facades\Cache;
use Symfony\Component\Process\Process;

/** Primeira página do arquivo já arquivado; nunca busca documentos na origem. */
final class ComprovantePrevia
{
    public function imagem(string $path): ?string
    {
        if (! is_file($path) || filesize($path) > 64 * 1024 * 1024) {
            return null;
        }
        $chave = 'comprovante-previa:v1:'.hash('sha256', $path.'|'.filemtime($path).'|'.filesize($path));
        $base64 = Cache::remember($chave, now()->addHours(6), function () use ($path) {
            try {
                return base64_encode($this->renderizar($path) ?? '');
            } catch (\Throwable $e) {
                report($e);

                return '';
            }
        });

        return $base64 !== '' ? base64_decode($base64) : null;
    }

    private function renderizar(string $path): ?string
    {
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($path);
        if (in_array($mime, ['image/png', 'image/jpeg', 'image/webp'], true)) {
            $dimensoes = @getimagesize($path);
            if (! $dimensoes || $dimensoes[0] * $dimensoes[1] > 12000000) {
                return null;
            }
            $origem = @imagecreatefromstring(file_get_contents($path));
            if (! $origem) {
                return null;
            }
            $escala = min(1, 640 / max($dimensoes[0], $dimensoes[1]));
            $imagem = imagecreatetruecolor(max(1, (int) ($dimensoes[0] * $escala)), max(1, (int) ($dimensoes[1] * $escala)));
            imagefill($imagem, 0, 0, imagecolorallocate($imagem, 255, 255, 255));
            imagecopyresampled($imagem, $origem, 0, 0, 0, 0, imagesx($imagem), imagesy($imagem), $dimensoes[0], $dimensoes[1]);
            ob_start();
            imagejpeg($imagem, null, 75);
            $bytes = ob_get_clean();
            imagedestroy($origem);
            imagedestroy($imagem);

            return $bytes;
        }
        if (! in_array($mime, ['application/pdf', 'text/html'], true)) {
            return null;
        }
        $tmp = sys_get_temp_dir().'/comprovante-previa-'.bin2hex(random_bytes(12));
        mkdir($tmp, 0700);
        try {
            if ($mime === 'text/html') {
                if (filesize($path) > 2 * 1024 * 1024) {
                    return null;
                }
                $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadHTML(file_get_contents($path))->setOptions([
                    'isRemoteEnabled' => false, 'isPhpEnabled' => false, 'isJavascriptEnabled' => false, 'chroot' => $tmp,
                ]);
                file_put_contents($tmp.'/origem.pdf', $pdf->output());
                $path = $tmp.'/origem.pdf';
            }
            $processo = new Process(['pdftoppm', '-f', '1', '-l', '1', '-singlefile', '-scale-to', '640', '-jpeg', '-jpegopt', 'quality=75', $path, $tmp.'/pagina']);
            $processo->setTimeout(12)->run();

            return $processo->isSuccessful() && is_file($tmp.'/pagina.jpg') ? file_get_contents($tmp.'/pagina.jpg') : null;
        } finally {
            foreach (glob($tmp.'/*') as $arquivo) {
                unlink($arquivo);
            }
            rmdir($tmp);
        }
    }
}
