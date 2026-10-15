<?php

use App\Services\Consultas\Fontes\Advocacia\TjdftPjePrimeiroGrauFonte;
use App\Services\Consultas\Providers\PjeConsultaPublicaProvider;
use Illuminate\Support\Facades\Http;

/**
 * TJDFT pela consulta pública do **PJe 2.x** — contrato medido em 2026-09-19, do egresso de
 * produção, por `curl` puro (sem navegador, sem captcha, sem proxy).
 *
 * `GET /v1/processos?page=0&documento=00000000000191` devolve JSON com `result[]`, `messages[]` e
 * `pageInfo{current,last,size,count}`. Ficha em `docs/plataforma/rpa/pje-consulta-publica-v2.md`.
 *
 * 🔴 Esta família NÃO é a do PJe 1.x removido em 2026-09-14. Aquela mostrava 30 numa tela sem
 * paginação; esta pagina (`size: 30`, `last: 10`) e **declara** o corte em `messages[]` — é o que
 * permite separar "acervo maior que o teto" de "nada consta".
 */
beforeEach(function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['tjdft_pje_primeiro_grau']);
    config()->set('advocacia.fontes_em_manutencao', []);
    config()->set('consultas.providers.pje_consulta_publica.portais.tjdft', [
        'primeiro-grau' => ['url' => 'https://pje-api.test', 'teto_relacao' => 2000],
    ]);
    config()->set('consultas.providers.pje_consulta_publica.tamanho_busca', 2000);
    config()->set('consultas.providers.pje_consulta_publica.janelas_recentes_meses', [24, 12, 6, 3]);
    // Ficha DESLIGADA por padrão: estes testes falam da relação, e a ficha são 4 chamadas por
    // processo. Quem testa a ficha liga o teto explicitamente (ver o último teste do arquivo).
    config()->set('consultas.providers.pje_consulta_publica.max_fichas', 0);
});

it('result nulo ou malformado nao comprova lista processual vazia', function ($result) {
    Http::fake(['pje-api.test/*' => Http::response(['result' => $result, 'pageInfo' => ['count' => 0]])]);
    $r = app(PjeConsultaPublicaProvider::class)->consultar('pje-consulta-publica/tjdft/primeiro-grau', ['documento' => '00000000000191']);
    expect($r->status)->toBe('retry');
})->with([
    'nulo' => [null],
    'texto' => ['acesso negado'],
    'lista de escalares' => [['erro']],
    'linha de erro' => [[['erro' => 'estrutura mudou']]],
    'objeto' => [['idProcesso' => 'objeto em vez de lista']],
]);

/** Uma linha da relação, no formato exato que a origem devolveu na medição. */
function linhaPje(string $numero, string $ativo = 'BANCO DO BRASIL SA', int $outros = 0): array
{
    return [
        'idProcesso' => 'token-efemero-'.$numero,
        'numeroProcesso' => $numero,
        'classe' => 'EXECUÇÃO DE TÍTULO EXTRAJUDICIAL',
        'classeSigla' => 'ExTiEx',
        'assunto' => 'Valor da Execução / Cálculo / Atualização',
        'ultimaMovimentacao' => 'Juntada de Petição de petição (09/09/2026 17:17:16)',
        'partes' => [
            'poloAtivo' => ['nomeParte' => $ativo, 'qntOutros' => 0, 'sigiloso' => false, 'suspenso' => false],
            'poloPassivo' => ['nomeParte' => 'ANTONIO RENOR ZAPELINI', 'qntOutros' => $outros, 'sigiloso' => false, 'suspenso' => false],
        ],
    ];
}

it('a fonte se declara, busca por documento e não custa nada — é HTTP puro em origem pública', function () {
    $f = new TjdftPjePrimeiroGrauFonte;

    expect($f->chave())->toBe('tjdft_pje_primeiro_grau')
        ->and($f->provider())->toBe('pje_consulta_publica')
        ->and($f->slug())->toBe('pje-consulta-publica/tjdft/primeiro-grau')
        // `8` = Justiça Estadual, `07` = TJDFT. Confirmado na própria origem:
        // `GET /v1/config/codigo-tribunal` devolve "8.07".
        ->and($f->tribunaisAtendidos())->toBe(['8.07'])
        // 🔴 Grau 1 só. Não há host `pje2g-` e nas 90 linhas medidas não apareceu nenhuma origem
        // `0000` (= tribunal): o card não promete 2ª instância sem prova.
        ->and($f->grausAtendidos())->toBe([1])
        ->and($f->aceitaBuscaPorDocumento())->toBeTrue()
        ->and($f->aceitaPessoa())->toBe(['PF', 'PJ'])
        ->and($f->custoCreditos())->toBe(0.0)
        // 2.000 é o teto MEDIDO da origem: `size=5000` devolve os mesmos 2.000, byte a byte.
        ->and($f->tetoDaRelacao())->toBe(2000)
        ->and($f->paginasPorChamada())->toBe(2000)
        ->and($f->siglaCurta())->toBe('TJDFT-1')
        ->and($f->pronta())->toBeTrue();
});

