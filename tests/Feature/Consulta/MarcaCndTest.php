<?php

use App\Support\Consultas\MarcaCnd;
use App\Support\Uf;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Str;

it('identifica o estado consultado mesmo quando a sede fica em outra UF', function () {
    $marca = MarcaCnd::para('cnd_estadual', [
        '_alvo_contexto' => ['uf' => 'MS', 'municipio' => 'Naviraí'],
        'endereco' => ['uf' => 'SC', 'municipio' => 'Itajaí'],
    ]);

    expect($marca['nome'])->toContain('Mato Grosso do Sul')
        ->and($marca['logo'])->toContain('estado-ms');
});

it('usa a prefeitura consultada com cidade e UF em conjunto', function () {
    $marca = MarcaCnd::para('cnd_municipal', [
        '_alvo_contexto' => ['uf' => 'SC', 'municipio' => 'ITAJAÍ'],
        'endereco' => ['uf' => 'SP', 'municipio' => 'São Paulo'],
    ]);

    expect($marca['nome'])->toContain('Itajaí')
        ->and($marca['logo'])->toContain('4208203');
});

it('prioriza a localização da resposta e reconhece os caminhos próprios', function () {
    $dados = [
        'cnd_municipal_direta' => ['uf' => 'MG', 'municipio' => 'Piumhi'],
        '_alvo_contexto' => ['uf' => 'SP', 'municipio' => 'São Paulo'],
    ];

    expect(MarcaCnd::para('cnd_municipal_direta', $dados)['nome'])->toContain('Piumhi')
        ->and(MarcaCnd::para('cnd_estadual_direta_mg', [])['nome'])->toContain('Minas Gerais');
});

it('reconhece resultados antigos e aliases do catálogo sem confundir homônimos', function () {
    expect(MarcaCnd::para('cnd_municipal', ['endereco' => ['uf' => 'RJ', 'municipio' => 'Rio de Janeiro']])['logo'])
        ->toBe(MarcaCnd::para('cnd_municipal', ['endereco' => ['uf' => 'RJ', 'municipio' => 'Rio Janeiro']])['logo'])
        ->and(MarcaCnd::para('cnd_municipal', ['endereco' => ['uf' => 'SC', 'municipio' => 'São Paulo']]))->toBeNull();
});

it('não inventa prefeitura quando falta o lugar ou há apenas uma sede em outra UF', function () {
    expect(MarcaCnd::para('cnd_municipal', []))->toBeNull()
        ->and(MarcaCnd::para('cnd_municipal', [
            '_alvo_contexto' => ['uf' => 'MS'],
            'endereco' => ['uf' => 'SP', 'municipio' => 'São Paulo'],
        ]))->toBeNull()
        ->and(MarcaCnd::para('cnd_federal', ['uf' => 'SP']))->toBeNull();
});

it('possui marca local para as 27 UFs e todos os municípios dos dois caminhos de CND', function () {
    foreach (Uf::TODAS as $uf) {
        $marca = MarcaCnd::para('cnd_estadual', ['uf' => $uf]);
        expect($marca)->not->toBeNull()
            ->and(is_file(public_path($marca['logo'])))->toBeTrue();
    }

    $municipios = array_unique(array_merge(
        array_keys(config('consultas.cnd_municipal.slugs')),
        array_keys(config('consultas.cnd_municipal_direta.municipios')),
    ));
    foreach ($municipios as $municipio) {
        [$uf, $cidade] = explode(':', $municipio);
        $marca = MarcaCnd::para('cnd_municipal', ['uf' => $uf, 'municipio' => $cidade]);
        expect($marca, $municipio)->not->toBeNull()
            ->and(is_file(public_path($marca['logo'])))->toBeTrue()
            ->and(Str::startsWith($marca['logo'], 'images/orgaos/territorios/'))->toBeTrue();
    }
});

it('renderiza o arquivo local com identificação e fundo preservado no tema escuro', function () {
    $marca = MarcaCnd::para('cnd_municipal', ['uf' => 'SP', 'municipio' => 'São Paulo']);
    $html = Blade::render('<x-icone-fonte chave="cnd_municipal" :marca-institucional="$marca" :px="52" />', compact('marca'));

    expect($html)->toContain(\App\Support\LogoMiniatura::caminho($marca['logo']))
        ->toContain('Prefeitura de São Paulo')
        ->toContain('background-color: var(--fonte-logo-fundo)')
        ->not->toContain('background-color: #ffffff');
});
