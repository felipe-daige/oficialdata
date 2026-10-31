<?php

use App\Services\Captcha\CapSolver;
use App\Services\Consultas\CaminhoDiretoResolver;
use App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaPrFonte;
use App\Services\Consultas\Fontes\CndEstadualFonte;
use App\Services\Consultas\Providers\SefazPrCndProvider;
use App\Support\CertidaoBadge;
use Illuminate\Support\Facades\Http;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * CND estadual do PR pela API JSON do portal CDW da SEFA-PR. Contrato medido em 31/10/2026 por GET
 * público em bundle JS, sem um POST:
 * `docs/provedores/sefaz-pr/certidao-debitos.md`.
 *
 *   1. 🔴 o token do reCAPTCHA Enterprise v3 vai no header `authorization`, e SÓ é aceito pela
 *      saída residencial — do IP de datacenter a origem reprova a reputação do egresso;
 *   2. 🔴 o portal é assíncrono: voltar é consultar o MESMO `tokenRequisicao`, nunca pedir de novo;
 *   3. a origem DIZ a cadência (`429` + `x-ratelimit-reset`), e respeitá-la é o mínimo;
 *   4. captcha não resolvido é falha NOSSA → `retry` com o gasto declarado, nunca veredito;
 *   5. resposta não reconhecida é `retry`, nunca "nada consta".
 */
beforeEach(function () {
    // A saída residencial é pré-requisito do PR: sem ela o provider não toca na origem.
    config()->set('rpa.proxy_residencial', [
        'ativo' => true, 'host' => 'geo.exemplo.test', 'porta' => 12321,
        'usuario' => 'teste', 'senha' => 'segredo', 'tipo' => 'http',
        'pais' => 'country-br', 'sessao_ttl' => 'lifetime-30m',
    ]);
    config()->set('consultas.providers.sefaz_pr.espera_intervalo_s', 1);
    config()->set('consultas.providers.sefaz_pr.custo_captcha', 0.02);
});

/** O solver, sem rede: devolve o token combinado e guarda o que lhe pediram. */
function solverPr(?string $token = 'token-do-recaptcha'): CapSolver
{
    return new class($token) extends CapSolver
    {
        public array $pedidos = [];

        public function __construct(private ?string $token)
        {
            parent::__construct('chave-de-teste');
        }

        public function resolverRecaptchaV3Enterprise(
            string $siteKey,
            string $pageUrl,
            string $pageAction,
            array $proxy,
            ?float $scoreMinimo = null,
        ): ?string {
            $this->pedidos[] = compact('siteKey', 'pageUrl', 'pageAction', 'proxy');

            return $this->token;
        }
    };
}

/** @param  list<array<string, mixed>>  $respostas  corpo(s) do POST, em ordem */
function fakeSefazPr(array $respostas, ?string $pdf = '%PDF-1.4 certidao do PR'): void
{
    $fila = $respostas;

    Http::fake([
        'cdwfazenda.paas.pr.gov.br/cdwportal/certidao/v1/certidaoExportar/*' => $pdf === null
            ? Http::response('nao e pdf', 404)
            : Http::response($pdf, 200, ['Content-Type' => 'application/pdf']),
        'cdwfazenda.paas.pr.gov.br/cdwportal/certidao/v1/certidaoAutomatica' => function () use (&$fila) {
            $proxima = count($fila) > 1 ? array_shift($fila) : $fila[0];

            return Http::response($proxima['corpo'] ?? [], $proxima['http'] ?? 200, $proxima['headers'] ?? []);
        },
        '*' => Http::response('', 500),
    ]);
}

function consultarPr(?CapSolver $solver = null, string $tipo = 'cnpj'): object
{
    return (new SefazPrCndProvider($solver ?? solverPr()))->consultar('sefaz-pr/certidao-debitos', [
        'documento' => $tipo === 'cpf' ? '08403652178' : '63112970000107', 'tipo' => $tipo,
    ]);
}

