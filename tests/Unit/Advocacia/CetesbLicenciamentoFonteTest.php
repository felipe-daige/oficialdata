<?php

use App\Services\Consultas\Fontes\Advocacia\CetesbLicenciamentoFonte;
use App\Services\Consultas\Providers\CetesbProvider;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * CETESB, licenciamento ambiental de São Paulo, pela API pública do e-CETESB (contrato medido em
 * 2026-11-24, R$ 0, `docs/provedores/cetesb/cetesb.md`). O ASP legado (`processo_consulta.asp`)
 * saiu do ar em 20/10/2026.
 *
 * O que a origem tem de traiçoeiro, e cada teste trava:
 *   1. documento inválido também volta `200` com ZERO: zero só é "nada consta" se o documento foi
 *      validado antes, senão é negativa inventada;
 *   2. a base começa em 07/03/2023: todo resultado tem de dizer o recorte, senão "nada consta"
 *      parece cobrir licença antiga que a base não tem;
 *   3. envelope fora do `Page` do Spring é layout mudado, `retry`, nunca negativa;
 *   4. o detalhe é uma requisição por solicitação: teto, e quem passou do teto continua na lista;
 *   5. licenciamento é DADO, não veredito: ter licença é o estado normal de quem opera.
 */
beforeEach(function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['cetesb_licenciamento']);
    config()->set('advocacia.fontes_pf_liberadas', []);
    config()->set('consultas.providers.cetesb.base_url', 'https://cetesb.test/v1/public/requisitions');
    config()->set('consultas.providers.cetesb.pausa_ms', 0);
    config()->set('consultas.providers.cetesb.max_fichas', 12);
    config()->set('consultas.providers.cetesb.max_lista', 200);
});

const CETESB_CNPJ = '02558157000162';

/** `Page` do Spring como o e-CETESB devolve. */
function cetesbPagina(array $itens, ?int $total = null): array
{
    return [
        'content' => $itens,
        'pageable' => ['pageNumber' => 0, 'pageSize' => 200],
        'totalPages' => $itens === [] ? 0 : 1,
        'totalElements' => $total ?? count($itens),
        'last' => true,
        'numberOfElements' => count($itens),
        'first' => true,
        'empty' => $itens === [],
    ];
}

function cetesbItem(int $id, array $extra = []): array
{
    return $extra + [
        'id' => $id,
        'requisitionNumber' => $id,
        'submittedAt' => '25/11/2024',
        'object' => 'Licença de Operação',
        'relatedObjects' => '',
        'stakeholder' => 'EMPRESA EXEMPLO LTDA',
        'status' => 'Emitido',
        'etapaAnalise' => null,
        'numEAmbiente' => 'CETESB.005141/2026-16',
        'empreendimentoNome' => 'Unidade Barueri',
        'propriedadeNome' => null,
        'tecnicoNome' => null,
    ];
}

function cetesbFicha(int $id, array $extra = []): array
{
    return $extra + [
        'id' => $id,
        'requisitionNumber' => $id,
        'status' => 'Emitido',
        'documentNumber' => '33100124',
        'department' => 'Agência Ambiental de Osasco',
        'registerCetesb' => '2067485744',
        'objectName' => 'Licença de Operação',
        'stakeholder' => 'EMPRESA EXEMPLO LTDA',
        'expirationAt' => '25/11/2029',
        'submittedAt' => '25/11/2024',
        'statusUpdateAt' => '26/08/2025',
        'venture' => [
            'name' => 'Unidade Barueri',
            // Telefone do empreendimento existe na origem e NÃO entra no resultado.
            'telephone' => '5511999999999',
            'address' => [
                'cep' => '06460000',
                'street' => 'Avenida Tamboré',
                'neighborhood' => 'Tamboré',
                'cityName' => 'Barueri',
                'stateAbbreviation' => 'SP',
            ],
        ],
        'property' => null,
        'documents' => [
            ['id' => 1, 'link' => 'https://autenticidade.cetesb.sp.gov.br/pdf_local/2025/10/exemplo.pdf', 'issued' => true],
        ],
    ];
}

function cetesbConsultar(string $documento): array
{
    $fonte = new CetesbLicenciamentoFonte;
    $resposta = (new CetesbProvider)->consultar($fonte->slug(), ['documento' => $documento]);

    return [$resposta, $fonte->normalizar($resposta->raw, $resposta->status)['cetesb_licenciamento'] ?? null];
}

