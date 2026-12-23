<?php

use App\Models\IntegracaoStatus;
use App\Services\Consultas\CaminhoDiretoResolver;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\CndFederalFonte;
use App\Services\Consultas\Saude\FonteSaudeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

/**
 * Desligar qualquer provider tem de ser uma linha de `.env`, e o desligado tem de devolver o alvo a quem
 * ainda está de pé (Felipe, 22/12/2026: "deixa fácil de deplugar qualquer provider sempre").
 *
 * E o espelho: a revenda morta (InfoSimples `603` na CND Federal desde 02/12/2026) não pode derrubar a
 * venda quando o caminho próprio cobre a vendida inteira.
 */
uses(RefreshDatabase::class);

beforeEach(function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['cnd_federal_direta']);
    config()->set('consultas.saude.ativo', true);
    config()->set('consultas.fontes_pausadas', []);
    Storage::fake('local');
    Storage::disk('local')->put('rpa/rfb-certidoes/status.json', json_encode(['ts' => now()->toIso8601String()]));
});

$efetivaPj = fn () => app(CaminhoDiretoResolver::class)
    ->efetiva(new CndFederalFonte, ['documento' => '63112970000107', 'tipo_pessoa' => 'PJ'])->chave();

$linha = fn (string $chave, string $status, string $origem) => IntegracaoStatus::create([
    'chave' => $chave, 'nome' => $chave, 'grupo' => 'consultas', 'status' => $status, 'origem' => $origem,
]);

it('com o robô de pé e nada desligado, a CND Federal sai pelo caminho próprio', function () use ($efetivaPj) {
    expect($efetivaPj())->toBe('cnd_federal_direta');
});

it('🔴 provider do robô desligado no .env devolve o alvo à vendida, em vez de recusar', function () use ($efetivaPj) {
    config()->set('consultas.provedores_ativos.rfb_certidoes', false);

    expect($efetivaPj())->toBe('cnd_federal');
});

it('🔴 a chave do caminho próprio em CONSULTAS_FONTES_PAUSADAS devolve o alvo à vendida', function () use ($efetivaPj) {
    config()->set('consultas.fontes_pausadas', ['cnd_federal_direta']);

    expect($efetivaPj())->toBe('cnd_federal');
});

it('caminho próprio fechado à mão no console devolve o alvo à vendida', function () use ($efetivaPj, $linha) {
    $linha('cnd_federal_direta', IntegracaoStatus::STATUS_FORA, IntegracaoStatus::ORIGEM_MANUAL);

    expect($efetivaPj())->toBe('cnd_federal');
});

it('🔴 breaker da revenda aberto não tira a CND Federal da venda com o robô de pé', function () use ($linha) {
    $linha('cnd_federal', IntegracaoStatus::STATUS_FORA, IntegracaoStatus::ORIGEM_AUTO);

    expect(app(FonteSaudeService::class)->disponivel('cnd_federal'))->toBeFalse()
        ->and(app(FonteRegistry::class)->indisponivel('cnd_federal'))->toBeFalse();
});

it('breaker da revenda aberto e robô parado, desligado ou com breaker próprio aberto: sai da venda', function (string $caso) use ($linha) {
    $linha('cnd_federal', IntegracaoStatus::STATUS_FORA, IntegracaoStatus::ORIGEM_AUTO);
    match ($caso) {
        'parado' => Storage::disk('local')->put('rpa/rfb-certidoes/status.json', json_encode(['ts' => now()->subMinutes(5)->toIso8601String()])),
        'provider' => config()->set('consultas.provedores_ativos.rfb_certidoes', false),
        'pausada' => config()->set('consultas.fontes_pausadas', ['cnd_federal_direta']),
        'breaker' => $linha('cnd_federal_direta', IntegracaoStatus::STATUS_FORA, IntegracaoStatus::ORIGEM_AUTO),
    };

    expect(app(FonteRegistry::class)->indisponivel('cnd_federal'))->toBeTrue();
})->with(['parado', 'provider', 'pausada', 'breaker']);

it('vendida fechada à mão continua fechada, mesmo com o robô de pé', function () use ($linha) {
    $linha('cnd_federal', IntegracaoStatus::STATUS_FORA, IntegracaoStatus::ORIGEM_MANUAL);

    expect(app(FonteRegistry::class)->indisponivel('cnd_federal'))->toBeTrue();
});

it('🔴 sem a InfoSimples, a CND Federal segue pronta pelo robô; com o robô desligado, não', function () {
    config()->set('consultas.infosimples_ativo', false);
    config()->set('consultas.providers.infosimples.token', '');

    expect(app(FonteRegistry::class)->get('cnd_federal')?->pronta())->toBeTrue();

    config()->set('consultas.fontes_pausadas', ['cnd_federal_direta']);

    expect(app(FonteRegistry::class)->get('cnd_federal')?->pronta())->toBeFalse();
});