it('não repete emissão nem token no job após recusa ou pedido ambíguo', function (bool $timeout) {
    Http::preventStrayRequests();
    config()->set('advocacia.fontes_publicas_liberadas', ['cnd_estadual_direta_pr']);
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'teste');
    config()->set('consultas.retry.auto.cooldown_segundos', 0);

    $pedidos = 0;
    Http::fake([
        'cdwfazenda.paas.pr.gov.br/cdwportal/certidao/v1/certidaoAutomatica' => function () use (&$pedidos, $timeout) {
            $pedidos++;
            if ($timeout) {
                throw new \Illuminate\Http\Client\ConnectionException('Resposta perdida depois do envio');
            }

            return Http::response('Seu computador ou rede pode estar enviando consultas automatizadas', 403);
        },
    ]);
    $solver = solverPr();
    app()->instance(SefazPrCndProvider::class, new SefazPrCndProvider($solver));
    [$loteId, $participanteId, $userId] = montarLoteParticipante();

    \App\Jobs\ProcessarConsultaJob::dispatchSync(
        loteId: $loteId, alvoTipo: 'participante', alvoId: $participanteId, userId: $userId,
        tabId: 'tab-test', consultasIncluidas: ['cnd_estadual'],
        alvo: ['cnpj' => '19131243000197', 'documento' => '19131243000197', 'uf' => 'PR'],
        etapas: ['Preparando consulta', 'Certidão estadual'],
    );

    expect($pedidos)->toBe(1)
        ->and($solver->pedidos)->toHaveCount(1)
        ->and(\App\Models\ConsultaPendencia::where('fonte', 'cnd_estadual')->count())->toBe(0);
    $dados = (array) \App\Models\ConsultaResultado::where('consulta_lote_id', $loteId)->firstOrFail()->resultado_dados;
    expect($dados['_fontes_erro']['cnd_estadual'] ?? null)->not->toBeNull();
})->with(['recusa explícita' => false, 'resposta perdida' => true]);

it('o token do PR sai SEM proxy, porque a residencial recusa .gov.br', function () {
    fakeSefazPr([['corpo' => ['ack' => true, 'certidao' => ['numeroCertidao' => 'PR-1', 'tipoCertidao' => 'Negativa']]]]);

    $solver = solverPr();
    consultarPr($solver);

    // 🔴 Medido em 31/10/2026: o fornecedor devolve `CONNECT tunnel failed, 403` em TODO host
    // `.gov.br`, e o portal do PR é um deles. Pedir proxy aqui seria pedir um caminho que não
    // existe — e o custo seria um token queimado por chamada.
    expect($solver->pedidos[0]['proxy'])->toBe([]);

    Http::assertSent(fn ($request) => $request->header('authorization') === ['token-do-recaptcha']);
});

it('com exige_residencial ligado e sem saída, não toca na origem nem gasta solver', function () {
    config()->set('consultas.providers.sefaz_pr.exige_residencial', true);
    config()->set('rpa.proxy_residencial.ativo', false);
    Http::fake();

    $solver = solverPr();
    $r = consultarPr($solver);

    expect($r->status)->toBe('retry')
        ->and($r->price)->toBe(0.0)
        ->and($r->mensagem)->toContain('residencial')
        ->and($solver->pedidos)->toBe([]);

    Http::assertNothingSent();
});

it('resolve o token com a ação e o sitekey lidos da origem', function () {
    fakeSefazPr([['corpo' => ['ack' => true, 'certidao' => ['numeroCertidao' => 'PR-123', 'tipoCertidao' => 'Negativa']]]]);

    $solver = solverPr();
    consultarPr($solver);

    // 🔴 A ação faz parte da ASSINATURA do token: errá-la devolve token recusado parecendo válido.
    expect($solver->pedidos[0]['pageAction'])->toBe('CDWPORTAL_automatica')
        ->and($solver->pedidos[0]['siteKey'])->toBe('6LefsvgrAAAAANMWBz5JPyq5K2Z9KyOR6lDKSR_8');
});

