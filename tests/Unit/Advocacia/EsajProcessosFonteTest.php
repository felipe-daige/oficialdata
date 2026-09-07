<?php

use App\Services\Consultas\Esaj\ProcessoParser;
use App\Services\Consultas\Fontes\Advocacia\TjspEsajPrimeiroGrauFonte;
use App\Services\Consultas\Providers\EsajProvider;
use Illuminate\Support\Facades\Http;

/**
 * e-SAJ do TJSP lido por HTTP DIRETO — contrato MEDIDO em 2026-09-01 (R$ 0,00, sem proxy,
 * sem browser, sem captcha, sem login).
 *
 * As fixtures em `tests/Fixtures/Esaj/` são o HTML REAL da origem, não recorte sintético: num
 * parser de portal, o teste só vale se o insumo for a página que o tribunal serve de verdade.
 * São elas que pegam mudança de layout antes do cliente.
 *
 * Cada caso aqui é uma armadilha medida, não hipótese:
 *   1. o total da relação vem ANTES da frase ("1000 Processos encontrados") e mora no
 *      `id="contadorDeProcessos"` — a primeira versão do parser casava o "1" de "Mostrando de 1
 *      até 25" e declarava 1 processo numa parte com 1.000;
 *   2. a ficha só é endereçável pelo par opaco `(processo.codigo, processo.foro)`; quem tem o
 *      número CNJ passa antes pelo `search.do`, que responde `302`;
 *   3. "Não existem informações disponíveis" é o **nada consta** da origem, e vem com `200`;
 *   4. página irreconhecível NÃO pode virar "nada consta" — num produto de PRAZO, afirmar ausência
 *      de processo com base em página ilegível é como o cliente perde intimação;
 *   5. a data vem `dd/mm/aaaa` e precisa de `DataBr::parse`: `Carbon::parse('03/08/2026')` leria
 *      8 de março e viraria movimentação "nova" no diff.
 */
beforeEach(function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['tjsp_esaj_primeiro_grau']);
    config()->set('consultas.providers.esaj.portais.tjsp', 'https://esaj.test');
    config()->set('consultas.providers.esaj.pausa_ms', 0);
    config()->set('consultas.providers.esaj.max_fichas', 25);
});

function esajFixture(string $nome): string
{
    return file_get_contents(base_path("tests/Fixtures/Esaj/{$nome}.html"));
}

// ---------------------------------------------------------------- parser

it('extrai da ficha real todos os campos que a fonte PAGA entrega', function () {
    $ficha = (new ProcessoParser)->ficha(esajFixture('tjsp_cpopg_ficha'));

    // Conferidos um a um contra `tests/Fixtures/Consultas/tjsp_primeiro_grau_por_processo.json`,
    // que é a resposta PAGA (R$ 0,20) do MESMO processo.
    expect($ficha['processo'])->toBe('0041913-62.2006.8.26.0224')
        ->and($ficha['classe'])->toBe('Execução Fiscal')
        ->and($ficha['assunto'])->toBe('Multas e demais Sanções')
        ->and($ficha['foro'])->toBe('Foro 5 - Núcleo 4.0')
        ->and($ficha['vara'])->toBe('Unidade 5 - Núcleo 4.0 Execuções Fiscais Estaduais')
        ->and($ficha['juiz'])->toBe('THAIS CAROLINE BRECHT ESTEVES GOUVEIA')
        ->and($ficha['normalizado_valor_acao'])->toBe(724808.06)
        ->and($ficha['controle'])->toBe('2025/023962')
        ->and($ficha['area'])->toBe('Cível');
});

it('lê os DOIS polos e o advogado da ficha', function () {
    $ficha = (new ProcessoParser)->ficha(esajFixture('tjsp_cpopg_ficha'));

    expect($ficha['exeqte'])->toContain('PROCON')
        ->and($ficha['reqdo'])->toContain('Telecomunicações de São Paulo');
});

/**
 * 🔴 A razão de existir desta fonte: o endpoint PAGO tem teto de 5 movimentações — é a limitação
 * que o README do monitoramento chama de "não amplia a janela de 5". O portal entrega o histórico
 * inteiro. Se este número voltar a 5, a vantagem sobre a fonte paga evaporou.
 */