it('não nasce pronta sem portal configurado nem sem liberação', function () {
    config()->set('consultas.providers.pje_consulta_publica.portais.tjdft', []);
    expect((new TjdftPjePrimeiroGrauFonte)->pronta())->toBeFalse();

    config()->set('consultas.providers.pje_consulta_publica.portais.tjdft', [
        'primeiro-grau' => ['url' => 'https://pje-api.test'],
    ]);
    config()->set('advocacia.fontes_publicas_liberadas', []);
    expect((new TjdftPjePrimeiroGrauFonte)->pronta())->toBeFalse();
});

it('o provider traduz o JSON da API para o shape que a base do e-SAJ já sabe ler', function () {
    Http::fake(['pje-api.test/v1/processos*' => Http::response([
        'status' => 'ok',
        'code' => '200',
        'messages' => [],
        'result' => [linhaPje('0004642-62.1991.8.07.0001')],
        'pageInfo' => ['current' => 1, 'last' => 1, 'size' => 30, 'count' => 1],
    ], 200)]);

    $r = app(PjeConsultaPublicaProvider::class)->consultar(
        'pje-consulta-publica/tjdft/primeiro-grau',
        ['documento' => '00000000000191', 'pagina' => 1],
    );

    $data = $r->raw['data'][0];

    expect($r->status)->toBe('sucesso')
        // Origem pública: ninguém fatura do outro lado, e o breaker precisa saber que ela FALOU.
        ->and($r->billable)->toBeFalse()
        ->and($r->origemRespondeu)->toBeTrue()
        ->and($data['total_encontrado'])->toBe(1)
        ->and($data['pagina_atual'])->toBe(1)
        ->and($data['paginas'])->toBe(1)
        ->and($data['processos'][0]['processo'])->toBe('0004642-62.1991.8.07.0001')
        ->and($data['processos'][0]['classe'])->toBe('EXECUÇÃO DE TÍTULO EXTRAJUDICIAL')
        ->and($data['processos'][0]['assunto'])->toBe('Valor da Execução / Cálculo / Atualização')
        ->and($data['processos'][0]['polo ativo'])->toBe('BANCO DO BRASIL SA')
        ->and($data['processos'][0]['polo passivo'])->toBe('ANTONIO RENOR ZAPELINI')
        // A data sai do parêntese da própria string, e o texto fica sem ela.
        ->and($data['processos'][0]['ultimas_movimentacoes'][0])->toBe([
            'movimento' => 'Juntada de Petição de petição',
            'data' => '09/09/2026',
        ]);
});

it('manda o documento sem máscara e a página que o motor pediu, base zero na origem', function () {
    Http::fake(['pje-api.test/*' => Http::response([
        'result' => [], 'pageInfo' => ['current' => 3, 'last' => 10, 'size' => 30, 'count' => 300],
    ], 200)]);

    app(PjeConsultaPublicaProvider::class)->consultar(
        'pje-consulta-publica/tjdft/primeiro-grau',
        ['documento' => '00.000.000/0001-91', 'pagina' => 3],
    );

    // 🔴 `page` é BASE ZERO na origem e o motor conta a partir de 1 — a página 3 do motor é a 2 lá.
    Http::assertSent(fn ($req) => str_contains($req->url(), 'documento=00000000000191')
        && str_contains($req->url(), 'page=2')
        // 🔴 Sem `size` a origem assume 30 e devolve os 30 MAIS ANTIGOS — foi o que criou a lenda
        // do "teto de 30" na família 1.x, e é o defeito que esta fonte não pode herdar.
        && str_contains($req->url(), 'size=2000'));
});

