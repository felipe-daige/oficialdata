<?php
use Illuminate\Support\Facades\Http;
it('dbg', function () {
    Http::fake([
        'www.tjrs.jus.br/proc/alvara/' => Http::response('<form id="alvara" action="gera_alvara.php"></form>'),
        'www.tjrs.jus.br/proc/alvara/gera_alvara.php' => Http::response(file_get_contents(base_path('tests/Fixtures/Tjrs/gerado.html'))),
        'www.tjrs.jus.br/proc/alvara/alvara.php*' => Http::response(file_get_contents(base_path('tests/Fixtures/Tjrs/falencia_negativa.pdf')), 200, ['Content-Type' => 'application/pdf']),
    ]);
    config()->set('consultas.providers.tjrs_certidoes', ['url' => 'https://www.tjrs.jus.br', 'timeout' => 30, 'pausa_ms' => 0]);
    (new App\Services\Consultas\Providers\TjrsCertidoesProvider)->consultar('tjrs-certidoes/emitir', [
        'tipo_documento' => '7', 'tipo_pessoa' => 'PJ', 'documento' => '63112970000107', 'nome' => 'X', 'endereco' => 'Y',
    ]);
    Http::recorded()->each(fn ($p) => dump($p[0]->method().' '.$p[0]->url()));
    expect(true)->toBeTrue();
});
