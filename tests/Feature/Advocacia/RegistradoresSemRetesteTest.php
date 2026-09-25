<?php

use App\Jobs\ProcessarConsultaJob;
use App\Models\ConsultaResultado;
use App\Services\Consultas\Dto\ResultadoFonte;
use App\Services\Consultas\Fontes\Advocacia\RegistradoresMatriculaFonte;
use Illuminate\Support\Facades\Http;

/**
 * REGRESSÃO do risco de PAGAR EMOLUMENTO DUAS VEZES (achado em 2026-08-11).
 *
 * O `605` (timeout) volta `billable: false`, o que fazia `ehPenduravel()` tratá-lo como reteste
 * seguro: a falha virava pendência e o `consultas:reprocessar-pendencias` — agendado a cada minuto —
 * reconsultava sozinho. Num `matric/pedido` isso protocola OUTRO ato no cartório e debita OUTRO
 * emolumento do nosso saldo, sem estorno possível.
 *
 * Pior: o `605` é ambíguo. Ele diz que a RESPOSTA não chegou, não que o cartório deixou de
 * processar — então o primeiro pedido pode ter sido registrado e cobrado.
 *
 * Medido no lote 295: `code 605`, `billable: false`, `price: 0.0`,
 * "A consulta não foi realizada dentro do tempo de limite de timeout especificado."
 */
uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.base_url', 'https://api.infosimples.com/api/v2/consultas');
    config()->set('consultas.providers.infosimples.token', 'tok');
    config()->set('consultas.registradores.login', 'conta@exemplo.com');
    config()->set('consultas.registradores.senha', 'segredo');
    config()->set('advocacia.fontes_publicas_liberadas', ['registradores_matricula']);

    $this->mock(\App\Services\Consultas\Cartorio\CotacaoRiDigital::class)
        ->shouldReceive('emolumento')->andReturn(23.08)
        ->shouldReceive('prazoTexto')->andReturn('4 HORA(S) ÚTIL(EIS)');
});

it('a fonte se declara não idempotente — repetir custa emolumento na origem', function () {
    expect(new RegistradoresMatriculaFonte)
        ->toBeInstanceOf(\App\Services\Consultas\Contracts\FonteNaoIdempotente::class);
});

it('NUNCA pendura falha de fonte não idempotente, nem com billable false', function () {
    // Exatamente a forma do 605 medido: não faturado, código transitório.
    $naoRetestavel = new ResultadoFonte(
        'registradores_matricula', [], 'retry', 44.0, 'timeout',
        billable: false, codigo: 605, retestavel: false,
    );

    expect($naoRetestavel->ehPenduravel())->toBeFalse();

    // Controle: a MESMA falha numa fonte comum continua penduráveis, como sempre foi.
    $retestavel = new ResultadoFonte(
        'cnd_federal', [], 'retry', 2.0, 'timeout',
        billable: false, codigo: 605,
    );

    expect($retestavel->ehPenduravel())->toBeTrue();
});

/** Quantas vezes o ato registral foi PEDIDO — `info-conta` e afins não contam. */
function pedidosProtocolados(): int
{
    return Http::recorded(fn ($req) => str_contains($req->url(), '/pedido'))->count();
}