it('quando o egresso residencial for possível, token e pedido usam o MESMO nó', function () {
    config()->set('consultas.providers.sefaz_pr.exige_residencial', true);
    fakeSefazPr([['corpo' => ['ack' => true, 'certidao' => ['numeroCertidao' => 'PR-1', 'tipoCertidao' => 'Negativa']]]]);

    $solver = solverPr();
    consultarPr($solver);

    // Token nascido num IP e gasto em outro é recusado com cara de "captcha inválido".
    expect($solver->pedidos[0]['proxy']['host'])->toBe('geo.exemplo.test');
});

it('manda o token no header authorization e o corpo com a grafia exata', function () {
    fakeSefazPr([['corpo' => ['ack' => true, 'certidao' => ['numeroCertidao' => 'PR-123', 'tipoCertidao' => 'Negativa']]]]);

    consultarPr();

    Http::assertSent(function ($request) {
        if (! str_contains($request->url(), 'certidaoAutomatica')) {
            return false;
        }

        return $request->header('authorization') === ['token-do-recaptcha']
            && $request->data() === [
                'cpf' => null,
                'cnpj' => '63112970000107',
                'tokenRequisicao' => null,
                'novaCertidao' => false,
            ];
    });
});

it('CPF vai no campo cpf, não no cnpj', function () {
    fakeSefazPr([['corpo' => ['ack' => true, 'certidao' => ['numeroCertidao' => 'PR-9', 'tipoCertidao' => 'Negativa']]]]);

    consultarPr(tipo: 'cpf');

    Http::assertSent(fn ($request) => ! str_contains($request->url(), 'certidaoAutomatica')
        || ($request->data()['cpf'] === '08403652178' && $request->data()['cnpj'] === null));
});

it('busca o PDF e carrega o gasto do captcha, nunca o preço de venda', function () {
    fakeSefazPr([['corpo' => ['ack' => true, 'certidao' => [
        'numeroCertidao' => 'PR-123', 'tipoCertidao' => 'Negativa',
        'emissao' => '2026-10-31T18:18:50.513Z', 'validade' => '2027-01-29T03:00:00.000Z',
    ]]]]);

    $r = consultarPr();

    expect($r->status)->toBe('sucesso')
        ->and($r->billable)->toBeFalse()
        ->and($r->price)->toBe(0.02)
        ->and($r->raw['situacao'])->toBe('NEGATIVA')
        ->and($r->raw['certidao_codigo'])->toBe('PR-123')
        ->and($r->raw['data_validade'])->toBe('29/01/2027')
        ->and($r->raw['certidao_pdf_sha256'])->toBe(hash('sha256', '%PDF-1.4 certidao do PR'));
});

/*
 * ———————————————————————————————————————————————————————————————————————————————————————————
 * O que os DOIS atos de 31/10/2026 ensinaram (certidão 40727028-20).
 * ———————————————————————————————————————————————————————————————————————————————————————————
 */

it('lê o objeto REAL da origem: os campos de data são emissao e validade', function () {
    // Copiado do que a origem devolveu, não do que o front sugeria.
    fakeSefazPr([['corpo' => ['ack' => true, 'certidao' => [
        'numeroCertidao' => '40727028-20',
        'tipoCertidaoId' => 1,
        'tipoCertidao' => 'Certidão Negativa de Débitos Tributários e de Dívida Ativa Estadual - Automática',
        'nomeRequerente' => 'CNPJ não consta no Cadastro de Contribuintes do ICMS/PR',
        'idRequerente' => '63112970000107',
        'tipoRequerente' => 'cnpj',
        'emissao' => '2026-10-31T18:18:50.513Z',
        'validade' => '2027-02-28T03:00:00.000Z',
    ]]]]);

    expect(consultarPr()->raw)->toMatchArray([
        'certidao_codigo' => '40727028-20',
        // 🔴 O front sugeria `dataEmissao`/`dataValidade`; a origem manda `emissao`/`validade`.
        'data_emissao' => '31/10/2026',
        'data_validade' => '28/02/2027',
        // E o rótulo longo da origem ainda casa com Negativa.
        'situacao' => 'NEGATIVA',
    ]);
});

