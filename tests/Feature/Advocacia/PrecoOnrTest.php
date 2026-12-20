<?php

use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\Cartorio\CotacaoRiDigital;
use App\Services\Consultas\FonteRegistry;
use App\Support\Consultas\PrecoOnr;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    \Illuminate\Support\Facades\Http::preventStrayRequests();
    $this->mock(CotacaoRiDigital::class, function ($mock) {
        $mock->shouldReceive('emolumento')->andReturnUsing(fn ($uf, $municipio, $cartorio, $servico) => $servico === CotacaoRiDigital::SERVICO_CERTIDAO ? 57.57 : 23.36);
        $mock->shouldReceive('prazoTexto')->andReturn(null);
    });
});

// Regra vigente (Felipe, 27/10/2026, `d30317fc`; teste atualizado em 21/11): cartório gasta 1 da cota em
// TODO plano da escada, na tela e na API, e dentro dela paga emolumento + taxa do degrau
// (`planos.onr.taxas_por_degrau`: Essencial 6/8/10, Profissional 4/5/7, Escritório para cima
// 2,90/3,90/4,90), com a execução por nossa conta. O Gratuito, sem cota, paga a taxa da tela 29,90/29,90/39,90
// mais emolumento e execução. Emolumento do mock: prévia 7,62 (com a execução), demais 23,36 e 57,57.
it('cobra a taxa do degrau na cota e a taxa cheia no Gratuito', function ($codigo, $previa, $visualizacao, $certidao) {
    $user = usuarioNoPlano($codigo);
    $catalogo = app(CatalogoFontesAvulsas::class);
    $alvo = ['uf' => 'SP', 'imovel_uf' => 'SP', 'imovel_municipio' => 'São Paulo', 'imovel_cartorio' => '1'];
    foreach (array_combine(PrecoOnr::FONTES, [$previa, $visualizacao, $certidao]) as $chave => $preco) {
        expect($catalogo->precoDe($chave, $alvo, $user->id))->toBe($preco)
            ->and(\App\Support\Planos\EscadaPlanos::ordinaria($chave))->toBeFalse();
    }
})->with([
    'Gratuito 29,90/29,90/39,90 + execução' => ['free', 37.52, 53.74, 97.95],
    'Essencial 6/8/10' => ['essencial', 13.62, 31.36, 67.57],
    'Profissional 4/5/7' => ['profissional', 11.62, 28.36, 64.57],
    'Escritório 2,90/3,90/4,90' => ['escritorio', 10.52, 27.26, 62.47],
    // Degrau próprio do Comercial com a cota diária (08/12/2026).
    'Comercial 1,90/1,90/2,90' => ['corporativo', 9.52, 25.26, 60.47],
]);

// API: o Gratuito paga o MESMO da tela, 29,90/29,90/39,90 + emolumento e execução (Felipe, 25/11/2026; antes
// era a avulsa 9,90/14,90/19,90 de `api.onr_taxas`); o plano paga a MESMA taxa do degrau da tela.
it('na API o Gratuito paga o preço da tela e o plano paga a taxa do degrau, igual à tela', function ($codigo, $previa, $visualizacao, $certidao) {
    $user = usuarioNoPlano($codigo);
    $alvo = ['canal' => 'api', 'uf' => 'SP', 'imovel_uf' => 'SP', 'imovel_municipio' => 'São Paulo', 'imovel_cartorio' => '1'];
    foreach (array_combine(PrecoOnr::FONTES, [$previa, $visualizacao, $certidao]) as $chave => $preco) {
        expect(app(CatalogoFontesAvulsas::class)->precoDe($chave, $alvo, $user->id))->toBe($preco);
    }
})->with([
    'Gratuito, preço da tela 29,90/29,90/39,90' => ['free', 37.52, 53.74, 97.95],
    'Essencial na cota' => ['essencial', 13.62, 31.36, 67.57],
    'Comercial na cota' => ['corporativo', 9.52, 25.26, 60.47],
]);

it('fecha a decomposição do Comercial com a taxa do plano', function () {
    $user = usuarioNoPlano('corporativo');
    $detalhe = PrecoOnr::detalhar('registradores_matricula', 23.36, 0.48, ['user_id' => $user->id]);
    expect($detalhe['taxa_servico'])->toBe(1.9)
        ->and($detalhe['operacional'])->toBe(0.0)
        ->and($detalhe['cobertura_pct'])->toBe(0.0)
        ->and($detalhe['total'])->toBe(25.26)
        ->and(round($detalhe['emolumento'] + $detalhe['custo_api'] + $detalhe['taxa_servico'] + $detalhe['operacional'] + $detalhe['impostos_taxas'], 2))->toBe($detalhe['total']);
});

