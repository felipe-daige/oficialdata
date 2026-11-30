<?php

namespace App\Services\Consultas\Cartorio;

use Symfony\Component\Process\Process;

/** Cópia de entrega; o original e sua assinatura permanecem no arquivo privado. */
class DocumentoSemRequerente
{
    public function resposta(string $original, bool $semTarja, bool $preview): \Symfony\Component\HttpFoundation\BinaryFileResponse
    {
        $tarja = $semTarja ? app(MatriculaCopiaLeitura::class)->gerar($original) : null;
        abort_if($semTarja && $tarja === null, 422, MatriculaCopiaLeitura::ERRO);
        try {
            $entrega = $this->gerar($tarja ?? $original);
        } finally {
            if ($tarja !== null) {
                @unlink($tarja);
            }
        }
        abort_if($entrega === null, 422, 'Não foi possível preparar o documento sem identificação do requerente.');

        return response()->file($entrega, [
            'Content-Type' => 'application/pdf', 'Cache-Control' => 'private, no-store',
            'X-Documento-Versao' => 'copia-sem-requerente',
            'Content-Disposition' => ($preview ? 'inline' : 'attachment').'; filename="documento.pdf"',
        ])->deleteFileAfterSend(true);
    }

    public static function aceitaFonte(string $fonte): bool
    {
        return in_array($fonte, ['registradores_matricula', 'registradores_matricula_direta',
            'registradores_certidao', 'registradores_certidao_direta',
            // Cadeia dominial: mesmo cartório e mesma regra (Felipe, 30/11/2026: sempre tirar).
            'registradores_cadeia_dominial'], true);
    }

    public function gerar(string $original): ?string
    {
        $temporario = tempnam(sys_get_temp_dir(), 'cartorio-entrega-');
        if ($temporario === false) {
            return null;
        }
        try {
            $processo = new Process(['python3', __DIR__.'/ocultar_requerente.py', $original, $temporario]);
            $processo->setTimeout(60)->run();
            if ($processo->isSuccessful() && filesize($temporario) > 0) {
                chmod($temporario, 0600);

                return $temporario;
            }
        } catch (\Throwable $e) {
            report($e);
        }
        @unlink($temporario);

        return null;
    }
}
