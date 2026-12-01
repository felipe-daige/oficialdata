<?php

use App\Http\Controllers\Ficha\SiteFichaController;
use App\Support\Ficha\MarcaFicha;
use Illuminate\Support\Facades\Route;

/*
| Ficha do Imóvel: marca própria de imóveis no host de FICHA_URL.
| Incluído por routes/web.php ANTES das rotas sem domínio, como o portal da API: no host da Ficha
| a rota dela precisa casar primeiro. `Route::domain()` é resolvido no registro, então ligar ou
| trocar FICHA_URL em produção exige config:cache e route:cache.
*/
if (! MarcaFicha::ativo()) {
    return;
}

Route::domain(MarcaFicha::dominio())->name('ficha.')->group(function () {
    Route::get('/', [SiteFichaController::class, 'inicio'])->name('inicio');
    Route::get('/produtos/{slug}', [SiteFichaController::class, 'produto'])->where('slug', '[a-z0-9-]+')->name('produto');
    Route::get('/certidoes', [SiteFichaController::class, 'certidoes'])->name('certidoes');
});
