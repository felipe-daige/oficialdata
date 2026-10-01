<?php

use App\Services\Captcha\CapSolver;
use App\Services\Captcha\TwoCaptcha;
use App\Services\Consultas\CaminhoDiretoResolver;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\CeatTrtDiretaFonte;
use App\Services\Consultas\PjeCertidoes\CeatLegadoDocumento;
use App\Services\Consultas\PjeCertidoes\CeatPjeDocumento;
use App\Services\Consultas\Providers\CeatDiretaProvider;
use App\Services\Consultas\Providers\CeatLegadoProvider;
use Illuminate\Support\Facades\Http;

/**
 * CEAT pelo sistema LEGADO "feitosTrabalhistas" (o que alcança o FÍSICO). Texto REAL extraído dos
 * PDFs emitidos em 2026-09-28 pelo extrator PHP dos workers (achatado, acento vira `?`): BB no TRT1
 * (3 pelo CNPJ + 3 só pelo nome) e no TRT3 (recorte), e a negativa do CNPJ da casa no TRT3.
 */
function textoLegado(string $nome): string
{
    return (string) file_get_contents(base_path("tests/Fixtures/PjeCertidoes/legado_{$nome}.txt"));
}

function portaisLegado(): void
{
    config()->set('consultas.providers.ceat_legado', [
        'timeout' => 30, 'custo_captcha_imagem' => 0.015, 'custo_captcha_recaptcha' => 0.02, 'trts_residencial' => [1],
        'portais' => [
            1 => ['base' => 'https://ceat.trt1.jus.br', 'captcha' => 'recaptcha_enterprise', 'acervo' => 'fisico'],
            3 => ['base' => 'https://certidao.trt3.jus.br', 'captcha' => 'imagem', 'acervo' => 'fisico_eletronico'],
        ],
    ]);
}

function residencialLegado(bool $ativo): void
{
    config()->set('rpa.proxy_residencial', [
        'ativo' => $ativo, 'host' => 'res.proxy.test', 'porta' => 12321, 'usuario' => 'u', 'senha' => 's',
        'tipo' => 'http', 'pais' => 'country-br', 'sessao_ttl' => 'lifetime-30m',
    ]);
}

