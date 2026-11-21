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

// Taxa regressiva (Felipe, 2026-10-27): o desconto do plano vale também na taxa de cartório, com
// piso na taxa da API — a tela nunca sai mais barata que o revendedor. Emolumento e execução à parte.
it('cobra a taxa regressiva do plano, com piso na taxa da API, sem consumir a cota ordinária', function ($codigo, $previa, $visualizacao, $certidao) {
    $user = usuarioNoPlano($codigo);
    $catalogo = app(CatalogoFontesAvulsas::class);
    $alvo = ['uf' => 'SP', 'imovel_uf' => 'SP', 'imovel_municipio' => 'São Paulo', 'imovel_cartorio' => '1'];
    foreach (array_combine(PrecoOnr::FONTES, [$previa, $visualizacao, $certidao]) as $chave => $preco) {
        expect($catalogo->precoDe($chave, $alvo, $user->id))->toBe($preco)
            ->and(\App\Support\Planos\EscadaPlanos::ordinaria($chave))->toBeFalse();
    }
})->with([
    'Gratuito 30/30/40' => ['free', 37.62, 53.84, 98.05],
    'Essencial −15%' => ['essencial', 33.12, 49.34, 92.05],
    'Profissional −30%' => ['profissional', 28.62, 44.84, 86.05],
    'Escritório −50%' => ['escritorio', 22.62, 38.84, 78.05],
    'Comercial −80%, piso da API 10/15/20' => ['corporativo', 17.62, 38.84, 78.05],
]);

it('usa taxa fixa de API em todos os planos públicos', function ($codigo) {
    $user = usuarioNoPlano($codigo);
    $alvo = ['canal' => 'api', 'uf' => 'SP', 'imovel_uf' => 'SP', 'imovel_municipio' => 'São Paulo', 'imovel_cartorio' => '1'];
    foreach (array_combine(PrecoOnr::FONTES, [17.62, 38.84, 78.05]) as $chave => $preco) {
        expect(app(CatalogoFontesAvulsas::class)->precoDe($chave, $alvo, $user->id))->toBe($preco);
    }
})->with(['free', 'essencial', 'profissional', 'escritorio', 'corporativo']);

it('fecha a decomposição do Comercial com a taxa do plano', function () {
    $user = usuarioNoPlano('corporativo');
    $detalhe = PrecoOnr::detalhar('registradores_matricula', 23.36, 0.48, ['user_id' => $user->id]);
    expect($detalhe['taxa_servico'])->toBe(15.0)
        ->and($detalhe['operacional'])->toBe(0.0)
        ->and($detalhe['cobertura_pct'])->toBe(0.0)
        ->and($detalhe['total'])->toBe(38.84)
        ->and(round($detalhe['emolumento'] + $detalhe['custo_api'] + $detalhe['taxa_servico'] + $detalhe['operacional'] + $detalhe['impostos_taxas'], 2))->toBe($detalhe['total']);
});

it('a cotação da tela do Comercial informa o mesmo preço da cobrança', function () {
    $user = usuarioNoPlano('corporativo');
    $this->mock(\App\Services\Consultas\Cartorio\CaixaOnr::class)->shouldReceive('motivoSemCaixa')->andReturn(null);
    $this->actingAs($user)
        ->getJson('/app/consulta/nova/fontes/preco-cartorio?uf=SP&municipio=São%20Paulo&cartorio=1&fonte=registradores_matricula')
        ->assertOk()->assertJsonPath('preco.total', 38.84);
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
    expect(app(FonteRegistry::class)->get('pesquisa_previa_bens')->precoPara(['uf' => 'SP', 'user_id' => $user->id]))->toBe(37.62);
});

it('preserva condição congelada e pedidos aceitos antes do reajuste', function () {
    $alvo = ['canal' => 'api'];
    $alvo['_preco_onr']['pesquisa_previa_bens'] = PrecoOnr::condicao('pesquisa_previa_bens', $alvo);
    config()->set('api.onr_taxas.pesquisa_previa_bens', 99);
    expect(PrecoOnr::detalhar('pesquisa_previa_bens', 7.62, alvo: $alvo)['total'])->toBe(17.62)
        ->and(PrecoOnr::detalhar('pesquisa_previa_bens', 7.62, alvo: ['canal' => 'api', '_margem_onr_pct' => 20])['total'])->toBe(9.14);
});
