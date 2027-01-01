<?php

use App\Services\Api\CatalogoApisProprias;
use App\Services\Api\EspecificacaoCertidaoTribunalPorLinha;
use Illuminate\Foundation\Testing\RefreshDatabase;

/*
 * APIs de CERTIDÃO por tribunal cadastradas como linha de `config('api_tribunais.certidoes')`
 * (desenho de 21/11/2026, item 3). A doc sai da fonte: descrição e especificidades de
 * `advocacia.catalogo_fontes`, dados de PF de `advocacia.requisitos_pf` e o que a Receita completa
 * de `dados_receita.fontes`. Linha nasce fechada; abre com PDF emitido no CNPJ da casa.
 */
uses(RefreshDatabase::class);

function linhaCertidao(array $sobrescreve = []): array
{
    return array_merge([
        'familia' => 'certidao',
        'tribunal' => 'tjba',
        'grau' => 1,
        'uf' => 'BA',
        'estado' => 'da Bahia',
        'site' => 'https://www.tjba.jus.br/',
        'chave_fonte' => 'certidao_tjba_criminal',
        'slug' => 'certidao-tjba-criminal',
        'aberta' => false,
    ], $sobrescreve);
}

function specCertidao(array $sobrescreve = []): EspecificacaoCertidaoTribunalPorLinha
{
    $linha = linhaCertidao($sobrescreve);
    config(['api_tribunais.certidoes' => [$linha]]);

    return app(CatalogoApisProprias::class)->porSlug($linha['slug']);
}

it('familia certidao exige chave_fonte e slug na linha', function () {
    config(['api_tribunais.certidoes' => [linhaCertidao(['slug' => null])]]);

    expect(fn () => app(CatalogoApisProprias::class)->todas())
        ->toThrow(InvalidArgumentException::class, 'chave_fonte');
});

it('linha de certidao vira spec com slug, chave, porta fechada e o nucleo da resposta', function () {
    $spec = specCertidao();

    expect($spec->chaveFonte())->toBe('certidao_tjba_criminal')
        ->and($spec->integravel())->toBeFalse()
        ->and($spec->nome())->toContain('TJBA')
        ->and(collect($spec->camposResposta())->pluck('caminho')->all())
        ->toContain('status', 'nada_consta', 'certidao_codigo', 'emissao_data', 'data_validade', 'mensagem');
});

it('linha de certidao marcada aberta abre a porta', function () {
    expect(specCertidao(['aberta' => true])->integravel())->toBeTrue();
});

it('publica cpf_cnpj, nome obrigatorio para CPF e os dados de PF que a fonte exige', function () {
    $parametros = collect(specCertidao()->parametros())->keyBy('nome');

    expect($parametros->keys()->all())
        ->toContain('cpf_cnpj', 'nome', 'rg', 'orgao_expedidor', 'nacionalidade', 'estado_civil', 'nome_mae')
        ->and($parametros['cpf_cnpj']['obrigatorio'])->toBeTrue()
        ->and($parametros['nome']['obrigatorio_pf'])->toBeTrue()
        ->and($parametros['nome_mae']['obrigatorio'])->toBeFalse()
        ->and($parametros['nome_mae']['descricao'])->toContain('CPF');
});

it('fonte que le o municipio da sede publica municipio para CPF', function () {
    $municipio = collect(specCertidao([
        'chave_fonte' => 'certidao_tjba_civel', 'slug' => 'certidao-tjba-civel',
    ])->parametros())->firstWhere('nome', 'municipio');

    expect($municipio)->not->toBeNull()
        ->and($municipio['descricao'])->toContain('Receita Federal');
});

it('fonte que le o endereco publica logradouro e numero', function () {
    $nomes = collect(specCertidao([
        'tribunal' => 'tjrs', 'uf' => 'RS', 'estado' => 'do Rio Grande do Sul',
        'chave_fonte' => 'certidao_tjrs_civel', 'slug' => 'certidao-tjrs-civel',
    ])->parametros())->pluck('nome')->all();

    expect($nomes)->toContain('logradouro', 'numero_endereco');
});

