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

    /** Slogan (Felipe, 05/12/2026; era "Informação que aproxima"): sob o logo no topo e no rodapé e na faixa final do início. */
    public const LEMA = 'Antes da chave, a ficha.';

    /** A chamada do topo do início e da imagem de compartilhamento (09/12/2026). */
    public const CHAMADA = 'Antes de captar, vender ou alugar, puxe a ficha.';

    /**
     * A tela Relatórios da conta. O parâmetro não muda a tela: até 17/12/2026 `/app/relatorios` respondia 301 para Meus
     * pedidos, e o navegador de quem passou por lá guardou o desvio. Com ele, o endereço é outro e o desvio não vale.
     */
    public const RELATORIOS = '/app/relatorios?ver=todos';

    /** Assinatura do rodapé. A marca é associada à OficialData, não escondida (Felipe, 01/12/2026). */
    public const ASSINATURA = 'Um produto OficialData';

    /** Verde-escuro da marca: o QR de autenticidade dos PDFs da Ficha (16/12/2026; era o navy da OficialData). */
    public const TINTA = '#092518';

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

    /**
     * Site da OficialData, dona da marca: termos, privacidade e "Conheça a OficialData" moram lá. No
     * contêiner da Ficha o APP_URL é o domínio da Ficha, então `Marca::url()` apontava para cá e dava 404
     * (inclusive no "Li e aceito os termos" do pagamento). Fixo como o `DOMINIO` acima.
     */
    public const SITE_OFICIALDATA = 'https://oficialdata.com.br';

    public static function urlOficialData(string $path = ''): string
    {
        $path = ltrim($path, '/');

        return $path === '' ? self::SITE_OFICIALDATA : self::SITE_OFICIALDATA.'/'.$path;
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
