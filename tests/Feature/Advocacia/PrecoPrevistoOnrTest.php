<?php

use App\Models\SaldoTransacao;
use App\Models\User;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Api\CatalogoApisProprias;
use App\Support\Api\PrecoVitrineApi;
use App\Support\Onr\PrecoPrevistoOnr as P;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

// Os portões vivem no `.env`, que o app-test herda da produção (lá estão abertos desde 05/12/2026): aqui, os do código.
beforeEach(function () {
    config(['consultas.registradores.qualificada.habilitado' => false, 'consultas.registradores.previa_nacional.habilitado' => false,
        'consultas.registradores.monitor.habilitado' => false, 'consultas.registradores.eprotocolo.habilitado' => false,
        'consultas.registradores.certidoes_tipo.habilitado' => false, 'consultas.registradores.certidoes_tipo.somente_admin' => true,
        'consultas.registradores.certidoes_tipo.fechadas' => ['registradores_certidao_quesitos', 'registradores_certidao_negativa_penhor', 'registradores_certidao_usucapiao']]);
});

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

it('só ganha preço o produto da lista (o inteiro teor tem o próprio)', function () {
    expect(P::paraVitrine('registradores_certidao', null))->toBeNull()->and(P::paraApi('registradores_certidao'))->toBeNull();
});

// Taxas por família (Felipe, 02/12/2026): os quatro que faltavam.
it('os quatro restantes seguem a família: prévia nacional, monitor, protocolo eletrônico e CNIB', function () {
    $nac = P::paraVitrine('pesquisa_previa_nacional', null);
    $mon = P::paraVitrine('registradores_monitor_registral', null);
    $epr = P::paraVitrine('registradores_eprotocolo', null);
    $cnib = P::paraVitrine('cnib_indisponibilidade', null);
    expect($nac)->toMatchArray(['taxa' => 29.9, 'cartorio' => true, 'emolumento_min' => null])
        ->and($mon)->toMatchArray(['taxa' => 39.9, 'cartorio' => true, 'emolumento_min' => 15.24, 'uf_min' => 'SP'])
        ->and($epr)->toMatchArray(['taxa' => 59.9, 'cartorio' => true, 'emolumento_min' => null])
        ->and($cnib)->toMatchArray(['taxa' => 2.99, 'cartorio' => false, 'a_partir_de' => 2.99])
        // e-Protocolo: a prenotação aparece na confirmação, antes de pagar; as custas do registro vêm depois.
        ->and(str_replace("\u{00A0}", ' ', $epr['texto']))->toContain('prenotação do cartório, que você vê antes de pagar')
        ->and($cnib['texto'])->not->toContain('cartório informa');
    expect(\Illuminate\Support\Arr::only(P::paraApi('pesquisa_previa_nacional'), ['avulso', 'atacado', 'emolumento']))->toBe(['avulso' => 29.9, 'atacado' => 4.9, 'emolumento' => true])
        ->and(\Illuminate\Support\Arr::only(P::paraApi('registradores_monitor_registral'), ['avulso', 'atacado', 'emolumento']))->toBe(['avulso' => 39.9, 'atacado' => 7.9, 'emolumento' => true])
        ->and(\Illuminate\Support\Arr::only(P::paraApi('registradores_eprotocolo'), ['avulso', 'atacado', 'emolumento']))->toBe(['avulso' => 59.9, 'atacado' => 11.9, 'emolumento' => true])
        ->and(\Illuminate\Support\Arr::only(P::paraApi('cnib_indisponibilidade'), ['avulso', 'atacado', 'emolumento']))->toBe(['avulso' => 0.33, 'atacado' => 0.19, 'emolumento' => false]);
});

it('o texto deixa claro que o valor do cartório vem depois do pedido', function () {
    $texto = str_replace("\u{00A0}", ' ', P::paraVitrine('registradores_certidao_onus', null)['texto']);
    expect($texto)->toContain('informado após o pedido')->toContain('R$ 41,14')->not->toContain('—');
});

it('a taxa segue o plano de quem vê', function () {
    $u = ppDono();
    assinarPlanoTeste($u, 'profissional');
    expect(P::paraVitrine('registradores_pesquisa_qualificada', $u->id)['taxa'])->toBe(4.0)
        ->and(P::paraVitrine('registradores_pesquisa_qualificada', $u->id)['a_partir_de'])->toBe(10.24);
});