/** O JSF fingido: página, os dois AJAX e o POST final (PDF qualquer — o texto é lido pelo fake do extrator). */
function fakeLegado(string $host, string $formExtra = ''): void
{
    $form = '<form id="form" name="form" method="post" action="/certidao/feitosTrabalhistas/aba1.emissao.htm;jsessionid=X">'
        .'<input type="hidden" name="javax.faces.ViewState" id="javax.faces.ViewState" value="VS1" />'.$formExtra.'</form>';
    Http::fake(function ($req) use ($form) {
        if (str_contains($req->url(), '/seam/resource/captcha')) {
            return Http::response('jpeg-bytes', 200, ['Content-Type' => 'image/jpeg']);
        }
        if ($req->method() === 'GET') {
            return Http::response($form);
        }
        if ($req->hasHeader('Faces-Request')) {
            return Http::response('<partial-response><changes><update id="form"><![CDATA[<input id="form:nomeReceitaCNPJ" name="form:nomeReceitaCNPJ" type="text" value="BANCO DO BRASIL SA" /><img id="form:imagemCaptcha" src="/certidao/seam/resource/captcha;jsessionid=X?f=1" />]]></update></changes></partial-response>');
        }

        return Http::response('%PDF-fake', 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment']);
    });
}

beforeEach(function () {
    portaisLegado();
    residencialLegado(false);
    config()->set('services.twocaptcha.key', 'k');
    config()->set('consultas.providers.pje_certidoes.trts', range(1, 24));
    config()->set('consultas.providers.pje_certidoes.trts_residencial', [1, 2, 4, 5, 7, 12, 13, 14, 17, 19, 21, 22]);
    config()->set('consultas.providers.pje_certidoes.trts_ceat_oficial', [4, 6, 9, 10, 12, 13, 14, 16, 17, 19, 23]);
});

it('documento: TRT1 positiva — número, código, validade, e o documento separado da busca por nome', function () {
    $doc = CeatLegadoDocumento::deTexto(textoLegado('trt1_positiva'));

    expect($doc->ehCertidao())->toBeTrue()
        ->and($doc->veredito())->toBe(CeatPjeDocumento::POSITIVA)
        ->and($doc->numero())->toBe('225495/2026')
        ->and($doc->codigo())->toBe('AJEU.CI9Z')
        ->and($doc->emissao())->toBe('28/09/2026')
        ->and($doc->validade())->toBe('28/10/2026')
        ->and($doc->trt())->toBe(1)
        ->and($doc->documento())->toBe('00000000000191')
        ->and($doc->processosPeloDocumento())->toBe(['0139200-79.2005.5.01.0006', '0000457-69.2010.5.01.0053', '0069100-04.2005.5.01.0070'])
        ->and($doc->processosPeloNome())->toHaveCount(3);
});

it('documento: TRT3 — positiva declara o total; negativa pelo título, sem processo', function () {
    $pos = CeatLegadoDocumento::deTexto(textoLegado('trt3_positiva'));
    $neg = CeatLegadoDocumento::deTexto(textoLegado('trt3_negativa'));

    expect($pos->veredito())->toBe(CeatPjeDocumento::POSITIVA)
        ->and($pos->totalDeclarado())->toBe(3989)
        ->and($pos->trt())->toBe(3)
        ->and($neg->veredito())->toBe(CeatPjeDocumento::NEGATIVA)
        ->and($neg->numero())->toBe('1322385/2026')
        ->and($neg->documento())->toBe('63112970000107')
        ->and($neg->processos())->toBe([]);
});

it('🔴 documento: sem o título POSITIVA/NEGATIVA não há veredito, mesmo com "consta" no texto', function () {
    $semTitulo = str_replace('CERTID?O POSITIVA', 'CERTID?O', textoLegado('trt1_positiva'));

    expect(CeatLegadoDocumento::deTexto($semTitulo)->veredito())->toBeNull()
        ->and(CeatLegadoDocumento::deTexto('<html>erro</html>')->ehCertidao())->toBeFalse();
});

it('fonte: homônimos do TRT1 ficam FORA do total e fora de processos_cnpj, rotulados', function () {
    $doc = CeatLegadoDocumento::deTexto(textoLegado('trt1_positiva'));
    $bloco = (new CeatTrtDiretaFonte)->normalizar(['data' => [[
        'veredito' => $doc->veredito(), 'trt' => 1, 'acervo' => 'fisico', 'data_validade' => $doc->validade(),
        'documento_certidao' => '00000000000191', 'documento_consultado' => '00000000000191',
        'total_declarado' => count($doc->processosPeloDocumento()), 'processos_por_nome' => count($doc->processosPeloNome()),
        'processos_por_vara' => [
            ['vara' => 'Encontrados pelo documento', 'processos' => $doc->processosPeloDocumento()],
            ['vara' => 'Encontrados só pelo nome (pode ser homônimo)', 'processos' => $doc->processosPeloNome()],
        ],
    ]]])['ceat_trt_direta'];

    expect($bloco['status'])->toBe('Positiva')
        ->and($bloco['total_processos'])->toBe(3)
        ->and($bloco['processos_por_nome'])->toBe(3)
        ->and($bloco['processos_cnpj'])->toBe($doc->processosPeloDocumento())
        ->and($bloco['data_validade'])->toBe('28/10/2026')
        ->and($bloco['mensagem'])->toContain('acervo físico')
        ->and($bloco['mensagem'])->toContain('homônimo');
});

it('provider: TRT3 (imagem) — PJ troca o tipo, vincula o CNPJ, compra a imagem e manda o captcha no POST', function () {
    fakeLegado('certidao.trt3.jus.br');
    $solver = new class extends TwoCaptcha
    {
        public function __construct() {}

        public function resolverImagem(string $base64, array $opcoes = []): ?string
        {
            return 'EB5HA';
        }
    };

    (new CeatLegadoProvider($solver))->consultar('ceat-legado/emitir', ['documento' => '00000000000191', 'trt' => 3]);

    Http::assertSent(fn ($r) => $r->hasHeader('Faces-Request') && ($r->data()['form:tipoPessoa'] ?? null) === 'J' && ($r->data()['javax.faces.source'] ?? null) === 'form:tipoPessoa');
    Http::assertSent(fn ($r) => $r->hasHeader('Faces-Request') && ($r->data()['form:inputCNPJ'] ?? null) === '00.000.000/0001-91');
    Http::assertSent(fn ($r) => str_contains($r->url(), '/seam/resource/captcha') && ! str_contains($r->url(), 'jsessionid'));
    Http::assertSent(fn ($r) => ! $r->hasHeader('Faces-Request') && $r->method() === 'POST'
        && ($r->data()['form:verifyCaptcha_'] ?? null) === 'eb5ha'
        && ($r->data()['form:nomeReceitaCNPJ'] ?? null) === 'BANCO DO BRASIL SA'
        && array_key_exists('form:botaoConsultar', $r->data()));
});

it('🔴 provider: TRT1 (reCAPTCHA Enterprise caixa visível) — token pela mesma sessão residencial, e sem ela nem tenta', function () {
    residencialLegado(true);
    fakeLegado('ceat.trt1.jus.br', '<div class="g-recaptcha" data-sitekey="SITE" data-action="EMITIR_CERTIDAO"></div>');
    $capsolver = new class extends CapSolver
    {
        public array $pedidos = [];

        public function __construct() {}

        public function resolverRecaptchaV2Enterprise(string $siteKey, string $pageUrl, string $pageAction, array $proxy, bool $invisivel = true): ?string
        {
            $this->pedidos[] = [$siteKey, $pageAction, $invisivel, $proxy['host'] ?? null];

            return 'tok-ent';
        }
    };

    (new CeatLegadoProvider(null, $capsolver))->consultar('ceat-legado/emitir', ['documento' => '00000000000191', 'trt' => 1]);

    expect($capsolver->pedidos)->toBe([['SITE', 'EMITIR_CERTIDAO', false, 'res.proxy.test']]);
    Http::assertSent(fn ($r) => ($r->data()['g-recaptcha-response'] ?? null) === 'tok-ent');

    residencialLegado(false);
    expect(CeatDiretaProvider::pronta(1))->toBeFalse()
        ->and(CeatDiretaProvider::pronta(3))->toBeTrue();
});

it('roteador: legado vence onde existe; app do PJe onde a CEAT oficial é ele; resto fica na vendida', function () {
    residencialLegado(true);
    config()->set('consultas.providers.ceat_rpa.trts', []); // o nó do navegador (TRT5…) em CeatRpaTest
    config()->set('advocacia.fontes_publicas_liberadas', ['ceat_trt', 'ceat_trt_direta']);
    $fisica = app(FonteRegistry::class)->get('ceat_trt');
    $resolver = app(CaminhoDiretoResolver::class);
    $pj = ['documento' => '00000000000191', 'tipo_pessoa' => 'PJ'];

    expect(CeatDiretaProvider::estrategia(1))->toBe('legado')
        ->and(CeatDiretaProvider::estrategia(3))->toBe('legado')
        ->and(CeatDiretaProvider::estrategia(23))->toBe('pje')
        ->and(CeatDiretaProvider::estrategia(5))->toBeNull()
        ->and($resolver->efetiva($fisica, [...$pj, 'uf' => 'MG'])->chave())->toBe('ceat_trt_direta')
        ->and($resolver->efetiva($fisica, [...$pj, 'uf' => 'RJ'])->chave())->toBe('ceat_trt_direta')
        ->and($resolver->efetiva($fisica, [...$pj, 'uf' => 'BA'])->chave())->toBe('ceat_trt');
});

it('TRT2 físico: positiva separa raiz do CNPJ (85) do nome (12), número CNJ formatado, validade de 90 dias', function () {
    $doc = \App\Services\Consultas\PjeCertidoes\CeatTrt2Documento::deTexto(textoLegado2('positiva'));

    expect($doc->ehCertidao())->toBeTrue()
        ->and($doc->veredito())->toBe(CeatPjeDocumento::POSITIVA)
        ->and($doc->documento())->toBe('00000000000191')
        ->and($doc->processosPeloDocumento())->toHaveCount(85)
        ->and($doc->processosPeloDocumento()[0])->toBe('0278300-45.2006.5.02.0472')
        ->and($doc->processosPeloNome())->toHaveCount(12)
        ->and($doc->validade())->toBe(\Carbon\CarbonImmutable::createFromFormat('d/m/Y', (string) $doc->emissao())->addDays(90)->format('d/m/Y'));
});

it('🔴 TRT2 físico: "NÃO CONSTA" é negativa — o "CONSTAM" não aparece nela', function () {
    $doc = \App\Services\Consultas\PjeCertidoes\CeatTrt2Documento::deTexto(textoLegado2('negativa'));

    expect($doc->veredito())->toBe(CeatPjeDocumento::NEGATIVA)
        ->and($doc->numero())->toBe('738549/2026')
        ->and($doc->documento())->toBe('63112970000107')
        ->and($doc->processosPeloDocumento())->toBe([]);
});

it('TRT2 físico: roteador só com o ativo, e a fonte exige o nome do alvo', function () {
    config()->set('consultas.providers.ceat_trt2_fisico.ativo', true);
    $fonte = new CeatTrtDiretaFonte;
    $alvo = ['documento' => '00000000000191', 'uf' => 'SP', 'municipio' => 'Sao Paulo'];

    expect(CeatDiretaProvider::estrategia(2))->toBe('trt2')
        ->and($fonte->aplicavelPara($alvo))->toBeFalse()
        ->and($fonte->aplicavelPara([...$alvo, 'razao_social' => 'BANCO DO BRASIL SA']))->toBeTrue()
        ->and($fonte->params([...$alvo, 'razao_social' => 'BANCO DO BRASIL SA'])['nome'])->toBe('BANCO DO BRASIL SA');

    config()->set('consultas.providers.ceat_trt2_fisico.ativo', false);
    expect(CeatDiretaProvider::estrategia(2))->toBeNull();
});

function textoLegado2(string $tipo): string
{
    return (string) file_get_contents(base_path("tests/Fixtures/PjeCertidoes/trt2_fisico_{$tipo}.txt"));
}

it('TRT15: positiva e negativa reais — número, código verificador, validade, documento, processos', function () {
    $pos = \App\Services\Consultas\PjeCertidoes\CeatTrt15Documento::deTexto((string) file_get_contents(base_path('tests/Fixtures/PjeCertidoes/trt15_positiva.txt')));
    $neg = \App\Services\Consultas\PjeCertidoes\CeatTrt15Documento::deTexto((string) file_get_contents(base_path('tests/Fixtures/PjeCertidoes/trt15_negativa.txt')));

    expect($pos->veredito())->toBe(CeatPjeDocumento::POSITIVA)
        ->and($pos->numero())->toBe('2281447/2026')
        ->and($pos->documento())->toBe('00000000000191')
        ->and($pos->processos()[0])->toBe('0010570-37.2016.5.15.0068')
        ->and($neg->ehCertidao())->toBeTrue()
        ->and($neg->veredito())->toBe(CeatPjeDocumento::NEGATIVA)
        ->and($neg->codigo())->toBe('6-09430-00002-90623-42017-71159')
        ->and($neg->validade())->toBe('28/10/2026')
        ->and($neg->processos())->toBe([]);
});

it('🔴 TRT15: o captcha é CONTA — expressão vira resultado, número passa, lixo é null', function () {
    expect(\App\Services\Consultas\Providers\CeatTrt15Provider::respostaDaConta('13+18='))->toBe('31')
        ->and(\App\Services\Consultas\Providers\CeatTrt15Provider::respostaDaConta('9 - 4'))->toBe('5')
        ->and(\App\Services\Consultas\Providers\CeatTrt15Provider::respostaDaConta('34'))->toBe('34')
        ->and(\App\Services\Consultas\Providers\CeatTrt15Provider::respostaDaConta('ab#'))->toBeNull()
        ->and(\App\Services\Consultas\Providers\CeatTrt15Provider::respostaDaConta(null))->toBeNull();
});

it('TRT15: estratégia própria, e sem o residencial a direta não se aplica', function () {
    config()->set('consultas.providers.ceat_trt15.ativo', true);
    $fonte = new CeatTrtDiretaFonte;
    $alvo = ['documento' => '00000000000191', 'uf' => 'SP', 'municipio' => 'Campinas'];

    residencialLegado(false);
    expect(CeatDiretaProvider::estrategia(15))->toBe('trt15')
        ->and($fonte->aplicavelPara($alvo))->toBeFalse();

    residencialLegado(true);
    expect($fonte->aplicavelPara($alvo))->toBeTrue();
});

it('TRT21: positiva declara o total e lista; negativa "NÃO CONSTAM"; validade e código impressos', function () {
    $pos = \App\Services\Consultas\PjeCertidoes\CeatTrt21Documento::deTexto((string) file_get_contents(base_path('tests/Fixtures/PjeCertidoes/trt21_positiva.txt')));
    $neg = \App\Services\Consultas\PjeCertidoes\CeatTrt21Documento::deTexto((string) file_get_contents(base_path('tests/Fixtures/PjeCertidoes/trt21_negativa.txt')));

    expect($pos->veredito())->toBe(CeatPjeDocumento::POSITIVA)
        ->and($pos->documento())->toBe('00000000000191')
        ->and($pos->processos())->not->toBe([])
        ->and($neg->ehCertidao())->toBeTrue()
        ->and($neg->veredito())->toBe(CeatPjeDocumento::NEGATIVA)
        ->and($neg->numero())->toBe('194715/2026')
        ->and($neg->validade())->toBe('28/10/2026')
        ->and($neg->codigo())->toBe('1033814A317D')
        ->and($neg->documento())->toBe('63112970000107');
});

it('TRT21 e TRT20: o 21 tem estratégia própria (exige residencial e CapSolver); o 20 vai ao app do PJe', function () {
    config()->set('consultas.providers.ceat_trt21.ativo', true);
    config()->set('services.capsolver.key', 'cs');
    config()->set('consultas.providers.pje_certidoes.trts_ceat_oficial', [4, 6, 9, 10, 12, 13, 14, 16, 17, 19, 20, 23, 24]);

    expect(CeatDiretaProvider::estrategia(21))->toBe('trt21')
        ->and(CeatDiretaProvider::estrategia(20))->toBe('pje');

    residencialLegado(false);
    expect(CeatDiretaProvider::pronta(21))->toBeFalse();
    residencialLegado(true);
    expect(CeatDiretaProvider::pronta(21))->toBeTrue();
    config()->set('services.capsolver.key', '');
    expect(CeatDiretaProvider::pronta(21))->toBeFalse();
});

it('🔴 portal legado fora de `ativos` sai da rota sem apagar o portal: o TRT1 volta à vendida (2026-10-01)', function () {
    // Medido em 2026-10-01: o TRT1 recusou o reCAPTCHA Enterprise 4 de 4 ("Não foi possível
    // confirmar que a consulta é legítima"). Sem caminho direto, o RJ volta à revenda em vez de
    // ficar sem certidão.
    portaisLegado();
    residencialLegado(true);
    config()->set('consultas.providers.ceat_legado.ativos', [3]);
    config()->set('consultas.providers.ceat_rpa.trts', []);
    config()->set('advocacia.fontes_publicas_liberadas', ['ceat_trt', 'ceat_trt_direta']);
    $fisica = app(FonteRegistry::class)->get('ceat_trt');
    $resolver = app(CaminhoDiretoResolver::class);
    $pj = ['documento' => '00000000000191', 'tipo_pessoa' => 'PJ'];

    expect(CeatDiretaProvider::estrategia(1))->toBeNull()
        ->and(CeatDiretaProvider::estrategia(3))->toBe('legado')
        ->and($resolver->efetiva($fisica, [...$pj, 'uf' => 'RJ'])->chave())->toBe('ceat_trt')
        ->and($resolver->efetiva($fisica, [...$pj, 'uf' => 'MG'])->chave())->toBe('ceat_trt_direta')
        ->and(array_keys(CeatLegadoProvider::portais()))->toBe([3]);
});
