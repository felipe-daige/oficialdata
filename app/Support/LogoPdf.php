<?php

namespace App\Support;

/**
 * Logo de órgão para PDF, em `public/images/orgaos/pdf/<arquivo>.jpg` (128 px, quadrado, fundo da
 * marca achatado).
 *
 * A miniatura da tela é WEBP e o GD da imagem não lê WEBP; PNG com transparência o dompdf decodifica
 * em memória. JPEG entra no PDF como está. Sem arquivo devolve nulo e o relatório sai sem a imagem.
 * Regerar: `docs/plataforma/design-system/README.md`, seção das miniaturas.
 */
final class LogoPdf
{
    /** @var array<string, ?string> */
    private static array $memo = [];

    /** Logo do tribunal pela sigla (mesma regra do `x-logo-tribunal`). */
    public static function dataUri(?string $sigla): ?string
    {
        return self::doArquivo(LogoTribunal::para($sigla)['logo'] ?? null);
    }

    /**
     * Logo de qualquer marca pelo caminho do original (`images/orgaos/...`), como `config/orgaos.php`
     * e `EspecificacaoApi::orgao()` o publicam. A versão de PDF tem o mesmo nome, em `orgaos/pdf/`.
     */
    public static function doArquivo(?string $logo): ?string
    {
        if ($logo === null || $logo === '') {
            return null;
        }

        return self::$memo[$logo] ??= (function () use ($logo) {
            $arquivo = public_path('images/orgaos/pdf/'.pathinfo($logo, PATHINFO_FILENAME).'.jpg');

            return is_file($arquivo) ? 'data:image/jpeg;base64,'.base64_encode((string) file_get_contents($arquivo)) : null;
        })();
    }
}