it('no teto, refaz a busca pela janela recente e SOMA — porque a origem só ordena do mais antigo', function () {
    config()->set('consultas.providers.pje_consulta_publica.portais.tjdft.primeiro-grau', [
        'url' => 'https://pje-api.test', 'teto_relacao' => 2, 'tamanho_busca' => 2,
        'janelas_recentes_meses' => [24],
    ]);

    Http::fakeSequence()
        // 1ª busca: bate no teto (2 de 2) e traz os ANTIGOS.
        ->push(['result' => [linhaPje('0000001-11.1991.8.07.0001'), linhaPje('0000002-11.1995.8.07.0001')],
            'pageInfo' => ['current' => 1, 'last' => 1, 'size' => 2, 'count' => 2]], 200)
        // 2ª busca, já com janela: um repetido e um NOVO.
        ->push(['result' => [linhaPje('0000002-11.1995.8.07.0001'), linhaPje('0777777-11.2026.8.07.0001')],
            'pageInfo' => ['current' => 1, 'last' => 1, 'size' => 2, 'count' => 2]], 200);

    $r = app(PjeConsultaPublicaProvider::class)->consultar(
        'pje-consulta-publica/tjdft/primeiro-grau',
        ['documento' => '00000000000191'],
    );

    $data = $r->raw['data'][0];

    expect($data['total_encontrado'])->toBe(3)
        // Dedup pelo NÚMERO CNJ: o `idProcesso` é token efêmero e muda entre chamadas.
        ->and(array_column($data['processos'], 'processo'))->toBe([
            '0000001-11.1991.8.07.0001', '0000002-11.1995.8.07.0001', '0777777-11.2026.8.07.0001',
        ])
        ->and($data['janela_recente']['teto_por_busca'])->toBe(2)
        ->and($data['janela_recente']['acrescentados'])->toBe(1)
        ->and($data['janela_recente']['meses'])->toBe(24)
        ->and($data['janela_recente']['desde'])->toBe(now()->subMonths(24)->toDateString())
        // A janela trouxe 2 de teto 2: ela TAMBÉM estourou, e o card tem de dizer isso.
        ->and($data['janela_recente']['acervo_excede'])->toBeTrue();

    // A 2ª chamada é a única que leva janela, e ela usa ISO — em `dd/mm/aaaa` a origem devolve
    // resposta sem `result` (medido em 2026-09-19).
    Http::assertSent(fn ($req) => str_contains($req->url(), 'dataAutuacaoInicio='.now()->subMonths(24)->toDateString()));

    // E a frase do card não pode dizer que o tribunal corta em 3 — ele corta em 2.
    $bloco = (new TjdftPjePrimeiroGrauFonte)->normalizar($r->raw)['tjdft_pje_primeiro_grau'];

    expect($bloco['relacao_limitada'])->toBeTrue()
        ->and($bloco['mensagem'])->toContain('no máximo 2 processos por busca')
        ->and($bloco['mensagem'])->toContain('3 processos')
        ->and($bloco['mensagem'])->toContain('MAIOR que o listado');
});

it('alvo pequeno NÃO dispara a segunda busca — servidor público gratuito não leva carga à toa', function () {
    Http::fake(['pje-api.test/*' => Http::response([
        'result' => [linhaPje('0712075-03.2024.8.07.0007')],
        'pageInfo' => ['current' => 1, 'last' => 1, 'size' => 2000, 'count' => 1],
    ], 200)]);

    $r = app(PjeConsultaPublicaProvider::class)->consultar(
        'pje-consulta-publica/tjdft/primeiro-grau',
        ['documento' => '44230464000160'],
    );

    expect($r->raw['data'][0])->not->toHaveKey('janela_recente')
        ->and($r->raw['data'][0]['total_encontrado'])->toBe(1);

    Http::assertSentCount(1);
});

it('relação vazia é nao_encontrado — e nunca um sucesso com zero registros', function () {
    Http::fake(['pje-api.test/*' => Http::response([
        'status' => 'ok', 'messages' => [], 'result' => [],
        'pageInfo' => ['current' => 1, 'last' => 0, 'size' => 30, 'count' => 0],
    ], 200)]);

    $r = app(PjeConsultaPublicaProvider::class)->consultar(
        'pje-consulta-publica/tjdft/primeiro-grau',
        ['documento' => '00000000000191'],
    );

    expect($r->status)->toBe('nao_encontrado')
        ->and($r->origemRespondeu)->toBeTrue();

    expect((new TjdftPjePrimeiroGrauFonte)->normalizar($r->raw, 'nao_encontrado'))
        ->toHaveKey('tjdft_pje_primeiro_grau')
        ->and((new TjdftPjePrimeiroGrauFonte)->normalizar($r->raw, 'nao_encontrado')['tjdft_pje_primeiro_grau']['nada_consta'])
        ->toBeTrue();
});

