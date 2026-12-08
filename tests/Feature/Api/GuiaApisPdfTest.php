<?php

use App\Services\Api\CatalogoApisProprias;
use App\Services\Api\GuiaApisPdf;
use App\Support\Api\CatalogoGuiaApis;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    $this->seed(SubscriptionPlanSeeder::class);
});

/** Texto visível do HTML da view (sem CSS; o container de teste não tem `pdftotext`). */
function textoDoGuiaApis(bool $comPrecos = true): string
{
    $html = view('api_docs.guia-apis-pdf', app(GuiaApisPdf::class)->dados($comPrecos))->render();
    $html = preg_replace('#<(style|script)\b[^>]*>.*?</\1>#is', ' ', $html);

    return preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html)));
}

/**
 * O guia lista TODA API aberta, nem mais nem menos: uma API aberta amanhã entra sem ninguém
 * escrever lista, e uma fechada sai.
 */
it('lista exatamente as APIs abertas, cada uma com o endereço', function () {
    $abertas = collect(app(CatalogoApisProprias::class)->publicas())->filter->integravel()->map->slug()->sort()->values()->all();
    $dados = app(GuiaApisPdf::class)->dados();
    $noGuia = collect($dados['secoes'])->flatMap(fn ($s) => collect($s['grupos'])->flatMap(fn ($g) => array_column($g['apis'], 'slug')))->sort()->values()->all();

    expect($noGuia)->toBe($abertas)
        ->and($dados['totalApis'])->toBe(count($abertas));

    $texto = textoDoGuiaApis();
    foreach (['cndt', 'pesquisa-previa-bens', 'certidao-inteiro-teor'] as $slug) {
        expect($texto)->toContain($slug);
    }
});

/**
 * 28/11/2026: cada órgão aparece com a logo oficial embutida, e o tribunal agrupa as consultas
 * dele. Ver `LogosFontesTest` para a regra de que API aberta sempre tem logo.
 */
it('agrupa por órgão e embute a logo de cada um', function () {
    $dados = app(GuiaApisPdf::class)->dados();
    $grupos = collect($dados['secoes'])->flatMap(fn ($s) => $s['grupos']);

    $tjmg = $grupos->firstWhere('sigla', 'TJMG');
    expect($tjmg)->not->toBeNull()
        ->and($tjmg['logo_pdf'])->toStartWith('data:image/jpeg;base64,')
        ->and($tjmg['local'])->toBe('Minas Gerais')
        ->and(count($tjmg['apis']))->toBeGreaterThan(1);

    expect($dados['orgaos'])->not->toBeEmpty()
        ->and(collect($dados['orgaos'])->pluck('sigla')->duplicates())->toBeEmpty()
        ->and(collect($dados['orgaos'])->every(fn ($o) => str_starts_with($o['logo'], 'data:image/jpeg;base64,')))->toBeTrue();
});

it('lê o preço da configuração, sem número digitado', function () {
    // A cadeia dominial tem taxa própria desde 26/11/2026; a linha dela sai da mesma config.
    config()->set('consultas.registradores.cadeia_dominial.habilitado', true);
    config()->set('planos.onr.taxas', ['pesquisa_previa_bens' => 11.11, 'registradores_matricula' => 31.11, 'registradores_certidao' => 33.33, 'registradores_cadeia_dominial' => 44.44]);
    config()->set('planos.onr.faixas_volume.taxas.atacado', ['pesquisa_previa_bens' => 1.11, 'registradores_matricula' => 3.33, 'registradores_certidao' => 3.34, 'registradores_cadeia_dominial' => 4.44]);

    $dados = app(GuiaApisPdf::class)->dados();

    expect($dados['taxas'])->toBe(['pesquisa_previa_bens' => 11.11, 'registradores_matricula' => 31.11, 'registradores_certidao' => 33.33, 'registradores_cadeia_dominial' => 44.44])
        ->and(array_column($dados['volume']['linhas'], 'atacado'))->toBe([1.11, 3.33, 3.34, 4.44]);

    expect(textoDoGuiaApis())->toContain('R$ 31,11')->toContain('R$ 3,33')->toContain('R$ 44,44')->toContain('R$ 4,44');
});

