<?php

namespace App\Support;

/**
 * Logo do tribunal para PDF, em `public/images/orgaos/pdf/<arquivo>.jpg` (128 px, fundo achatado).
 *
 * A miniatura da tela é WEBP e o GD da imagem não lê WEBP; PNG com transparência o dompdf decodifica
 * em memória. JPEG entra no PDF como está. Sem arquivo devolve nulo e o relatório sai sem a imagem.
 * Regerar: `docs/plataforma/design-system/README.md`, seção das miniaturas.
 */
final class LogoPdf
{
    /** @var array<string, ?string> */
    private static array $memo = [];

    public static function dataUri(?string $sigla): ?string
    {
        $logo = LogoTribunal::para($sigla)['logo'] ?? null;
        if ($logo === null) {
            return null;
        }

        return self::$memo[$logo] ??= (function () use ($logo) {
            $arquivo = public_path('images/orgaos/pdf/'.pathinfo($logo, PATHINFO_FILENAME).'.jpg');

            return is_file($arquivo) ? 'data:image/jpeg;base64,'.base64_encode((string) file_get_contents($arquivo)) : null;
        })();
    }
}
