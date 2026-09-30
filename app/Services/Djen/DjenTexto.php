<?php

namespace App\Services\Djen;

/** Texto do DJEN: 52% vem com HTML e um registro medido tinha 211 mil chars (2026-09-02). */
final class DjenTexto
{
    public const TETO = 20000;

    public static function limpar(?string $html): string
    {
        $t = html_entity_decode(strip_tags(preg_replace('/<(br|\/p|\/div|\/li)\b[^>]*>/i', ' ', (string) $html) ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $t = trim(preg_replace('/\s+/u', ' ', $t) ?? '');

        return mb_substr($t, 0, self::TETO);
    }
}