it('a fonte normaliza a relação e NÃO inventa o polo da parte consultada', function () {
    $bloco = (new TjdftPjePrimeiroGrauFonte)->normalizar([
        'data' => [[
            'pagina_atual' => 1,
            'paginas' => 1,
            'total_encontrado' => 1,
            'processos' => [[
                'processo' => '0004642-62.1991.8.07.0001',
                'classe' => 'EXECUÇÃO DE TÍTULO EXTRAJUDICIAL',
                'assunto' => 'Valor da Execução / Cálculo / Atualização',
                'partes_rotulos' => ['polo ativo', 'polo passivo'],
                'polo ativo' => 'BANCO DO BRASIL SA',
                'polo passivo' => 'ANTONIO RENOR ZAPELINI',
                'ultimas_movimentacoes' => [['movimento' => 'Juntada de Petição', 'data' => '09/09/2026']],
            ]],
        ]],
    ])['tjdft_pje_primeiro_grau'];

    $linha = $bloco['registros'][0];

    expect($bloco['status'])->toBe('Positiva')
        ->and($bloco['total_registros'])->toBe(1)
        ->and($bloco['relacao_limitada'])->toBeFalse()
        ->and($linha['processo'])->toBe('0004642-62.1991.8.07.0001')
        ->and($linha['partes'])->toBe('Polo ativo: BANCO DO BRASIL SA; Polo passivo: ANTONIO RENOR ZAPELINI')
        // 🔴 A API devolve NOME das partes, nunca documento — e a busca é por CPF/CNPJ. Dizer em
        // que polo o alvo está exigiria casar por semelhança de nome, que é chute com cara de dado.
        ->and($linha)->not->toHaveKey('parte_consultada');
});

it('no teto SEM a segunda janela, vale a frase da base e ela não afirma contagem de acervo', function () {
    // O caso em que a 2ª busca falhou: a relação da 1ª é verdadeira e não pode virar erro, mas o
    // card tem de dizer que o número é corte da origem, não acervo.
    $processos = [];
    for ($i = 0; $i < 30; $i++) {
        $processos[] = [
            'processo' => sprintf('000%04d-62.1991.8.07.0001', $i),
            'classe' => 'EXECUÇÃO DE TÍTULO EXTRAJUDICIAL',
        ];
    }

    $bloco = (new TjdftPjePrimeiroGrauFonte)->normalizar([
        'data' => [[
            'pagina_atual' => 1,
            'paginas' => 1,
            'total_encontrado' => 2000,
            'processos' => $processos,
        ]],
    ])['tjdft_pje_primeiro_grau'];

    expect($bloco['relacao_limitada'])->toBeTrue()
        ->and($bloco['total_registros'])->toBe(2000)
        ->and($bloco)->not->toHaveKey('janela_recente')
        ->and($bloco['mensagem'])->toContain('limita a busca a 2000 processos')
        ->and($bloco['mensagem'])->toContain('não é o total do acervo');
});

it('endereça UM processo pelo número — o caminho do monitoramento — e remonta a máscara', function () {
    Http::fake(['pje-api.test/*' => Http::response([
        'result' => [linhaPje('0712075-03.2024.8.07.0007')],
        'pageInfo' => ['current' => 1, 'last' => 1, 'size' => 2000, 'count' => 1],
    ], 200)]);

    // O `params()` da base entrega o número SEM máscara (`preg_replace('/\D/', '')`).
    $r = app(PjeConsultaPublicaProvider::class)->consultar(
        'pje-consulta-publica/tjdft/primeiro-grau',
        (new TjdftPjePrimeiroGrauFonte)->params(['processo' => '0712075-03.2024.8.07.0007']),
    );

    expect($r->status)->toBe('sucesso')
        ->and($r->raw['data'][0]['total_encontrado'])->toBe(1);

    // 🔴 A origem só aceita COM máscara: os mesmos 20 dígitos sem pontuação devolvem zero, medido.
    Http::assertSent(fn ($req) => str_contains(urldecode($req->url()), 'numeroProcesso=0712075-03.2024.8.07.0007'));
    Http::assertSentCount(1);
});

it('número que não é CNJ cai na busca por documento, sem inventar máscara', function () {
    Http::fake(['pje-api.test/*' => Http::response([
        'result' => [], 'pageInfo' => ['current' => 1, 'last' => 0, 'size' => 2000, 'count' => 0],
    ], 200)]);

    app(PjeConsultaPublicaProvider::class)->consultar(
        'pje-consulta-publica/tjdft/primeiro-grau',
        ['processo' => '12345', 'documento' => '00000000000191'],
    );

    Http::assertSent(fn ($req) => ! str_contains($req->url(), 'numeroProcesso')
        && str_contains($req->url(), 'documento=00000000000191'));
});

