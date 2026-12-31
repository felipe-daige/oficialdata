<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;

it('retira os dossiês de cadastro, as listagens em PDF e o comando de medição', function () {
    $rotas = Route::getRoutes();
    $uris = array_map(fn ($rota) => $rota->uri(), $rotas->getRoutes());

    foreach (['cliente', 'participante'] as $tipo) {
        expect(Route::has("app.{$tipo}.dossie"))->toBeFalse();
        expect(Route::has("app.{$tipo}s.dossie-lote"))->toBeFalse();
        expect(Route::has("app.{$tipo}s.exportar-pdf"))->toBeFalse();
        expect($uris)->not->toContain("app/{$tipo}/{id}/dossie", "app/{$tipo}s/dossie-lote", "app/{$tipo}s/exportar-pdf");
        expect($uris)->toContain("app/{$tipo}/{id}/exportar-xlsx", "app/{$tipo}s/exportar-xlsx", "app/{$tipo}s/exportar-csv");
    }
    expect(Artisan::all())->not->toHaveKey('dossie:spike');
});