it('o card "em breve" da vitrine mostra "a partir de" com a explicação, em vez de "Sob consulta"', function () {
    // Fechada, o padrão do código: o .env de produção (aberta desde o PR #171) vaza no app-test.
    config(['consultas.registradores.qualificada.habilitado' => false]);
    $c = ppCard('registradores_pesquisa_qualificada', ppDono()->id);
    expect($c['estado'])->toBe('em_breve')->and($c['selecionavel'])->toBeFalse()
        ->and($c['preco_sob_consulta'])->toBeFalse()->and($c['preco'])->toBe(36.14)->and($c['preco_a_partir_de'])->toBeTrue()
        ->and(str_replace("\u{00A0}", ' ', $c['preco_previsto']))->toContain('R$ 29,90')
        // Nosso preço no card (Felipe, 02/12/2026): a taxa, com o cartório à parte.
        ->and($c['preco_taxa'])->toBe(29.9)->and($c['preco_cartorio'])->toBeTrue();
    expect(ppCard('registradores_monitor_registral', ppDono()->id))->toMatchArray(['preco_sob_consulta' => false, 'preco_taxa' => 39.9])
        ->and(ppCard('cnib_indisponibilidade', null))->toMatchArray(['preco_taxa' => 2.99, 'preco_cartorio' => false])
        ->and(ppCard('registradores_certidao_onus', null)['preco'])->toBe(81.04);
});

it('a vitrine mostra a taxa e avisa que o cartório vem depois do pedido', function () {
    $html = str_replace("\u{00A0}", ' ', $this->actingAs(ppDono())->get('/app/consultas?roadmap=1')->assertOk()->getContent());
    expect($html)->toContain('R$ 29,90</strong>')->toContain('+ cartório')->toContain('valor do cartório informado após o pedido');
});

it('certidão por tipo aberta: card com a taxa e o botão para a tela, sem carrinho', function () {
    config(['consultas.registradores.certidoes_tipo.habilitado' => true, 'consultas.registradores.certidoes_tipo.somente_admin' => false]);
    $u = ppDono();
    $c = ppCard('registradores_certidao_onus', $u->id);
    expect($c)->toMatchArray(['estado' => 'orcamento', 'estado_label' => 'Disponível', 'selecionavel' => false, 'orcamento_disponivel' => true, 'preco_taxa' => 39.9, 'preco_cartorio' => true]);
    $html = $this->actingAs($u)->get('/app/consultas')->assertOk()->getContent();
    expect($html)->toContain(route('app.consulta.certidoes-imovel'))->toContain('Ver preço e pedir');
});

it('na API, o "em breve" publica do Padrão ao Atacado mais o emolumento, marcado como previsto', function () {
    $q = app(CatalogoApisProprias::class)->porSlug('pesquisa-qualificada');
    $o = app(CatalogoApisProprias::class)->porSlug('certidao-onus-reais');
    expect(PrecoVitrineApi::de($q))->toBeNull()
        ->and(\Illuminate\Support\Arr::only(PrecoVitrineApi::previsto($q), ['avulso', 'atacado', 'emolumento', 'previsto']))->toBe(['avulso' => 29.9, 'atacado' => 4.9, 'emolumento' => true, 'previsto' => true])
        ->and(\Illuminate\Support\Arr::only(PrecoVitrineApi::previsto($o), ['avulso', 'atacado', 'emolumento', 'previsto']))->toBe(['avulso' => 39.9, 'atacado' => 7.9, 'emolumento' => true, 'previsto' => true])
        ->and(\Illuminate\Support\Arr::only(PrecoVitrineApi::previsto(app(CatalogoApisProprias::class)->porSlug('monitor-registral')), ['avulso', 'atacado', 'emolumento', 'previsto']))->toBe(['avulso' => 39.9, 'atacado' => 7.9, 'emolumento' => true, 'previsto' => true])
        ->and(\Illuminate\Support\Arr::only(PrecoVitrineApi::previsto(app(CatalogoApisProprias::class)->porSlug('indisponibilidade-de-bens')), ['avulso', 'atacado', 'emolumento', 'previsto']))->toBe(['avulso' => 0.33, 'atacado' => 0.19, 'emolumento' => false, 'previsto' => true])
        ->and(PrecoVitrineApi::previsto(app(CatalogoApisProprias::class)->porSlug('pesquisa-previa-bens')))->toBeNull();
});

it('a documentação pública mostra o preço previsto sem travessão', function () {
    $docs = $this->get(\App\Support\Marca::urlApi('/docs'))->assertOk()->getContent();
    expect($docs)->toContain('Preço previsto, a partir de')->toContain('+ emolumento do cartório')->not->toContain('Preço previsto —');
});

it('a lista logada de APIs mostra o preço previsto', function () {
    $logado = str_replace("\u{00A0}", ' ', $this->actingAs(ppDono())->get('/app/apis')->assertOk()->getContent());
    expect($logado)->toContain('previsto · até R$ 4,90 por volume + emolumento')->not->toContain('assinante')
        // Preço previsto não repete o "a partir de" do preço real.
        ->not->toContain('+ emolumento · a partir de');
});

