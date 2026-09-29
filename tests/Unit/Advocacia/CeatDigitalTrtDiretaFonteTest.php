<?php

use App\Services\Captcha\TwoCaptcha;
use App\Services\Consultas\CaminhoDiretoResolver;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\CeatDigitalTrtDiretaFonte;
use App\Services\Consultas\Fontes\Advocacia\CeatDigitalTrtFonte;
use App\Services\Consultas\Fontes\Advocacia\CeatTrtFonte;
use App\Services\Consultas\PjeCertidoes\CeatPjeDocumento;
use App\Services\Consultas\Providers\PjeCertidoesProvider;
use Illuminate\Support\Facades\Http;

/**
 * Caminho direto da CEAT Digital (app de certidões do PJe). HTML REAL emitido no TRT15 em
 * 2026-09-28: negativa por CPF (documento trocado por um CPF de teste) e positiva pela raiz do
 * Banco do Brasil (6.576 processos em 249 varas na origem; a fixture guarda os 3 primeiros grupos).
 */
function htmlCeatPjeNegativa(): string
{
    return (string) file_get_contents(base_path('tests/Fixtures/PjeCertidoes/negativa_pf.html'));
}

function htmlCeatPjePositiva(): string
{
    return (string) file_get_contents(base_path('tests/Fixtures/PjeCertidoes/positiva_pj.html'));
}

function residencialCeatPje(bool $ativo): void
{
    config()->set('rpa.proxy_residencial', [
        'ativo' => $ativo, 'host' => 'res.proxy.test', 'porta' => 12321, 'usuario' => 'u', 'senha' => 's',
        'tipo' => 'http', 'pais' => 'country-br', 'sessao_ttl' => 'lifetime-30m',
    ]);
}

function solverCeatPjeFalso(?string $resposta = 'ABC123'): TwoCaptcha
{
    return new class($resposta) extends TwoCaptcha
    {
        public int $chamadas = 0;

        public function __construct(private ?string $resposta) {}

        public function resolverImagem(string $base64, array $opcoes = []): ?string
        {
            $this->chamadas++;

            return $this->resposta;
        }
    };
}

/** A origem fingida nos cinco passos; `$acesso` vazio = captcha recusado. */
function fakeTrtCertidoes(int $trt, string $html, string $acesso = 'tok-acesso', string $tipo = 'INTERNO'): void
{
    $base = "pje.trt{$trt}.jus.br/pje-certidoes-api/api";
    Http::fake([
        "{$base}/propriedades" => Http::response(['tipoDeCaptcha' => $tipo, 'chaveDeSiteDoReCaptcha' => $tipo === 'RECAPTCHA' ? 'site-key' : null]),
        "{$base}/captcha/solucao" => Http::response('', 200, $acesso !== '' ? ['PJe-Captcha-Token-Acesso' => $acesso] : []),
        "{$base}/captcha" => Http::response(['token' => 'tok-desafio', 'imagem' => base64_encode('jpeg')]),
        "{$base}/certidoes/trabalhistas/emissao" => Http::response(['codigo' => 81367725861], 201),
        "{$base}/certidoes/trabalhistas/*" => Http::response(['conteudoHTML' => $html]),
    ]);
}

beforeEach(function () {
    config()->set('services.twocaptcha.key', 'k');
    config()->set('advocacia.fontes_publicas_liberadas', ['ceat_trt_digital', 'ceat_trt_digital_direta']);
    config()->set('consultas.providers.pje_certidoes.trts', range(1, 24));
    config()->set('consultas.providers.pje_certidoes.trts_residencial', [1, 2, 4, 5, 7, 12, 13, 14, 17, 19, 21, 22]);
    residencialCeatPje(false);
});

it('documento: negativa real — "NÃO CONSTAM", código, TRT, CPF pesquisado e emissão', function () {
    $doc = CeatPjeDocumento::deHtml(htmlCeatPjeNegativa());

    expect($doc->ehCertidao())->toBeTrue()
        ->and($doc->veredito())->toBe(CeatPjeDocumento::NEGATIVA)
        ->and($doc->codigo())->toBe('81367725861')
        ->and($doc->trt())->toBe(15)
        ->and($doc->documento())->toBe('52998224725')
        ->and($doc->emissao())->toBe('28/09/2026')
        ->and($doc->processosPorVara())->toBe([]);
});