it('o 2º grau é outro host e outro acervo, e o card sabe que é recurso', function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['tjdft_pje_segundo_grau']);
    config()->set('consultas.providers.pje_consulta_publica.portais.tjdft.segundo-grau', [
        'url' => 'https://pje2i-api.test', 'teto_relacao' => 2000,
    ]);

    $f = new App\Services\Consultas\Fontes\Advocacia\TjdftPjeSegundoGrauFonte;

    expect($f->chave())->toBe('tjdft_pje_segundo_grau')
        ->and($f->slug())->toBe('pje-consulta-publica/tjdft/segundo-grau')
        ->and($f->tribunaisAtendidos())->toBe(['8.07'])
        ->and($f->grausAtendidos())->toBe([2])
        ->and($f->siglaCurta())->toBe('TJDFT-2')
        ->and($f->custoCreditos())->toBe(0.0)
        ->and($f->pronta())->toBeTrue();

    Http::fake(['pje2i-api.test/*' => Http::response([
        'result' => [[
            'numeroProcesso' => '0712075-03.2024.8.07.0007',
            'classe' => 'APELAÇÃO CÍVEL',
            'classeSigla' => 'ApCiv',
            'assunto' => 'Contratos Bancários',
            'ultimaMovimentacao' => 'Conclusos ao relator (18/09/2026 10:00:00)',
            'partes' => [
                'poloAtivo' => ['nomeParte' => 'BANCO DO BRASIL SA', 'qntOutros' => 0],
                'poloPassivo' => ['nomeParte' => 'FULANO DE TAL', 'qntOutros' => 0],
            ],
        ]],
        'pageInfo' => ['current' => 1, 'last' => 1, 'size' => 2000, 'count' => 1],
    ], 200)]);

    $r = app(PjeConsultaPublicaProvider::class)->consultar($f->slug(), $f->params(['cnpj' => '00000000000191']));
    $linha = $f->normalizar($r->raw, $r->status)['tjdft_pje_segundo_grau']['registros'][0];

    // 🔴 No 2º grau a base troca `juiz` por `relator` e `distribuicao` por `recebido_em`: chamar
    // desembargador de juiz num card de 2ª instância é errado na cara de quem entende do assunto.
    expect($linha['classe'])->toBe('APELAÇÃO CÍVEL')
        ->and($linha)->not->toHaveKey('juiz');
});

it('abre a FICHA e traz foro, vara, distribuição, trilha e o polo do alvo pelo DOCUMENTO', function () {
    config()->set('consultas.providers.pje_consulta_publica.max_fichas', 25);

    Http::fake([
        'pje-api.test/v1/processos?*' => Http::response([
            'result' => [linhaPje('0712075-03.2024.8.07.0007')],
            'pageInfo' => ['current' => 1, 'last' => 1, 'size' => 2000, 'count' => 1],
        ], 200),
        '*/dados' => Http::response(['result' => [
            'numeroProcesso' => '0712075-03.2024.8.07.0007',
            'dataDistribuicao' => '2024-05-23T18:28:10.948',
            'classeJudicial' => 'CUMPRIMENTO DE SENTENÇA (156)',
            'assunto' => 'DIREITO PROCESSUAL CIVIL - Causas Supervenientes à Sentença (9517)',
            'jurisdicao' => 'Taguatinga - Fórum Des. Antônio Melo Martins',
            'orgaoJulgador' => '4ª Vara Cível de Taguatinga',
            'orgaoJulgadorColegiado' => '',
        ]], 200),
        '*/movimentacoes*' => Http::response(['result' => [
            ['movimento' => 'Expedição de Certidão.', 'dataAtualizacao' => '06/01/2026 19:27:42', 'documento' => '06/01/2026 - Certidão'],
            ['movimento' => 'Decorrido prazo de BRASIL SALOMAO em 19/12/2025 23:59.', 'dataAtualizacao' => '21/12/2025 02:21:22', 'documento' => null],
        ]], 200),
        '*/poloAtivo*' => Http::response(['result' => [
            ['participante' => 'BRASIL SALOMAO E MATTHES ADVOCACIA - CNPJ: 44.230.464/0001-60 (EXEQUENTE)',
                'nome' => 'BRASIL SALOMAO E MATTHES ADVOCACIA', 'tipo' => 'EXEQUENTE'],
        ]], 200),
        '*/poloPassivo*' => Http::response(['result' => [
            ['participante' => 'ENIRES MENDES CORNELIO - CPF: 159.604.121-87 (EXECUTADO)',
                'nome' => 'ENIRES MENDES CORNELIO', 'tipo' => 'EXECUTADO'],
        ]], 200),
    ]);

    $f = new TjdftPjePrimeiroGrauFonte;
    $r = app(PjeConsultaPublicaProvider::class)->consultar($f->slug(), $f->params(['cnpj' => '44230464000160']));
    $linha = $f->normalizar($r->raw, $r->status)['tjdft_pje_primeiro_grau']['registros'][0];

    expect($linha['foro'])->toBe('Taguatinga - Fórum Des. Antônio Melo Martins')
        ->and($linha['vara'])->toBe('4ª Vara Cível de Taguatinga')
        // ISO na ficha, BR na movimentação: normalizado num formato só, senão `DataBr::parse`
        // leria 06/01/2026 como 1º de junho.
        ->and($linha['distribuicao'])->toBe('23/05/2024')
        ->and($linha['total_movimentacoes'])->toBe('2')
        // 🔴 O polo do alvo sai do DOCUMENTO que a ficha publica, não de semelhança de nome.
        ->and($linha['parte_consultada'])->toBe('Exequente: BRASIL SALOMAO E MATTHES ADVOCACIA');
});