/** O preço comum de cada área vai no cabeçalho; a linha só repete quando é diferente. */
it('diz o preço padrão da área uma vez e marca só o que foge dele', function () {
    $dados = app(GuiaApisPdf::class)->dados();
    $maior = collect($dados['secoes'])->sortByDesc(fn ($s) => count($s['apis']))->first();

    // A maior área (certidões judiciais) é toda de consultas de R$ 0,33: Padrão 0,33, Atacado 0,19.
    expect($maior['padrao'])->toBe(['avulso' => (float) config('api.faixa_propria_avulsa'), 'atacado' => (float) config('api.faixas_volume.base_033.atacado')]);

    // Na área do imóvel, o cartório (emolumento) nunca é "padrão"; a certidão de IPTU, preço fixo,
    // é quem dá o padrão da área desde 29/11/2026.
    $imovel = collect($dados['secoes']['imoveis_registro']['grupos'])->flatMap(fn ($g) => $g['apis']);
    // Cartório = fonte do ONR. O resto da área (IPTU e, desde 07/12/2026, o AVCB do imóvel) tem preço fixo.
    $doOnr = fn ($a) => config('orgaos.por_fonte.'.app(\App\Services\Api\CatalogoApisProprias::class)->porSlug($a['slug'])?->chaveFonte()) === 'onr';
    [$cartorio, $precoFixo] = $imovel->partition($doOnr);
    expect($cartorio)->not->toBeEmpty()
        ->and($cartorio->every(fn ($a) => $a['no_padrao'] === false))->toBeTrue()
        ->and($precoFixo->pluck('slug'))->toContain('certidao-iptu', 'avcb-imovel-sp')
        ->and($precoFixo->every(fn ($a) => $a['no_padrao'] === true))->toBeTrue();

    foreach (CatalogoGuiaApis::faixas(CatalogoGuiaApis::secoes()) as $faixa) {
        expect($faixa['avulso'])->toBeGreaterThan(0)->and($faixa['atacado'])->toBeGreaterThan(0);
    }
});

/**
 * Felipe, 25/11/2026: material repassável sem travessão e sem citar a execução do cartório, com o
 * que é fixo separado do que é estimativa.
 */
it('o guia troca o Integrador pelo desconto por volume', function () {
    expect(textoDoGuiaApis())->not->toContain('Integrador')->not->toContain('Assinante')
        ->toContain('Padrão')->toContain('Volume')->toContain('Atacado')->toContain('Desconto por volume');
});

it('não usa travessão nem cita a execução, e separa fixo de estimativa', function () {
    $texto = textoDoGuiaApis();

    // "execução" minúsculo existe no NOME de uma API (CND estadual); a taxa é "Execução" e R$ 0,48.
    expect($texto)->not->toContain('—')->not->toContain('Execução')->not->toContain('R$ 0,48')
        ->toContain('O que é fixo')->toContain('O que varia')->toContain('Valores estimados')
        ->and(textoDoGuiaApis(false))->not->toContain('—');
});

/**
 * Inteiro teor em AC, CE, MA e RR: o cartório só informa o valor depois do pedido e o motor recusa
 * vender sem preço. O guia não pode chamar isso de "sob orçamento", que sugere um pedido possível.
 */
it('marca como indisponível o que não é vendido, sem prometer orçamento', function () {
    $cobertura = app(GuiaApisPdf::class)->dados()['cobertura'];

    expect($cobertura)->toHaveCount(27)
        ->and($cobertura['AC']['certidao'])->toBeNull()
        ->and($cobertura['MA']['previa'])->toBeNull()
        ->and($cobertura['SP']['certidao'])->toBeFloat();

    expect(textoDoGuiaApis())->toContain('Indisponível')->not->toContain('Sob orçamento');
});

/** A cópia para o parceiro que revende: o mesmo guia, sem nenhum valor em reais. */
it('a versão sem preços não mostra nenhum valor em reais', function () {
    $texto = textoDoGuiaApis(false);

    expect($texto)->not->toContain('R$')->not->toContain('Quanto custa')
        ->toContain('Disponível')->toContain('Certidão de Inteiro Teor')->toContain('cndt');
});

/** Decisão do Felipe (18 a 20/10/2026): chamada = token + dados; o header não aparece em material nenhum. */
it('não pede Idempotency-Key ao cliente', function () {
    expect(textoDoGuiaApis())->toContain('POST /v1/consultas/{consulta}')->not->toContain('Idempotency-Key');
});

it('gera o PDF pelo comando nas duas versões', function () {
    $dir = sys_get_temp_dir().'/guia-apis-'.uniqid();

    $this->artisan('api:guia-pdf', ['--saida' => $dir.'/com.pdf'])->assertSuccessful();
    $this->artisan('api:guia-pdf', ['--sem-precos' => true, '--saida' => $dir.'/sem.pdf'])->assertSuccessful();

    expect(file_get_contents($dir.'/com.pdf'))->toStartWith('%PDF')
        ->and(file_get_contents($dir.'/sem.pdf'))->toStartWith('%PDF');
});

it('recusa extensão que não seja PDF', function () {
    $this->artisan('api:guia-pdf', ['--saida' => '/tmp/guia-apis.html'])
        ->expectsOutput('O caminho de saída deve terminar em .pdf.')
        ->assertFailed();
});

