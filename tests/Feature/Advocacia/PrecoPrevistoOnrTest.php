<?php

use App\Models\SaldoTransacao;
use App\Models\User;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Api\CatalogoApisProprias;
use App\Support\Api\PrecoVitrineApi;
use App\Support\Onr\PrecoPrevistoOnr as P;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

// Pedido do Felipe (02/12/2026): os produtos do ONR "em breve" já mostram o preço previsto na vitrine e nas APIs.

function ppDono(): User
{
    $u = User::factory()->create(['credits' => 100, 'cnpj' => '19131243000197', 'cpf' => null]);
    SaldoTransacao::create(['user_id' => $u->id, 'type' => 'purchase', 'amount' => 100, 'balance_after' => 100]);

    return $u;
}

function ppCard(string $chave, ?int $userId): array
{
    return collect(app(CatalogoFontesAvulsas::class)->grupos(null, $userId))->pluck('fontes')->flatten(1)->keyBy('chave')[$chave];
}

it('pesquisa qualificada: taxa da prévia por pedido mais o cartório mais barato da tabela', function () {
    $p = P::paraVitrine('registradores_pesquisa_qualificada', ppDono()->id);
    expect($p['taxa'])->toBe(29.9)->and($p['emolumento_min'])->toBe(6.24)->and($p['uf_min'])->toBe('PE')
        ->and($p['emolumento_max'])->toBe(52.18)->and($p['uf_max'])->toBe('RJ')->and($p['a_partir_de'])->toBe(36.14)
        ->and(str_replace("\u{00A0}", ' ', $p['texto']))->toContain('R$ 29,90')->toContain('R$ 6,24')->toContain('PE')->toContain('R$ 52,18')->not->toContain('—');
});

it('certidões: taxa do inteiro teor mais o cartório mais barato da tabela', function () {
    expect(P::paraVitrine('registradores_certidao_onus', null))->toMatchArray(['taxa' => 39.9, 'emolumento_min' => 41.14, 'uf_min' => 'RO', 'a_partir_de' => 81.04])
        ->and(P::paraVitrine('registradores_documento_arquivado', null)['a_partir_de'])->toBe(71.26)
        ->and(P::paraVitrine('registradores_certidao_usucapiao', null)['emolumento_min'])->toBe(60.58);
});

it('certidão com estados orçados pelo cartório avisa a taxa da certidão orçada', function () {
    $texto = str_replace("\u{00A0}", ' ', P::paraVitrine('registradores_certidao_vintenaria', null)['texto']);
    expect($texto)->toContain('calcula o valor depois do pedido')->toContain('R$ 59,90')
        ->and(P::paraVitrine('registradores_pesquisa_qualificada', null)['texto'])->not->toContain('calcula o valor depois');
});

it('produto sem taxa decidida não ganha preço', function (string $chave) {
    expect(P::paraVitrine($chave, null))->toBeNull()->and(P::paraApi($chave))->toBeNull();
})->with(['registradores_monitor_registral', 'registradores_eprotocolo', 'pesquisa_previa_nacional', 'cnib_indisponibilidade', 'registradores_certidao']);

it('a taxa segue o plano de quem vê', function () {
    $u = ppDono();
    assinarPlanoTeste($u, 'profissional');
    expect(P::paraVitrine('registradores_pesquisa_qualificada', $u->id)['taxa'])->toBe(4.0)
        ->and(P::paraVitrine('registradores_pesquisa_qualificada', $u->id)['a_partir_de'])->toBe(10.24);
});