it('ficha ilegível NÃO apaga a movimentação que a relação já trouxe', function () {
    config()->set('consultas.providers.pje_consulta_publica.max_fichas', 25);

    Http::fake([
        'pje-api.test/v1/processos?*' => Http::response([
            'result' => [linhaPje('0712075-03.2024.8.07.0007')],
            'pageInfo' => ['current' => 1, 'last' => 1, 'size' => 2000, 'count' => 1],
        ], 200),
        // Contrato mudou / página de manutenção: itens que não sabemos ler.
        '*/movimentacoes*' => Http::response(['result' => [['coisa' => 'nova'], ['outra' => 'forma']]], 200),
        '*' => Http::response(['result' => []], 200),
    ]);

    $f = new TjdftPjePrimeiroGrauFonte;
    $r = app(PjeConsultaPublicaProvider::class)->consultar($f->slug(), $f->params(['cnpj' => '44230464000160']));
    $linha = $f->normalizar($r->raw, $r->status)['tjdft_pje_primeiro_grau']['registros'][0];

    // Menos dado nunca vence mais dado: "0 movimentações" seria afirmação sobre trilha servida.
    expect($linha['total_movimentacoes'])->toBe('1')
        ->and($linha['ultima_movimentacao'])->toContain('Juntada de Petição');
});

it('pede a ficha INTEIRA — a origem pagina de 15 em 15 e o default esconde 89% da trilha', function () {
    config()->set('consultas.providers.pje_consulta_publica.max_fichas', 25);
    config()->set('consultas.providers.pje_consulta_publica.tamanho_ficha', 500);

    Http::fake([
        'pje-api.test/v1/processos?*' => Http::response([
            'result' => [linhaPje('0712075-03.2024.8.07.0007')],
            'pageInfo' => ['current' => 1, 'last' => 1, 'size' => 2000, 'count' => 1],
        ], 200),
        '*' => Http::response(['result' => []], 200),
    ]);

    $f = new TjdftPjePrimeiroGrauFonte;
    app(PjeConsultaPublicaProvider::class)->consultar($f->slug(), $f->params(['cnpj' => '44230464000160']));

    // 🔴 Medido: sem `size` a trilha vem com 15 de 132, e os documentos com 15 de 73.
    foreach (['movimentacoes', 'poloAtivo', 'poloPassivo', 'documentos'] as $ep) {
        Http::assertSent(fn ($req) => str_contains($req->url(), '/'.$ep.'?')
            && str_contains($req->url(), 'size=500'));
    }
});

