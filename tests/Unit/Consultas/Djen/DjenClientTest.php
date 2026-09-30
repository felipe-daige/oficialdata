<?php

use App\Services\Djen\DjenClient;
use App\Support\Oab;
use Illuminate\Support\Facades\Http;

it('pede a OAB com o prefixo da UF e 50 por página', function () {
    Http::fake(['comunicaapi.pje.jus.br/*' => Http::response(['status' => 'success', 'count' => 1, 'items' => [['id' => 1]]])]);

    $r = app(DjenClient::class)->pagina(Oab::de('117177/SP'), 2, '2026-09-28', '2026-09-29');

    expect($r)->toBe(['count' => 1, 'items' => [['id' => 1]]]);
    Http::assertSent(function ($req) {
        parse_str(parse_url($req->url(), PHP_URL_QUERY), $q);

        return $q['numeroOab'] === 'SP117177' && $q['ufOab'] === 'SP' && $q['itensPorPagina'] === '50'
            && $q['pagina'] === '2' && $q['dataDisponibilizacaoInicio'] === '2026-09-28' && $q['dataDisponibilizacaoFim'] === '2026-09-29';
    });
});

it('insiste no "muito ocupado" e desiste com null', function () {
    config()->set('djen.pausa_ms', 0);
    Http::fake(['comunicaapi.pje.jus.br/*' => Http::response(['status' => 'error', 'message' => 'O sistema está muito ocupado.'], 500)]);

    expect(app(DjenClient::class)->pagina(Oab::de('SP1'), 1))->toBeNull();
    // 3 × 60 s no pior caso: cabe no passo do backfill, que tem de terminar antes dos 600 s do worker.
    Http::assertSentCount(3);
});