it('não cria pendência de reteste automático quando o cartório dá timeout', function () {
    [$loteId, $participanteId, $userId] = montarLoteParticipante();

    Http::fake(['api.infosimples.com/*' => Http::response([
        'code' => 605,
        'code_message' => 'A consulta não foi realizada dentro do tempo de limite de timeout especificado.',
        'header' => ['billable' => false, 'price' => '0.0'],
        'errors' => [],
        'data' => [],
    ], 200)]);

    ProcessarConsultaJob::dispatchSync(
        loteId: $loteId, alvoTipo: 'participante', alvoId: $participanteId, userId: $userId,
        tabId: 'tab-test', consultasIncluidas: ['registradores_matricula'],
        alvo: [
            'cnpj' => '19131243000197', 'documento' => '19131243000197',
            'imovel_matricula' => '21916', 'imovel_cartorio' => '1',
            'imovel_municipio' => 'Taquaritinga', 'imovel_uf' => 'SP',
        ],
        etapas: ['Preparando consulta', 'Matrícula do imóvel'],
    );

    // 🔴 UM pedido. O auto-retry in-job é o SEGUNDO caminho de reteste automático e não olhava
    // o contrato: cada repetição aqui protocola outro ato e paga outro emolumento. Sem esta
    // asserção o teste passava com 3 chamadas — e levava 45s, o backoff 15s+30s rodando à toa.
    //
    // Conta só o PEDIDO, não o total de HTTP: no caminho de falha o motor consulta `info-conta`
    // (R$ 0,20, não protocola) para separar "sem caixa nosso" de falha de verdade — o `600` de
    // saldo chega mudo e é a única forma de reconhecê-lo. O que não pode repetir é o ato registral.
    expect(pedidosProtocolados())->toBe(1);

    // A pendência é o gatilho do reteste automático: sem ela, ninguém reconsulta sozinho.
    expect(\App\Models\ConsultaPendencia::where('fonte', 'registradores_matricula')->count())->toBe(0);

    // E o cliente precisa entender que o dinheiro voltou e por que não repetimos sozinhos.
    $dados = (array) ConsultaResultado::where('consulta_lote_id', $loteId)->first()->resultado_dados;
    expect($dados['_fontes_erro']['registradores_matricula'] ?? null)->not->toBeNull();
});

/**
 * REGRESSÃO do lote 302 (2026-08-12): a certidão de inteiro teor disparou TRÊS `certid/pedido` em
 * 54s por causa de um `600`. O contrato `FonteNaoIdempotente` barrava só a fila de pendências; o
 * auto-retry DENTRO do job era outro caminho e não o consultava.
 *
 * Não custou os R$ 230,94 porque o saldo do portal (R$ 76,86) estava R$ 0,12 abaixo do emolumento
 * (R$ 76,98) e nenhuma tentativa protocolou. Com saldo, três protocolos — e nenhum recuperável:
 * `certid/lista` não existe e `certid/download` exige o `numero_pedido`.
 */
it('certidão: 600 NÃO vira auto-retry — cada tentativa é um emolumento não estornável', function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['registradores_certidao']);
    config()->set('consultas.retry.auto.cooldown_segundos', 0); // o backoff real é 15s/30s

    [$loteId, $participanteId, $userId] = montarLoteParticipante();

    // Forma exata do medido em produção: erro interno da InfoSimples, não faturado, sem payload.
    Http::fake(['api.infosimples.com/*' => Http::response([
        'code' => 600,
        'code_message' => 'Um erro inesperado ocorreu e será analisado.',
        'header' => ['billable' => false, 'price' => '0.0'],
        'errors' => [],
        'data' => [],
        'site_receipts' => [],
    ], 200)]);

    ProcessarConsultaJob::dispatchSync(
        loteId: $loteId, alvoTipo: 'participante', alvoId: $participanteId, userId: $userId,
        tabId: 'tab-test', consultasIncluidas: ['registradores_certidao'],
        alvo: [
            'cnpj' => '19131243000197', 'documento' => '19131243000197',
            'imovel_matricula' => '21916', 'imovel_cartorio' => '1',
            'imovel_municipio' => 'Taquaritinga', 'imovel_uf' => 'SP',
        ],
        etapas: ['Preparando consulta', 'Certidão de inteiro teor'],
    );

    expect(pedidosProtocolados())->toBe(1);
    expect(\App\Models\ConsultaPendencia::where('fonte', 'registradores_certidao')->count())->toBe(0);
});

it('a certidão também se declara não idempotente', function () {
    expect(new \App\Services\Consultas\Fontes\Advocacia\RegistradoresCertidaoFonte)
        ->toBeInstanceOf(\App\Services\Consultas\Contracts\FonteNaoIdempotente::class);
});

it('explica ao cliente por que não repete sozinho — senão ele refaz e paga de novo', function () {
    $motivo = (new RegistradoresMatriculaFonte)->motivoSemReteste();

    expect($motivo)->toContain('devolvido')
        ->and($motivo)->toContain('cobrança do cartório');
});

/**
 * Cadeia de timeouts. Se o JOB estourar o `--timeout=600` do worker, o Laravel o repete
 * (`$tries = 3`) e cada repetição protocola outro pedido pago.
 */
