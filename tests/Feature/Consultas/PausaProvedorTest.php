<?php

use App\Jobs\ProcessarConsultaJob;
use App\Services\Consultas\Aplicabilidade\AplicabilidadeMatriz;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\PausaProvedor;
use App\Services\Consultas\ProviderResolver;
use App\Services\Consultas\Providers\InfoSimplesProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::fake();
    config([
        'consultas.infosimples_ativo' => true,
        'consultas.providers.infosimples.token' => 'teste',
        'consultas.cndt_provider' => 'infosimples',
        'consultas.provedores_ativos.infosimples' => false,
        'consultas.provedores_ativos.directdata' => false,
        'consultas.fontes_pausadas' => [],
    ]);
});

it('recusa a chamada antes do HTTP, inclusive fora do resolver', function () {
    foreach ([app(InfoSimplesProvider::class), app(ProviderResolver::class)->resolver('infosimples'), app(ProviderResolver::class)->resolver('directdata')] as $provedor) {
        $resposta = $provedor->consultar('teste', []);
        expect($resposta->status)->toBe('fatal')
            ->and($resposta->billable)->toBeFalse()
            ->and($resposta->price)->toBe(0.0);
    }
    Http::assertNothingSent();
});

it('pausa por nome sem perder o bloqueio individual ao retomar', function () {
    $registry = app(FonteRegistry::class);
    expect($registry->pausada('cndt'))->toBeTrue()
        ->and(PausaProvedor::ativa('sollos'))->toBeFalse();
    config(['consultas.provedores_ativos.infosimples' => true]);
    expect($registry->pausada('cndt'))->toBeFalse();
    config(['consultas.fontes_pausadas' => ['cndt']]);
    expect($registry->pausada('cndt'))->toBeTrue();
});

it('preserva a opção municipal própria e exclui a revenda para um alvo sem cobertura', function () {
    config(['advocacia.fontes_publicas_liberadas' => [], 'consultas.cnd_municipal.infosimples_ativo' => true]);
    expect(app(FonteRegistry::class)->pausada('cnd_municipal'))->toBeFalse()
        ->and(\App\Services\Consultas\Fontes\CndMunicipalFonte::coberturaPorUf())->toBe([]);
    $alvo = ['cnpj' => '19131243000197', 'tipo_pessoa' => 'PJ', 'uf' => 'SP', 'municipio' => 'Cidade fictícia'];
    $matriz = app(AplicabilidadeMatriz::class)->montar(['cnd_municipal'], [$alvo]);
    expect($matriz->vazia())->toBeTrue()
        ->and($matriz->exclusoesDe($alvo)['cnd_municipal']['detalhe'])->toBe(PausaProvedor::MOTIVO);
    $coberto = array_replace($alvo, ['municipio' => 'Piumhi', 'uf' => 'MG']);
    $matriz = app(AplicabilidadeMatriz::class)->montar(['cnd_municipal'], [$coberto]);
    expect($matriz->fontesDe($coberto))->toBe(['cnd_municipal']);
    config(['consultas.provedores_ativos.prefeitura_municipal' => false]);
    expect(app(FonteRegistry::class)->pausada('cnd_municipal'))->toBeTrue();
    Http::assertNothingSent();
});

it('devolve o adiantamento quando o provedor é pausado com o lote na fila', function () {
    [$lote, $alvo, $usuario] = montarLoteParticipante();
    ProcessarConsultaJob::dispatchSync(
        loteId: $lote, alvoTipo: 'participante', alvoId: $alvo, userId: $usuario,
        tabId: 'teste', consultasIncluidas: ['cndt'],
        alvo: ['cnpj' => '19131243000197', 'tipo_pessoa' => 'PJ'],
        etapas: ['Preparando consulta'], precosVenda: ['cndt' => 1.0],
    );
    expect((float) Cache::get("consulta_estorno:{$lote}:participante:{$alvo}"))->toBe(1.0);
    Http::assertNothingSent();
});

it('oferece uma chave independente para cada provedor registrado', function () {
    $ativos = config('consultas.provedores_ativos');
    expect(array_keys($ativos))->toBe(array_keys(ProviderResolver::PROVEDORES));
    foreach (ProviderResolver::PROVEDORES as $nome => $classe) {
        expect($ativos[$nome])->toBeBool();
        config(["consultas.provedores_ativos.$nome" => false]);
        $provider = app(ProviderResolver::class)->resolver($nome);
        expect($provider->nome())->toBe($nome)
            ->and($provider->consultar('teste', [])->mensagem)->toBe(PausaProvedor::MOTIVO);
        config(["consultas.provedores_ativos.$nome" => true]);
        expect(PausaProvedor::ativa($nome))->toBeFalse();
    }
    Http::assertNothingSent();
});

it('lê a chave individual do ambiente sem pausar outro provedor', function () {
    $chave = 'CONSULTAS_PROVEDOR_INFOSIMPLES_ATIVO';
    // O phpunit.xml injeta esta chave em SERVER, que tem precedência sobre ENV.
    $anterior = $_SERVER[$chave] ?? null;
    try {
        $_SERVER[$chave] = 'false';
        $desligado = require config_path('consultas.php');
        $_SERVER[$chave] = 'true';
        $ligado = require config_path('consultas.php');
        expect($desligado['provedores_ativos']['infosimples'])->toBeFalse()
            ->and($ligado['provedores_ativos']['infosimples'])->toBeTrue()
            ->and(array_diff_assoc($desligado['provedores_ativos'], $ligado['provedores_ativos']))
            ->toBe(['infosimples' => false]);
    } finally {
        if ($anterior === null) {
            unset($_SERVER[$chave]);
        } else {
            $_SERVER[$chave] = $anterior;
        }
    }
});
