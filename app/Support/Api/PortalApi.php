<?php

namespace App\Support\Api;

use App\Models\User;
use App\Support\AccountContext;
use App\Support\AcessoApi;
use App\Support\Marca;

/** Navegação do portal; a visão não concede acesso nem altera preços. */
final class PortalApi
{
    public static function url(string $path = '/'): string
    {
        return (Marca::urlApi() ?: Marca::url()).'/'.ltrim($path, '/');
    }

    /** Rotas das peças compartilhadas, conservando os endereços antigos na plataforma. */
    public static function rota(string $nome, mixed $parametros = []): string
    {
        if (! request()->routeIs('portal.api.*')) {
            return route($nome, $parametros);
        }

        $mapa = [
            'app.suporte.index' => 'portal.api.suporte',
            'app.suporte.store' => 'portal.api.suporte.store',
            'app.apis.index' => 'portal.api.catalogo',
            'app.apis.doc' => 'portal.api.doc',
            'app.apis.tokens' => 'portal.api.tokens',
            'app.apis.tokens.store' => 'portal.api.tokens.store',
            'app.apis.tokens.destroy' => 'portal.api.tokens.destroy',
            'app.apis.tokens.revelar' => 'portal.api.tokens.revelar',
            'app.apis.webhook' => 'portal.api.webhook',
            'app.apis.webhook.segredo.revelar' => 'portal.api.webhook.segredo.revelar',
        ];

        return isset($mapa[$nome]) ? route($mapa[$nome], $parametros) : Marca::url(route($nome, $parametros, false));
    }

    public static function destino(string $destino): string
    {
        $path = parse_url($destino, PHP_URL_PATH);
        if (str_contains($destino, '\\') || str_starts_with($destino, '//')
            || parse_url($destino, PHP_URL_HOST) !== null
            || ! is_string($path)
            || ! preg_match('~^/(?:catalogo(?:/[a-z0-9-]+)?|tokens|chamadas|webhook|saldo|suporte)?$~D', $path)) {
            return '/';
        }

        return $destino;
    }

    public static function escolher(User $ator, string $espaco): void
    {
        $prefs = $ator->dashboard_prefs ?? [];
        $visao = $prefs['visao'] ?? $ator->visaoNavegacao();
        if ($espaco === 'api') {
            if ($visao !== 'api') {
                $prefs['visao_plataforma'] = $visao;
            }
            $prefs['visao'] = 'api';
        } else {
            $anterior = $prefs['visao_plataforma'] ?? $ator->persona;
            $prefs['visao'] = in_array($anterior, ['advogado', 'imobiliaria', 'contador'], true) ? $anterior : 'contador';
        }
        $prefs['espaco_escolhido'] = true;
        $ator->forceFill(['dashboard_prefs' => $prefs])->save();
    }

    /** null deixa o cálculo de módulos/marketing existente decidir. */
    public static function inicio(User $ator): ?string
    {
        if (! Marca::temHostApi()) {
            return null;
        }
        $prefs = $ator->dashboard_prefs ?? [];
        if (($prefs['visao'] ?? null) === 'api') {
            return self::url('/entrar');
        }
        if (! ($prefs['espaco_escolhido'] ?? false)) {
            $conta = app()->bound(AccountContext::class) && app(AccountContext::class)->actor()->is($ator)
                ? app(AccountContext::class)->account() : ($ator->accountMembership?->account ?? $ator->ownedAccount);
            if ($conta !== null && AcessoApi::liberado($conta)) {
                return Marca::url('/app/espacos');
            }
        }

        return null;
    }
}