it('mantém o timeout do slug com folga sob o teto do worker', function () {
    $slug = (int) config('consultas.providers.infosimples.timeout_por_slug.registradores/matric/pedido');

    // O provider soma 10s ao valor configurado antes de chamar.
    expect($slug + 10)->toBeLessThan(600, 'HTTP pode estourar o worker e disparar retry pago')
        // E precisa ser bem maior que os 155s medidos na origem, senão o 605 volta.
        ->and($slug)->toBeGreaterThan(300);
});

/**
 * ------------------------------------------------------------------ reconciliação
 *
 * O outro lado do `605`. Até 2026-08-21 o motor estornava por PRESUNÇÃO: ninguém perguntava ao
 * cartório se o ato tinha saído. No lote **#354** a presunção acertou — a lista, consultada à mão
 * depois, mostrou que nada foi protocolado —, mas ela é um chute com dois lados caros:
 *
 * - "não protocolou" quando protocolou: emolumento nosso gasto, documento órfão, cliente pagando
 *   um segundo ato pelo mesmo imóvel;
 * - "protocolou" quando não protocolou: cliente pagando por documento que não vem.
 *
 * `matric/lista` custa R$ 0,20 e NÃO protocola ato — perguntar é mais barato que qualquer um dos
 * dois erros.
 */
function respostaListaOnr(array $pedidos): array
{
    // A forma real, medida em 2026-08-21: ANINHADA em `data[0].pedidos[]`.
    return [
        'code' => 200,
        'code_message' => 'A requisição foi processada com sucesso.',
        'header' => ['billable' => true, 'price' => '0.2'],
        'errors' => [],
        'data' => [['informacoes_conta' => ['normalizado_creditos' => 152.26], 'pedidos' => $pedidos]],
    ];
}

function respostaTimeoutOnr(): array
{
    return [
        'code' => 605,
        'code_message' => 'A consulta não foi realizada dentro do tempo de limite de timeout especificado.',
        'header' => ['billable' => false, 'price' => '0.0'],
        'errors' => [],
        'data' => [],
    ];
}

it('timeout com pedido PROTOCOLADO: entrega em vez de estornar, e não repete o ato', function () {
    [$loteId, $participanteId, $userId] = montarLoteParticipante();

    Http::fake([
        'api.infosimples.com/*/matric/lista' => Http::response(respostaListaOnr([[
            'protocolo' => 'VM030158741',
            'data' => now('America/Sao_Paulo')->format('d/m/Y'),
            'matricula' => '21916',
            'cartorio' => '01º - TAQUARITINGA - SP',
            'valor_total' => 'R$ 23,08',
        ]]), 200),
        'api.infosimples.com/*' => Http::response(respostaTimeoutOnr(), 200),
    ]);

    ProcessarConsultaJob::dispatchSync(
        loteId: $loteId, alvoTipo: 'participante', alvoId: $participanteId, userId: $userId,
        tabId: 'tab-test', consultasIncluidas: ['registradores_matricula'],
        alvo: [
            'cnpj' => '19131243000197', 'documento' => '19131243000197',
            'imovel_matricula' => '21916', 'imovel_cartorio' => '1',
            'imovel_municipio' => 'Taquaritinga', 'imovel_uf' => 'SP',
        ],
        etapas: ['Preparando consulta', 'Matrícula do imóvel'],
    );

    // Reconciliar NÃO pode virar mais um caminho que protocola.
    expect(pedidosProtocolados())->toBe(1);

    $linha = ConsultaResultado::where('consulta_lote_id', $loteId)->first();
    $dados = (array) $linha->resultado_dados;

    // Sem marca de erro: o valor fica, porque o emolumento saiu de verdade.
    expect($dados['_fontes_erro']['registradores_matricula'] ?? null)->toBeNull()
        ->and($dados['registradores_matricula']['status_consulta'])->toBe('EM_EMISSAO')
        ->and($dados['registradores_matricula']['identificadores']['numero_pedido'])->toBe('VM030158741');

    // E a etapa 2 assume a entrega — sem máquina de estados, o documento pago nunca chegaria.
    $pedido = \App\Models\CertidaoPedido::where('tipo', 'registradores_matricula')->first();
    expect($pedido)->not->toBeNull()
        ->and($pedido->correlacao['numero_pedido'])->toBe('VM030158741');

    // O gate de venda passa a conhecer o protocolo: é o que impede a próxima venda do mesmo
    // imóvel de virar `620` faturado.
    expect(\App\Models\CartorioDocumentoPedido::where('numero_pedido', 'VM030158741')->exists())->toBeTrue();
});