it('separa parte de advogado e lista TODAS as partes do polo, não só a primeira', function () {
    config()->set('consultas.providers.pje_consulta_publica.max_fichas', 25);

    Http::fake([
        'pje-api.test/v1/processos?*' => Http::response([
            'result' => [linhaPje('0712075-03.2024.8.07.0007')],
            'pageInfo' => ['current' => 1, 'last' => 1, 'size' => 2000, 'count' => 1],
        ], 200),
        '*/poloPassivo*' => Http::response(['result' => [
            ['participante' => 'ENIRES MENDES CORNELIO - CPF: 159.604.121-87 (EXECUTADO)',
                'nome' => 'ENIRES MENDES CORNELIO', 'tipo' => 'EXECUTADO', 'principal' => true],
            ['participante' => 'LAIS CRISTINA DE SOUSA LOPES - OAB DF55682 - CPF: 050.264.861-93 (ADVOGADO)',
                'nome' => 'LAIS CRISTINA DE SOUSA LOPES', 'tipo' => 'ADVOGADO', 'principal' => false],
            ['participante' => 'AGILDO DE SOUZA VILACA - CPF: 042.229.461-68 (EXECUTADO)',
                'nome' => 'AGILDO DE SOUZA VILACA', 'tipo' => 'EXECUTADO', 'principal' => true],
        ]], 200),
        '*/documentos*' => Http::response(['result' => [
            ['descricao' => '06/01/2026 19:27:42 - CERTIDÃO (CERTIDÃO)', 'idDocumento' => 'efemero'],
        ]], 200),
        '*' => Http::response(['result' => []], 200),
    ]);

    $f = new TjdftPjePrimeiroGrauFonte;
    $r = app(PjeConsultaPublicaProvider::class)->consultar($f->slug(), $f->params(['cnpj' => '44230464000160']));
    $p = $r->raw['data'][0]['processos'][0];

    // 🔴 O advogado NÃO entra no polo: sairia "Polo passivo: FULANO; DR. SICRANO", como se
    // defensor fosse réu. Ele vai para campo próprio, com a OAB que a origem publica.
    expect($p['polo passivo'])->toBe('ENIRES MENDES CORNELIO (EXECUTADO); AGILDO DE SOUZA VILACA (EXECUTADO)')
        ->and($p['advogados_passivo'])->toBe('LAIS CRISTINA DE SOUSA LOPES (OAB DF55682)')
        ->and($p['documentos'])->toBe(['06/01/2026 19:27:42 - CERTIDÃO (CERTIDÃO)']);
});

it('lê o JUIZ do movimento padronizado do CNJ, e o mais recente vence', function () {
    config()->set('consultas.providers.pje_consulta_publica.max_fichas', 25);

    Http::fake([
        'pje-api.test/v1/processos?*' => Http::response([
            'result' => [linhaPje('0712075-03.2024.8.07.0007')],
            'pageInfo' => ['current' => 1, 'last' => 1, 'size' => 2000, 'count' => 1],
        ], 200),
        '*/movimentacoes*' => Http::response(['result' => [
            // A trilha vem do mais recente para o mais antigo: o juiz vigente é o primeiro.
            ['movimento' => 'Conclusos para decisão para Juiz(a) LIVIA LOURENCO GONCALVES.', 'dataAtualizacao' => '10/09/2026 10:00:00'],
            ['movimento' => 'Juntada de Petição de petição', 'dataAtualizacao' => '05/09/2026 10:00:00'],
            ['movimento' => 'Conclusos para despacho para Juiz(a) FULANO ANTIGO DE TAL.', 'dataAtualizacao' => '01/01/2024 10:00:00'],
        ]], 200),
        '*' => Http::response(['result' => []], 200),
    ]);

    $f = new TjdftPjePrimeiroGrauFonte;
    $r = app(PjeConsultaPublicaProvider::class)->consultar($f->slug(), $f->params(['cnpj' => '44230464000160']));

    expect($r->raw['data'][0]['processos'][0]['juiz'])->toBe('LIVIA LOURENCO GONCALVES');
});

it('não inventa juiz quando a trilha não nomeia nenhum', function () {
    config()->set('consultas.providers.pje_consulta_publica.max_fichas', 25);

    Http::fake([
        'pje-api.test/v1/processos?*' => Http::response([
            'result' => [linhaPje('0712075-03.2024.8.07.0007')],
            'pageInfo' => ['current' => 1, 'last' => 1, 'size' => 2000, 'count' => 1],
        ], 200),
        '*/movimentacoes*' => Http::response(['result' => [
            ['movimento' => 'Juntada de Petição de petição', 'dataAtualizacao' => '05/09/2026 10:00:00'],
            // Continuação de frase, não identificação de pessoa — o guard de dígito/vírgula barra.
            ['movimento' => 'Decisão do Juiz(a) de Direito, nos termos do art. 93, IX.', 'dataAtualizacao' => '01/09/2026 10:00:00'],
        ]], 200),
        '*' => Http::response(['result' => []], 200),
    ]);

    $f = new TjdftPjePrimeiroGrauFonte;
    $r = app(PjeConsultaPublicaProvider::class)->consultar($f->slug(), $f->params(['cnpj' => '44230464000160']));

    expect($r->raw['data'][0]['processos'][0])->not->toHaveKey('juiz');
});

