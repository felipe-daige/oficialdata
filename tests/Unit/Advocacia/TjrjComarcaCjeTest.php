<?php

use App\Services\Consultas\Tjrj\ComarcaCje;

beforeEach(function () {
    // O `.env` de produção é montado no app-test e a env real vence o Dotenv: o teste declara o
    // mundo que descreve — [[project-teste-dispara-rpa-producao]].
    config()->set('advocacia.tjrj.comarcas', [
        'Petrópolis' => 398,
        'Nova Iguaçu / Mesquita' => 396,
        'Porto Real - Quatis' => 2218,
        'Volta Redonda' => 405,
    ]);
    config()->set('advocacia.tjrj.comarca_por_municipio', [
        'RIO DE JANEIRO' => 'Capital',
        'PETROPOLIS' => 'Petrópolis',
    ]);
});

it('manda Capital, Niterói e Campos para a PORTA PRÓPRIA, sem id de select', function (string $municipio, string $grafia) {
    $comarca = ComarcaCje::porMunicipio($municipio, 'RJ');

    expect($comarca?->ramo)->toBe(ComarcaCje::RAMO_CAPITAL)
        // 🔴 A grafia do query string é SEM acento, e é a mesma que a revenda InfoSimples exige.
        ->and($comarca?->comarca)->toBe($grafia)
        // No ramo da Capital não há `<select name="Comarca">`: a porta já escolheu.
        ->and($comarca?->id)->toBeNull();
})->with([
    ['RIO DE JANEIRO', 'Capital'],
    ['Niterói', 'Niteroi'],
    ['NITEROI', 'Niteroi'],
    ['CAMPOS DOS GOYTACAZES', 'Campos'],
]);

it('resolve a Capital mesmo quando o mapa legado já a traduziu para "Capital"', function () {
    // Regressão: `comarca_por_municipio` (que a revenda já usava) devolve a COMARCA, não o
    // município. Com a tabela indexada só por município, a Capital resolvia pelo mapa e caía fora
    // logo depois — justamente a comarca que motivou o produto.
    expect(ComarcaCje::porMunicipio('RIO DE JANEIRO', 'RJ')?->comarca)->toBe('Capital');
});

it('resolve município do interior no id do select', function () {
    $comarca = ComarcaCje::porMunicipio('PETROPOLIS', 'RJ');

    expect($comarca?->ramo)->toBe(ComarcaCje::RAMO_INTERIOR)
        ->and($comarca?->id)->toBe(398)
        ->and($comarca?->rotulo)->toBe('Petrópolis');
});

it('lê o rótulo COMPOSTO pelos dois municípios que ele declara', function (string $municipio, int $id) {
    // O portal escreve a comarca plural no próprio rótulo, e é assim que a sede é achada sem um
    // mapa município→comarca de 92 linhas.
    expect(ComarcaCje::porMunicipio($municipio, 'RJ')?->id)->toBe($id);
})->with([
    ['NOVA IGUACU', 396],
    ['MESQUITA', 396],
    ['PORTO REAL', 2218],
    ['QUATIS', 2218],
]);

it('não resolve fora do RJ — nem para município de nome igual ao de uma comarca fluminense', function () {
    // 🔴 Sem a UF na chave, "Campos" de outro estado entraria na porta de Campos dos Goytacazes e o
    // requerimento sairia no tribunal errado.
    expect(ComarcaCje::porMunicipio('CAMPOS', 'MG'))->toBeNull()
        ->and(ComarcaCje::porMunicipio('VOLTA REDONDA', 'SP'))->toBeNull();
});

it('devolve null quando o município não é comarca nenhuma, em vez de chutar a vizinha', function () {
    // Chutar protocolaria um ato no tribunal errado, e a certidão voltaria "nada consta" de uma
    // comarca onde o alvo nunca teve processo.
    expect(ComarcaCje::porMunicipio('CIDADE QUE NAO EXISTE', 'RJ'))->toBeNull()
        ->and(ComarcaCje::porMunicipio('', 'RJ'))->toBeNull();
});

it('ignora acento, caixa e espaço duplo do cadastro', function () {
    expect(ComarcaCje::porMunicipio('  petrópolis  ', 'rj')?->id)->toBe(398)
        ->and(ComarcaCje::porMunicipio('Nova  Iguaçu', 'RJ')?->id)->toBe(396);
});

it('🔴 só a CAPITAL usa a lista grande de finalidades — Niterói e Campos usam a do interior', function () {
    // As três entram pela MESMA porta própria e caem na mesma tela (`/finalidadePessoa`), mas o
    // seletor de Niterói e Campos traz a lista do INTERIOR. Medido em 2026-09-18 depois de a
    // primeira certidão de Niterói falhar com "Favor selecionar a finalidade para iniciar o
    // requerimento": o id 172 (Auditoria) não existe lá. Porta e lista são coisas independentes.
    expect(ComarcaCje::porMunicipio('RIO DE JANEIRO', 'RJ')?->usaFinalidadeDaCapital())->toBeTrue()
        ->and(ComarcaCje::porMunicipio('NITEROI', 'RJ')?->usaFinalidadeDaCapital())->toBeFalse()
        ->and(ComarcaCje::porMunicipio('CAMPOS DOS GOYTACAZES', 'RJ')?->usaFinalidadeDaCapital())->toBeFalse()
        ->and(ComarcaCje::porMunicipio('PETROPOLIS', 'RJ')?->usaFinalidadeDaCapital())->toBeFalse()
        // ...mas as três seguem no ramo da porta própria, sem id de select.
        ->and(ComarcaCje::porMunicipio('NITEROI', 'RJ')?->ramo)->toBe(ComarcaCje::RAMO_CAPITAL)
        ->and(ComarcaCje::porMunicipio('NITEROI', 'RJ')?->id)->toBeNull();
});
