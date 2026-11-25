<?php

use App\Services\Api\CatalogoApisProprias;
use App\Services\Api\Tabela\EspecificacaoPorLinha;
use App\Services\Consultas\FonteRegistry;
use App\Support\Api\EscoposApi;
use Illuminate\Foundation\Testing\RefreshDatabase;

/*
 * APIs por tribunal cadastradas numa TABELA (`config/api_tribunais.php`), não numa classe por
 * tribunal (Felipe, 21/11/2026). Cada linha vira uma spec da família; a porta só abre com
 * `aberta => true`, que se marca depois da prova com processo e sem processo.
 */
uses(RefreshDatabase::class);

function linhaTribunal(array $sobrescreve = []): array
{
    return array_merge([
        'familia' => 'esaj',
        'tribunal' => 'tjal',
        'grau' => 2,
        'uf' => 'AL',
        'estado' => 'de Alagoas',
        'site' => 'https://www.tjal.jus.br/',
        'aberta' => false,
        'sessao' => null,
        'notas' => [],
    ], $sobrescreve);
}

function specsDaTabela(): array
{
    return array_values(array_filter(
        app(CatalogoApisProprias::class)->todas(),
        // Só processos: as certidões da tabela (22/11/2026) têm o próprio teste, CatalogoCertidoesPorTabelaTest.
        fn ($spec) => $spec instanceof EspecificacaoPorLinha && ! $spec instanceof \App\Services\Api\EspecificacaoCertidaoTribunalPorLinha,
    ));
}

it('toda linha da tabela vira spec com fonte registrada e slug de processos', function () {
    $specs = specsDaTabela();
    expect($specs)->not->toBeEmpty();

    foreach ($specs as $spec) {
        expect(app(FonteRegistry::class)->get((string) $spec->chaveFonte()))
            ->not->toBeNull("a linha {$spec->slug()} aponta para a fonte {$spec->chaveFonte()}, que não existe")
            ->and($spec->slug())->toMatch('/^processos-[a-z0-9-]+$/');
    }
});

it('linha fechada nao abre porta', function () {
    config(['api_tribunais.processos' => [linhaTribunal(['aberta' => false])]]);
    $spec = app(CatalogoApisProprias::class)->porSlug('processos-tjal-segundo-grau');

    expect($spec)->not->toBeNull()
        ->and($spec->integravel())->toBeFalse()
        ->and(app(CatalogoApisProprias::class)->abertaPara($spec, null))->toBeFalse();
});

it('linha aberta abre porta e herda chave e slug da familia', function () {
    config(['api_tribunais.processos' => [linhaTribunal(['aberta' => true])]]);
    $spec = app(CatalogoApisProprias::class)->porSlug('processos-tjal-segundo-grau');

    expect($spec->integravel())->toBeTrue()
        ->and($spec->chaveFonte())->toBe('tjal_esaj_segundo_grau')
        ->and($spec->nome())->toBe('Processos judiciais: TJAL 2º grau');
});

it('linha com sessao logada nunca abre, mesmo marcada aberta', function () {
    config(['api_tribunais.processos' => [linhaTribunal(['aberta' => true, 'sessao' => 'govbr'])]]);

    expect(app(CatalogoApisProprias::class)->porSlug('processos-tjal-segundo-grau')->integravel())->toBeFalse();
});

it('mesmo slug numa classe e numa linha estoura em vez de apagar uma das duas', function () {
    // O TJAL 1º grau já tem classe própria (`EspecificacaoProcessosTjalPrimeiroGrau`).
    config(['api_tribunais.processos' => [linhaTribunal(['grau' => 1])]]);

    expect(fn () => app(CatalogoApisProprias::class)->todas())
        ->toThrow(LogicException::class, 'Slug de API repetido');
});

it('familia desconhecida estoura', function () {
    config(['api_tribunais.processos' => [linhaTribunal(['familia' => 'xpto'])]]);

    expect(fn () => app(CatalogoApisProprias::class)->todas())->toThrow(LogicException::class);
});

it('linha sem campo obrigatorio ou com grau invalido estoura', function () {
    config(['api_tribunais.processos' => [linhaTribunal(['grau' => 3])]]);
    expect(fn () => app(CatalogoApisProprias::class)->todas())->toThrow(InvalidArgumentException::class);

    $semUf = linhaTribunal();
    unset($semUf['uf']);
    config(['api_tribunais.processos' => [$semUf]]);
    expect(fn () => app(CatalogoApisProprias::class)->todas())->toThrow(InvalidArgumentException::class);
});

// Desde 09/11/2026 a fonte sensível tem escopo (o gate é a liberação por conta, na execução). A
// linha da tabela tem de chegar ao catálogo de escopos MARCADA como sensível, igual às classes.
it('fonte sensivel cadastrada na tabela chega ao catalogo de escopos marcada como sensivel', function () {
    $sensivel = array_key_first(array_filter((array) config('advocacia.fontes_sensiveis')));
    config(['api_tribunais.processos' => [linhaTribunal([
        'aberta' => true, 'chave_fonte' => $sensivel, 'slug' => 'processos-teste-sensivel-segundo-grau',
    ])]]);

    expect(app(CatalogoApisProprias::class)->porSlug('processos-teste-sensivel-segundo-grau'))->not->toBeNull()
        ->and(app(EscoposApi::class)->emissiveis()['consultas:processos-teste-sensivel-segundo-grau']['sensivel'] ?? null)->toBeTrue();
});