it('lê a data como dia civil brasileiro, não como dia UTC', function () {
    // A origem carimba a validade às `03:00Z`, que é meia-noite em Brasília — nesse padrão UTC e
    // São Paulo coincidem. A conversão existe para o instante ANTES disso: `02:00Z` do dia 1º
    // ainda é o dia 28 no Brasil, e validade de certidão é dia civil, não instante UTC.
    fakeSefazPr([['corpo' => ['ack' => true, 'certidao' => [
        'numeroCertidao' => 'PR-9', 'tipoCertidao' => 'Negativa',
        'emissao' => '2027-01-01T01:00:00.000Z', 'validade' => '2027-03-01T02:00:00.000Z',
    ]]]]);

    expect(consultarPr()->raw)->toMatchArray([
        'data_validade' => '28/02/2027',
        'data_emissao' => '31/12/2026',
    ]);
});

it('aceita o PDF embrulhado em JSON, que é como esta API conversa', function () {
    // A API do PR é JSON de ponta a ponta. Exigir corpo começando em %PDF descartava em silêncio
    // um envelope `{"ack":true,"arquivo":"<base64>"}` — hipótese do PDF que não veio no 1º ato.
    Http::fake([
        'cdwfazenda.paas.pr.gov.br/cdwportal/certidao/v1/certidaoExportar/*' => Http::response(
            ['ack' => true, 'arquivo' => base64_encode('%PDF-1.4 vindo em base64')]),
        'cdwfazenda.paas.pr.gov.br/cdwportal/certidao/v1/certidaoAutomatica' => Http::response(
            ['ack' => true, 'certidao' => ['numeroCertidao' => 'PR-1', 'tipoCertidao' => 'Negativa',
                'validade' => '2027-02-28T03:00:00.000Z']]),
        '*' => Http::response('', 500),
    ]);

    $r = consultarPr();

    expect($r->raw['certidao_pdf_sha256'])->toBe(hash('sha256', '%PDF-1.4 vindo em base64'))
        ->and($r->raw)->not->toHaveKey('documento_ausente');
});

it('base64 que não é PDF não vira comprovante', function () {
    Http::fake([
        'cdwfazenda.paas.pr.gov.br/cdwportal/certidao/v1/certidaoExportar/*' => Http::response(
            ['ack' => true, 'arquivo' => base64_encode('<html>erro</html>')]),
        'cdwfazenda.paas.pr.gov.br/cdwportal/certidao/v1/certidaoAutomatica' => Http::response(
            ['ack' => true, 'certidao' => ['numeroCertidao' => 'PR-1', 'tipoCertidao' => 'Negativa']]),
        '*' => Http::response('', 500),
    ]);

    expect(consultarPr()->raw)->not->toHaveKey('certidao_pdf_sha256');
});

it('tenta o número sem pontuação quando o id com traço não serve', function () {
    config()->set('consultas.providers.sefaz_pr.guardar_resposta', false);

    Http::fake([
        'cdwfazenda.paas.pr.gov.br/cdwportal/certidao/v1/certidaoExportar/4072702820/arquivo' => Http::response(
            '%PDF-1.4 pelo id sem traco', 200, ['Content-Type' => 'application/pdf']),
        'cdwfazenda.paas.pr.gov.br/cdwportal/certidao/v1/certidaoExportar/*' => Http::response('nao', 404),
        'cdwfazenda.paas.pr.gov.br/cdwportal/certidao/v1/certidaoAutomatica' => Http::response(
            ['ack' => true, 'certidao' => ['numeroCertidao' => '40727028-20', 'tipoCertidao' => 'Negativa']]),
        '*' => Http::response('', 500),
    ]);

    expect(consultarPr()->raw['certidao_pdf_sha256'])->toBe(hash('sha256', '%PDF-1.4 pelo id sem traco'));
});