it('o card "em breve" da vitrine mostra "a partir de" com a explicação, em vez de "Sob consulta"', function () {
    $c = ppCard('registradores_pesquisa_qualificada', ppDono()->id);
    expect($c['estado'])->toBe('em_breve')->and($c['selecionavel'])->toBeFalse()
        ->and($c['preco_sob_consulta'])->toBeFalse()->and($c['preco'])->toBe(36.14)->and($c['preco_a_partir_de'])->toBeTrue()
        ->and(str_replace("\u{00A0}", ' ', $c['preco_previsto']))->toContain('R$ 29,90');
    expect(ppCard('registradores_monitor_registral', ppDono()->id)['preco_sob_consulta'])->toBeTrue()
        ->and(ppCard('registradores_certidao_onus', null)['preco'])->toBe(81.04);
});

it('na API, o "em breve" publica o par avulso e Integrador mais o emolumento, marcado como previsto', function () {
    $q = app(CatalogoApisProprias::class)->porSlug('pesquisa-qualificada');
    $o = app(CatalogoApisProprias::class)->porSlug('certidao-onus-reais');
    expect(PrecoVitrineApi::de($q))->toBeNull()
        ->and(PrecoVitrineApi::previsto($q))->toBe(['avulso' => 29.9, 'assinante' => 2.9, 'emolumento' => true, 'previsto' => true])
        ->and(PrecoVitrineApi::previsto($o))->toBe(['avulso' => 39.9, 'assinante' => 4.9, 'emolumento' => true, 'previsto' => true])
        ->and(PrecoVitrineApi::previsto(app(CatalogoApisProprias::class)->porSlug('monitor-registral')))->toBeNull()
        ->and(PrecoVitrineApi::previsto(app(CatalogoApisProprias::class)->porSlug('pesquisa-previa-bens')))->toBeNull();
});

it('a documentação pública mostra o preço previsto sem travessão', function () {
    $docs = $this->get(\App\Support\Marca::urlApi('/docs'))->assertOk()->getContent();
    expect($docs)->toContain('Preço previsto, a partir de')->toContain('+ emolumento do cartório')->not->toContain('Preço previsto —');
});

it('a lista logada de APIs mostra o preço previsto', function () {
    $logado = str_replace("\u{00A0}", ' ', $this->actingAs(ppDono())->get('/app/apis')->assertOk()->getContent());
    expect($logado)->toContain('previsto · assinante R$ 2,90 + emolumento')
        // Preço previsto não repete o "a partir de" do preço real.
        ->not->toContain('+ emolumento · a partir de');
});

it('API fechada fora do cartório: previsto pela mesma faixa da aberta', function () {
    $tj = app(CatalogoApisProprias::class)->porSlug('certidao-tjrj-civel');
    expect($tj->integravel())->toBeFalse()
        ->and(PrecoVitrineApi::previsto($tj))->toBe(['avulso' => 0.33, 'assinante' => 0.19, 'emolumento' => false, 'previsto' => true]);
});

it('sem preço previsto quando a faixa não cobre o custo do provedor', function () {
    $es = app(CatalogoApisProprias::class)->porSlug('cnd-estadual-es');
    expect(PrecoVitrineApi::previsto($es))->toBe(['avulso' => 0.66, 'assinante' => 0.39, 'emolumento' => false, 'previsto' => true]);
    config(['advocacia.custo_provedor.cnd_estadual' => 5.0]);
    expect(PrecoVitrineApi::previsto($es))->toBeNull()
        // Investigativa: a faixa de revenda não cobre o custo de hoje, então nem nasce com preço.
        ->and(PrecoVitrineApi::previsto(app(CatalogoApisProprias::class)->porSlug('ficha-investigativa-cpf')))->toBeNull();
});

it('previsto não vale para API aberta nem para spec sem fonte', function () {
    expect(PrecoVitrineApi::previsto(app(CatalogoApisProprias::class)->porSlug('busca-processual-nacional')))->toBeNull()
        ->and(PrecoVitrineApi::previsto(app(CatalogoApisProprias::class)->porSlug('cndt')))->toBeNull()
        ->and(app(CatalogoApisProprias::class)->porSlug('certidao-tjrj-civel')->precos())->toBe(['RJ' => null]);
});