it('familia eproc deriva a chave e soma as notas do eproc', function () {
    config(['api_tribunais.processos' => [linhaTribunal([
        'familia' => 'eproc', 'tribunal' => 'tjrj', 'grau' => 2, 'uf' => 'RJ', 'estado' => 'do Rio de Janeiro',
    ])]]);
    $spec = app(CatalogoApisProprias::class)->porSlug('processos-tjrj-segundo-grau');

    expect($spec)->not->toBeNull()
        ->and($spec->chaveFonte())->toBe('tjrj_eproc_segundo_grau')
        ->and(collect($spec->notas())->pluck('titulo')->all())->toContain('O prazo vem escrito no evento');
});

it('familia eproc aceita chave e slug fora do padrao, como o TRF2 por secao', function () {
    config(['api_tribunais.processos' => [linhaTribunal([
        'familia' => 'eproc', 'tribunal' => 'trf2', 'grau' => 1, 'uf' => 'ES', 'estado' => 'do Espírito Santo',
        'chave_fonte' => 'trf2_eproc_es_primeiro_grau', 'slug' => 'processos-trf2-es-primeiro-grau',
    ])]]);
    $spec = app(CatalogoApisProprias::class)->porSlug('processos-trf2-es-primeiro-grau');

    expect($spec?->chaveFonte())->toBe('trf2_eproc_es_primeiro_grau');
});

it('familia pje deriva a chave pje e publica processo so quando a fonte reconhece numero', function () {
    config(['api_tribunais.processos' => [
        linhaTribunal(['familia' => 'pje', 'tribunal' => 'tjpe', 'grau' => 1, 'uf' => 'PE', 'estado' => 'de Pernambuco']),
        linhaTribunal(['familia' => 'pje', 'tribunal' => 'tjdft', 'grau' => 1, 'uf' => 'DF', 'estado' => 'do Distrito Federal']),
    ]]);
    $catalogo = app(CatalogoApisProprias::class);
    $pe = $catalogo->porSlug('processos-tjpe-primeiro-grau');
    $df = $catalogo->porSlug('processos-tjdft-primeiro-grau');

    expect($pe->chaveFonte())->toBe('tjpe_pje_primeiro_grau')
        ->and(collect($pe->parametros())->pluck('nome')->all())->toContain('cpf_cnpj', 'processo')
        ->and($df->chaveFonte())->toBe('tjdft_pje_primeiro_grau')
        ->and(collect($df->parametros())->pluck('nome')->all())->toContain('cpf_cnpj')
        ->and(collect($df->parametros())->pluck('nome')->all())->not->toContain('processo');
});

it('a resposta publicada da pje so cita campos que o bloco real do PJe tem', function () {
    // Medido em 21/11/2026 nos blocos guardados de TJDFT, TJPE, TJCE e TRF3 1º grau (Positiva).
    $topo = ['status', 'nada_consta', 'total_registros', 'total_detalhados', 'registros', 'pagina_atual',
        'total_paginas', 'tem_mais_paginas', 'relacao_parcial', 'relacao_limitada', 'mensagem'];
    $linha = ['processo', 'classe', 'assunto', 'partes', 'ultima_movimentacao', 'total_movimentacoes',
        'foro', 'vara', 'distribuicao', 'juiz', 'parte_consultada'];
    config(['api_tribunais.processos' => [
        linhaTribunal(['familia' => 'pje', 'tribunal' => 'trf3', 'grau' => 1, 'uf' => 'SP', 'estado' => 'de São Paulo']),
    ]]);
    $spec = app(CatalogoApisProprias::class)->porSlug('processos-trf3-primeiro-grau');

    foreach ($spec->camposResposta() as $campo) {
        $caminho = $campo['caminho'];
        if (str_starts_with($caminho, 'registros[].')) {
            expect($linha)->toContain(substr($caminho, strlen('registros[].')));
        } else {
            expect($topo)->toContain($caminho);
        }
    }
    expect(collect($spec->notas())->pluck('titulo')->all())->toContain('Não é certidão')
        ->and(implode(' ', $spec->descricao()))->not->toContain('e-SAJ');
});

it('familia avulsa exige chave e slug na linha', function () {
    config(['api_tribunais.processos' => [linhaTribunal(['familia' => 'avulsa', 'tribunal' => 'trf1', 'grau' => 1])]]);

    expect(fn () => app(CatalogoApisProprias::class)->todas())->toThrow(InvalidArgumentException::class);
});

it('familia avulsa usa os campos da linha e diz os dois graus quando a fonte atende os dois', function () {
    config(['api_tribunais.processos' => [linhaTribunal([
        'familia' => 'avulsa', 'tribunal' => 'trf1', 'grau' => 1, 'uf' => 'DF', 'estado' => 'da 1ª Região',
        'chave_fonte' => 'trf1_pje_processos', 'slug' => 'processos-trf1-primeiro-grau',
        'campos' => [['caminho' => 'registros[].instancia', 'tipo' => 'string', 'descricao' => 'Grau do processo.']],
    ])]]);
    $spec = app(CatalogoApisProprias::class)->porSlug('processos-trf1-primeiro-grau');

    expect($spec->chaveFonte())->toBe('trf1_pje_processos')
        ->and(collect($spec->camposResposta())->pluck('caminho')->all())->toBe(['registros[].instancia'])
        ->and($spec->nome())->toBe('Processos judiciais: TRF1 (1º e 2º grau)');
});