it('documento sem PDF ainda é desfecho, mas MARCADO e sem comprovante inventado', function () {
    config()->set('consultas.providers.sefaz_pr.guardar_resposta', false);
    fakeSefazPr([['corpo' => ['ack' => true, 'certidao' => ['numeroCertidao' => 'PR-1', 'tipoCertidao' => 'Negativa']]]],
        pdf: null);

    $r = consultarPr();

    // 🔴 Foi o desfecho do ato real de 31/10/2026: veredito e número, sem documento. A marca
    // existe para que ninguém adiante trate isto como certidão entregue — e é o que segura o gate.
    expect($r->status)->toBe('sucesso')
        ->and($r->raw['documento_ausente'])->toBeTrue()
        ->and($r->raw)->not->toHaveKey('certidao_pdf_sha256')
        ->and($r->raw)->not->toHaveKey('certidao_pdf_base64');

    // E o bloco entregue ao cliente não inventa comprovante.
    expect((new CndEstadualDiretaPrFonte)->normalizar($r->raw)['cnd_estadual'])
        ->not->toHaveKey('comprovante_sha256');
});

it('guarda a resposta da origem quando falta campo, para não adivinhar no próximo ato', function () {
    Illuminate\Support\Facades\Storage::fake('local');

    fakeSefazPr([['corpo' => ['ack' => true, 'certidao' => ['numeroCertidao' => 'PR-1', 'tipoCertidao' => 'Negativa']]]],
        pdf: null);

    $r = consultarPr();

    expect($r->raw['resposta_bruta_arquivo'])->toContain('cnd-estadual-desconhecida/pr-');
    Illuminate\Support\Facades\Storage::disk('local')->assertExists($r->raw['resposta_bruta_arquivo']);
});

it('desfecho completo não guarda nada nem marca ausência', function () {
    Illuminate\Support\Facades\Storage::fake('local');

    fakeSefazPr([['corpo' => ['ack' => true, 'certidao' => [
        'numeroCertidao' => 'PR-1', 'tipoCertidao' => 'Negativa', 'dataValidade' => '29/01/2027',
    ]]]]);

    $r = consultarPr();

    expect($r->raw)->not->toHaveKey('documento_ausente')
        ->and($r->raw)->not->toHaveKey('resposta_bruta_arquivo')
        ->and($r->raw['certidao_pdf_sha256'])->not->toBeEmpty();
});

it('assíncrono: volta no MESMO tokenRequisicao e não abre pedido novo', function () {
    fakeSefazPr([
        ['corpo' => ['ack' => true, 'tokenRequisicao' => 'REQ-77', 'dataRequisicao' => '31/10/2026']],
        ['corpo' => ['ack' => true, 'certidao' => ['numeroCertidao' => 'PR-55', 'tipoCertidao' => 'Negativa']]],
    ]);

    expect(consultarPr()->status)->toBe('sucesso');

    // 🔴 A volta leva o protocolo e NÃO leva documento: com documento, seria requisição nova.
    Http::assertSent(fn ($request) => ! str_contains($request->url(), 'certidaoAutomatica')
        || $request->data()['tokenRequisicao'] === null
        || ($request->data()['tokenRequisicao'] === 'REQ-77'
            && $request->data()['cnpj'] === null
            && $request->data()['novaCertidao'] === false));
});

