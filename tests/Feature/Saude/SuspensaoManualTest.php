<?php

use App\Models\IntegracaoStatus;
use App\Models\User;
use App\Services\Admin\IntegracaoStatusEditor;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Saude\FonteSaudeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;

uses(RefreshDatabase::class);

/**
 * Suspensão manual da venda (20/10/2026, TJTO certidões e CETESB licenciamento): linha fechada à mão é
 * decisão humana, como a pausa por env. Vale até para o insumo gratuito, que atravessa o breaker, e
 * nenhum automático a reabre.
 */
beforeEach(function () {
    Cache::flush();
});

function suspenderAMao(string $chave): IntegracaoStatus
{
    $linha = IntegracaoStatus::create(['chave' => $chave, 'nome' => $chave, 'grupo' => 'consultas',
        'status' => IntegracaoStatus::STATUS_OPERACIONAL, 'origem' => 'auto']);
    app(IntegracaoStatusEditor::class)->definir($linha, IntegracaoStatus::STATUS_FORA, 'Suspensa: origem exige login.', 0,
        User::factory()->create(['is_admin' => true])->id);

    return $linha->refresh();
}

it('insumo gratuito fechado à mão sai da venda; fechado pelo breaker continua atravessando', function () {
    $registry = app(FonteRegistry::class);
    expect($registry->get('certidao_tjto_civel_1g')->custoCreditos())->toBe(0.0);

    IntegracaoStatus::create(['chave' => 'certidao_tjto_civel_1g', 'nome' => 'x', 'grupo' => 'consultas',
        'status' => IntegracaoStatus::STATUS_FORA, 'origem' => 'auto']);
    expect($registry->indisponivel('certidao_tjto_civel_1g'))->toBeFalse()
        ->and($registry->bloqueioHumano('certidao_tjto_civel_1g'))->toBeFalse();

    IntegracaoStatus::where('chave', 'certidao_tjto_civel_1g')->delete();
    suspenderAMao('certidao_tjto_civel_1g');

    expect($registry->indisponivel('certidao_tjto_civel_1g'))->toBeTrue()
        ->and($registry->bloqueioHumano('certidao_tjto_civel_1g'))->toBeTrue()
        ->and($registry->fontesDe(['certidao_tjto_civel_1g']))->toBe([]);
});

it('fonte paga fechada à mão segue fora, como antes', function () {
    suspenderAMao('cetesb_licenciamento');

    expect(app(FonteRegistry::class)->indisponivel('cetesb_licenciamento'))->toBeTrue()
        ->and(app(FonteSaudeService::class)->fechadaAMao('cetesb_licenciamento'))->toBeTrue();
});

it('nenhum automático reabre a suspensão: canário, sessão e breaker', function () {
    $linha = suspenderAMao('certidao_tjto_geral_1g');
    $saude = app(FonteSaudeService::class);

    $saude->reabrirSeDerrubadaPeloCanario('certidao_tjto_geral_1g');
    $saude->reabrirSeDerrubadaPelaSessao('certidao_tjto_geral_1g');

    expect($linha->refresh()->status)->toBe(IntegracaoStatus::STATUS_FORA)
        ->and($linha->origem)->toBe(IntegracaoStatus::ORIGEM_MANUAL)
        ->and($linha->mensagem)->toBe('Suspensa: origem exige login.')
        ->and($linha->aceitaEscritaAutomatica(IntegracaoStatus::STATUS_OPERACIONAL))->toBeFalse();
});

it('pausa por env continua bloqueio humano', function () {
    config(['consultas.fontes_pausadas' => ['certidao_tjto_civel_2g']]);

    expect(app(FonteRegistry::class)->bloqueioHumano('certidao_tjto_civel_2g'))->toBeTrue()
        ->and(app(FonteRegistry::class)->indisponivel('certidao_tjto_civel_2g'))->toBeTrue();
});
