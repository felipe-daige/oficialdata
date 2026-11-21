<?php

use App\Services\Api\CatalogoApisProprias;
use App\Services\Api\Contracts\EspecificacaoApi;
use App\Services\Api\EspecificacaoCndt;
use App\Services\Consultas\Fontes\CndtFonte;

/**
 * Card de API própria da CNDT (F4 · `docs/provedores/tst/cndt-tst.md` §6.5).
 *
 * Entra no catálogo pelo critério da OPERAÇÃO, não do transporte: o TST não tem API, então não há
 * base URL para o cliente trocar. A doc SAI do `CndtFonte::manifesto()` — fonte única.
 */
it('a CNDT está no catálogo ABERTA a cliente, em beta', function () {
    $todas = app(CatalogoApisProprias::class)->todas();

    // 🔴 Este teste afirmava o contrário — `integravel()` false, `somenteAdmin()` true,
    // `EM_CONSTRUCAO` — e era o que o código fazia, por 25 dias a mais do que devia: a decisão de
    // abrir é de 16/10/2026 (`docs/provedores/tst/review-cndt-gate-api.md`) e o `cndt.md` publicava
    // "ABERTA em 2026-10-16 (beta)", mas o flip nunca saiu. Virado em 10/11/2026 a pedido do
    // Felipe. A asserção antiga não guardava um contrato: guardava o atraso.
    expect($todas)->toHaveKey('cndt');
    expect($todas['cndt'])->toBeInstanceOf(EspecificacaoCndt::class)
        ->and($todas['cndt']->integravel())->toBeTrue()
        ->and($todas['cndt']->somenteAdmin())->toBeFalse()
        ->and($todas['cndt']->estado())->toBe(EspecificacaoApi::BETA)
        ->and($todas['cndt']->caminho())->toBe('/v1/consultas/cndt');
});

it('os metadados vêm do manifesto da fonte — uma fonte só', function () {
    $spec = app(EspecificacaoCndt::class);
    $manifesto = (new CndtFonte)->manifesto();

    expect($spec->chaveFonte())->toBe('cndt')
        ->and($spec->slug())->toBe('cndt')
        ->and($spec->nome())->toContain('CNDT')
        ->and($spec->resumo())->not->toBe('')
        ->and($spec->orgao()['nome'])->toContain('Trabalho')
        ->and($spec->limites()['latencia_p50_s'])->toBe($manifesto->latenciaP50Segundos)
        ->and($spec->limites()['latencia_p95_s'])->toBeNull();
});

it('declara capacidade e timeout — o SLA deixa de ser chute (playbook §9.5)', function () {
    $limites = app(EspecificacaoCndt::class)->limites();

    // teto_hora e timeout_maximo_s eram `null` ("não medido"). Agora derivam da lane do contêiner
    // e do pior caso do provider — o cliente de API recebe orientação real de cadência e timeout.
    expect($limites['teto_hora'])->toBe((int) config('rpa.cndt.teto_hora'))
        ->and($limites['teto_hora'])->toBeGreaterThan(0)
        ->and($limites['timeout_maximo_s'])->toBe((int) config('rpa.cndt.timeout_maximo_s'))
        ->and($limites['timeout_maximo_s'])->toBeGreaterThan(0);
});

it('documenta os parâmetros que o endpoint lê e os campos v1 da resposta', function () {
    $spec = app(EspecificacaoCndt::class);
    $parametros = collect($spec->parametros())->keyBy('nome');

    // 🔴 O endpoint valida `cpf_cnpj`; a doc publicava `documento` e quem a seguisse levava 422.
    expect($parametros->get('cpf_cnpj')['obrigatorio'] ?? null)->toBeTrue()
        ->and($parametros->has('documento'))->toBeFalse()
        ->and($parametros->has('Idempotency-Key'))->toBeFalse()
        // `finalidade` era asserida como presente aqui até 2026-11-09, quando o campo saiu da API
        // inteira (decisão do Felipe). A asserção virou a negativa de propósito: republicar o
        // parâmetro nesta spec prometeria uma declaração que o controller não lê mais.
        ->and($parametros->has('finalidade'))->toBeFalse();

    $campos = collect($spec->camposResposta())->pluck('caminho');
    expect($campos)->toContain('classe', 'regular', 'certidao_codigo', 'data_validade', 'documento_url')
        ->not->toContain('arquivo_comprovante');
});

it('o exemplo concluído é o v1 da fixture, com a entrega pela nossa URL', function () {
    $spec = app(EspecificacaoCndt::class);
    $fixture = json_decode(file_get_contents(base_path('tests/Fixtures/Consultas/cndt-v1-exemplo.json')), true)['response']['data'][0];
    unset($fixture['arquivo_comprovante']);

    expect($spec->exemploResposta()['code'])->toBe(202)
        ->and($spec->exemploConcluido())->toMatchArray($fixture)
        ->and($spec->exemploConcluido())->toHaveKey('documento_url')
        ->not->toHaveKey('arquivo_comprovante');
});

it('as notas avisam que "positiva com efeitos de negativa" é REGULAR', function () {
    $texto = collect(app(EspecificacaoCndt::class)->notas())
        ->flatMap(fn ($n) => [$n['titulo'], ...$n['paragrafos']])
        ->implode(' ');

    expect($texto)->toContain('Efeitos de Negativa')
        ->and(mb_strtolower($texto))->toContain('regular');
});

it('as notas descrevem a API como ela é: 202, polling e proteção interna', function () {
    $texto = collect(app(EspecificacaoCndt::class)->notas())
        ->flatMap(fn ($n) => [$n['titulo'], ...$n['paragrafos']])
        ->implode(' ');

    expect($texto)->toContain('202')
        ->not->toContain('Síncrona', 'Idempotency-Key');
});