it('traz o histórico INTEIRO de movimentações, não a janela de 5 da fonte paga', function () {
    $ficha = (new ProcessoParser)->ficha(esajFixture('tjsp_cpopg_ficha'));

    expect($ficha['ultimas_movimentacoes'])->toHaveCount(105)
        ->and($ficha['ultimas_movimentacoes'][0]['data'])->toBe('12/08/2026');

    // E o TEOR do ato, que a fonte paga não devolve em campo nenhum.
    $teor = collect($ficha['ultimas_movimentacoes'])->firstWhere(
        fn (array $m) => str_contains($m['movimento'], 'Teor do ato'),
    );

    expect($teor)->not->toBeNull()
        ->and($teor['movimento'])->toContain('Vistos');
});

it('lê o total declarado pela ORIGEM, não o que coube na página', function () {
    $parser = new ProcessoParser;
    $relacao = esajFixture('tjsp_cpopg_relacao');

    // ⚠️ Regressão: "1000 Processos encontrados / Mostrando de 1 até 25". Casar o número DEPOIS
    // da frase devolve 1 — e subdeclarar acervo é erro silencioso, some em teste de parte pequena.
    expect($parser->totalDaRelacao($relacao))->toBe(1000)
        ->and($parser->itensDaRelacao($relacao))->toHaveCount(25);
});

it('extrai o par de endereçamento e o número CNJ de cada item da relação', function () {
    $itens = (new ProcessoParser)->itensDaRelacao(esajFixture('tjsp_cpopg_relacao'));

    expect($itens[0]['codigo'])->toMatch('/^[A-Z0-9]+$/')
        ->and($itens[0]['foro'])->toMatch('/^\d+$/')
        // Sem o número, o monitoramento não sabe a qual processo o registro pertence.
        ->and(collect($itens)->where('processo', '')->count())->toBe(0);
});

it('reconhece o "nada consta" da origem, que vem com 200', function () {
    $parser = new ProcessoParser;
    $vazio = esajFixture('tjsp_cpopg_sem_resultado');

    expect($parser->semResultado($vazio))->toBeTrue()
        ->and($parser->reconhecida($vazio))->toBeTrue()
        ->and($parser->itensDaRelacao($vazio))->toBe([]);
});

it('NÃO reconhece página que não é e-SAJ', function () {
    expect((new ProcessoParser)->reconhecida('<html><body>manutenção</body></html>'))->toBeFalse();
});

// ---------------------------------------------------------------- provider

it('consulta UM processo pelo número e devolve o shape da fonte paga', function () {
    Http::fake(['esaj.test/*' => Http::response(esajFixture('tjsp_cpopg_ficha'))]);

    $resposta = (new EsajProvider)->consultar('esaj/tjsp/primeiro-grau', ['processo' => '00419136220068260224']);

    expect($resposta->status)->toBe('sucesso')
        // Origem pública: não há fatura do outro lado, e isso é DECLARAÇÃO, não omissão.
        ->and($resposta->billable)->toBeFalse()
        ->and($resposta->price)->toBe(0.0)
        ->and($resposta->raw['data'][0]['processos'][0]['processo'])->toBe('0041913-62.2006.8.26.0224');
});

it('abre a relação por documento e TETA o drill de fichas', function () {
    config()->set('consultas.providers.esaj.max_fichas', 2);

    Http::fake(function ($request) {
        return str_contains($request->url(), 'show.do')
            ? Http::response(esajFixture('tjsp_cpopg_ficha'))
            : Http::response(esajFixture('tjsp_cpopg_relacao'));
    });

    $data = (new EsajProvider)->consultar('esaj/tjsp/primeiro-grau', ['documento' => '02558157000162'])->raw['data'][0];

    // 🔴 Sem teto, uma parte de 1.000 processos viraria mil requisições a um servidor público
    // gratuito — e é assim que se perde a porta.
    expect($data['processos'])->toHaveCount(2)
        ->and($data['total_encontrado'])->toBe(1000)
        ->and($data['paginas'])->toBe(40)
        // O que ficou de fora é DECLARADO, nunca some em silêncio.
        ->and($data['fichas_truncadas'])->toBe(23);
});

it('devolve nao_encontrado quando a origem diz que nada consta', function () {
    Http::fake(['esaj.test/*' => Http::response(esajFixture('tjsp_cpopg_sem_resultado'))]);

    $resposta = (new EsajProvider)->consultar('esaj/tjsp/primeiro-grau', ['documento' => '11222333000181']);

    expect($resposta->status)->toBe('nao_encontrado');
});

/**
 * 🔴 O caso que mais importa num produto de PRAZO. Layout novo, WAF ou portal fora do ar não são
 * ausência de processo — e "nada consta" com base numa página ilegível é como o cliente perde
 * intimação sem nunca saber.
 */
