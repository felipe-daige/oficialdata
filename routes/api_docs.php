<?php

use App\Http\Controllers\Api\DocsController;
use App\Support\Marca;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Documentação da API — host dedicado
|--------------------------------------------------------------------------
|
| Só existem no host de `API_URL` (`Route::domain`). A consequência é a que se quer: `/docs` NÃO
| responde na raiz, então a doc tem UM endereço canônico e não vira conteúdo duplicado com a
| landing `/apis`, que continua sendo a vitrine indexada do domínio principal.
|
| Sem o grupo `web`: visitar a documentação não inicia sessão nem exige login. Desde
| 16/10/2026 o portal autenticado tem suas próprias rotas web em api_portal.php. A documentação
| e /v1 continuam independentes dessa sessão; /v1 só aceita Bearer.
|
| ⚠️ `Route::domain()` é resolvido no momento em que a rota é REGISTRADA — com `route:cache`, no
| momento do build do cache. Trocar `API_URL` exige `php artisan route:cache` de novo, em app,
| workers e scheduler (`bootstrap/cache` não é bind-mount: cada container tem o seu).
*/

if (! Marca::temHostApi()) {
    // Sem host de API (local, teste) não há domínio para amarrar, e registrar as rotas na raiz
    // criaria justamente a duplicata que o `Route::domain` evita.
    return;
}

Route::domain(Marca::dominioApi())->group(function () {
    Route::get('/docs', [DocsController::class, 'index'])->name('api.docs.index');

    /*
    | O guia de integração — prosa, não referência gerada.
    |
    | 🔴 Fora de `/docs/{slug}`: aquele curinga é `[a-z0-9-]+` e casaria "guia", caindo no
    | `abort(404)` do `show()` porque não existe spec com esse slug. Registrar antes resolveria a
    | ordem, mas deixaria uma palavra reservada escondida dentro do espaço de nomes das fontes —
    | e o dia em que existir uma fonte chamada `guia` ninguém lembraria disto. Endereço próprio.
    */
    Route::get('/docs/precos.pdf', [DocsController::class, 'precosPdf'])->name('api.docs.precos-pdf');
    Route::get('/guia', [DocsController::class, 'guia'])->name('api.docs.guia');
    // Preços e desconto por volume (07/12/2026). Na raiz, como `/guia`: `/docs/{slug}` casaria o nome.
    // 🔴 Não é `/precos`: o site tem `/precos` (planos) numa rota SEM domínio, registrada antes, que
    // venceria aqui também e serviria a página dos planos no host da API.
    Route::get('/precos-por-volume', [DocsController::class, 'precos'])->name('api.docs.precos');

    Route::get('/docs/{slug}', [DocsController::class, 'show'])
        ->where('slug', '[a-z0-9-]+')
        ->name('api.docs.show');

    Route::get('/openapi.json', [DocsController::class, 'openapi'])->name('api.docs.openapi');
});