it('API fechada fora do cartório: previsto pela mesma faixa da aberta', function () {
    $tj = app(CatalogoApisProprias::class)->porSlug('certidao-tjrj-civel');
    expect($tj->integravel())->toBeFalse()
        ->and(\Illuminate\Support\Arr::only(PrecoVitrineApi::previsto($tj), ['avulso', 'atacado', 'emolumento', 'previsto']))->toBe(['avulso' => 0.33, 'atacado' => 0.19, 'emolumento' => false, 'previsto' => true]);
});

it('sem preço previsto quando a faixa não cobre o custo do provedor', function () {
    $es = app(CatalogoApisProprias::class)->porSlug('cnd-estadual-es');
    expect(\Illuminate\Support\Arr::only(PrecoVitrineApi::previsto($es), ['avulso', 'atacado', 'emolumento', 'previsto']))->toBe(['avulso' => 0.66, 'atacado' => 0.39, 'emolumento' => false, 'previsto' => true]);
    config(['advocacia.custo_provedor.cnd_estadual' => 5.0]);
    expect(PrecoVitrineApi::previsto($es))->toBeNull()
        // Investigativa: a faixa de revenda não cobre o custo de hoje, então nem nasce com preço. A ficha por CPF tem preço próprio (18/12/2026).
        ->and(PrecoVitrineApi::previsto(app(CatalogoApisProprias::class)->porSlug('titular-telefone')))->toBeNull()
        ->and(PrecoVitrineApi::previsto(app(CatalogoApisProprias::class)->porSlug('ficha-investigativa-cpf'))['avulso'])->toBe(19.9);
});

it('previsto não vale para API aberta nem para spec sem fonte', function () {
    // Busca nacional (sem chave de fonte): o preço próprio dela (Felipe, 02/12/2026: card "Beta").
    // Preço fixo desde 07/12/2026: fora das faixas de volume, sem escada.
    expect(PrecoVitrineApi::previsto(app(CatalogoApisProprias::class)->porSlug('busca-processual-nacional')))
        ->toBe(['avulso' => 3.9, 'atacado' => 3.9, 'escada' => null, 'contador' => null, 'divisas' => null, 'emolumento' => false, 'previsto' => true])
        ->and(PrecoVitrineApi::previsto(app(CatalogoApisProprias::class)->porSlug('cndt')))->toBeNull()
        ->and(app(CatalogoApisProprias::class)->porSlug('certidao-tjrj-civel')->precos())->toBe(['RJ' => null]);
});

it('certidão aberta não promete o fluxo orçado que ainda não existe', function () {
    config(['consultas.registradores.certidoes_tipo.habilitado' => true, 'consultas.registradores.certidoes_tipo.somente_admin' => false]);
    $texto = str_replace("\u{00A0}", ' ', ppCard('registradores_certidao_vintenaria', ppDono()->id)['preco_previsto']);
    expect($texto)->toContain('ainda não atendemos')->toContain('nada é cobrado')->not->toContain('R$ 59,90');
});

it('sem depósito, a certidão já à venda não aparece como prevista', function () {
    config(['consultas.registradores.certidoes_tipo.habilitado' => true, 'consultas.registradores.certidoes_tipo.somente_admin' => false,
        'advocacia.fontes_exigem_deposito' => ['registradores_certidao_onus']]);
    // Saldo sem depósito (bônus ou crédito manual): é esse que a trava barra; saldo zero paga por Pix.
    $u = User::factory()->create(['credits' => 50, 'cnpj' => '19131243000197', 'cpf' => null]);
    $c = ppCard('registradores_certidao_onus', $u->id);
    expect($c['estado'])->not->toBe('em_breve')->and($c['orcamento_disponivel'])->toBeFalse()->and($c['preco_taxa'])->toBe(39.9);
    $html = $this->actingAs($u)->get('/app/consultas')->assertOk()->getContent();
    preg_match('~<label class="fonte-opt(?:(?!</label>).)*?Certidão de ônus do imóvel.*?</label>~s', $html, $card);
    expect($card)->not->toBeEmpty()->and($card[0])->toContain('+ cartório')->not->toContain('>previsto <')->not->toContain('Ver preço e pedir');
});

it('dividir a condição entre os cards de um catálogo não muda preço nem texto', function (?string $plano) {
    $id = $plano === null ? null : usuarioNoPlano($plano)->id;
    $condicoes = [];
    $chaves = array_filter((array) config('advocacia.grupos.imoveis_registro.fontes'), fn ($c) => P::paraVitrine($c, null) !== null);
    expect(count($chaves))->toBeGreaterThan(15);

    foreach ($chaves as $chave) {
        foreach ([false, true] as $aberta) {
            expect(P::paraVitrine($chave, $id, $aberta, $condicoes))->toBe(P::paraVitrine($chave, $id, $aberta));
        }
    }
    expect(count($condicoes))->toBeLessThanOrEqual(3);
})->with(['sem usuário' => null, 'gratuito' => 'free', 'essencial' => 'essencial', 'escritório' => 'escritorio']);