it('trata página irreconhecível como retry, JAMAIS como nada consta', function () {
    Http::fake(['esaj.test/*' => Http::response('<html><body>Em manutenção</body></html>')]);

    $resposta = (new EsajProvider)->consultar('esaj/tjsp/primeiro-grau', ['processo' => '00419136220068260224']);

    expect($resposta->status)->toBe('retry')
        ->and($resposta->raw)->toBe([]);
});

it('recusa tribunal sem portal configurado sem sair para a rede', function () {
    Http::fake();

    $resposta = (new EsajProvider)->consultar('esaj/tjxx/primeiro-grau', ['processo' => '00419136220068260224']);

    // `fatal` e não `retry`: endereço que não existe não melhora com nova tentativa.
    expect($resposta->status)->toBe('fatal');
    Http::assertNothingSent();
});

// ---------------------------------------------------------------- fonte

it('cumpre o contrato FonteProcessual que o monitoramento consome', function () {
    $fonte = new TjspEsajPrimeiroGrauFonte;

    expect($fonte->tribunaisAtendidos())->toBe(['8.26'])
        ->and($fonte->grausAtendidos())->toBe([1])
        ->and($fonte->aceitaNumeroProcesso())->toBeTrue()
        ->and($fonte->aceitaBuscaPorDocumento())->toBeTrue()
        ->and($fonte->custoCreditos())->toBe(0.0)
        ->and($fonte->slug())->toBe('esaj/tjsp/primeiro-grau');
});

it('converte a data dd/mm/aaaa para ISO sem trocar dia por mês', function () {
    $fonte = new TjspEsajPrimeiroGrauFonte;

    $movimentacoes = $fonte->movimentacoesDe([
        // ⚠️ 03/08 é o caso que `Carbon::parse` lê como 8 de MARÇO. Data errada vira movimentação
        // "nova" no diff, e alerta falso num produto de prazo.
        'ultimas_movimentacoes' => [['data' => '03/08/2026', 'movimento' => 'Certidão de Publicação Expedida']],
    ]);

    expect($movimentacoes[0]['data'])->toBe('2026-08-03');
});

it('descarta movimentação sem data ou sem texto em vez de gravar linha meia', function () {
    $movimentacoes = (new TjspEsajPrimeiroGrauFonte)->movimentacoesDe([
        'ultimas_movimentacoes' => [
            ['data' => '03/08/2026', 'movimento' => ''],
            ['data' => '', 'movimento' => 'sem data'],
            ['data' => '03/08/2026', 'movimento' => 'boa'],
        ],
    ]);

    expect($movimentacoes)->toHaveCount(1)
        ->and($movimentacoes[0]['texto'])->toBe('boa');
});

it('só fica pronta com portal configurado E tribunal liberado', function () {
    $fonte = new TjspEsajPrimeiroGrauFonte;
    expect($fonte->pronta())->toBeTrue();

    // Host conhecido mas sem smoke: cobertura declarada que a origem talvez não atenda.
    config()->set('advocacia.fontes_publicas_liberadas', []);
    expect($fonte->pronta())->toBeFalse();

    // Liberado mas sem host: o provider não saberia para onde ir.
    config()->set('advocacia.fontes_publicas_liberadas', ['tjsp_esaj_primeiro_grau']);
    config()->set('consultas.providers.esaj.portais.tjsp', '');
    expect($fonte->pronta())->toBeFalse();
});

it('traduz o registro cru nos campos que o monitoramento grava', function () {
    Http::fake(['esaj.test/*' => Http::response(esajFixture('tjsp_cpopg_ficha'))]);

    $fonte = new TjspEsajPrimeiroGrauFonte;
    $raw = (new EsajProvider)->consultar('esaj/tjsp/primeiro-grau', ['processo' => '00419136220068260224'])->raw;

    $registros = $fonte->registrosDe($raw);
    $dados = $fonte->dadosProcessoDe($registros[0]);

    expect($registros)->toHaveCount(1)
        ->and($dados['classe'])->toBe('Execução Fiscal')
        ->and($dados['valor_acao'])->toBe(724808.06)
        // "31/07/2025 às 01:09 - Direcionada" => data + hora, sem o motivo colado.
        ->and($dados['distribuicao_em'])->toBe('2025-07-31 01:09:00')
        ->and($dados['grau'])->toBe(1)
        ->and($dados['polos'])->toHaveKey('exeqte');
});

