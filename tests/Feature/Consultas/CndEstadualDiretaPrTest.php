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
        'dataEmissao' => '31/10/2026', 'dataValidade' => '29/01/2027',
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
        ['numeroCertidao' => 'PR-ANTIGA', 'tipoCertidao' => 'Negativa', 'dataEmissao' => '07/10/2026'],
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
