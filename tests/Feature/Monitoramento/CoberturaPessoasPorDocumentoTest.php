<?php

use App\Models\User;
use App\Services\Consultas\Fontes\Advocacia\TjceEsajPrimeiroGrauFonte;
use App\Services\Consultas\Fontes\Advocacia\TjcePjePrimeiroGrauFonte;
use App\Services\Monitoramento\TribunalRouter;
use App\Support\Monitoramento\PessoasPorDocumento;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

/*
 * Janela de cobertura por CPF/CNPJ (14/11/2026): o tribunal pode atender CPF por um sistema e não
 * por outro. No CE, o e-SAJ de 1º grau não devolve pessoa física (medido em 13/11/2026) e o PJe de
 * 1º grau devolve. Sem a ressalva no selo, "e-SAJ 1ª e 2ª" prometia CPF onde ele não volta.
 */

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    config()->set('advocacia.fontes_publicas_liberadas', [
        'tjce_esaj_primeiro_grau', 'tjce_esaj_segundo_grau', 'tjce_pje_primeiro_grau',
    ]);
    config()->set('advocacia.fontes_em_manutencao', []);
    config()->set('consultas.providers.tjce_pje.habilitado', true);
    config()->set('consultas.providers.tjce_pje.busca_documento', true);
    config()->set('varredura_judicial.fontes.tjce_esaj_primeiro_grau.pessoas_sem_retorno', ['PF']);
});

test('pessoas por documento tiram da fonte só a falha MEDIDA, nunca o que falta provar', function () {
    expect(PessoasPorDocumento::da(new TjceEsajPrimeiroGrauFonte))->toBe(['PJ'])
        ->and(PessoasPorDocumento::da(new TjcePjePrimeiroGrauFonte))->toBe(['PF', 'PJ']);

    // `pessoas` da varredura diz o que está PROVADO; ausência ali não é falha e não vira ressalva.
    config()->set('varredura_judicial.fontes.tjce_esaj_primeiro_grau.pessoas_sem_retorno', []);
    config()->set('varredura_judicial.fontes.tjce_esaj_primeiro_grau.pessoas', ['PJ']);
    expect(PessoasPorDocumento::da(new TjceEsajPrimeiroGrauFonte))->toBe(['PF', 'PJ']);
});

test('a ressalva nomeia o grau e o documento que sobra, e some quando o grau atende o tribunal inteiro', function () {
    expect(PessoasPorDocumento::nota([1 => ['PJ'], 2 => ['PF', 'PJ']], ['PF', 'PJ']))->toBe('1ª só CNPJ')
        ->and(PessoasPorDocumento::nota([1 => ['PF'], 2 => ['PJ']], ['PF', 'PJ']))->toBe('1ª só CPF · 2ª só CNPJ')
        ->and(PessoasPorDocumento::nota([1 => ['PF', 'PJ']], ['PF', 'PJ']))->toBeNull()
        // Tribunal que só atende CNPJ não precisa de ressalva no selo: a linha já diz.
        ->and(PessoasPorDocumento::nota([1 => ['PJ']], ['PJ']))->toBeNull();
});

test('a cobertura da vigilância marca o e-SAJ 1ª do CE como só CNPJ e deixa o PJe sem ressalva', function () {
    $ce = collect(app(TribunalRouter::class)->coberturaPorDocumento())->firstWhere('segmento', '8.06');
    $sistemas = collect($ce['sistemas'])->keyBy('codigo');

    expect($ce['graus'])->toBe([1, 2])
        ->and($sistemas['esaj']['graus'])->toBe([1, 2])
        ->and($sistemas['esaj']['nota'] ?? null)->toBe('1ª só CNPJ')
        ->and($sistemas['pje']['graus'])->toBe([1])
        ->and($sistemas['pje']['nota'] ?? null)->toBeNull();
});

test('a janela da busca por CPF/CNPJ mostra a ressalva ao lado do e-SAJ do CE', function () {
    $html = $this->actingAs(User::factory()->create())->get('/app/processos')->assertOk()->getContent();
    $dom = new DOMDocument;
    @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);
    $busca = (new DOMXPath($dom))->query('//*[@id="modal-cobertura-busca-processos"]')->item(0);
    $texto = preg_replace('/\s+/u', ' ', $busca->textContent);

    expect($texto)->toContain('TJCE')
        ->toContain('1ª e 2ª instância · 1ª só CNPJ')
        ->toContain('CPF / CNPJ');
    Http::assertNothingSent();
});