it('não afirma um total que não tem quando a relação está truncada', function () {
    config()->set('consultas.providers.esaj.max_fichas', 2);

    Http::fake(function ($request) {
        return str_contains($request->url(), 'show.do')
            ? Http::response(esajFixture('tjsp_cpopg_ficha'))
            : Http::response(esajFixture('tjsp_cpopg_relacao'));
    });

    $fonte = new TjspEsajPrimeiroGrauFonte;
    $raw = (new EsajProvider)->consultar('esaj/tjsp/primeiro-grau', ['documento' => '02558157000162'])->raw;
    $bloco = $fonte->normalizar($raw)['tjsp_esaj_primeiro_grau'];

    expect($bloco['total_registros'])->toBe(1000)
        ->and($bloco['tem_mais_paginas'])->toBeTrue()
        ->and($bloco['mensagem'])->toContain('1000 processo(s) localizado(s) na origem')
        ->and($bloco['mensagem'])->toContain('não foram abertas');
});

// ---------------------------------------------- proxy por tribunal (medido 2026-09-01)

/**
 * 🔴 O TJSP aceita IP estrangeiro e os demais e-SAJ não — medido no mesmo dia. Pendurar o TJSP
 * (maior acervo do país) numa VM que pode cair seria trocar disponibilidade por nada, então o
 * proxy é declarado POR TRIBUNAL e não globalmente.
 *
 * ⚠️ Testado por reflexão porque `Http::fake` **não grava as options** da requisição: o segundo
 * argumento do callback de `assertSent` é a RESPONSE, não o array de opções. Como a montagem da
 * URL do proxy é função pura, exercitá-la direto é mais honesto que inferi-la de um efeito que o
 * fake não expõe.
 */
function esajProxyDe(EsajProvider $provider): ?string
{
    $metodo = new ReflectionMethod($provider, 'proxyBr');
    $metodo->setAccessible(true);

    return $metodo->invoke($provider);
}

it('monta a URL do proxy escapando a credencial', function () {
    config()->set('rpa.proxy', [
        'ativo' => true, 'host' => '10.0.0.1', 'porta' => 3128,
        'tipo' => 'http', 'usuario' => 'user', 'senha' => 'p@ss word',
    ]);

    // Senha com `@` e espaço quebraria a URL do proxy sem `rawurlencode` — e o efeito seria uma
    // falha de conexão sem explicação, num tribunal que só funciona por ele.
    expect(esajProxyDe(new EsajProvider))->toBe('http://user:p%40ss%20word@10.0.0.1:3128');
});

it('não monta proxy quando ele está desligado ou incompleto', function () {
    $provider = new EsajProvider;

    config()->set('rpa.proxy', ['ativo' => false, 'host' => '10.0.0.1', 'porta' => 3128]);
    expect(esajProxyDe($provider))->toBeNull();

    config()->set('rpa.proxy', ['ativo' => true, 'host' => '', 'porta' => 3128]);
    expect(esajProxyDe($provider))->toBeNull();

    config()->set('rpa.proxy', ['ativo' => true, 'host' => '10.0.0.1', 'porta' => 0]);
    expect(esajProxyDe($provider))->toBeNull();
});

it('dispensa credencial quando o proxy é anônimo', function () {
    config()->set('rpa.proxy', [
        'ativo' => true, 'host' => '10.0.0.1', 'porta' => 3128, 'tipo' => 'http', 'usuario' => '', 'senha' => '',
    ]);

    expect(esajProxyDe(new EsajProvider))->toBe('http://10.0.0.1:3128');
});

it('segue direto quando o proxy está desligado, em vez de inventar ausência', function () {
    config()->set('consultas.providers.esaj.portais.tjal', ['url' => 'https://tjal.test', 'via_proxy' => true]);
    config()->set('rpa.proxy.ativo', false);
    Http::fake(['tjal.test/*' => Http::response('<html>bloqueado</html>')]);

    // Sem proxy o tribunal barra o IP; o resultado tem de ser `retry`, nunca "nada consta".
    expect((new EsajProvider)->consultar('esaj/tjal/primeiro-grau', ['processo' => '00012345620248020001'])->status)
        ->toBe('retry');
});