it('o gap de origem vira RESSALVA DE LEITURA — o aviso sobrevive à compra', function (string $chave) {
    // 🔴 O card não sobrevive à compra: o resultado e o e-mail de entrega recebem chave + status.
    // Sem a ressalva, o cliente veria o campo de valor vazio e concluiria defeito nosso.
    $ressalvas = App\Support\RessalvaDeLeitura::de($chave);

    expect($ressalvas)->toContain('Sem valor da causa: o TJDFT não publica esse dado em nenhum canal.')
        // E o grau: "nada consta" num acervo não afirma ausência no tribunal inteiro.
        ->and(implode(' ', $ressalvas))->toContain('instância');
})->with(['tjdft_pje_primeiro_grau', 'tjdft_pje_segundo_grau']);

it('no 2º grau lê o RELATOR do movimento padronizado, e a base o publica como relator', function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['tjdft_pje_segundo_grau']);
    config()->set('consultas.providers.pje_consulta_publica.portais.tjdft.segundo-grau', [
        'url' => 'https://pje2i-api.test', 'teto_relacao' => 2000,
    ]);
    config()->set('consultas.providers.pje_consulta_publica.max_fichas', 25);

    Http::fake([
        'pje2i-api.test/v1/processos?*' => Http::response([
            'result' => [linhaPje('0743717-78.2025.8.07.0000')],
            'pageInfo' => ['current' => 1, 'last' => 1, 'size' => 2000, 'count' => 1],
        ], 200),
        '*/movimentacoes*' => Http::response(['result' => [
            // A grafia REAL do 2º grau, medida em 2026-09-19 no TJDFT.
            ['movimento' => 'Conclusos para Relator(a) - Magistrado(a) ROMULO DE ARAUJO MENDES', 'dataAtualizacao' => '18/09/2026 10:00:00'],
        ]], 200),
        '*' => Http::response(['result' => []], 200),
    ]);

    $f = new App\Services\Consultas\Fontes\Advocacia\TjdftPjeSegundoGrauFonte;
    $r = app(PjeConsultaPublicaProvider::class)->consultar($f->slug(), $f->params(['cnpj' => '06981180000116']));
    $linha = $f->normalizar($r->raw, $r->status)['tjdft_pje_segundo_grau']['registros'][0];

    // 🔴 `Magistrado(a)` tem de vencer `Relator(a)` na alternância: casar o primeiro devolveria
    // "- Magistrado(a) ROMULO…" como se fosse o nome.
    expect($linha['relator'])->toBe('ROMULO DE ARAUJO MENDES')
        // Desembargador não é juiz: no 2º grau o campo `juiz` não existe no card.
        ->and($linha)->not->toHaveKey('juiz');
});

it('ÓRGÃO não é relator: pula a Presidência e acha quem de fato relata', function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['tjdft_pje_segundo_grau']);
    config()->set('consultas.providers.pje_consulta_publica.portais.tjdft.segundo-grau', [
        'url' => 'https://pje2i-api.test', 'teto_relacao' => 2000,
    ]);
    config()->set('consultas.providers.pje_consulta_publica.max_fichas', 25);

    Http::fake([
        'pje2i-api.test/v1/processos?*' => Http::response([
            'result' => [linhaPje('0743720-33.2025.8.07.0000')],
            'pageInfo' => ['current' => 1, 'last' => 1, 'size' => 2000, 'count' => 1],
        ], 200),
        '*/movimentacoes*' => Http::response(['result' => [
            // O caso real: o movimento MAIS RECENTE nomeia o órgão, não a pessoa.
            ['movimento' => 'Conclusos para admissibilidade recursal - Magistrado(a) Presidência do Tribunal', 'dataAtualizacao' => '18/09/2026 10:00:00'],
            ['movimento' => 'Conclusos para julgamento - Magistrado(a) ROMULO DE ARAUJO MENDES', 'dataAtualizacao' => '10/05/2026 10:00:00'],
        ]], 200),
        '*' => Http::response(['result' => []], 200),
    ]);

    $f = new App\Services\Consultas\Fontes\Advocacia\TjdftPjeSegundoGrauFonte;
    $r = app(PjeConsultaPublicaProvider::class)->consultar($f->slug(), $f->params(['cnpj' => '06981180000116']));

    // "Presidência do Tribunal" é o estágio atual (juízo de admissibilidade do REsp), não quem relata.
    expect($r->raw['data'][0]['processos'][0]['juiz'])->toBe('ROMULO DE ARAUJO MENDES');
});
