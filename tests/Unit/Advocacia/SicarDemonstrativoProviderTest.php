<?php

use App\Services\Captcha\RecaptchaV2Cascata;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\CarDemonstrativoFonte;
use App\Services\Consultas\Providers\SicarDemonstrativoProvider;
use App\Support\Consultas\CustoFonte;
use App\Support\Planos\EscadaPlanos;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Caminho próprio da `car_demonstrativo`: consulta pública do car.gov.br + reCAPTCHA v2. O JSON é o
 * REAL de Araçuaí/MG, colhido em 2026-10-20 com um token pago (docs/provedores/sicar/smokes.md);
 * a existência vem do WFS (fixtures do `SicarWfsProviderTest`).
 */
function fixtureSicar(string $arquivo): string
{
    return (string) file_get_contents(base_path("tests/Fixtures/Sicar/{$arquivo}"));
}

const CAR_DEMO = 'MG-3103405-4266D811310B4471B6F18330051D1255';

function solverCar(?string $token): RecaptchaV2Cascata
{
    $solver = Mockery::mock(RecaptchaV2Cascata::class);
    // Sucesso pede DOIS tokens (JSON e PDF oficial); sem token, para no primeiro.
    match ($token) {
        'nunca' => $solver->shouldNotReceive('resolver'),
        null => $solver->shouldReceive('resolver')->once()->andReturn(null),
        default => $solver->shouldReceive('resolver')->andReturn($token),
    };

    return $solver;
}

function fakeCarGov(string $wfs = 'wfs-mg-aracuai.json', ?string $demonstrativo = null): void
{
    Http::fake([
        'sicar.test/*' => Http::response(fixtureSicar($wfs), 200),
        'car.test/recaptcha' => Http::response(['recaptcha' => 'SITEKEY'], 200),
        'car.test/imovel/demonstrativo/*' => Http::response($demonstrativo ?? fixtureSicar('demonstrativo-mg-aracuai.json'), 200),
        'car.test/*' => Http::response('<html></html>', 200),
    ]);
}

beforeEach(function () {
    config()->set('consultas.providers.sicar_wfs.base_url', 'https://sicar.test/wfs');
    config()->set('consultas.providers.sicar_demonstrativo.base_url', 'https://car.test');
    config()->set('consultas.car_demonstrativo_provider', 'sicar_demonstrativo');
});

it('resolve o captcha, consulta o demonstrativo pelo número sem pontos e devolve o envelope da revenda', function () {
    fakeCarGov();

    $resposta = (new SicarDemonstrativoProvider(solverCar('TOKEN')))
        ->consultar('car/demonstrativo', ['car' => 'MG-3103405-4266.D811.310B.4471.B6F1.8330.051D.1255']);

    Http::assertSent(fn (Request $r) => str_contains($r->url(), '/imovel/demonstrativo/'.CAR_DEMO.'/gerarComRecaptcha')
        && $r['recaptchaResponse'] === 'TOKEN');

    $data = $resposta->raw['data'][0];

    expect($resposta->status)->toBe('sucesso')
        ->and($resposta->billable)->toBeFalse()
        ->and($data['car'])->toBe(CAR_DEMO)
        ->and($data['situacao'])->toBe('Ativo')
        ->and($data['condicao_cadastro'])->toBe('Aguardando análise')
        ->and($data['imovel'])->toMatchArray(['area' => 684.5179, 'endereco_municipio' => 'Araçuaí', 'endereco_uf' => 'MG', 'registro_data' => '26/03/2021'])
        ->and($data['reserva'])->toMatchArray(['situacao' => 'Não Analisada', 'area_minima_lei' => 135.9059])
        ->and($data['regularidade_ambiental']['passivo_excedente_reserva_legal'])->toBe(-135.9059)
        ->and($data['sobreposicoes']['outros_imoveis'])->toBe(5.5878);
});

it('CAR que não existe no WFS é não encontrado sem comprar captcha nem abrir o site', function () {
    fakeCarGov('wfs-mg-inexistente.json');

    $resposta = (new SicarDemonstrativoProvider(solverCar('nunca')))
        ->consultar('car/demonstrativo', ['car' => 'MG-3103405-00000000000000000000000000000000']);

    expect($resposta->status)->toBe('nao_encontrado');
    Http::assertNotSent(fn (Request $r) => str_starts_with($r->url(), 'https://car.test'));
});