it('aceita as duas formas de portal na config', function () {
    $tjsp = new TjspEsajPrimeiroGrauFonte;
    $tjal = new \App\Services\Consultas\Fontes\Advocacia\TjalEsajPrimeiroGrauFonte;

    config()->set('consultas.providers.esaj.portais.tjal', ['url' => 'https://tjal.test', 'via_proxy' => true]);
    config()->set('advocacia.fontes_publicas_liberadas', ['tjsp_esaj_primeiro_grau', 'tjal_esaj_primeiro_grau']);

    // Forma curta (string) e forma completa (array) precisam render `pronta()` igual — ler só a
    // string faria toda fonte com proxy nascer desligada EM SILÊNCIO.
    expect($tjsp->pronta())->toBeTrue()
        ->and($tjal->pronta())->toBeTrue()
        ->and($tjal->tribunaisAtendidos())->toBe(['8.02']);
});

// ── Paginação: as páginas 2..N do e-SAJ, que a troca da fonte paga tinha perdido ──

/*
 * 🔴 Ao trocar o TJSP pela leitura própria (1º grau em 2026-09-03, 2º em 2026-09-06), o produto
 * ganhou acervo e PERDEU alcance: a fonte paga era `FontePaginada` e a nossa não, então das 20
 * páginas que o `cposg` declara para um CNPJ grande o cliente só alcançava a primeira. O card
 * dizia a verdade ("493 localizados na origem; 25 detalhados nesta consulta") e não havia como
 * pedir o resto.
 *
 * Agora paginam — e cada página adicional é só mais um GET no portal, R$ 0,00 de custo nosso.
 */
test('a familia e-SAJ pagina, e o bloco declara em que pagina esta', function () {
    $fonte = new TjspEsajPrimeiroGrauFonte;

    expect($fonte)->toBeInstanceOf(\App\Services\Consultas\Contracts\FontePaginada::class)
        ->and($fonte->paginasPorChamada())->toBe(25)
        ->and($fonte->itemPaginadoPlural())->toBe('processos')
        // O e-SAJ não tem teto próprio de página como a API do SIGEF: quem limita é o acervo.
        ->and($fonte->paginaMaximaConsultavel())->toBeNull();

    $bloco = $fonte->normalizar(['data' => [[
        'processos' => [['processo' => '1000001-11.2020.8.26.0100']],
        'pagina_atual' => 3,
        'paginas' => 20,
        'total_encontrado' => 493,
    ]]])[$fonte->chave()];

    expect($bloco['pagina_atual'])->toBe(3)
        ->and($bloco['total_paginas'])->toBe(20)
        ->and($bloco['tem_mais_paginas'])->toBeTrue()
        // ⚠️ `total_registros` continua sendo o que a ORIGEM declara, não o que coube na página.
        ->and($bloco['total_registros'])->toBe(493);
});

test('params honra a pagina pedida pela expansao', function () {
    $fonte = new TjspEsajPrimeiroGrauFonte;

    expect($fonte->params(['documento' => '02558157000162'])['pagina'])->toBe(1)
        ->and($fonte->params(['documento' => '02558157000162', 'pagina' => 7])['pagina'])->toBe(7);
});

test('mesclar pagina soma sem duplicar e so fecha quando todas chegaram', function () {
    $fonte = new TjspEsajPrimeiroGrauFonte;

    $bloco = [
        'registros' => [['processo' => '1000001-11.2020.8.26.0100']],
        'total_registros' => 493,
        'pagina_atual' => 1,
        'total_paginas' => 3,
        'tem_mais_paginas' => true,
    ];

    // Página 2 traz um repetido (o portal reordena entre chamadas) e um inédito.
    $merged = $fonte->mesclarPagina($bloco, ['registros' => [
        ['processo' => '1000001-11.2020.8.26.0100'],
        ['processo' => '2000002-22.2021.8.26.0000'],
    ]], 2);

    expect($merged['registros'])->toHaveCount(2)
        ->and($merged['paginas_coletadas'])->toBe([1, 2])
        // Faltando a página 3, a relação NÃO pode se declarar completa.
        ->and($merged['tem_mais_paginas'])->toBeTrue()
        // O total da origem não é reescrito pela contagem do que já se coletou.
        ->and($merged['total_registros'])->toBe(493)
        ->and($merged['total_detalhados'])->toBe(2);

    $completo = $fonte->mesclarPagina($merged, ['registros' => [
        ['processo' => '3000003-33.2022.8.26.0100'],
    ]], 3);

    expect($completo['paginas_coletadas'])->toBe([1, 2, 3])
        ->and($completo['tem_mais_paginas'])->toBeFalse()
        ->and($completo['total_detalhados'])->toBe(3);
});
