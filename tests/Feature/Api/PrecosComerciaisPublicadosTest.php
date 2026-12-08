<?php

use App\Models\User;
use App\Services\Api\CatalogoApisProprias;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(fn () => Http::preventStrayRequests());

it('publica preço só para API com endpoint aberto', function () {
    // Aberta em produção pela flag do `.env`; ligada aqui para o teste não depender dele.
    config(['consultas.registradores.cadeia_dominial.habilitado' => true]);
    config(['consultas.registradores.previa_nacional.habilitado' => true, 'consultas.registradores.previa_nacional.somente_admin' => false]);
    config(['consultas.registradores.monitor.habilitado' => true, 'consultas.registradores.monitor.somente_admin' => false]);
    config(['consultas.registradores.eprotocolo.habilitado' => true, 'consultas.registradores.eprotocolo.somente_admin' => false]);
    config(['consultas.registradores.qualificada.habilitado' => true, 'consultas.registradores.qualificada.somente_admin' => false]);
    $catalogo = app(CatalogoApisProprias::class);
    $comPreco = [];
    foreach ($catalogo->todas() as $slug => $spec) {
        if (array_filter($spec->precos(), fn ($preco) => $preco !== null) !== []) {
            $comPreco[] = $slug;
        }
    }
    $integraveis = array_keys(array_filter($catalogo->todas(), fn ($spec) => $spec->integravel()));
    // Cadeia dominial: aberta e SEM preço publicado, de propósito. O emolumento não é tabelado; o
    // cartório orça, o cliente aprova (`/aprovar`) e só então é cobrado.
    $integraveis = array_values(array_diff($integraveis, ['certidao-cadeia-dominial']));
    // Pesquisa nacional (05/12/2026): o total depende dos estados escolhidos; a tabela por estado sai do orçamento.
    $integraveis = array_values(array_diff($integraveis, ['pesquisa-previa-nacional']));
    // Monitor registral (06/12/2026): o emolumento é cotado no cartório a cada pedido.
    $integraveis = array_values(array_diff($integraveis, ['monitor-registral']));
    // e-Protocolo (07/12/2026): a prenotação é cotada no cartório a cada pedido.
    $integraveis = array_values(array_diff($integraveis, ['protocolo-eletronico']));
    // Pesquisa qualificada (08/12/2026): a soma dos cartórios é cotada a cada pedido.
    $integraveis = array_values(array_diff($integraveis, ['pesquisa-qualificada']));
    // Certidões por tipo (05/12/2026): o mesmo motivo. O preço sai da cotação no cartório, antes do pedido.
    $integraveis = array_values(array_filter($integraveis,
        fn (string $slug) => ! $catalogo->porSlug($slug) instanceof \App\Services\Api\EspecificacaoCertidaoRiTipo));
    sort($comPreco);
    sort($integraveis);

    // Faixas de 2026-11-08: toda API aberta publica o preço da SUA faixa (R$ 0,19 em caminho
    // nosso, R$ 0,39 na revenda); a em preparação segue "Preço a definir".
    expect($comPreco)->toBe($integraveis)
        ->and($catalogo->porSlug('processos-tjgo-primeiro-grau')->precos())
        ->toBe(['GO' => \App\Support\Api\FaixaPrecoApi::precoDe('tjgo_projudi_processos_primeiro_grau')]);
});

it('linha em preparação no marketplace: preço previsto ou "Preço a definir", nunca preço firme', function () {
    $owner = User::factory()->create();
    $html = $this->actingAs($owner)->get('/app/apis')->assertOk()->getContent();
    $dom = new DOMDocument;
    @$dom->loadHTML('<?xml encoding="utf-8" ?>'.$html);
    $xpath = new DOMXPath($dom);
    foreach (app(CatalogoApisProprias::class)->todas() as $slug => $spec) {
        if ($spec->integravel()) {
            continue;
        }
        $linha = $xpath->query('//a[@data-api-linha and @href="/app/apis/'.$slug.'"]')->item(0);
        expect($linha)->not->toBeNull();
        // Preço previsto desde 02/12/2026 (Felipe); sem ele, segue "Preço a definir".
        $previsto = \App\Support\Api\PrecoVitrineApi::previsto($spec);
        if ($previsto === null) {
            expect($linha->textContent)->toContain('Preço a definir')->not->toContain('R$');
        } else {
            expect($linha->textContent)->toContain('previsto')->not->toContain('assinante')->not->toContain('Preço a definir');
        }
    }
});

it('publica a faixa do TJGO na documentação pública', function () {
    foreach (['processos-tjgo-primeiro-grau'] as $slug) { // CNDT: só admin desde 2026-10-16
        $response = $this->get('https://api.oficialdata.com.br/docs/'.$slug)->assertOk();
        // A doc pública mostra o preço de quem AINDA NÃO assina, que é quem está lendo.
        expect($response->getContent())
            ->toContain('R$ 0,33', $slug)
            ->not->toContain('Preço a definir', 'R$ 0,30');
    }
});

it('o guia e os contratos públicos explicam todos os motivos e estados do orçamento', function () {
    $paths = ['/guia', '/docs/car-imovel', '/docs/car-demonstrativo', '/docs/pesquisa-previa-bens'];
    foreach ($paths as $path) {
        $response = $this->get('https://api.oficialdata.com.br'.$path)->assertOk();
        foreach ([...\App\Services\Api\JustificativaOrcamento::MOTIVOS,
            ...\App\Services\Api\JustificativaOrcamento::STATUS_COTA] as $slug) {
            $response->assertSee($slug);
        }
        $response->assertSee('preco.piso_minimo_aplicado')->assertSee('unidades_previstas')
            ->assertSee('não reserva')->assertSee('motivo_codigo');
    }

    $html = $this->get('https://api.oficialdata.com.br/guia')->getContent();
    $dom = new DOMDocument;
    @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);
    $xpath = new DOMXPath($dom);
    $exemplo = null;
    foreach ($xpath->query('//pre/code') as $bloco) {
        $json = json_decode($bloco->textContent, true);
        if (isset($json['data'][0]['preco'])) {
            $exemplo = $json['data'][0];
            break;
        }
    }
    $previa = app(\App\Services\Consultas\FonteRegistry::class)->get('pesquisa_previa_bens');
    expect($exemplo)->not->toBeNull()
        ->and($exemplo['preco']['total'])->toBe($previa->precoPara(['uf' => 'SP', 'canal' => 'api']))
        ->and($exemplo['preco']['motivo'])->toBe('emolumentos_e_servico')
        ->and($exemplo['cota']['reservada'])->toBeFalse();
    Http::assertNothingSent();
});
