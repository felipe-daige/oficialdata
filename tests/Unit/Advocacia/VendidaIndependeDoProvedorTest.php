<?php

use App\Services\Consultas\CaminhoDiretoResolver;
use App\Services\Consultas\FonteRegistry;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Caminho próprio é INDEPENDÊNCIA — o fio solto da pendência #21, fechado em 2026-09-14.
 *
 * 🔴 **O defeito.** Seis certidões saíram da revenda em 2026-09-11/12: protocolo e conferência do
 * SAJ passaram a ser nossos, ~R$ 0,01 de captcha contra R$ 0,44 da InfoSimples. Só que o CARD
 * continuava dependendo dela — `pronta()` vinha de `FonteInfoSimplesBase` e exigia
 * `consultas.infosimples_ativo` + token. Medido: tirando o token, as SEIS sumiam da vitrine com a
 * nossa máquina intacta atrás. Era motor próprio com a tomada na parede do fornecedor.
 *
 * 🔴 **A condição é `protocoloPronto()` da direta, não `pronta()`.** `pronta()` libera só a
 * CONFERÊNCIA, que lê pedido que já existe; sem protocolo o card estaria à venda incapaz de PEDIR a
 * certidão ao tribunal. É a mesma exigência que `CaminhoDiretoResolver::efetiva()` faz para trocar
 * a instância.
 *
 * ⚠️ **E vale por PAR declarado, não para "tem caminho direto".** As outras do mapa cobrem PARTE da
 * cobertura da vendida (`cnd_municipal_direta` alguns municípios, `cnd_estadual_direta_mg` só MG):
 * para elas a paga é fallback de verdade, e abrir esta porta prometeria cobertura nacional sem
 * provedor. O teste do meio deste arquivo é o que trava essa distinção.
 */
const VENDIDAS_COM_DIRETA_INTEGRAL = [
    'certidao_tjsp_falencias',
    'certidao_tjsp_inventarios',
    'certidao_tjsp_civel',
    'certidao_tjsp_criminal',
    'certidao_tjsp_execucao_penal',
    'certidao_tjms',
];

/**
 * Liga tudo o que `protocoloPronto()` das diretas do SAJ exige.
 *
 * ⚠️ A lista de liberação leva as DUAS pontas do par, e isso não é zelo: a vendida faz
 * `parent::pronta() && validadaParaPublico()`, e `validadaParaPublico()` procura a chave DELA em
 * `fontes_publicas_liberadas`. O gate de LANÇAMENTO continua valendo — a porta nova afrouxa a
 * dependência do PROVEDOR, não a decisão de publicar a fonte.
 */
function ligarProtocoloDireto(): void
{
    config()->set('advocacia.email_solicitante', 'certidoes@oficialdata.com.br');
    config()->set('services.capsolver.key', 'chave-de-teste');
    config()->set('consultas.providers.saj_certidoes.protocolo_direto', true);
    // TJMS cível: portal eproc desde 23/11/2026.
    config()->set('consultas.providers.eproc_certidoes.protocolo_direto', true);
    config()->set('advocacia.fontes_publicas_liberadas', array_merge(
        array_keys(CaminhoDiretoResolver::CAMINHOS_DIRETOS),
        array_values(CaminhoDiretoResolver::CAMINHOS_DIRETOS),
    ));
}

/** O provedor sai de cena: é o cenário de contrato cancelado. */
function semInfoSimples(): void
{
    config()->set('consultas.infosimples_ativo', false);
    config()->set('consultas.providers.infosimples.token', '');
}

beforeEach(function () {
    ligarProtocoloDireto();
});

test('🔴 sem a InfoSimples, as SEIS que já saíram da revenda continuam de pé', function (string $chave) {
    semInfoSimples();

    expect(app(FonteRegistry::class)->get($chave)?->pronta())
        ->toBeTrue("`{$chave}` já não usa a InfoSimples para nada, mas sumiria da vitrine sem o token dela.");
})->with(VENDIDAS_COM_DIRETA_INTEGRAL);