it('fonte com RG ou CIN publica as duas alternativas', function () {
    $parametros = collect(specCertidao([
        'tribunal' => 'tjsp', 'uf' => 'SP', 'estado' => 'de São Paulo',
        'chave_fonte' => 'certidao_tjsp_civel_direta', 'slug' => 'certidao-tjsp-civel',
    ])->parametros())->keyBy('nome');

    expect($parametros->keys()->all())->toContain('rg', 'cin_expedicao')
        ->and($parametros['rg']['descricao'])->toContain('`cin_expedicao`');
});

it('fonte de duas etapas avisa que o tribunal analisa o pedido', function () {
    $spec = specCertidao([
        'tribunal' => 'tjal', 'uf' => 'AL', 'estado' => 'de Alagoas',
        'chave_fonte' => 'certidao_tjal_civel', 'slug' => 'certidao-tjal-civel',
    ]);

    expect(collect($spec->notas())->pluck('titulo')->all())->toContain('O tribunal analisa o pedido');
});

it('fonte so de pessoa fisica avisa que so aceita CPF', function () {
    $spec = specCertidao([
        'tribunal' => 'tjrs', 'uf' => 'RS', 'estado' => 'do Rio Grande do Sul',
        'chave_fonte' => 'certidao_tjrs_criminal', 'slug' => 'certidao-tjrs-criminal',
    ]);

    expect(implode(' ', $spec->descricao()))->toContain('Só CPF')
        ->and($spec->exemploRequisicao()['cpf_cnpj'])->toHaveLength(11);
});

it('reaproveita as especificidades do catalogo como avisos, sem emoji', function () {
    $notas = collect(specCertidao()->notas());

    expect($notas->pluck('titulo')->all())->toContain('Só condenação final')
        ->and(json_encode($notas->all(), JSON_UNESCAPED_UNICODE))->not->toMatch('/[\x{1F534}\x{1F7E2}\x{1F7E1}\x{26A0}]/u');
});

it('texto publicado sem travessao', function () {
    foreach ([
        ['chave_fonte' => 'certidao_tjba_criminal', 'slug' => 'certidao-tjba-criminal'],
        ['tribunal' => 'tjal', 'uf' => 'AL', 'estado' => 'de Alagoas', 'chave_fonte' => 'certidao_tjal_civel', 'slug' => 'certidao-tjal-civel'],
        ['tribunal' => 'tjrs', 'uf' => 'RS', 'estado' => 'do Rio Grande do Sul', 'chave_fonte' => 'certidao_tjrs_civel', 'slug' => 'certidao-tjrs-civel'],
    ] as $linha) {
        $spec = specCertidao($linha);
        $texto = json_encode([$spec->nome(), $spec->resumo(), $spec->descricao(), $spec->parametros(), $spec->notas()], JSON_UNESCAPED_UNICODE);

        expect($texto)->not->toContain('—', $linha['slug']);
    }
});

function specsCertidaoDaTabela(): array
{
    return array_values(array_filter(
        app(CatalogoApisProprias::class)->todas(),
        fn ($spec) => $spec instanceof EspecificacaoCertidaoTribunalPorLinha,
    ));
}

it('a tabela traz as 75 certidoes de caminho nosso, cada uma com fonte registrada e slug de certidao', function () {
    $specs = specsCertidaoDaTabela();

    expect($specs)->toHaveCount(75);
    foreach ($specs as $spec) {
        $fonte = app(\App\Services\Consultas\FonteRegistry::class)->get((string) $spec->chaveFonte());
        $linha = collect(config('api_tribunais.certidoes'))->firstWhere('slug', $spec->slug());
        // Revenda fica para depois; TJMG tem classe própria. O eproc depende do gov.br da casa: só entra
        // em linha que declara a sessão, fechada ou com a liberação expressa do Felipe.
        $declaraSessao = ($linha['sessao'] ?? null) === 'govbr'
            && (! ($linha['aberta'] ?? false) || ($linha['sessao_liberada'] ?? false) === true);
        $proibidos = $declaraSessao ? ['infosimples', 'rpa_tjmg'] : ['infosimples', 'rpa_tjmg', 'eproc_certidoes'];

        expect($fonte)->not->toBeNull($spec->slug())
            ->and($spec->slug())->toMatch('/^certidao-[a-z0-9-]+$/')
            ->and($fonte->provider())->not->toBeIn($proibidos, $spec->slug());
    }
});

