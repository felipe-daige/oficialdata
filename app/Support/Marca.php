<?php

namespace App\Support;

/**
 * Fonte única da identidade pública, do domínio e dos endereços de e-mail institucionais.
 *
 * Antes desta classe o domínio estava escrito à mão em ~20 lugares (constantes `BASE_URL`,
 * canonicals do AuthController, JSON-LD das blades, rodapé de PDF, robots.txt). Trocar de
 * domínio exigia caçar string por string — e em 2026-04 isso já produziu divergência real
 * entre canonical e sitemap em hosts diferentes.
 *
 * Tudo aqui deriva de `config('app.url')` (ou seja, de `APP_URL`). Migrar de domínio =
 * trocar `APP_URL` no `.env` + `php artisan config:cache` nos containers de prod.
 *
 * NÃO virou `config/marca.php` de propósito: `config/` é cacheado em produção
 * (`bootstrap/cache/config.php`), então arquivo de config novo só passa a existir depois de
 * um `config:cache` em app/worker/scheduler. Classe em `app/` é bind-mount e reflete na hora.
 */
final class Marca
{
    /**
     * Domínio dos UIDs de eventos iCalendar. **A partir de agora, NUNCA pode mudar.**
     *
     * O UID identifica o evento para sempre no calendário de quem assinou o feed. Se ele
     * mudar junto com o domínio, todo cliente de calendário trata os eventos antigos como
     * novos e DUPLICA a agenda inteira do usuário. Por isso é literal e imutável, independente
     * do domínio em que a plataforma esteja rodando.
     *
     * Foi um host legado até 2026-08-15, herdado da época em que o UID acompanhava
     * `$request->getHost()`. Trocado para o domínio atual **porque a base instalada era zero**:
     * medido em produção no dia, `users.agenda_token` não-nulo = 0 — nenhum calendário no mundo
     * tinha um UID desta plataforma. Congelar o namespace num domínio abandonado só faria sentido
     * para proteger assinantes que não existiam; feito agora, o primeiro assinante real já nasce
     * no namespace definitivo.
     *
     * Se um dia houver assinantes, esta constante não muda mais — nem em rebranding. A checagem
     * antes de alterar é uma linha:
     * `select count(*) from users where agenda_token is not null`.
     */
    public const ICS_UID_DOMINIO = 'oficialdata.com.br';

    /** Base URL pública, sem barra no fim. Ex.: `https://oficialdata.com.br`. */
    public static function url(string $path = ''): string
    {
        $base = rtrim((string) config('app.url'), '/');

        return $path === '' ? $base : $base.'/'.ltrim($path, '/');
    }

    /**
     * Base URL da API pública e da doc de integração. Ex.: `https://api.oficialdata.com.br`.
     *
     * String vazia quando `API_URL` não está definida — e o chamador precisa tratar isso, porque
     * é assim que um ambiente sem host de API (local, staging) se descreve. `Marca::url()` NÃO é
     * fallback: cair na raiz publicaria `https://oficialdata.com.br/v1/...` como endereço
     * canônico da API, que é justamente o endereço do qual estamos saindo.
     */
    public static function urlApi(string $path = ''): string
    {
        $base = rtrim((string) config('app.api_url'), '/');

        if ($base === '') {
            return '';
        }

        return $path === '' ? $base : $base.'/'.ltrim($path, '/');
    }

    /** Host nu da API. Ex.: `api.oficialdata.com.br`. Vazio quando não há host de API. */
    public static function dominioApi(): string
    {
        $base = self::urlApi();

        if ($base === '') {
            return '';
        }

        $host = parse_url($base, PHP_URL_HOST);

        return is_string($host) ? $host : '';
    }

    /** Existe host dedicado de API? Portão único de `routes/api_docs.php` e do `RestringeHostApi`. */
    public static function temHostApi(): bool
    {
        return self::dominioApi() !== '';
    }

    /** A requisição atual chegou pelo host dedicado da API? */
    public static function requisicaoNoHostApi(): bool
    {
        $hostApi = self::dominioApi();

        return $hostApi !== '' && strcasecmp(request()->getHost(), $hostApi) === 0;
    }

    /** Domínio nu, sem esquema e sem `www.`. Ex.: `oficialdata.com.br`. */
    public static function dominio(): string
    {
        $host = parse_url((string) config('app.url'), PHP_URL_HOST);

        if (! is_string($host) || $host === '') {
            return 'localhost';
        }

        return preg_replace('/^www\./i', '', $host) ?? $host;
    }

    /** Nome comercial exibido ao usuário. Rebranding futuro entra por aqui. */
    public static function nome(): string
    {
        return (string) config('app.name', 'OficialData');
    }

    /** CNPJ da pessoa jurídica responsável pela OficialData. */
    public static function cnpj(): string
    {
        return '63.112.970/0001-07';
    }

    /** Perfil oficial no Instagram (rodapé do site e `sameAs` do JSON-LD). */
    public static function instagramUrl(): string
    {
        return 'https://www.instagram.com/oficialdata.br';
    }

    /** Canal público de contato (LGPD, comercial, rodapé). */
    public static function emailContato(): string
    {
        return self::caixa('contato');
    }

    /** Canal de suporte ao cliente. */
    public static function emailSuporte(): string
    {
        $configurado = config('mail.support_address');

        return filled($configurado) ? (string) $configurado : self::caixa('suporte');
    }

    /** Remetente informado às origens que entregam certidão por e-mail (advocacia 2 etapas). */
    public static function emailSolicitante(): string
    {
        $configurado = config('advocacia.email_solicitante');

        return filled($configurado) ? (string) $configurado : self::caixa('contato');
    }

    /** Monta `caixa@dominio` a partir do domínio corrente. */
    public static function caixa(string $caixa): string
    {
        return $caixa.'@'.self::dominio();
    }
}
