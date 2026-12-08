<?php

use App\Models\Account;
use App\Models\User;
use App\Services\Api\CatalogoApisProprias;
use App\Services\Consultas\VolumeMensal;
use App\Support\Api\PrecoVitrineApi;
use App\Support\Consultas\EixoFranquia;
use Illuminate\Foundation\Testing\RefreshDatabase;

/*
 * A página de cada endpoint mostra a escada de volume do mês (Felipe, 07/12/2026: "deixar bem claro
 * isso na documentação"). Spec: docs/superpowers/specs/2026-12-07-faixas-volume-cartorio-design.md.
 */
uses(RefreshDatabase::class);

it('a página de um endpoint de cartório mostra as três faixas e o link para a regra', function () {
    $html = $this->get('https://api.oficialdata.com.br/docs/visualizacao-matricula')->assertOk()->getContent();

    expect($html)->toContain('Desconto por volume')
        ->toContain('R$ 29,90')->toContain('R$ 14,90')->toContain('R$ 4,90')
        ->toContain('Padrão')->toContain('Volume')->toContain('Atacado')
        ->toContain('/precos')
        ->toContain('Emolumento do cartório à parte')
        ->not->toContain('Assinante')->not->toContain('Integrador');
    expect(preg_replace('/<(script|style)\b.*?<\/\1>/s', '', $html))->not->toContain('—');
});

it('a página de uma consulta de R$ 0,66 mostra a escada dela e não diz revenda', function () {
    $spec = collect(app(CatalogoApisProprias::class)->publicas())
        ->first(fn ($s) => ($p = PrecoVitrineApi::de($s)) !== null && ! $p['emolumento'] && abs($p['avulso'] - 0.66) < 0.004);
    expect($spec)->not->toBeNull();

    $html = $this->get('https://api.oficialdata.com.br/docs/'.$spec->slug())->assertOk()->getContent();

    expect($html)->toContain('R$ 0,66')->toContain('R$ 0,52')->toContain('R$ 0,39')
        ->toContain('Só o que passa de cada faixa fica mais barato')
        ->not->toContain('revenda')->not->toContain('Assinante');
});

it('a regra diz onde cada contador conta: cartório soma a tela, as consultas só a API', function () {
    $cartorio = $this->get('https://api.oficialdata.com.br/docs/visualizacao-matricula')->assertOk()->getContent();
    $consulta = $this->get('https://api.oficialdata.com.br/docs/certidao-tjmg-civel')->assertOk()->getContent();

    expect($cartorio)->toContain('na plataforma e na API');
    expect($consulta)->toContain('só as chamadas pela API')
        ->not->toContain('na plataforma e na API')
        ->toContain('501 a 2.000 chamadas')->toContain('a partir de 2.001 chamadas')
        ->toContain('pela faixa de volume da sua conta no mês')
        ->not->toContain('Preço único');
});

it('todo endpoint com faixa tem a seção "Desconto por volume" com a tabela, os exemplos e item no índice', function () {
    $cartorio = $this->get('https://api.oficialdata.com.br/docs/visualizacao-matricula')->assertOk()->getContent();
    $consulta = $this->get('https://api.oficialdata.com.br/docs/certidao-tjmg-civel')->assertOk()->getContent();

    foreach ([$cartorio, $consulta] as $html) {
        expect($html)->toContain('data-preco-volume')->toContain('Desconto por volume')->toContain('href="#volume"')
            ->toContain('Faixa')->toContain('Padrão')->toContain('Volume')->toContain('Atacado')
            ->toContain('Quanto sai no mês')->toContain('Estorno não conta')->toContain('/precos-por-volume');
    }
    // Cartório: 10 / 30 / 100 atos, só a taxa (299,00; 597,00; 1.140,00).
    expect($cartorio)->toContain('1 a 10')->toContain('11 a 50')->toContain('51 em diante')
        ->toContain('R$ 597,00')->toContain('R$ 1.140,00')->toContain('R$ 11,40')
        ->toContain('Emolumento do cartório à parte');
    // Consulta de R$ 0,33: 500 / 2.000 / 10.000 chamadas (165,00; 540,00; 2.060,00).
    expect($consulta)->toContain('1 a 500')->toContain('501 a 2.000')->toContain('2.001 em diante')
        ->toContain('R$ 540,00')->toContain('R$ 2.060,00')
        ->not->toContain('Emolumento do cartório à parte');
    expect(preg_replace('/<(script|style)\b.*?<\/\1>/s', '', $consulta))->not->toContain('—');
});

it('o índice da documentação não fala mais em assinante', function () {
    $html = $this->get('https://api.oficialdata.com.br/docs')->assertOk()->getContent();

    expect($html)->not->toContain('Assinante')->not->toContain('Integrador')->toContain('/precos-por-volume');
});

it('logado, o bloco diz em que faixa a conta está', function () {
    $user = User::factory()->create();
    Account::firstOrCreate(['owner_user_id' => $user->id], ['nome' => 'Conta '.$user->id]);
    foreach (range(1, 14) as $i) {
        app(VolumeMensal::class)->registrar($user->fresh(), EixoFranquia::VOLUME_CARTORIO, 'registradores_matricula', "antes:{$i}", null);
    }

    $html = $this->actingAs($user->fresh())->get('/app/apis/visualizacao-matricula')->assertOk()->getContent();

    expect($html)->toContain('14 atos de cartório neste mês')->toContain('faixa Volume')->toContain('Atacado a partir do 51º')
        ->toMatch('/data-faixa-atual[^>]*>\\s*<td[^>]*>\\s*Volume/');
});
