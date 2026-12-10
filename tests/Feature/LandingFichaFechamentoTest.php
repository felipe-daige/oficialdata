<?php

use App\Support\Landing\FichaFechamento;
use App\Support\Landing\PaginasPublico;

it('tem a ficha do fechamento da home e dos quatro públicos', function () {
    foreach (['home', ...PaginasPublico::SLUGS] as $chave) {
        $ficha = FichaFechamento::para($chave);

        expect($ficha['linhas'])->toHaveCount(8)
            ->and(count($ficha['atencao']))->toBeIn([1, 2])
            ->and($ficha['titulo'])->toEndWith(',')
            ->and(json_encode($ficha, JSON_UNESCAPED_UNICODE))->not->toContain('—');

        foreach ($ficha['linhas'] as $linha) {
            expect(PaginasPublico::ICONES)->toHaveKey($linha['icone']);
        }
    }
});

it('usa no fechamento a mesma pessoa do topo de cada público', function () {
    foreach (PaginasPublico::SLUGS as $slug) {
        $topo = PaginasPublico::find($slug)['ficha'];
        $fecho = FichaFechamento::para($slug);

        expect($fecho['nome'])->toBe($topo['nome'])
            ->and($fecho['iniciais'])->toBe($topo['iniciais']);
    }
});

it('recusa chave desconhecida', function () {
    FichaFechamento::para('contador');
})->throws(InvalidArgumentException::class);

it('só oferece o PDF de exemplo quando o arquivo existe', function () {
    expect(FichaFechamento::exemploPdfUrl())->toBeNull();
});