it('documento: positiva real — "CONSTAM", raiz, nomes associados e processos por vara', function () {
    $doc = CeatPjeDocumento::deHtml(htmlCeatPjePositiva());
    $grupos = $doc->processosPorVara();

    expect($doc->veredito())->toBe(CeatPjeDocumento::POSITIVA)
        ->and($doc->documento())->toBe('00000000')
        ->and($doc->nomesAssociados())->toBe(['BANCO DO BRASIL SA', 'UNIÃO FEDERAL (AGU)'])
        ->and($grupos)->toHaveCount(3)
        ->and($grupos[0]['vara'])->toBe('Tribunal Regional do Trabalho da 15ª Região')
        ->and($grupos[0]['processos'])->toHaveCount(14)
        ->and($grupos[0]['processos'][0])->toBe('0006592-52.2022.5.15.0000')
        ->and($grupos[1]['vara'])->toBe('1ª Vara do Trabalho de Americana')
        ->and($grupos[2]['vara'])->toBe('1ª Vara do Trabalho de Araraquara');
});

it('🔴 documento: as observações dizem "não contempla" em QUALQUER desfecho — o veredito é só o <strong> da frase', function () {
    $semVeredito = str_replace('<strong>NÃO CONSTAM</strong>', '<strong>???</strong>', htmlCeatPjeNegativa());

    expect(CeatPjeDocumento::deHtml($semVeredito)->veredito())->toBeNull()
        ->and(CeatPjeDocumento::deHtml('<html>erro</html>')->ehCertidao())->toBeFalse();
});

it('documento: o marcador de homônimo (H) sai do número', function () {
    $comH = str_replace('<li>0006592-52.2022.5.15.0000</li>', '<li>0006592-52.2022.5.15.0000 (H)</li>', htmlCeatPjePositiva());

    expect(CeatPjeDocumento::deHtml($comH)->processosPorVara()[0]['processos'][0])->toBe('0006592-52.2022.5.15.0000');
});

it('provider: PJ manda a RAIZ formatada, o mesmo corpo nos três POSTs, e o acesso na emissão', function () {
    fakeTrtCertidoes(15, htmlCeatPjePositiva());
    $solver = solverCeatPjeFalso();

    $r = (new PjeCertidoesProvider($solver))->consultar('pje-certidoes/ceat', ['documento' => '00000000000191', 'trt' => 15]);

    expect($r->status)->toBe('sucesso')
        ->and($r->raw['data'][0]['veredito'])->toBe(CeatPjeDocumento::POSITIVA)
        ->and($r->raw['data'][0]['documento_consultado'])->toBe('00000000')
        ->and($r->raw['data'][0]['documento_certidao'])->toBe('00000000')
        ->and($r->raw['data'][0]['comprovante_bytes_base64'])->not->toBeNull()
        ->and($r->price)->toBe(0.015)
        ->and($solver->chamadas)->toBe(1);

    $corpo = ['criterioDeEmissao' => 'RAIZ_DE_CNPJ', 'nome' => '', 'numeroDoDocumento' => '00.000.000'];
    Http::assertSent(fn ($req) => str_ends_with($req->url(), '/captcha') && $req->data() === $corpo);
    Http::assertSent(fn ($req) => str_ends_with($req->url(), '/captcha/solucao')
        && $req->data() === $corpo
        && $req->header('PJe-Captcha-Token-Desafio') === ['tok-desafio']
        && $req->header('PJe-Captcha-Resposta-Desafio') === ['abc123']);
    Http::assertSent(fn ($req) => str_ends_with($req->url(), '/emissao')
        && $req->data() === $corpo
        && $req->header('PJe-Captcha-Token-Acesso') === ['tok-acesso']);
});

it('provider: PF manda o CPF formatado', function () {
    fakeTrtCertidoes(15, htmlCeatPjeNegativa());

    (new PjeCertidoesProvider(solverCeatPjeFalso()))->consultar('pje-certidoes/ceat', ['documento' => '52998224725', 'trt' => 15]);

    Http::assertSent(fn ($req) => str_ends_with($req->url(), '/emissao')
        && $req->data() === ['criterioDeEmissao' => 'CPF', 'nome' => '', 'numeroDoDocumento' => '529.982.247-25']);
});

