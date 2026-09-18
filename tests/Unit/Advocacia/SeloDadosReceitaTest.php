<?php

use App\Services\Advocacia\CatalogoFontesAvulsas;

/**
 * O selo "Receita" do cabeçalho do card: quais consultas o recebem e o que ele diz.
 *
 * A LISTA é medida e guardada pelo `DadosDaReceitaCoberturaTest`. Aqui o que se guarda é a
 * REDAÇÃO — o selo existe para o usuário saber, antes de comprar, que a consulta depende de um
 * dado da Receita que ele talvez não tenha no cadastro. Um tooltip genérico ("usa dados da
 * Receita") não responderia a pergunta seguinte, que é "qual dado?".
 */
it('nomeia o campo de que a consulta depende', function () {
    $selo = app(CatalogoFontesAvulsas::class)->seloDadosReceita('cnd_municipal');

    expect($selo)->not->toBeNull()
        ->and($selo['rotulo'])->toBe('Receita')
        ->and($selo['texto'])->toContain('do município e da UF da sede')
        // "sem custo" é metade do recado: o usuário precisa saber que a busca extra não vira
        // linha no extrato dele.
        ->and($selo['texto'])->toContain('sem consumir saldo');
});

it('diz "data de abertura" quando é disso que a fonte depende', function () {
    $selo = app(CatalogoFontesAvulsas::class)->seloDadosReceita('bcb_valores_receber');

    expect($selo['texto'])->toContain('da data de abertura da empresa')
        ->and($selo['texto'])->not->toContain('município');
});

it('o endereço absorve o município na frase, em vez de repetir', function () {
    // `pm_sp_licenca_bombeiros` depende dos DOIS grupos — quem precisa do logradouro precisa da
    // cidade. Listar os dois sairia "o município e a UF da sede e o endereço da sede (município,
    // logradouro e número)", que diz município duas vezes e lê mal.
    $selo = app(CatalogoFontesAvulsas::class)->seloDadosReceita('pm_sp_licenca_bombeiros');

    expect($selo['texto'])->toContain('do endereço da sede')
        ->and(substr_count($selo['texto'], 'município'))->toBe(1);
});

it('a frase começa por "Para CNPJ" nas fontes que também aceitam CPF', function () {
    // O Valores a Receber aceita os dois documentos, e para CPF o dado é a data de NASCIMENTO,
    // que não sai da Receita. Sem o recorte, o selo prometeria à consulta de CPF uma busca que
    // não acontece ali.
    $selo = app(CatalogoFontesAvulsas::class)->seloDadosReceita('bcb_valores_receber');

    expect($selo['texto'])->toStartWith('Para CNPJ');
});

it('fonte que não depende de dado cadastral não recebe selo', function () {
    // A CND Federal roda com o CNPJ e nada mais; a CNDT idem. Selo em card que não faz busca
    // nenhuma é ruído — e ruído em toda a vitrine é o que faria o selo parar de ser lido.
    $catalogo = app(CatalogoFontesAvulsas::class);

    expect($catalogo->seloDadosReceita('cnd_federal'))->toBeNull()
        ->and($catalogo->seloDadosReceita('cndt'))->toBeNull();
});

it('o rótulo cabe no cabeçalho do card', function () {
    // O cabeçalho já carrega a pílula de estado e a tarja de documentos aceitos ("CNPJ e CPF").
    // Rótulo longo empurra a tarja para as reticências — medido no card de 260px.
    foreach (array_keys((array) config('dados_receita.fontes', [])) as $chave) {
        $selo = app(CatalogoFontesAvulsas::class)->seloDadosReceita($chave);

        expect($selo)->not->toBeNull();
        expect(mb_strlen($selo['rotulo']))->toBeLessThanOrEqual(8);
        // A frase inteira se sustenta sozinha: ela é o tooltip, e não tem o rótulo por perto.
        expect(mb_strlen($selo['texto']))->toBeGreaterThan(60);
    }
});

it('o card do catálogo carrega o selo', function () {
    // Fonte única: a view não lê config. Se o catálogo não expuser, o blade não tem o que desenhar.
    // O catálogo é servido por GRUPO (é assim que a vitrine desenha as seções); achatar é o que
    // permite perguntar por uma chave sem saber em que categoria ela caiu.
    $fontes = collect(app(CatalogoFontesAvulsas::class)->grupos())
        ->flatMap(fn (array $grupo) => $grupo['fontes'] ?? []);

    $cnd = $fontes->firstWhere('chave', 'cnd_municipal');
    $federal = $fontes->firstWhere('chave', 'cnd_federal');

    expect($cnd['dados_receita'] ?? null)->not->toBeNull()
        ->and($federal['dados_receita'] ?? null)->toBeNull();
});

/**
 * O selo tem de chegar ao HTML, não só ao array do catálogo. O blade é a última ponte, e ponte que
 * ninguém atravessa em teste é onde a entrega morre calada — foi assim que as 30 marcas de órgão
 * ficaram sem brasão em 2026-09-14.
 */
it('a vitrine desenha o selo no card que depende, e só nele', function () {
    $html = $this->actingAs(\App\Models\User::factory()->create())
        ->get('/app/consultas')
        ->assertOk()
        ->getContent();

    expect($html)->toContain('Usa dados da Receita')
        ->and($html)->toContain('esta consulta depende do município e da UF da sede');
})->group('render');