it('espera que não conclui é retry citando o protocolo, sem veredito', function () {
    config()->set('consultas.providers.sefaz_pr.espera_tentativas', 2);
    fakeSefazPr([
        ['corpo' => ['ack' => true, 'tokenRequisicao' => 'REQ-88']],
        ['corpo' => ['ack' => true]],
    ]);

    $r = consultarPr();

    expect($r->status)->toBe('retry')
        ->and($r->mensagem)->toContain('REQ-88')
        ->and($r->price)->toBe(0.02)
        ->and($r->raw)->toBe([]);
});

it('dedup da origem: listaCertidao marca reemissão da vigente', function () {
    fakeSefazPr([['corpo' => ['ack' => true, 'listaCertidao' => [
        ['numeroCertidao' => 'PR-ANTIGA', 'tipoCertidao' => 'Negativa', 'emissao' => '2026-10-07T13:00:00.000Z'],
    ]]]]);

    $r = consultarPr();

    // ⚠️ A vigente vem com a data de expedição ORIGINAL — lição do MS, 30/10/2026.
    expect($r->status)->toBe('sucesso')
        ->and($r->raw['reemissao_vigente'])->toBeTrue()
        ->and($r->raw['data_emissao'])->toBe('07/10/2026');
});

it('nova_certidao ligado pede emissão nova em vez de reaproveitar', function () {
    config()->set('consultas.providers.sefaz_pr.nova_certidao', true);
    fakeSefazPr([['corpo' => ['ack' => true, 'certidao' => ['numeroCertidao' => 'PR-2', 'tipoCertidao' => 'Negativa']]]]);

    consultarPr();

    Http::assertSent(fn ($request) => ! str_contains($request->url(), 'certidaoAutomatica')
        || $request->data()['novaCertidao'] === true);
});

it('429 é retry que repete a cadência que a própria origem pediu', function () {
    fakeSefazPr([['corpo' => ['ack' => false], 'http' => 429, 'headers' => ['x-ratelimit-reset' => '42']]]);

    $r = consultarPr();

    expect($r->status)->toBe('retry')
        ->and($r->httpCode)->toBe(429)
        ->and($r->mensagem)->toContain('42 s')
        ->and($r->raw)->toBe([]);
});

it('recusa antiautomação da origem é dita pelo nome, não como indisponibilidade', function () {
    // 🔴 Medido em 31/10/2026, no 3º ato: depois de dois atos bem-sucedidos a origem devolveu
    // `403` com estas palavras. Não é falha transitória — repetir compra outro token e bate na
    // mesma porta. O desfecho tem de dizer isso a quem lê, porque a decisão é humana.
    fakeSefazPr([['corpo' => ['ack' => false, 'mensagem' => 'Desculpe, mas seu computador ou rede pode estar enviando consultas automatizadas. Para proteger nossos usuários, não podemos processar sua solicitação no momento.'], 'http' => 403]]);

    $r = consultarPr();

    expect($r->status)->toBe('retry')
        ->and($r->httpCode)->toBe(403)
        ->and($r->mensagem)->toContain('identificando nosso acesso como automatizado')
        ->and($r->mensagem)->toContain('repetir só gasta token')
        // Nem veredito, nem documento, nem cobrança ao cliente.
        ->and($r->raw)->toBe([])
        ->and($r->billable)->toBeFalse();
});

it('ack falso é retry com a mensagem da origem, nunca veredito', function () {
    fakeSefazPr([['corpo' => ['ack' => false, 'mensagem' => 'Documento não localizado na base.']]]);

    $r = consultarPr();

    expect($r->status)->toBe('retry')
        ->and($r->mensagem)->toContain('não localizado')
        ->and($r->raw)->toBe([]);
});