it('🔴 provider: captcha recusado (sem token de acesso) é retry e NÃO emite', function () {
    fakeTrtCertidoes(15, htmlCeatPjeNegativa(), acesso: '');

    $r = (new PjeCertidoesProvider(solverCeatPjeFalso()))->consultar('pje-certidoes/ceat', ['documento' => '52998224725', 'trt' => 15]);

    expect($r->status)->toBe('retry');
    Http::assertNotSent(fn ($req) => str_ends_with($req->url(), '/emissao'));
});

it('provider: solver sem resposta é retry sem custo, e TRT fora da lista é fatal sem tocar a rede', function () {
    fakeTrtCertidoes(15, htmlCeatPjeNegativa());

    $semSolucao = (new PjeCertidoesProvider(solverCeatPjeFalso(null)))->consultar('pje-certidoes/ceat', ['documento' => '52998224725', 'trt' => 15]);
    expect($semSolucao->status)->toBe('retry')->and($semSolucao->price)->toBe(0.0);

    Http::fake();
    $foraDaLista = (new PjeCertidoesProvider(solverCeatPjeFalso()))->consultar('pje-certidoes/ceat', ['documento' => '52998224725', 'trt' => 25]);
    expect($foraDaLista->status)->toBe('fatal');
    Http::assertNothingSent();
});

it('fonte: negativa vira Negativa com TRT e sem validade inventada', function () {
    $bloco = (new CeatDigitalTrtDiretaFonte)->normalizar(['data' => [[
        'veredito' => CeatPjeDocumento::NEGATIVA, 'trt' => 15, 'certidao_codigo' => '81367725861',
        'emissao_data' => '28/09/2026', 'documento_certidao' => '52998224725', 'documento_consultado' => '52998224725',
        'processos_por_vara' => [],
    ]]])['ceat_trt_digital_direta'];

    expect($bloco['status'])->toBe('Negativa')
        ->and($bloco['nada_consta'])->toBeTrue()
        ->and($bloco['total_processos'])->toBe(0)
        ->and($bloco['data_validade'])->toBeNull()
        ->and($bloco['mensagem'])->toContain('15ª Região');
});

it('fonte: positiva conta tudo e grava no máximo o teto, avisando que truncou', function () {
    $grupos = [
        ['vara' => 'A', 'processos' => array_map(fn ($i) => "p{$i}", range(1, 400))],
        ['vara' => 'B', 'processos' => array_map(fn ($i) => "q{$i}", range(1, 300))],
    ];
    $bloco = (new CeatDigitalTrtDiretaFonte)->normalizar(['data' => [[
        'veredito' => CeatPjeDocumento::POSITIVA, 'trt' => 15,
        'documento_certidao' => '00000000', 'documento_consultado' => '00000000',
        'processos_por_vara' => $grupos,
    ]]])['ceat_trt_digital_direta'];

    $gravados = array_sum(array_map(fn ($g) => count($g['processos']), $bloco['processos_por_vara']));

    expect($bloco['status'])->toBe('Positiva')
        ->and($bloco['total_processos'])->toBe(700)
        ->and($gravados)->toBe(CeatDigitalTrtDiretaFonte::MAX_PROCESSOS_GRAVADOS)
        ->and($bloco['processos_por_vara'][1]['processos'])->toHaveCount(100)
        ->and($bloco['processos_truncados'])->toBeTrue()
        ->and($bloco['processos_cnpj'])->toHaveCount(20)
        ->and($bloco['mensagem'])->toContain('700 ações');
});

it('🔴 fonte: certidão em nome de OUTRO documento, ou sem veredito, é INDETERMINADO', function () {
    $fonte = new CeatDigitalTrtDiretaFonte;
    $outro = $fonte->normalizar(['data' => [[
        'veredito' => CeatPjeDocumento::NEGATIVA, 'documento_certidao' => '11111111', 'documento_consultado' => '00000000',
    ]]])['ceat_trt_digital_direta'];
    $semVeredito = $fonte->normalizar(['data' => [[
        'veredito' => null, 'documento_certidao' => '00000000', 'documento_consultado' => '00000000',
    ]]])['ceat_trt_digital_direta'];

    expect($outro['status'])->toBe('INDETERMINADO')->and($semVeredito['status'])->toBe('INDETERMINADO');
});