/** O "desde" do registro de imóveis é a taxa de cartório: a certidão de IPTU tem a faixa dela. */
it('o desde do registro de imóveis não usa o preço da certidão de IPTU', function () {
    $apis = collect(app(GuiaApisPdf::class)->dados()['secoes']['imoveis_registro']['grupos'])->flatMap(fn ($g) => $g['apis']);
    $cartorio = $apis->where('emolumento', true);
    $reais = fn (float $v): string => 'R$ '.number_format($v, 2, ',', '.');

    expect($apis->contains(fn ($a) => str_starts_with($a['slug'], 'certidao-iptu')))->toBeTrue()
        ->and($cartorio)->not->toBeEmpty()
        ->and(textoDoGuiaApis())
        ->toContain('mais o emolumento do cartório desde '.$reais($cartorio->min('avulso')))
        ->toContain('desde '.$reais($cartorio->pluck('atacado')->filter(fn ($v) => is_numeric($v))->min()).' '.$cartorio->count());
});

/** HTML da view sem CSS: as asserções de layout olham a marcação, não o texto. */
function htmlDoGuiaApis(bool $comPrecos = true): string
{
    return (string) preg_replace('#<(style|script)\b[^>]*>.*?</\1>#is', ' ', view('api_docs.guia-apis-pdf', app(GuiaApisPdf::class)->dados($comPrecos))->render());
}

/**
 * Felipe, 08/12/2026: a tabela regressiva de preço por uso tem página própria no guia, com quanto
 * sai no mês; o que tem preço fixo (protestos) fica fora das faixas, e não numa linha com o mesmo
 * valor nas três colunas.
 */
it('a tabela regressiva tem página própria, com exemplos, e preço fixo fica fora das faixas', function () {
    config(['api.precos_por_fonte' => ['protestos' => 4.49]]);
    $texto = textoDoGuiaApis();

    expect(htmlDoGuiaApis())->toMatch('/page-break-before:always;?"\s*>\s*<h2[^>]*id="guia-volume"/');
    expect($texto)->toContain('Quanto sai no mês')->toContain('R$ 1.140,00')->toContain('R$ 2.060,00')
        ->toContain('Consultas de R$ 0,33')->toContain('Consultas de R$ 0,66')
        ->toContain('Fora das faixas')
        ->not->toContain('R$ 4,49 R$ 4,49 R$ 4,49')
        ->not->toContain('Cada pedido tem preço fixo')
        ->not->toContain('Como contratar');
});

/** "desde R$" numa linha e "4,90" na outra (Felipe, 08/12/2026): o valor não quebra no meio. */
it('valor em reais não quebra linha entre o R$ e o número', function () {
    expect(htmlDoGuiaApis())->toContain("R$\u{00A0}")->not->toMatch('/R\$ [0-9]/')->not->toMatch('/desde R\$/');
});

/** O par entregue ao cliente e ao parceiro precisa ser o mesmo catálogo (Felipe, 08/12/2026). */
it('com e sem preço listam as mesmas APIs, nos mesmos órgãos', function () {
    $lista = fn (bool $p) => collect(app(GuiaApisPdf::class)->dados($p)['secoes'])
        ->map(fn ($s) => collect($s['grupos'])->map(fn ($g) => [$g['nome'], array_column($g['apis'], 'slug')])->all())->all();

    expect($lista(false))->toBe($lista(true));
});

/** Sem `--saida`, o comando grava o par do dia: a versão sem preço nunca fica de outro dia. */
it('o comando sem saída grava o par com e sem preço', function () {
    $com = storage_path('app/propostas-api/'.GuiaApisPdf::arquivo(true));
    $sem = storage_path('app/propostas-api/'.GuiaApisPdf::arquivo(false));
    @unlink($com);
    @unlink($sem);

    $this->artisan('api:guia-pdf')->assertSuccessful();

    expect(file_get_contents($com))->toStartWith('%PDF')->and(file_get_contents($sem))->toStartWith('%PDF');
    @unlink($com);
    @unlink($sem);
});

/**
 * Com brasão, as prefeituras do IPTU entravam uma a uma no mural da abertura e empurravam o resto
 * para uma página quase vazia (08/12/2026). O mural fica com órgãos e tribunais; elas viram contagem.
 */
it('o mural da abertura conta as prefeituras numa frase, sem um brasão por cidade', function () {
    $dados = app(GuiaApisPdf::class)->dados();
    $siglas = array_column($dados['orgaos'], 'sigla');

    expect(collect($siglas)->filter(fn ($s) => str_starts_with($s, 'Prefeitura de')))->toBeEmpty()
        ->and($dados['prefeituras'])->toBeGreaterThan(1)
        ->and(textoDoGuiaApis())->toContain('além de '.$dados['prefeituras'].' prefeituras');
});