test('com a InfoSimples ligada nada muda — a porta nova só ACRESCENTA', function (string $chave) {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'token');

    expect(app(FonteRegistry::class)->get($chave)?->pronta())->toBeTrue();
})->with(VENDIDAS_COM_DIRETA_INTEGRAL);

/**
 * 🔴 A distinção que impede a porta de virar promessa vazia.
 *
 * `cnd_municipal_direta` cobre alguns municípios; `cnd_estadual_direta_mg` só MG. Nos dois a paga é o
 * fallback DE VERDADE — se a vendida ficasse de pé sem provedor, o card prometeria cobertura que a
 * direta não tem. A `cnd_federal` saiu desta lista em 22/12/2026: o robô do portal novo cobre PF e PJ
 * inteiros (ver `tests/Feature/Consultas/DesligarCaminhoProprioTest.php`).
 */
test('🔴 vendida cuja direta cobre só PARTE continua dependendo do provedor', function (string $chave) {
    semInfoSimples();

    expect(app(FonteRegistry::class)->get($chave)?->pronta())
        ->toBeFalse("`{$chave}` ficou de pé sem provedor, mas o caminho direto dela cobre só parte do alvo.");
})->with(['cnd_municipal', 'cnd_estadual', 'certidao_tjsp', 'certidao_tjsp_criminal_eproc']);

test('🔴 direta que só CONFERE não sustenta a venda — protocolar é o que falta', function () {
    semInfoSimples();
    // A direta segue `pronta()` (conferência liberada), mas o protocolo está desligado: nenhum
    // pedido NOVO sairia. Card à venda sem poder pedir ao tribunal é pior que card ausente.
    config()->set('consultas.providers.saj_certidoes.protocolo_direto', false);

    $registry = app(FonteRegistry::class);
    $direta = CaminhoDiretoResolver::certidaoDiretaDe('certidao_tjsp_civel');

    expect($direta?->pronta())->toBeTrue('a conferência continua liberada')
        ->and($direta?->protocoloPronto())->toBeFalse()
        ->and($registry->get('certidao_tjsp_civel')?->pronta())->toBeFalse();
});

test('a revenda segue como saída de emergência: desligar a direta devolve tudo à paga', function () {
    semInfoSimples();
    // É o mecanismo prometido no docblock — sem deploy, só config. Só a ponta DIRETA sai da lista;
    // a vendida continua publicada, senão o teste mediria o gate de lançamento em vez da saída.
    config()->set('advocacia.fontes_publicas_liberadas', array_keys(CaminhoDiretoResolver::CAMINHOS_DIRETOS));

    expect(app(FonteRegistry::class)->get('certidao_tjsp_civel')?->pronta())->toBeFalse();

    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'token');

    expect(app(FonteRegistry::class)->get('certidao_tjsp_civel')?->pronta())
        ->toBeTrue('com a direta desligada a vendida tem de voltar a valer pelo provedor');
});

test('o par é lido do mapa canônico, nunca de uma cópia', function () {
    // `certidaoDiretaDe` existe para que `pronta()` não precise construir o resolver no caminho quente
    // (a vitrine monta 153 cards) nem repetir o mapa — cada cópia dele envelheceu torta.
    expect(CaminhoDiretoResolver::certidaoDiretaDe('certidao_tjsp_civel')?->chave())
        ->toBe(CaminhoDiretoResolver::CAMINHOS_DIRETOS['certidao_tjsp_civel'])
        // Chave sem par no mapa não inventa direta nenhuma.
        ->and(CaminhoDiretoResolver::certidaoDiretaDe('cnd_federal'))->toBeNull()
        ->and(CaminhoDiretoResolver::certidaoDiretaDe('nao_existe'))->toBeNull();
});