it('fonte: aplicável pela jurisdição — SP por município, e TRT sem caminho direto fica de fora', function () {
    $fonte = new CeatDigitalTrtDiretaFonte;

    expect($fonte->aplicavelPara(['documento' => '00000000000191', 'uf' => 'SP', 'municipio' => 'Campinas']))->toBeTrue()
        ->and($fonte->params(['documento' => '00000000000191', 'uf' => 'SP', 'municipio' => 'Campinas'])['trt'])->toBe(15)
        ->and($fonte->aplicavelPara(['documento' => '00000000000191', 'uf' => 'SP', 'municipio' => 'Sao Paulo']))->toBeFalse()
        ->and($fonte->aplicavelPara(['documento' => '00000000000191', 'uf' => 'CE']))->toBeFalse()
        ->and($fonte->aplicavelPara(['documento' => '00000000000191', 'uf' => 'SP']))->toBeFalse()
        ->and($fonte->aplicavelPara(['documento' => '00000000000191', 'uf' => 'MT']))->toBeTrue()
        // TRT22 (PI) barra o IPv4 da VPS: sem o residencial, a direta não se aplica.
        ->and($fonte->aplicavelPara(['documento' => '00000000000191', 'uf' => 'PI']))->toBeFalse()
        ->and($fonte->aplicavelPara(['documento' => '00000000000191', 'uf' => 'MA']))->toBeTrue();

    // Residencial ligado: os que barram o IPv4 entram.
    residencialCeatPje(true);
    expect($fonte->aplicavelPara(['documento' => '00000000000191', 'uf' => 'PI']))->toBeTrue()
        ->and($fonte->aplicavelPara(['documento' => '00000000000191', 'uf' => 'SP', 'municipio' => 'Sao Paulo']))->toBeTrue();
});

it('🔴 egresso: TRT que barra o IPv4 sai pelo residencial, e sem ele RECUSA sem requisição', function () {
    residencialCeatPje(true);

    expect(\App\Support\Egresso\Egresso::para(PjeCertidoesProvider::ponto(22))->tipo)->toBe('residencial')
        ->and(\App\Support\Egresso\Egresso::para(PjeCertidoesProvider::ponto(23))->tipo)->toBe('direto');

    residencialCeatPje(false);
    expect(\App\Support\Egresso\Egresso::para(PjeCertidoesProvider::ponto(22))->recusa())->toBeTrue()
        ->and(\App\Support\Egresso\Egresso::pronto(PjeCertidoesProvider::ponto(22)))->toBeFalse()
        ->and(\App\Support\Egresso\Egresso::pronto(PjeCertidoesProvider::ponto(23)))->toBeTrue();
});

it('provider: TRT com reCAPTCHA manda o token NO CORPO e não passa pelo captcha interno', function () {
    fakeTrtCertidoes(16, htmlCeatPjeNegativa(), tipo: 'RECAPTCHA');
    $recaptcha = new class extends \App\Services\Captcha\RecaptchaV2Cascata
    {
        public array $pedidos = [];

        public function __construct() {}

        public function resolver(string $siteKey, string $pageUrl, ?array $solvers = null, ?int $tetoSegundos = null): ?string
        {
            $this->pedidos[] = compact('siteKey', 'pageUrl');

            return 'tok-recaptcha';
        }
    };
    $solver = solverCeatPjeFalso();

    $r = (new PjeCertidoesProvider($solver, $recaptcha))->consultar('pje-certidoes/ceat', ['documento' => '52998224725', 'trt' => 16]);

    expect($r->status)->toBe('sucesso')
        ->and($r->price)->toBe(0.02)
        ->and($solver->chamadas)->toBe(0)
        ->and($recaptcha->pedidos)->toBe([['siteKey' => 'site-key', 'pageUrl' => 'https://pje.trt16.jus.br/certidoes/trabalhista/emissao']]);
    Http::assertSent(fn ($req) => str_ends_with($req->url(), '/emissao') && ($req->data()['respostaDoReCaptcha'] ?? null) === 'tok-recaptcha');
    Http::assertNotSent(fn ($req) => str_ends_with($req->url(), '/captcha'));
});

