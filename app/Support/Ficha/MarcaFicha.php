<?php

namespace App\Support\Ficha;

/**
 * Identidade e domínio da Ficha do Imóvel, a marca própria de imóveis que roda neste mesmo app.
 *
 * Molde: o host da API em `App\Support\Marca` (`dominioApi`, `temHostApi`). Tudo deriva de
 * `config('app.ficha_url')` (`FICHA_URL`); vazio = Ficha desligada, sem rota e sem efeito em
 * nenhum host. Estado e decisões: docs/produtos/ficha-do-imovel.md.
 *
 * Classe em `app/` e não `config/marca_ficha.php` pelo mesmo motivo da `Marca`: config é
 * cacheado em produção, classe é bind-mount e reflete na hora.
 */
final class MarcaFicha
{
    public const NOME = 'Ficha do Imóvel';

    public const DOMINIO = 'fichadoimovel.com.br';

    public const FRASE = 'A ficha completa: dono, dívidas e documentos.';

    /** Slogan (Felipe, 05/12/2026; era "Informação que aproxima"): sob o logo no rodapé e no banner de compartilhamento. */
    public const LEMA = 'Antes da chave, a ficha.';

    /** Assinatura do rodapé. A marca é associada à OficialData, não escondida (Felipe, 01/12/2026). */
    public const ASSINATURA = 'Um produto OficialData';

    public static function ativo(): bool
    {
        return self::dominio() !== '';
    }

    /** Host nu, sem esquema e sem `www.`. Vazio quando a Ficha está desligada. */
    public static function dominio(): string
    {
        $host = parse_url((string) config('app.ficha_url'), PHP_URL_HOST);

        if (! is_string($host) || $host === '') {
            return '';
        }

        return preg_replace('/^www\./i', '', $host) ?? $host;
    }

    /** URL pública, sempre sem `www.` e sem barra no fim. Vazio quando desligada. */
    public static function url(string $path = ''): string
    {
        if (! self::ativo()) {
            return '';
        }

        $base = 'https://'.self::dominio();

        return $path === '' ? $base : $base.'/'.ltrim($path, '/');
    }

    /** A requisição atual chegou pelo host da Ficha (com ou sem `www.`)? */
    public static function requisicaoNoHost(): bool
    {
        if (! self::ativo()) {
            return false;
        }

        $host = preg_replace('/^www\./i', '', request()->getHost()) ?? '';

        return strcasecmp($host, self::dominio()) === 0;
    }

    /** Buscadores só indexam depois do lançamento (`FICHA_INDEXAR=true`). */
    public static function indexar(): bool
    {
        return self::ativo() && (bool) config('app.ficha_indexar');
    }

    /** Também usado no worker, que pode não ter `FICHA_URL`: aí vale o domínio registrado. */
    public static function emailContato(): string
    {
        return 'contato@'.(self::dominio() ?: self::DOMINIO);
    }
}