it('timeout com lista VAZIA: estorna e afirma que nada foi cobrado pelo cartório', function () {
    [$loteId, $participanteId, $userId] = montarLoteParticipante();

    Http::fake([
        'api.infosimples.com/*/matric/lista' => Http::response(respostaListaOnr([]), 200),
        'api.infosimples.com/*' => Http::response(respostaTimeoutOnr(), 200),
    ]);

    ProcessarConsultaJob::dispatchSync(
        loteId: $loteId, alvoTipo: 'participante', alvoId: $participanteId, userId: $userId,
        tabId: 'tab-test', consultasIncluidas: ['registradores_matricula'],
        alvo: [
            'cnpj' => '19131243000197', 'documento' => '19131243000197',
            'imovel_matricula' => '21916', 'imovel_cartorio' => '1',
            'imovel_municipio' => 'Taquaritinga', 'imovel_uf' => 'SP',
        ],
        etapas: ['Preparando consulta', 'Matrícula do imóvel'],
    );

    expect(pedidosProtocolados())->toBe(1);

    $linha = ConsultaResultado::where('consulta_lote_id', $loteId)->first();
    $erro = ((array) $linha->resultado_dados)['_fontes_erro']['registradores_matricula'] ?? null;

    // Segue estornável, mas agora com o veredito da origem gravado: é ele que troca o texto da
    // tela de reconsulta de "pode ter sido pedido" para "conferimos, nada foi cobrado".
    expect($erro)->not->toBeNull()
        ->and($erro['reconciliado'])->toBeTrue()
        ->and($linha->error_message)->toContain('Conferimos no portal')
        ->and(\App\Models\CertidaoPedido::count())->toBe(0);
});

it('lista MUDA não vira promessa: sem resposta da origem, o texto antigo permanece', function () {
    [$loteId, $participanteId, $userId] = montarLoteParticipante();

    // `608` na lista = a origem não falou. Dizer "nenhum emolumento foi cobrado" em cima disso
    // seria afirmar, sobre o dinheiro do cliente, algo que ninguém verificou.
    Http::fake([
        'api.infosimples.com/*/matric/lista' => Http::response([
            'code' => 608, 'code_message' => 'Não foi possível realizar o login.',
            'header' => ['billable' => true, 'price' => '0.2'], 'errors' => [], 'data' => [],
        ], 200),
        'api.infosimples.com/*' => Http::response(respostaTimeoutOnr(), 200),
    ]);

    ProcessarConsultaJob::dispatchSync(
        loteId: $loteId, alvoTipo: 'participante', alvoId: $participanteId, userId: $userId,
        tabId: 'tab-test', consultasIncluidas: ['registradores_matricula'],
        alvo: [
            'cnpj' => '19131243000197', 'documento' => '19131243000197',
            'imovel_matricula' => '21916', 'imovel_cartorio' => '1',
            'imovel_municipio' => 'Taquaritinga', 'imovel_uf' => 'SP',
        ],
        etapas: ['Preparando consulta', 'Matrícula do imóvel'],
    );

    $linha = ConsultaResultado::where('consulta_lote_id', $loteId)->first();
    $erro = ((array) $linha->resultado_dados)['_fontes_erro']['registradores_matricula'] ?? null;

    expect($erro)->not->toBeNull()
        ->and($erro)->not->toHaveKey('reconciliado')
        ->and($linha->error_message)->toContain('cobrança do cartório');
});

/**
 * A trava que faltava: o worker mata o job aos 600 s, o Laravel o repõe na fila (`$tries = 3`) e a
 * segunda volta chamaria `matric/pedido` de novo — um segundo ato registral pelo mesmo imóvel,
 * cobrado e sem estorno. Na tentativa 2+ o motor não consulta: reconcilia.
 */