it('restritivo é resposta sobre o alvo, sem afirmar débito e sem documento', function () {
    config()->set('consultas.providers.sefaz_pr.espera_tentativas', 1);
    fakeSefazPr([
        ['corpo' => ['ack' => true, 'tokenRequisicao' => 'REQ-9']],
        ['corpo' => ['ack' => true, 'mensagem' => 'Emissão disponível apenas ao próprio contribuinte.']],
    ]);

    $r = consultarPr();

    expect($r->status)->toBe('sucesso')
        ->and($r->raw['restrita_contribuinte'])->toBeTrue();

    $bloco = (new CndEstadualDiretaPrFonte)->normalizar($r->raw)['cnd_estadual'];

    expect($bloco['status'])->toBe(CertidaoBadge::STATUS_RESTRITA_CONTRIBUINTE)
        ->and($bloco)->not->toHaveKey('debitos');
});

it('captcha não resolvido é retry com o gasto, e não toca na origem', function () {
    Http::fake();

    $r = consultarPr(solverPr(null));

    expect($r->status)->toBe('retry')
        ->and($r->price)->toBe(0.02)
        ->and($r->raw)->toBe([]);

    Http::assertNothingSent();
});

it('tipo de certidão não reconhecido não chuta veredito', function () {
    fakeSefazPr([['corpo' => ['ack' => true, 'certidao' => [
        'numeroCertidao' => 'PR-3', 'tipoCertidao' => 'Documento em analise',
    ]]]]);

    // Sem `situacao`, a fonte devolve INDETERMINADO com o documento anexado.
    expect(consultarPr()->raw)->not->toHaveKey('situacao');
});

it('positiva com efeitos de negativa não vira negativa', function () {
    fakeSefazPr([['corpo' => ['ack' => true, 'certidao' => [
        'numeroCertidao' => 'PR-4', 'tipoCertidao' => 'Positiva com Efeitos de Negativa',
    ]]]]);

    expect(consultarPr()->raw['situacao'])->toBe('POSITIVA COM EFEITO DE NEGATIVA');
});

it('documento inválido é fatal sem tocar na origem nem no solver', function () {
    Http::fake();
    $solver = solverPr();

    expect((new SefazPrCndProvider($solver))->consultar('sefaz-pr/certidao-debitos', [
        'documento' => '', 'tipo' => 'cnpj',
    ])->status)->toBe('fatal');

    expect($solver->pedidos)->toBe([]);
    Http::assertNothingSent();
});

it('é a própria cnd_estadual por outro caminho: só PR e só liberada', function () {
    $fonte = new CndEstadualDiretaPrFonte;

    config()->set('advocacia.fontes_publicas_liberadas', ['cnd_estadual_direta_pr']);

    expect($fonte->chave())->toBe((new CndEstadualFonte)->chave())
        ->and($fonte->provider())->toBe('sefaz_pr_cnd')
        ->and($fonte->pronta())->toBeTrue()
        ->and($fonte->aplicavelPara(['documento' => '63112970000107', 'uf' => 'PR']))->toBeTrue()
        ->and($fonte->aplicavelPara(['documento' => '63112970000107', 'uf' => 'SC']))->toBeFalse();
});

it('o gate de PR nasce FECHADO na configuração de produção', function () {
    $liberadas = require base_path('config/advocacia.php');
    $liberadas = $liberadas['fontes_publicas_liberadas'];

    // Asserção que PODE falhar: sem o RS na lista, a comparação abaixo não provaria nada.
    expect($liberadas)->toContain('cnd_estadual_direta_rs')
        ->and($liberadas)->not->toContain('cnd_estadual_direta_pr');
});

it('o resolver troca só o alvo PR liberado, sem mexer nas outras UFs', function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['cnd_estadual_direta_pr']);

    $resolver = app(CaminhoDiretoResolver::class);
    $vendida = new CndEstadualFonte;
    $alvo = ['documento' => '63112970000107'];

    expect($resolver->efetiva($vendida, $alvo + ['uf' => 'PR']))->toBeInstanceOf(CndEstadualDiretaPrFonte::class)
        ->and($resolver->efetiva($vendida, $alvo + ['uf' => 'MA']))->toBe($vendida)
        ->and($resolver->efetiva($vendida, $alvo + ['uf' => 'MT']))->toBe($vendida);
});