it('a cotação da tela do Comercial informa o mesmo preço da cobrança', function () {
    $user = usuarioNoPlano('corporativo');
    $this->mock(\App\Services\Consultas\Cartorio\CaixaOnr::class)->shouldReceive('motivoSemCaixa')->andReturn(null);
    $this->actingAs($user)
        ->getJson('/app/consulta/nova/fontes/preco-cartorio?uf=SP&municipio=São%20Paulo&cartorio=1&fonte=registradores_matricula')
        ->assertOk()->assertJsonPath('preco.total', 25.26);
});

it('preserva custo e preço fixo negociados na tela e na API', function () {
    (new \Database\Seeders\PlanoPersonalizadoSeeder)->run();
    $user = usuarioNoPlano('personalizado');
    $user->subscription->update(['acordo_personalizado' => [
        'modo_consultas' => 'custo',
        'custo_com_impostos' => true,
        'fontes' => ['registradores_certidao' => ['modo' => 'fixo', 'valor' => 70.0]],
    ]]);
    config()->set('api.piso_taxa_cartorio', 0.30);
    foreach (['tela', 'api'] as $canal) {
        $catalogo = app(CatalogoFontesAvulsas::class);
        $alvo = ['canal' => $canal, 'uf' => 'SP', 'imovel_uf' => 'SP', 'imovel_municipio' => 'São Paulo', 'imovel_cartorio' => '1'];
        // Ao custo, a API ainda cobra o piso de R$ 0,30 por consulta (2026-10-16); o preço FIXO
        // negociado por fonte é o valor inteiro e não ganha acréscimo.
        $piso = $canal === 'api' ? 0.30 : 0.0;
        expect($catalogo->precoDe('pesquisa_previa_bens', $alvo, $user->id))->toBe(round(7.62 + $piso, 2))
            ->and($catalogo->precoDe('registradores_matricula', $alvo, $user->id))->toBe(round(23.84 + $piso, 2))
            ->and($catalogo->precoDe('registradores_certidao', $alvo, $user->id))->toBe(70.0);
    }
});

it('trial não concede isenção comercial sem assinatura', function () {
    $user = \App\Models\User::factory()->create(['trial_expires_at' => now()->addDays(7), 'trial_source' => 'trial_empresarial_admin']);
    expect(app(FonteRegistry::class)->get('pesquisa_previa_bens')->precoPara(['uf' => 'SP', 'user_id' => $user->id]))->toBe(37.52);
});

it('preserva condição congelada e pedidos aceitos antes do reajuste', function () {
    $alvo = ['canal' => 'api'];
    $alvo['_preco_onr']['pesquisa_previa_bens'] = PrecoOnr::condicao('pesquisa_previa_bens', $alvo);
    // Sem plano, a API cobra a taxa da tela (29,90, desde 25/11/2026); reajuste depois do aceite não muda o pedido.
    config()->set('planos.onr.taxas.pesquisa_previa_bens', 99);
    config()->set('api.onr_taxas.pesquisa_previa_bens', 99);
    expect(PrecoOnr::detalhar('pesquisa_previa_bens', 7.62, alvo: $alvo)['total'])->toBe(37.52)
        ->and(PrecoOnr::detalhar('pesquisa_previa_bens', 7.62, alvo: ['canal' => 'api', '_margem_onr_pct' => 20])['total'])->toBe(9.14);
});

it('absorve só a execução própria e conserva a condição aceita na troca de provedor', function ($fonte, $seletor, $taxa) {
    $config = 'consultas.registradores.direta.protocolo.'.$seletor;
    $antiga = PrecoOnr::condicao($fonte);
    config([$config => true]);
    $nova = PrecoOnr::condicao($fonte);
    foreach ([[], ['canal' => 'api']] as $alvo) {
        expect(PrecoOnr::detalhar($fonte, 44.1, 0.48, $alvo))
            ->toMatchArray(['taxa_servico' => $taxa, 'custo_api' => 0.0, 'total' => round($taxa + 44.1, 2)]);
    }
    expect(PrecoOnr::detalhar($fonte, 44.1, 0.48, ['_preco_onr' => [$fonte => $antiga]])['custo_api'])->toBe(0.48)
        ->and(PrecoOnr::detalhar(PrecoOnr::CADEIA, 44.1, 0.48)['custo_api'])->toBe(0.48);
    config([$config => false]);
    expect(PrecoOnr::detalhar($fonte, 44.1, 0.48, ['_preco_onr' => [$fonte => $nova]])['custo_api'])->toBe(0.0);
})->with([['registradores_matricula', 'matricula', 29.9], ['registradores_certidao', 'certidao', 39.9]]);