it('o dicionario de pessoa fisica cobre todo requisito das certidoes da tabela', function () {
    foreach (specsCertidaoDaTabela() as $spec) {
        foreach ($spec->parametros() as $parametro) {
            expect($parametro['descricao'])->not->toContain('exigido pela origem', "{$spec->slug()}: `{$parametro['nome']}`");
        }
    }
});

it('toda certidao da tabela cai na faixa propria de preco', function () {
    foreach (specsCertidaoDaTabela() as $spec) {
        expect(\App\Support\Api\FaixaPrecoApi::precoDe((string) $spec->chaveFonte()))
            ->toBe((float) config('api.faixa_propria_avulsa'), $spec->slug());
    }
});

it('texto de todas as certidoes da tabela sem travessao', function () {
    foreach (specsCertidaoDaTabela() as $spec) {
        expect(json_encode([$spec->nome(), $spec->resumo(), $spec->descricao(), $spec->parametros(), $spec->notas()], JSON_UNESCAPED_UNICODE))
            ->not->toContain('—', $spec->slug());
    }
});

it('fonte com entrega por e-mail avisa que o PDF chega horas depois', function () {
    $spec = specCertidao([
        'tribunal' => 'cjf', 'uf' => 'BR', 'estado' => 'do Brasil',
        'chave_fonte' => 'certidao_trf_direta', 'slug' => 'certidao-justica-federal-civel',
    ]);

    expect(collect($spec->notas())->pluck('titulo')->all())->toContain('O PDF chega horas depois');
});

it('nada_consta e mensagem sao declarados anulaveis, porque TRF3, TRF6 e TJES nao os devolvem', function () {
    // Medido na prova de 22/11/2026: o normalizado do TRF3/TRF6 traz só `status`, e o do TJES vem sem `mensagem`.
    $campos = collect(specCertidao()->camposResposta())->keyBy('caminho');

    expect($campos['nada_consta']['nulo'] ?? false)->toBeTrue()
        ->and($campos['mensagem']['nulo'] ?? false)->toBeTrue()
        ->and($campos['status']['nulo'] ?? false)->toBeFalse();
});

it('certidoes provadas em 21-22/11 respondem 401 e as sem prova seguem 404', function () {
    foreach (['certidao-tjdft-civel', 'certidao-tjba-criminal', 'certidao-tjal-civel', 'certidao-trf6-civel', 'certidao-tjes-primeiro-grau', 'certidao-tjsp-criminal', 'certidao-justica-federal-civel', 'certidao-tjmt-civel', 'certidao-tjgo-civel-primeiro-grau-pf', 'certidao-tjsp-inventarios', 'certidao-justica-federal-eleitoral', 'certidao-tjrs-criminal', 'certidao-tjba-inventario', 'certidao-tjrj-criminal', 'certidao-tjrs-civel', 'certidao-tjrj-falencia', 'certidao-tjsp-civel', 'certidao-tjms-falencia', 'certidao-tjms-inventarios'] as $slug) {
        $this->postJson("/v1/consultas/{$slug}", [])->assertStatus(401);
    }
    // O TJMS cível abriu em 24/11/2026 com a sessão gov.br liberada pelo Felipe (pedidos 156 e 157).
    $this->postJson('/v1/consultas/certidao-tjms-civel', [])->assertStatus(401);
    // TJTO exige login gov.br, TJRJ cível espera a etapa 2, o TJMT eleitoral 1º não concluiu a
    // verificação de homônimos e o TJRS recusou a inelegibilidade cível no CPF do dono.
    foreach (['certidao-tjto-civel-primeiro-grau', 'certidao-tjrj-civel', 'certidao-tjmt-eleitoral-primeiro-grau', 'certidao-tjrs-inelegibilidade-civel', 'certidao-tjpa-civel'] as $slug) {
        $this->postJson("/v1/consultas/{$slug}", [])->assertStatus(404);
    }
});

