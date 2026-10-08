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
it('a CNDT está no catálogo de APIs próprias, como CARD (sem endpoint)', function () {
    $todas = app(CatalogoApisProprias::class)->todas();

    expect($todas)->toHaveKey('cndt');
    expect($todas['cndt'])->toBeInstanceOf(EspecificacaoCndt::class)
        ->and($todas['cndt']->integravel())->toBeFalse()          // publica o card, não liga a cobrança
        ->and($todas['cndt']->estado())->toBe(EspecificacaoApi::EM_CONSTRUCAO)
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

it('documenta o parâmetro documento (obrigatório) e os campos v1 da resposta', function () {
    $spec = app(EspecificacaoCndt::class);

    $documento = collect($spec->parametros())->firstWhere('nome', 'documento');
    expect($documento)->not->toBeNull()
        ->and($documento['obrigatorio'])->toBeTrue();

    $campos = collect($spec->camposResposta())->pluck('caminho');
    expect($campos)->toContain('classe', 'regular', 'certidao_codigo', 'data_validade', 'arquivo_comprovante');
});

it('o exemplo de resposta bate com a fixture única do manifesto', function () {
    $spec = app(EspecificacaoCndt::class);
    $fixture = json_decode(file_get_contents(base_path('tests/Fixtures/Consultas/cndt-v1-exemplo.json')), true);

    expect($spec->exemploResposta())->toBe($fixture['response']['data'][0]);
});

it('as notas avisam que "positiva com efeitos de negativa" é REGULAR', function () {
    $texto = collect(app(EspecificacaoCndt::class)->notas())
        ->flatMap(fn ($n) => [$n['titulo'], ...$n['paragrafos']])
        ->implode(' ');

    expect($texto)->toContain('Efeitos de Negativa')
        ->and(mb_strtolower($texto))->toContain('regular');
});