it('busca por CNPJ no filtro cnpj e achata solicitação e ficha numa linha que o card renderiza', function () {
    Http::fake([
        'cetesb.test/v1/public/requisitions/93298131' => Http::response(cetesbFicha(93298131)),
        'cetesb.test/v1/public/requisitions*' => Http::response(cetesbPagina([cetesbItem(93298131)])),
    ]);

    [$resposta, $bloco] = cetesbConsultar(CETESB_CNPJ);

    expect($resposta->status)->toBe('sucesso')
        // Origem gratuita: nunca faturada, e o preço é zero, por declaração.
        ->and($resposta->billable)->toBeFalse()
        ->and($resposta->price)->toBe(0.0);

    Http::assertSent(fn (Request $r) => str_contains($r->url(), 'cnpj='.CETESB_CNPJ)
        && ! str_contains($r->url(), 'cpf='));

    expect($bloco['status_consulta'])->toBe('SUCESSO')
        ->and($bloco['total_solicitacoes'])->toBe(1)
        ->and($bloco['registros'])->toHaveCount(1)
        ->and($bloco['registros'][0])->toMatchArray([
            'solicitacao' => '93298131',
            'data' => '25/11/2024',
            'objeto' => 'Licença de Operação',
            'situacao' => 'Emitido',
            'desde' => '26/08/2025',
            'validade' => '25/11/2029',
            'processo' => 'CETESB.005141/2026-16',
            'documento' => '33100124',
            'empreendimento' => 'Unidade Barueri',
            'municipio' => 'Barueri',
            'endereco' => 'Avenida Tamboré · Tamboré · 06460-000',
            'agencia' => 'Agência Ambiental de Osasco',
            'cadastro' => '2067485744',
            'documento_url' => 'https://autenticidade.cetesb.sp.gov.br/pdf_local/2025/10/exemplo.pdf',
        ])
        ->and(json_encode($bloco))->not->toContain('5511999999999');
});

it('busca por CPF no filtro cpf, nunca no cnpj', function () {
    Http::fake(['cetesb.test/*' => Http::response(cetesbPagina([]))]);

    cetesbConsultar('11144477735');

    Http::assertSent(fn (Request $r) => str_contains($r->url(), 'cpf=11144477735')
        && ! str_contains($r->url(), 'cnpj='));
});

it('documento com dígito que não fecha não chama a origem, que devolveria zero e viraria nada consta', function () {
    Http::fake();

    [$resposta] = cetesbConsultar('02558157000100');

    expect($resposta->status)->toBe('erro_participante');
    Http::assertNothingSent();

    expect((new CetesbLicenciamentoFonte)->aplicavelPara(['documento' => '02558157000100']))->toBeFalse()
        ->and((new CetesbLicenciamentoFonte)->aplicavelPara(['cnpj' => '02.558.157/0001-62']))->toBeTrue()
        ->and((new CetesbLicenciamentoFonte)->aplicavelPara(['documento' => '']))->toBeFalse();
});

it('zero solicitações é negativa legítima que diz o recorte de março de 2023 e não atesta regularidade', function () {
    Http::fake(['cetesb.test/*' => Http::response(cetesbPagina([]))]);

    [$resposta, $bloco] = cetesbConsultar(CETESB_CNPJ);

    expect($resposta->status)->toBe('nao_encontrado')
        ->and($bloco['status_consulta'])->toBe('NAO_ENCONTRADO')
        ->and($bloco['registros'])->toBe([])
        ->and($bloco['cobertura_desde'])->toBe('2023-03-07')
        ->and($bloco['mensagem'])->toContain('março de 2023')
        ->and($bloco['mensagem'])->toContain('não atesta regularidade')
        ->and($bloco['mensagem'])->not->toContain('—');
});

it('sucesso também diz o recorte de março de 2023', function () {
    Http::fake([
        'cetesb.test/v1/public/requisitions/1' => Http::response(cetesbFicha(1)),
        'cetesb.test/v1/public/requisitions*' => Http::response(cetesbPagina([cetesbItem(1)])),
    ]);

    [, $bloco] = cetesbConsultar(CETESB_CNPJ);

    expect($bloco['mensagem'])->toContain('1 solicitação')
        ->and($bloco['mensagem'])->toContain('março de 2023')
        ->and($bloco['mensagem'])->not->toContain('—');
});