it('a jurisdição extraída não mudou o roteamento da vendida (SEM_CEAT e SP intactos)', function () {
    $vendida = new CeatTrtFonte;

    expect($vendida->trtPara(['uf' => 'PI']))->toBeNull()
        ->and($vendida->trtPara(['uf' => 'SP', 'municipio' => 'Santos']))->toBe(2)
        ->and($vendida->trtPara(['uf' => 'SP', 'municipio' => 'Campinas']))->toBe(15)
        ->and($vendida->trtPara(['uf' => 'MT']))->toBe(23)
        ->and(CeatTrtFonte::trtDaJurisdicao(['uf' => 'PI']))->toBe(22);
});

it('resolver: a vendida troca pela direta só com pronta() e alvo coberto', function () {
    $vendida = app(FonteRegistry::class)->get('ceat_trt_digital');
    $resolver = app(CaminhoDiretoResolver::class);
    $alvoMt = ['documento' => '00000000000191', 'tipo_pessoa' => 'PJ', 'uf' => 'MT'];

    expect($vendida)->toBeInstanceOf(CeatDigitalTrtFonte::class)
        ->and($resolver->efetiva($vendida, $alvoMt)->chave())->toBe('ceat_trt_digital_direta')
        // PI = TRT22, que barra o IPv4: sem residencial, a vendida segue.
        ->and($resolver->efetiva($vendida, [...$alvoMt, 'uf' => 'PI'])->chave())->toBe('ceat_trt_digital');

    config()->set('advocacia.fontes_publicas_liberadas', ['ceat_trt_digital']);
    expect($resolver->efetiva($vendida, $alvoMt)->chave())->toBe('ceat_trt_digital');

    // A física NUNCA troca: o app do PJe não cobre processos físicos.
    $fisica = app(FonteRegistry::class)->get('ceat_trt');
    expect($resolver->efetiva($fisica, $alvoMt)->chave())->toBe('ceat_trt');
});

it('CEAT "física": troca pelo app do PJe SÓ onde a CEAT oficial do TRT é ele; sistema próprio segue na vendida', function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['ceat_trt', 'ceat_trt_direta']);
    config()->set('consultas.providers.pje_certidoes.trts_ceat_oficial', [4, 6, 9, 10, 12, 13, 14, 16, 17, 19, 23]);
    config()->set('consultas.providers.ceat_rpa.trts', []); // TRT5/7 pelo nó do navegador: CeatRpaTest
    residencialCeatPje(true);
    $fisica = app(FonteRegistry::class)->get('ceat_trt');
    $resolver = app(CaminhoDiretoResolver::class);
    $pj = ['documento' => '00000000000191', 'tipo_pessoa' => 'PJ'];

    $mt = $resolver->efetiva($fisica, [...$pj, 'uf' => 'MT']);
    expect($mt->chave())->toBe('ceat_trt_direta')
        ->and($mt->custoCreditos())->toBe((float) config('consultas.fontes.ceat_trt', 1.00))
        // TRT5 (BA), TRT2 (SP capital) e TRT15 (Campinas): sistema próprio com o físico, ainda sem caminho direto.
        ->and($resolver->efetiva($fisica, [...$pj, 'uf' => 'BA'])->chave())->toBe('ceat_trt')
        ->and($resolver->efetiva($fisica, [...$pj, 'uf' => 'SP', 'municipio' => 'Sao Paulo'])->chave())->toBe('ceat_trt')
        ->and($resolver->efetiva($fisica, [...$pj, 'uf' => 'CE'])->chave())->toBe('ceat_trt')
        // A digital não é afetada pelo par da física (a direta dela não está liberada aqui).
        ->and($resolver->efetiva(app(FonteRegistry::class)->get('ceat_trt_digital'), [...$pj, 'uf' => 'MT'])->chave())->toBe('ceat_trt_digital');

    // Bloco com a chave da física, e mensagem que diz o acervo de verdade.
    $bloco = (new \App\Services\Consultas\Fontes\Advocacia\CeatTrtDiretaFonte)->normalizar(['data' => [[
        'veredito' => CeatPjeDocumento::NEGATIVA, 'trt' => 23,
        'documento_certidao' => '00000000', 'documento_consultado' => '00000000',
    ]]]);
    expect($bloco)->toHaveKey('ceat_trt_direta')
        ->and($bloco['ceat_trt_direta']['mensagem'])->toContain('acervo eletrônico (PJe)');
});
