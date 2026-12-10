<?php

use App\Services\Api\CatalogoApisProprias;
use App\Support\Landing\FichaFechamento;
use App\Support\Landing\PaginasPublico;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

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
    $publico = public_path();
    $temporario = sys_get_temp_dir().'/ficha-fechamento-'.Str::uuid();
    File::ensureDirectoryExists($temporario.'/exemplos');
    app()->usePublicPath($temporario);

    try {
        expect(FichaFechamento::exemploPdfUrl())->toBeNull();

        File::put($temporario.'/exemplos/relatorio-exemplo.pdf', '%PDF-1.4');
        expect(FichaFechamento::exemploPdfUrl())->toBe(asset('exemplos/relatorio-exemplo.pdf'));
    } finally {
        app()->usePublicPath($publico);
        File::deleteDirectory($temporario);
    }
});

it('conta na home as mesmas APIs abertas da página de APIs', function () {
    $abertas = count(app(CatalogoApisProprias::class)->abertasNaVitrine());

    $this->get('/')->assertOk()->assertSee($abertas.' consultas prontas por API');
    $this->get('/apis')->assertOk()->assertSee($abertas.' consultas já respondem por API.');
});