it('captcha não resolvido é retry, sem chamar o demonstrativo', function () {
    fakeCarGov();

    $resposta = (new SicarDemonstrativoProvider(solverCar(null)))->consultar('car/demonstrativo', ['car' => CAR_DEMO]);

    expect($resposta->status)->toBe('retry')
        ->and($resposta->billable)->toBeFalse();
    Http::assertNotSent(fn (Request $r) => str_contains($r->url(), '/imovel/demonstrativo/'));
});

it('token recusado pela origem é retry, nunca CAR não encontrado como o site diria', function () {
    fakeCarGov(demonstrativo: json_encode([
        'status' => 'e',
        'mensagem' => 'Ocorreu um erro ao validar o reCAPTCHA. Tente novemente e caso o erro persista, contate o administrador do sistema',
        'dados' => null,
    ]));

    $resposta = (new SicarDemonstrativoProvider(solverCar('TOKEN')))->consultar('car/demonstrativo', ['car' => CAR_DEMO]);

    expect($resposta->status)->toBe('retry')
        ->and($resposta->mensagem)->toContain('reCAPTCHA');
});

it('número malformado é fatal sem cobrança e não sai para lugar nenhum', function () {
    Http::fake();

    $resposta = (new SicarDemonstrativoProvider(solverCar('nunca')))->consultar('car/demonstrativo', ['car' => 'abc']);

    expect($resposta->status)->toBe('fatal');
    Http::assertNothingSent();
});

it('normaliza com Reserva Legal mínima, passivo com o sinal do SICAR, sobreposições e ficha de comprovante', function () {
    fakeCarGov();
    $fonte = new CarDemonstrativoFonte;

    $raw = (new SicarDemonstrativoProvider(solverCar('TOKEN')))->consultar('car/demonstrativo', ['car' => CAR_DEMO])->raw;
    $bloco = $fonte->normalizar($raw)['car_demonstrativo'];

    expect($bloco['status_consulta'])->toBe('SUCESSO')
        ->and($bloco['dados'])->toMatchArray([
            'situacao' => 'Ativo',
            'municipio' => 'Araçuaí',
            'reserva_legal_situacao' => 'Não Analisada',
            'reserva_legal_minima' => 135.9059,
            'passivo_reserva_legal' => -135.9059,
            'sobreposicao_outros_imoveis' => 5.5878,
        ])
        ->and($bloco)->not->toHaveKey('comprovante');

    $itens = collect($fonte->fichasComprovante($bloco))->flatMap(fn ($s) => $s['itens'])->pluck('valor', 'rotulo');

    expect($itens['Passivo ou excedente de Reserva Legal'])->toBe('Passivo de 135,91 ha')
        ->and($itens['Reserva Legal mínima exigida'])->toBe('135,91 ha')
        ->and($itens['Número do CAR'])->toBe(CAR_DEMO);
});

it('troca de caminho por config: provider, prontidão, custo zero e cota ordinária', function () {
    $fonte = app(FonteRegistry::class)->get('car_demonstrativo');

    expect($fonte->provider())->toBe('sicar_demonstrativo')
        ->and(CustoFonte::de('car_demonstrativo'))->toBe(0.0)
        ->and(EscadaPlanos::ordinaria('car_demonstrativo'))->toBeTrue();

    config()->set('advocacia.fontes_publicas_liberadas', ['car_demonstrativo']);
    expect($fonte->pronta())->toBeTrue();

    config()->set('consultas.car_demonstrativo_provider', 'infosimples');
    expect($fonte->provider())->toBe('infosimples')
        ->and(CustoFonte::de('car_demonstrativo'))->toBe(0.24)
        ->and(EscadaPlanos::ordinaria('car_demonstrativo'))->toBeFalse()
        ->and(app(\App\Services\Api\CatalogoApisProprias::class)->porSlug('car-demonstrativo')->integravel())->toBeFalse();
});