it('envelope fora do Page vira retry, nunca nada consta', function (mixed $corpo) {
    Http::fake(['cetesb.test/*' => Http::response($corpo)]);

    [$resposta, $bloco] = cetesbConsultar(CETESB_CNPJ);

    expect($resposta->status)->toBe('retry')
        ->and($bloco)->toBeNull();
})->with([
    'html no lugar do json' => ['<html><body>manutenção</body></html>'],
    'json sem content' => [['totalElements' => 0]],
    'json sem totalElements' => [['content' => []]],
]);

it('servidor fora ou recusando vira retry', function (int $http) {
    Http::fake(['cetesb.test/*' => Http::response('x', $http)]);

    expect(cetesbConsultar(CETESB_CNPJ)[0]->status)->toBe('retry');
})->with([500, 502, 403, 202, 404]);

it('não abre ficha além do teto, e quem ficou de fora continua na relação', function () {
    config()->set('consultas.providers.cetesb.max_fichas', 1);
    Http::fake([
        'cetesb.test/v1/public/requisitions/1' => Http::response(cetesbFicha(1)),
        'cetesb.test/v1/public/requisitions/2' => Http::response(cetesbFicha(2)),
        'cetesb.test/v1/public/requisitions*' => Http::response(cetesbPagina([cetesbItem(1), cetesbItem(2)])),
    ]);

    [, $bloco] = cetesbConsultar(CETESB_CNPJ);

    expect($bloco['total_solicitacoes'])->toBe(2)
        ->and($bloco['registros'])->toHaveCount(2)
        ->and($bloco['fichas_omitidas'])->toBe(1)
        ->and($bloco['registros'][1]['solicitacao'])->toBe('2')
        ->and($bloco['registros'][1])->not->toHaveKey('agencia');

    Http::assertNotSent(fn (Request $r) => str_ends_with(parse_url($r->url(), PHP_URL_PATH), '/requisitions/2'));
});

it('ficha que não abre fica marcada, e a solicitação continua na relação', function () {
    Http::fake([
        'cetesb.test/v1/public/requisitions/1' => Http::response(['title' => 'Erro regras de negócio.'], 400),
        'cetesb.test/v1/public/requisitions*' => Http::response(cetesbPagina([cetesbItem(1)])),
    ]);

    [$resposta, $bloco] = cetesbConsultar(CETESB_CNPJ);

    expect($resposta->status)->toBe('sucesso')
        ->and($bloco['registros'])->toHaveCount(1)
        ->and($bloco['registros'][0]['objeto'])->toBe('Licença de Operação')
        ->and($bloco['fichas_indisponiveis'])->toBe(1);
});

it('lista maior que o teto declara quantas ficaram de fora', function () {
    config()->set('consultas.providers.cetesb.max_lista', 1);
    Http::fake([
        'cetesb.test/v1/public/requisitions/1' => Http::response(cetesbFicha(1)),
        'cetesb.test/v1/public/requisitions*' => Http::response(cetesbPagina([cetesbItem(1)], total: 40)),
    ]);

    [, $bloco] = cetesbConsultar(CETESB_CNPJ);

    Http::assertSent(fn (Request $r) => str_contains($r->url(), 'size=1'));

    expect($bloco['total_solicitacoes'])->toBe(40)
        ->and($bloco['registros'])->toHaveCount(1)
        ->and($bloco['solicitacoes_omitidas'])->toBe(39)
        ->and($bloco['mensagem'])->toContain('40 solicitações')
        ->and($bloco['mensagem'])->toContain('39');
});

it('objetos relacionados entram junto do objeto principal', function () {
    Http::fake([
        'cetesb.test/v1/public/requisitions/1' => Http::response(cetesbFicha(1)),
        'cetesb.test/v1/public/requisitions*' => Http::response(cetesbPagina([
            // A origem junta os relacionados com ",  " (dois espaços), medido em 24/11/2026.
            cetesbItem(1, ['object' => 'Via Rápida Ambiental - VRA', 'relatedObjects' => 'Supressão de vegetação nativa,  corte de árvores']),
        ])),
    ]);

    expect(cetesbConsultar(CETESB_CNPJ)[1]['registros'][0]['objeto'])
        ->toBe('Via Rápida Ambiental - VRA; Supressão de vegetação nativa, corte de árvores');
});

