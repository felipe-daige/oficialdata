<?php

use App\Services\Djen\TjbaMilitanciaCarteira;
use Illuminate\Support\Facades\Http;

beforeEach(fn () => Http::preventStrayRequests());

function atuacaoMilitanciaTeste(int $evento = 1): array
{
    return ['numProcesso' => '00112610720248050001', 'numOAB' => '60205', 'ufOAB' => 'BA',
        'situacaoProcesso' => 'Arquivado', 'dtHabInicio' => $evento === 1 ? '22/01/2024' : '23/01/2024'];
}

it('conta processos únicos separadamente dos registros de atuação e mantém todos os períodos', function () {
    Http::fakeSequence()->push(['paginaAtual' => 0, 'totalItens' => 2, 'totalPaginas' => 1,
        'itens' => [atuacaoMilitanciaTeste(), atuacaoMilitanciaTeste(2)]]);
    $r = (new TjbaMilitanciaCarteira)->consultar('BA60205', '01/01/2000', '04/10/2026');
    expect($r['total_linhas'])->toBe(2)->and($r['total_processos'])->toBe(1)
        ->and($r['processos'][0]['atuacoes'])->toHaveCount(2)->and($r['relacao_integral'])->toBeTrue();
    Http::assertSent(fn ($req) => $req['numOAB'] === '60205' && $req['ufOAB'] === 'BA');
});

it('rejeita filtro divergente sem aceitar a carteira', function () {
    $item = atuacaoMilitanciaTeste();
    $item['numOAB'] = '123';
    Http::fakeSequence()->push(['paginaAtual' => 0, 'totalItens' => 1, 'totalPaginas' => 1, 'itens' => [$item]]);
    expect(fn () => (new TjbaMilitanciaCarteira)->consultar('BA60205', '01/01/2000', '04/10/2026'))->toThrow(RuntimeException::class, 'OAB');
});

it('preserva identificador R1 da origem associado ao CNJ sem inventar grau', function () {
    $item = atuacaoMilitanciaTeste();
    $item['numProcesso'] .= 'R1';
    Http::fakeSequence()->push(['paginaAtual' => 0, 'totalItens' => 1, 'totalPaginas' => 1, 'itens' => [$item]]);
    $r = (new TjbaMilitanciaCarteira)->consultar('BA60205', '01/01/2000', '04/10/2026');
    expect($r['processos'][0]['processo'])->toBe('00112610720248050001')
        ->and($r['processos'][0]['atuacoes'][0]['identificador_origem'])->toBe('00112610720248050001R1')
        ->and($r['processos'][0])->not->toHaveKey('grau');
});

it('percorre toda a relação maior que mil linhas e recusa total que muda entre páginas', function () {
    $primeira = ['paginaAtual' => 0, 'totalItens' => 1001, 'totalPaginas' => 2,
        'itens' => array_fill(0, 1000, atuacaoMilitanciaTeste())];
    $ultima = ['paginaAtual' => 1, 'totalItens' => 1001, 'totalPaginas' => 2, 'itens' => [atuacaoMilitanciaTeste(2)]];
    Http::fakeSequence()->push($primeira)->push($ultima)->push($primeira)->push(array_replace($ultima, ['totalItens' => 1002]));
    $r = (new TjbaMilitanciaCarteira)->consultar('BA60205', '01/01/2000', '04/10/2026');
    expect($r['total_linhas'])->toBe(1001)->and($r['paginas'])->toBe(2)->and($r['total_processos'])->toBe(1);
    Http::assertSent(fn ($req) => $req['pagina'] === 1);
    expect(fn () => (new TjbaMilitanciaCarteira)->consultar('BA60205', '01/01/2000', '04/10/2026'))->toThrow(RuntimeException::class, 'contagem mudou');
});

it('rejeita página incompleta e valida o período antes de chamar a origem', function () {
    Http::fakeSequence()->push(['paginaAtual' => 0, 'totalItens' => 2, 'totalPaginas' => 1, 'itens' => [atuacaoMilitanciaTeste()]]);
    expect(fn () => (new TjbaMilitanciaCarteira)->consultar('BA60205', '01/01/2000', '04/10/2026'))->toThrow(RuntimeException::class, 'incompleta');
    expect(fn () => (new TjbaMilitanciaCarteira)->consultar('BA60205', '31/02/2026', '04/10/2026'))->toThrow(RuntimeException::class, 'datas');
    Http::assertSentCount(1);
});