it('API: demonstrativo aberto na faixa própria com o caminho próprio', function () {
    // Até 08/11/2026 era R$ 2,99 por `api.precos_por_fonte`; caminho nosso cai na faixa própria.
    $spec = app(\App\Services\Api\CatalogoApisProprias::class)->porSlug('car-demonstrativo');

    expect($spec->integravel())->toBeTrue()
        ->and($spec->precos())->toBe(['BR' => (float) config('api.faixa_propria_avulsa')]);
});

it('doc: preço igual em todo o país não vira "por UF" nem grade de cartório; preço por UF continua com a grade', function () {
    $catalogo = app(\App\Services\Api\CatalogoApisProprias::class);

    $unico = view('autenticado.apis.doc', ['spec' => $catalogo->porSlug('car-demonstrativo'), 'precos' => ['BR' => 2.99]])->render();
    // Página canônica (21/11/2026): a lista "Por UF" e os extremos só existem quando o preço varia.
    expect($unico)->toContain('Preço por chamada pelo canal API, pela faixa de volume da sua conta no mês')
        ->not->toContain('varia por UF', 'id="por-uf"', 'data-preco-uf', 'Menor total por UF', 'emolumento que o cartório');

    $porUf = view('autenticado.apis.doc', ['spec' => $catalogo->porSlug('pesquisa-previa-bens'), 'precos' => ['SP' => 20.0, 'MG' => 40.0]])->render();
    expect($porUf)->toContain('id="por-uf"', 'data-preco-uf="SP"', 'Menor total por UF', 'R$ 20,00', 'Maior total por UF', 'R$ 40,00');
});

it('busca o PDF oficial com um segundo token e o entrega como comprovante', function () {
    Http::fake([
        'sicar.test/*' => Http::response(fixtureSicar('wfs-mg-aracuai.json'), 200),
        'car.test/recaptcha' => Http::response(['recaptcha' => 'SITEKEY'], 200),
        'car.test/imovel/demonstrativo/*' => Http::response(fixtureSicar('demonstrativo-mg-aracuai.json'), 200),
        'car.test/pdf/demonstrativo/*' => Http::response('%PDF-1.5 demonstrativo oficial', 200, ['Content-Type' => 'application/pdf']),
        'car.test/*' => Http::response('<html></html>', 200),
    ]);
    $solver = Mockery::mock(RecaptchaV2Cascata::class);
    $solver->shouldReceive('resolver')->twice()->andReturn('TOKEN-JSON', 'TOKEN-PDF');

    $raw = (new SicarDemonstrativoProvider($solver))->consultar('car/demonstrativo', ['car' => CAR_DEMO])->raw;
    $bloco = (new CarDemonstrativoFonte)->normalizar($raw)['car_demonstrativo'];

    Http::assertSent(fn (Request $r) => str_contains($r->url(), '/pdf/demonstrativo/'.CAR_DEMO) && $r['recaptchaResponse'] === 'TOKEN-PDF');
    expect(base64_decode($bloco['comprovante_bytes_base64']))->toBe('%PDF-1.5 demonstrativo oficial');
});

it('PDF oficial que falha não derruba a consulta: entrega o dado e o comprovante volta a ser o nosso', function () {
    fakeCarGov();

    $resposta = (new SicarDemonstrativoProvider(solverCar('TOKEN')))->consultar('car/demonstrativo', ['car' => CAR_DEMO]);
    $bloco = (new CarDemonstrativoFonte)->normalizar($resposta->raw)['car_demonstrativo'];

    expect($resposta->status)->toBe('sucesso')
        ->and($resposta->raw['data'][0])->not->toHaveKey('pdf_base64')
        ->and($bloco)->not->toHaveKey('comprovante_bytes_base64');
});

it('com o PDF oficial desligado, um token só', function () {
    config()->set('consultas.providers.sicar_demonstrativo.pdf_oficial', false);
    fakeCarGov();
    $solver = Mockery::mock(RecaptchaV2Cascata::class);
    $solver->shouldReceive('resolver')->once()->andReturn('TOKEN');

    expect((new SicarDemonstrativoProvider($solver))->consultar('car/demonstrativo', ['car' => CAR_DEMO])->status)->toBe('sucesso');
    Http::assertNotSent(fn (Request $r) => str_contains($r->url(), '/pdf/demonstrativo/'));
});
