<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Application Name
    |--------------------------------------------------------------------------
    |
    | This value is the name of your application, which will be used when the
    | framework needs to place the application's name in a notification or
    | other UI elements where an application name needs to be displayed.
    |
    */

    'name' => env('APP_NAME', 'Laravel'),

    /*
    |--------------------------------------------------------------------------
    | Application Environment
    |--------------------------------------------------------------------------
    |
    | This value determines the "environment" your application is currently
    | running in. This may determine how you prefer to configure various
    | services the application utilizes. Set this in your ".env" file.
    |
    */

    'env' => env('APP_ENV', 'production'),

    /*
    |--------------------------------------------------------------------------
    | Application Debug Mode
    |--------------------------------------------------------------------------
    |
    | When your application is in debug mode, detailed error messages with
    | stack traces will be shown on every error that occurs within your
    | application. If disabled, a simple generic error page is shown.
    |
    */

    'debug' => (bool) env('APP_DEBUG', false),

    /*
    |--------------------------------------------------------------------------
    | Application URL
    |--------------------------------------------------------------------------
    |
    | This URL is used by the console to properly generate URLs when using
    | the Artisan command line tool. You should set this to the root of
    | the application so that it's available within Artisan commands.
    |
    */

    'url' => env('APP_URL', 'http://localhost'),

    /*
    |--------------------------------------------------------------------------
    | Base URL da API pública
    |--------------------------------------------------------------------------
    |
    | Host dedicado da API vendida (`/v1/...`) e da documentação de integração.
    | Separado de `APP_URL` de propósito: o cookie de sessão do app é host-only
    | (`SESSION_DOMAIN` vazio), então um host distinto NUNCA recebe cookie de
    | sessão — endpoint que cobra e autentica por Bearer não deve ter, nem por
    | acidente, uma credencial de browser no envelope.
    |
    | 🔴 NÃO transforme `SESSION_DOMAIN` em `.oficialdata.com.br` para acomodar
    | um subdomínio do app: o curinga passa a mandar o cookie de sessão TAMBÉM
    | para este host, que é exatamente o que esta separação existe para impedir.
    |
    | Vazio = sem host de API. O roteamento de `routes/api_docs.php` e o
    | `RestringeHostApi` se desligam sozinhos, e o `/v1` responde só na raiz.
    |
    */

    'api_url' => env('API_URL', ''),

    // Link para o site independente, sem reativar o antigo host local. A campanha fica fechada em "servicos".
    'ficha_indicacao' => env('FICHA_INDICACAO', 'servicos'),

    /*
    | O que esta instalação é: `oficialdata` (padrão) ou `ficha` (a Ficha do Imóvel com banco, fila e
    | agenda próprios, que só fala com a OficialData pela API). docs/produtos/ficha-do-imovel.md.
    */
    'papel' => env('APP_PAPEL', 'oficialdata'),
    // No papel `ficha`: a API da OficialData que faz os relatórios e o token da conta parceira.
    'ficha_motor' => ['url' => env('OFICIALDATA_API_URL', 'https://oficialdata.com.br'), 'token' => env('OFICIALDATA_API_TOKEN', '')],

    /*
    | Ficha do Imóvel: marca própria de imóveis no mesmo app (docs/produtos/ficha-do-imovel.md).
    | Vazio = desligada: nenhuma rota da Ficha existe e o RestringeHostFicha fica inerte.
    | FICHA_INDEXAR liga o index dos buscadores só no lançamento.
    */
    'ficha_url' => env('FICHA_URL', ''),
    // Venda separada da vitrine: liga o site sem abrir a compra (docs/produtos/ficha-do-imovel.md).
    'ficha_compra' => (bool) env('FICHA_COMPRA', false),
    // Posso alugar? (R4 com fiador pela API): `admin` = só o admin logado na Ficha vê e pede; `todos` abre a vitrine.
    'ficha_posso_alugar' => env('FICHA_POSSO_ALUGAR', 'admin'),
    // Kit da escritura (modo escritura do R2 pela API): mesmo portão; `admin` até o 1º pedido pago do Felipe.
    'ficha_kit_escritura' => env('FICHA_KIT_ESCRITURA', 'admin'),
    // Vigia até a escritura (modo vigia do R2 pela API): mesmo portão; `admin` até o 1º pedido pago do Felipe.
    'ficha_vigia' => env('FICHA_VIGIA', 'admin'),
    // Endereço mais recente (Quod): mesmo portão; `admin` até a Sollos confirmar por escrito a revenda da Quod.
    'ficha_endereco_recente' => env('FICHA_ENDERECO_RECENTE', 'admin'),
    // Freios contra robô no formulário público da Ficha (pedidos com Pix por dia, cotações por minuto).
    // "Gerar com a minha marca" sem plano (Felipe, 16/12/2026: "fica liberada, mas sem plano paga"), uma vez por pedido.
    'ficha_marca_preco' => (float) env('FICHA_MARCA_PRECO', 4.90),
    'ficha_teto_pedidos_dia' => (int) env('FICHA_TETO_PEDIDOS_DIA', 50),
    'ficha_teto_cotacoes_minuto' => (int) env('FICHA_TETO_COTACOES_MINUTO', 60),
    'ficha_indexar' => (bool) env('FICHA_INDEXAR', false),
    // "Continuar com Google" nas telas de conta: ID do cliente OAuth (Web) do Google Cloud. Vazio = sem botão.
    'ficha_google_client_id' => env('FICHA_GOOGLE_CLIENT_ID', ''),

    /*
    |--------------------------------------------------------------------------
    | Application Timezone
    |--------------------------------------------------------------------------
    |
    | Here you may specify the default timezone for your application, which
    | will be used by the PHP date and date-time functions. The timezone
    | is set to "UTC" by default as it is suitable for most use cases.
    |
    */

    'timezone' => 'UTC',

    /*
    |--------------------------------------------------------------------------
    | Application Locale Configuration
    |--------------------------------------------------------------------------
    |
    | The application locale determines the default locale that will be used
    | by Laravel's translation / localization methods. This option can be
    | set to any locale for which you plan to have translation strings.
    |
    */

    'locale' => env('APP_LOCALE', 'en'),

    'fallback_locale' => env('APP_FALLBACK_LOCALE', 'en'),

    'faker_locale' => env('APP_FAKER_LOCALE', 'en_US'),

    /*
    |--------------------------------------------------------------------------
    | Encryption Key
    |--------------------------------------------------------------------------
    |
    | This key is utilized by Laravel's encryption services and should be set
    | to a random, 32 character string to ensure that all encrypted values
    | are secure. You should do this prior to deploying the application.
    |
    */

    'cipher' => 'AES-256-CBC',

    'key' => env('APP_KEY'),

    'previous_keys' => [
        ...array_filter(
            explode(',', (string) env('APP_PREVIOUS_KEYS', ''))
        ),
    ],

    /*
    |--------------------------------------------------------------------------
    | Maintenance Mode Driver
    |--------------------------------------------------------------------------
    |
    | These configuration options determine the driver used to determine and
    | manage Laravel's "maintenance mode" status. The "cache" driver will
    | allow maintenance mode to be controlled across multiple machines.
    |
    | Supported drivers: "file", "cache"
    |
    */

    'maintenance' => [
        'driver' => env('APP_MAINTENANCE_DRIVER', 'file'),
        'store' => env('APP_MAINTENANCE_STORE', 'database'),
    ],

];
