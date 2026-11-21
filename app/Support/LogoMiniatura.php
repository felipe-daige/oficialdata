<?php

namespace App\Support;

/**
 * Miniatura de logo de órgão para exibição pequena (≤ 64 px).
 *
 * Os originais em `public/images/orgaos/` chegam a 3,8 MB (brasão de MT em SVG) e são exibidos a
 * 32–42 px: a página de documentação da API puxava ~30 MB de logos (16/11/2026). A miniatura mora
 * em `images/orgaos/mini/<mesmo caminho>.webp` — lado maior ≥ 128 px e altura ≥ 80 px, para o
 * retina e para o recorte de 32 px de altura do `x-logo-tribunal`.
 *
 * Sem miniatura gerada (logo novo), devolve o original: nunca quebra a imagem. Uso grande (página
 * de contrato, PDF) continua com o original. Regerar: `docs/plataforma/design-system/README.md`.
 */
final class LogoMiniatura
{
    /** @var array<string, string> */
    private static array $memo = [];

    public static function caminho(?string $logo): ?string
    {
        if ($logo === null || $logo === '' || ! str_starts_with($logo, 'images/orgaos/')) {
            return $logo;
        }

        return self::$memo[$logo] ??= (function () use ($logo) {
            $relativo = substr($logo, strlen('images/orgaos/'));
            $mini = 'images/orgaos/mini/'.preg_replace('/\.[a-z]+$/i', '', $relativo).'.webp';

            return is_file(public_path($mini)) ? $mini : $logo;
        })();
    }
}
