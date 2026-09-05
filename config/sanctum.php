<?php

/*
|--------------------------------------------------------------------------
| Sanctum — implementação da autenticação da API pública
|--------------------------------------------------------------------------
|
| 🔴 Sanctum é IMPLEMENTAÇÃO, não contrato. O que o cliente integra é
| `Authorization: Bearer <token>` + escopo restrito (RFC 6750, como Stripe
| restricted keys e GitHub fine-grained PAT). Trocar este pacote um dia não
| é quebra de contrato — ver docs/plataforma/api/padrao-de-implementacao.md §1.1.
|
| Este arquivo é a cópia publicada do vendor, com DUAS divergências deliberadas
| (`guard` e `token_prefix`). O resto é default do pacote.
*/

return [

    /*
    |--------------------------------------------------------------------------
    | Stateful Domains
    |--------------------------------------------------------------------------
    |
    | Não usamos o modo SPA-por-cookie do Sanctum: a área logada autentica pelo
    | guard `web` de sempre. A lista fica vazia de propósito — domínio stateful
    | aqui só ampliaria a superfície de uma feature que não consumimos.
    |
    */

    'stateful' => [],

    /*
    |--------------------------------------------------------------------------
    | Sanctum Guards
    |--------------------------------------------------------------------------
    |
    | 🔴 VAZIO DE PROPÓSITO — e esta é a linha mais importante do arquivo.
    |
    | O default do pacote é `['web']`, e o `Guard::__invoke` tenta esses guards
    | ANTES do bearer token. Com `web` na lista, uma requisição de browser com
    | cookie de sessão válido autenticaria na API pública SEM token nenhum:
    | o `$request->user()` viria da sessão, o token nunca seria lido e o
    | `tokenCan()` responderia `true` para tudo (`TransientToken` concede toda
    | habilidade). Ou seja: escopo por fonte deixaria de existir para quem
    | estivesse logado, e um `<img src="/v1/...">` numa página de terceiro viraria
    | chamada autenticada e paga.
    |
    | Vazio, a API pública só aceita `Authorization: Bearer`, que é o contrato.
    |
    */

    'guard' => [],

    /*
    |--------------------------------------------------------------------------
    | Expiration Minutes
    |--------------------------------------------------------------------------
    |
    | `null` = sem expiração GLOBAL. A validade é por token, escolhida por quem
    | emite (`expires_at`), como no fine-grained PAT do GitHub. Um teto global
    | mataria integração em produção sem aviso e sem o cliente ter pedido.
    |
    */

    'expiration' => null,

    /*
    |--------------------------------------------------------------------------
    | Token Prefix
    |--------------------------------------------------------------------------
    |
    | Prefixo fixo no corpo do token para que scanner de segredo (GitHub secret
    | scanning, gitleaks) reconheça um token nosso vazado num repositório — é o
    | que `ghp_` faz pelo GitHub e `sk_live_` pela Stripe. Sem prefixo, um token
    | vazado é indistinguível de qualquer string aleatória de 40 caracteres.
    |
    | Mudar o valor NÃO invalida token já emitido (o hash guardado é do texto
    | inteiro, com o prefixo que valia na emissão) — mas quebra o reconhecimento
    | dos antigos pelo scanner. Trocar só com motivo.
    |
    */

    'token_prefix' => env('SANCTUM_TOKEN_PREFIX', 'od_'),

    /*
    |--------------------------------------------------------------------------
    | Sanctum Middleware
    |--------------------------------------------------------------------------
    |
    | Middleware do modo SPA-por-cookie, que não usamos. Ficam nos defaults do
    | pacote para não divergir do vendor à toa.
    |
    */

    'middleware' => [
        'authenticate_session' => Laravel\Sanctum\Http\Middleware\AuthenticateSession::class,
        'encrypt_cookies' => Illuminate\Cookie\Middleware\EncryptCookies::class,
        'validate_csrf_token' => Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class,
    ],

];
