<?php

namespace App\Support\Api;

use App\Models\User;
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
            'app.saldo' => 'portal.api.saldo',
            'app.checkout' => 'portal.api.checkout',
            'app.pagamento.asaas.criar' => 'portal.api.pagamento.asaas.criar',
            'app.pagamento.asaas.status' => 'portal.api.pagamento.asaas.status',
            'app.pagamento.mercadopago.criar' => 'portal.api.pagamento.mercadopago.criar',
            'app.pagamento.mercadopago.status' => 'portal.api.pagamento.mercadopago.status',
            'app.recarga.criar' => 'portal.api.recarga.criar',
            'app.recarga.criar-saldo' => 'portal.api.recarga.criar-saldo',
            'app.recarga.cancelar' => 'portal.api.recarga.cancelar',
            'app.recarga.cartao.trocar' => 'portal.api.recarga.cartao.trocar',
            'app.recarga.valores' => 'portal.api.recarga.valores',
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
            || ! preg_match('~^/(?:catalogo(?:/[a-z0-9-]+)?|documentacao(?:/[a-z0-9-]+)?|tokens|chamadas|webhook|saldo|checkout/[a-z0-9_-]+|suporte)?$~D', $path)) {
            return '/';
        }

        return $destino;
    }

    /** Recomeça a passagem após senha/termos, sem reutilizar estado ou destino externo. */
    public static function entradaAposPendencia(mixed $intended): ?string
    {
        if (! Marca::temHostApi() || ! is_string($intended)
            || str_contains($intended, '\\') || str_starts_with($intended, '//')) {
            return null;
        }

        $partes = parse_url($intended);
        if (! is_array($partes) || ($partes['path'] ?? '') !== '/app/api/conectar'
            || (isset($partes['host']) && strcasecmp($partes['host'], Marca::dominio()) !== 0)) {
            return null;
        }

        parse_str($partes['query'] ?? '', $parametros);
        $destino = is_string($parametros['destino'] ?? null) ? $parametros['destino'] : '/';

        return self::url('/entrar').'?destino='.rawurlencode(self::destino($destino));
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
}