it('publica a cível do TJPA com dados exigidos no CPF e aviso de análise', function () {
    $spec = app(CatalogoApisProprias::class)->porSlug('certidao-tjpa-civel');
    $parametrosPf = collect($spec->parametros())
        ->filter(fn (array $p) => str_contains($p['descricao'], 'Obrigatório quando'))
        ->pluck('nome')->all();

    expect($spec->chaveFonte())->toBe('certidao_tjpa_civel')
        ->and($spec->integravel())->toBeFalse()
        ->and($parametrosPf)->toBe(['nome', 'nome_mae', 'birthdate', 'estado_civil', 'nacionalidade', 'uf_nascimento'])
        ->and(collect($spec->camposResposta())->pluck('caminho')->all())->toContain('processo_encontrado', 'prazo_dias_uteis')
        ->and(implode(' ', $spec->descricao()))->toContain('análise pela Central de Certidão');
});

it('certidao so de PF do TJBA publica o municipio, que vai impresso como endereco', function () {
    // O TJBA imprime nome e endereço (município/UF) e recusa sem eles; a tela tira do cadastro do alvo,
    // a API não tem cadastro de PF. Sem o parâmetro na doc, todo pedido de CPF voltava recusado (23/11/2026).
    $municipio = collect(app(CatalogoApisProprias::class)->porSlug('certidao-tjba-inventario')->parametros())
        ->firstWhere('nome', 'municipio');

    expect($municipio)->not->toBeNull()
        ->and($municipio['descricao'])->toContain('Obrigatório');
});

it('certidao do TJRJ avisa que pesquisa por comarca e publica uf para escolher a comarca', function () {
    // A comarca sai de `municipio` + `uf` do alvo; a escolha de quem chama vence a sede da Receita
    // (`EscopoConsulta::foiEscolhido`). Empresa de fora do RJ só é atendida informando uma comarca fluminense.
    $spec = app(CatalogoApisProprias::class)->porSlug('certidao-tjrj-civel');

    expect(collect($spec->notas())->pluck('titulo')->all())->toContain('A certidão é por comarca')
        ->and(collect($spec->parametros())->pluck('nome')->all())->toContain('municipio', 'uf');
});

it('certidoes do TJTO dependem de login gov.br e ficam fechadas pela regra da sessao', function () {
    // 23/11/2026: `externo_controlador.php?acao=cj_online` redireciona para `md_tjto_logar_com_govbr/paginaLogin`.
    $tjto = collect(config('api_tribunais.certidoes'))->where('tribunal', 'tjto');

    expect($tjto)->toHaveCount(9)
        ->and($tjto->pluck('sessao')->unique()->all())->toBe(['govbr']);
});

it('linha com sessao so abre com a liberacao expressa, e a liberacao sozinha nao abre', function () {
    expect(specCertidao(['aberta' => true, 'sessao' => 'govbr'])->integravel())->toBeFalse()
        ->and(specCertidao(['aberta' => true, 'sessao' => 'govbr', 'sessao_liberada' => true])->integravel())->toBeTrue()
        ->and(specCertidao(['aberta' => false, 'sessao' => 'govbr', 'sessao_liberada' => true])->integravel())->toBeFalse();
});

it('so as tres do TJMS eproc tem a sessao liberada', function () {
    $tabela = collect(config('api_tribunais'))->flatten(1);

    expect($tabela->where('sessao_liberada', true)->pluck('slug')->sort()->values()->all())
        ->toBe(['certidao-tjms-civel', 'certidao-tjms-falencia', 'certidao-tjms-inventarios'])
        ->and($tabela->firstWhere('slug', 'certidao-tjms-civel')['aberta'])->toBeTrue();
});

it('a doc da certidao com sessao avisa que a chamada pode ser recusada sem cobranca', function (string $slug) {
    $notas = json_encode(app(CatalogoApisProprias::class)->porSlug($slug)->notas(), JSON_UNESCAPED_UNICODE);

    expect($notas)->toContain('sem cobrança')->toContain('portal do TJMS')->toContain('limite diário')
        ->toContain('Solicitado por')->toContain('sem edição')->not->toContain('—');
})->with(['certidao-tjms-civel', 'certidao-tjms-falencia', 'certidao-tjms-inventarios']);
