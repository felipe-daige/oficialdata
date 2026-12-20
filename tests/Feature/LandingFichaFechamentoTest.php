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
            ->and(array_unique(array_column($ficha['linhas'], 'rotulo')))->toHaveCount(8)
            ->and($ficha['destaque'])->toBe($chave === 'home' ? 'Alfa Logística?' : 'investigue.')
            ->and(json_encode($ficha, JSON_UNESCAPED_UNICODE))->not->toContain('—', 'Banco Central', 'Valores a receber', 'R$ 312,00');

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
    File::ensureDirectoryExists($temporario.'/binary_files/exemplos');
    app()->usePublicPath($temporario);

    try {
        expect(FichaFechamento::exemploPdfUrl('home'))->toBeNull()
            ->and(FichaFechamento::para('home')['pdf'])->toBeNull();

        File::put($temporario.'/binary_files/exemplos/relatorio-exemplo-home.pdf', '%PDF-1.4');
        expect(FichaFechamento::exemploPdfUrl('home'))->toBe(asset('binary_files/exemplos/relatorio-exemplo-home.pdf'))
            ->and(FichaFechamento::exemploPdfUrl('advocacia'))->toBeNull();
    } finally {
        app()->usePublicPath($publico);
        File::deleteDirectory($temporario);
    }
});

it('tem o PDF de exemplo de cada fechamento, com a pessoa da ficha', function () {
    // Os PDFs moram em public/binary_files (bind-mount dos contêineres); public/exemplos não chega à produção.
    foreach (['home', 'advocacia', 'imobiliarias', 'credito-e-cobranca', 'empresas'] as $chave) {
        $arquivo = public_path("binary_files/exemplos/relatorio-exemplo-{$chave}.pdf");
        expect(is_file($arquivo))->toBeTrue("falta o PDF de {$chave}")
            ->and(file_get_contents($arquivo, length: 5))->toBe('%PDF-')
            ->and(FichaFechamento::para($chave)['pdf'])->toBe(asset("binary_files/exemplos/relatorio-exemplo-{$chave}.pdf"));
    }
});

it('conta na home as mesmas APIs abertas da página de APIs', function () {
    $abertas = count(app(CatalogoApisProprias::class)->abertasNaVitrine());

    $this->get('/')->assertOk()->assertSee($abertas.' consultas prontas por API');
    $this->get('/apis')->assertOk()->assertSee($abertas.' consultas já respondem por API.');
});