it('guarda o JSON cru da origem como evidência em formato json, nunca como tela', function () {
    Http::fake([
        'cetesb.test/v1/public/requisitions/1' => Http::response(cetesbFicha(1)),
        'cetesb.test/v1/public/requisitions*' => Http::response(cetesbPagina([cetesbItem(1)])),
    ]);

    $paginas = cetesbConsultar(CETESB_CNPJ)[0]->paginas;

    expect($paginas)->toHaveCount(2)
        ->and($paginas[0]['formato'])->toBe('json')
        ->and($paginas[0]['corpo'])->toContain('totalElements')
        ->and($paginas[0])->not->toHaveKey('html')
        ->and($paginas[0]['sha256'])->toBe(hash('sha256', $paginas[0]['corpo']));
});

it('o card mostra as colunas da solicitação com os rótulos certos', function () {
    Http::fake([
        'cetesb.test/v1/public/requisitions/93298131' => Http::response(cetesbFicha(93298131)),
        'cetesb.test/v1/public/requisitions*' => Http::response(cetesbPagina([cetesbItem(93298131)])),
    ]);

    $fonte = new CetesbLicenciamentoFonte;
    $resposta = (new CetesbProvider)->consultar($fonte->slug(), ['documento' => CETESB_CNPJ]);
    $resultado = new \App\Models\ConsultaResultado(['resultado_dados' => $fonte->normalizar($resposta->raw, $resposta->status)]);

    $bloco = collect(app(\App\Services\Consultas\ResultadoDetalhePresenter::class)->blocos($resultado))
        ->keyBy('chave')['cetesb_licenciamento'];
    $linha = $bloco['listas'][0]['linhas'][0];

    expect($linha)->toContain('Solicitação: 93298131')
        ->toContain('Validade: 25/11/2029')
        ->toContain('Agência: Agência Ambiental de Osasco')
        ->toContain('Empreendimento: Unidade Barueri')
        ->toContain('Situação: Emitido')
        // URL e cadastro ficam no dado e no comprovante, não poluem a linha do card.
        ->not->toContain('pdf_local');
});

it('a vitrine avisa o recorte de março de 2023 antes da compra', function () {
    $chips = collect(app(\App\Services\Advocacia\CatalogoFontesAvulsas::class)->especificidades('cetesb_licenciamento'));

    $recorte = $chips->first(fn (array $c) => str_contains($c['rotulo'], '03/2023'));

    expect($recorte)->not->toBeNull('a vitrine da CETESB não declara o recorte de 03/2023')
        // Peso de requisito: limita a cobertura, então disputa o rodapé do card, não vai para o "+N".
        ->and($recorte['peso'])->toBeGreaterThanOrEqual(\App\Services\Advocacia\CatalogoFontesAvulsas::PESO_REQUISITO)
        ->and(mb_strlen($recorte['rotulo']))->toBeLessThanOrEqual(20)
        ->and($recorte['texto'])->toContain('março de 2023')
        ->and($chips->first()['rotulo'])->toBe($recorte['rotulo']);

    // A vitrine não pode seguir afirmando o que a origem nova desmentiu.
    expect($chips->pluck('texto')->implode(' '))->not->toContain('não tem campo de CPF')
        ->and((string) config('advocacia.catalogo_fontes.cetesb_licenciamento.descricao'))->not->toContain('Unidades cadastradas');

    // O card corta a descrição em duas linhas (medido no navegador, 390 e 1280): o recorte abre a
    // frase, senão o aviso vira "…" e só sobra no tooltip.
    expect((string) config('advocacia.catalogo_fontes.cetesb_licenciamento.descricao'))->toStartWith('Desde março de 2023');
});

it('PF fica atrás do gate de env enquanto não houver CPF real com solicitação', function () {
    expect((new CetesbLicenciamentoFonte)->aceitaPessoa())->toBe(['PJ']);

    config()->set('advocacia.fontes_pf_liberadas', ['cetesb_licenciamento_pf']);

    expect((new CetesbLicenciamentoFonte)->aceitaPessoa())->toBe(['PF', 'PJ']);
});