it('reexecução do job não reprotocola o ato — reconcilia', function () {
    [$loteId, $participanteId, $userId] = montarLoteParticipante();

    Http::fake([
        'api.infosimples.com/*/matric/lista' => Http::response(respostaListaOnr([[
            'protocolo' => 'VM030158741',
            'data' => now('America/Sao_Paulo')->format('d/m/Y'),
            'matricula' => '21916',
            'cartorio' => '01º - TAQUARITINGA - SP',
        ]]), 200),
        'api.infosimples.com/*' => Http::response(respostaTimeoutOnr(), 200),
    ]);

    $job = new ProcessarConsultaJob(
        loteId: $loteId, alvoTipo: 'participante', alvoId: $participanteId, userId: $userId,
        tabId: 'tab-test', consultasIncluidas: ['registradores_matricula'],
        alvo: [
            'cnpj' => '19131243000197', 'documento' => '19131243000197',
            'imovel_matricula' => '21916', 'imovel_cartorio' => '1',
            'imovel_municipio' => 'Taquaritinga', 'imovel_uf' => 'SP',
        ],
        etapas: ['Preparando consulta', 'Matrícula do imóvel'],
    );

    // Simula a SEGUNDA volta na fila: é `attempts()` que o motor consulta.
    $fila = Mockery::mock(\Illuminate\Contracts\Queue\Job::class)->shouldIgnoreMissing();
    $fila->shouldReceive('attempts')->andReturn(2);
    $job->setJob($fila);

    app()->call([$job, 'handle']);

    // 🔴 ZERO pedidos: a etapa 1 não foi refeita. É a diferença entre entregar o documento já pago
    // e pagar um segundo emolumento por ele.
    expect(pedidosProtocolados())->toBe(0);

    $dados = (array) ConsultaResultado::where('consulta_lote_id', $loteId)->first()->resultado_dados;
    expect($dados['registradores_matricula']['identificadores']['numero_pedido'])->toBe('VM030158741');
});

/**
 * Lote #773 (2026-09-25): o `matric/pedido` voltou depois de ~98 s com um corpo que não era JSON
 * (o balanceador da InfoSimples respondeu no lugar da API). Sem `code` no corpo o provider devolve
 * `0`, o classificador chama de `fatal` — e a reconciliação, que só olhava `retry`, nem rodou. O
 * cliente foi estornado sem ninguém perguntar ao portal se o ato tinha sido protocolado.
 */
it('resposta MUDA (corpo sem JSON) também reconcilia antes de estornar', function () {
    [$loteId, $participanteId, $userId] = montarLoteParticipante();

    Http::fake([
        'api.infosimples.com/*/matric/lista' => Http::response(respostaListaOnr([[
            'protocolo' => 'VM030999001',
            'data' => now('America/Sao_Paulo')->format('d/m/Y'),
            'matricula' => '21916',
            'cartorio' => '01º - TAQUARITINGA - SP',
            'valor_total' => 'R$ 23,08',
        ]]), 200),
        'api.infosimples.com/*/info-conta' => Http::response(respostaTimeoutOnr(), 200),
        'api.infosimples.com/*' => Http::response('<html><body>502 Server Error</body></html>', 502),
    ]);

    ProcessarConsultaJob::dispatchSync(
        loteId: $loteId, alvoTipo: 'participante', alvoId: $participanteId, userId: $userId,
        tabId: 'tab-test', consultasIncluidas: ['registradores_matricula'],
        alvo: [
            'cnpj' => '19131243000197', 'documento' => '19131243000197',
            'imovel_matricula' => '21916', 'imovel_cartorio' => '1',
            'imovel_municipio' => 'Taquaritinga', 'imovel_uf' => 'SP',
        ],
        etapas: ['Preparando consulta', 'Matrícula do imóvel'],
    );

    expect(pedidosProtocolados())->toBe(1);

    $dados = (array) ConsultaResultado::where('consulta_lote_id', $loteId)->first()->resultado_dados;

    expect($dados['_fontes_erro']['registradores_matricula'] ?? null)->toBeNull()
        ->and($dados['registradores_matricula']['identificadores']['numero_pedido'])->toBe('VM030999001');
});
