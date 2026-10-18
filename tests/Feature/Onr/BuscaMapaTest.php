<?php

use App\Models\FonteChamada;
use App\Models\FonteSaudeEvento;
use App\Models\IntegracaoStatus;
use App\Models\ProvedorCusto;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Onr\Mapa\BuscaMapa;
use App\Services\Consultas\Onr\Mapa\FalhaMapa;
use App\Services\Consultas\ProviderResolver;
use App\Services\Consultas\Saude\FonteSaudeService;
use App\Services\Provedores\RegistroCustoProvedor;
use Database\Seeders\IntegracaoStatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['onr_mapa.ativo' => true, 'onr_mapa.por_pagina' => 2, 'egresso.sobrepor' => 'onr_mapa=direto',
        'egresso.contador.ativo' => false, 'consultas.saude.ativo' => true]);
    Cache::flush();
    Notification::fake();
    Queue::fake();
    Http::preventStrayRequests();
    (new IntegracaoStatusSeeder)->semearTecnicas();
    $this->entradaMapa = ['modo' => 'ponto', 'camadas' => ['rib'], 'latitude' => -22.9, 'longitude' => -47.06];
    Http::fake(['https://mapa.onr.org.br/' => Http::response("const sTokenArcGis = 'visitante-ficticio-1234567890';")]);
});

function onrPaginaFicticia(array $ids = [], bool $truncada = false): array
{
    return ['features' => array_map(fn ($id) => ['attributes' => ['objectid' => $id, 'nivel_acesso' => 1,
        'matricula' => '00123'], 'geometry' => ['rings' => [[[-47.07, -22.91], [-47.05, -22.91],
            [-47.05, -22.89], [-47.07, -22.89], [-47.07, -22.91]]]]], $ids),
        'spatialReference' => ['wkid' => 4326], 'exceededTransferLimit' => $truncada];
}

it('mantém catálogo comercial e identidade técnica separados por provider', function () {
    $registry = app(FonteRegistry::class);
    $semTecnicas = new FonteRegistry(array_values($registry->todas()));
    expect(array_keys($registry->todas()))->toBe(array_keys($semTecnicas->todas()))
        ->and($registry->get('onr_mapa_rib'))->toBeNull()
        ->and($registry->chavePorSlug('mapa/rib', 'onr_mapa'))->toBe('onr_mapa_rib')
        ->and($registry->chavePorSlug('mapa/rib', 'infosimples'))->toBeNull()
        ->and($registry->get('onr_mapa_registro')->provider())->toBe('infosimples');
});

it('gate fechado bloqueia tráfego e não aparece operacional', function () {
    config(['onr_mapa.ativo' => false]);
    $linhas = IntegracaoStatus::aplicarPausaPorEnv(IntegracaoStatus::where('chave', 'like', 'onr_mapa_%')->get());
    expect($linhas)->toHaveCount(8)->and($linhas->every(fn ($l) => $l->status === 'manutencao'))->toBeTrue();
    expect(fn () => app(BuscaMapa::class)->buscar($this->entradaMapa, 1, 1))->toThrow(FalhaMapa::class, 'integracao_desativada');
    Http::assertNothingSent();
});

it('consulta sem alvo PF PJ retorna ocorrência sem emitir documento ou debitar', function () {
    $contexto = app(RegistroCustoProvedor::class);
    $contexto->contexto('outra_feature', 987);
    $contexto->fonte('outra_fonte');
    Http::fake(['*/FeatureServer/0/query' => Http::response(onrPaginaFicticia([1]))]);
    $r = app(BuscaMapa::class)->buscar($this->entradaMapa, 1, 2);
    expect($r['status'])->toBe('concluida')->and($r['ocorrencias'][0]['relacao_espacial'])->toBe('perimetro_contem_ponto')
        ->and($r['custo_externo_reais'])->toBe(0)->and($r['emitido_documento'])->toBeFalse();
    $this->assertDatabaseHas('fonte_chamadas', ['provedor' => 'onr_mapa', 'fonte_chave' => 'onr_mapa_rib',
        'origem' => 'mapa_imoveis', 'consulta_lote_id' => null]);
    expect(ProvedorCusto::count())->toBe(0)->and($contexto->origemAtual())->toBe('outra_feature')
        ->and($contexto->fonteAtual())->toBe('outra_fonte');
    $contexto->esquecerContexto();
    Queue::assertNothingPushed();
    Notification::assertNothingSent();
});

it('continuação deduplica origem mutável e replay não repete rede nem métricas', function () {
    Http::fake(['*/FeatureServer/0/query' => Http::sequence()->push(onrPaginaFicticia([1, 2], true))->push(onrPaginaFicticia([2, 3]))]);
    $busca = app(BuscaMapa::class);
    $primeira = $busca->buscar($this->entradaMapa, 1, 2);
    expect($primeira['status'])->toBe('parcial')->and($primeira['completa'])->toBeFalse();
    $cursor = $primeira['continuacoes']['rib'];
    $segunda = $busca->continuar($cursor, 1, 2);
    expect(array_column($segunda['ocorrencias'], 'id'))->toBe(['rib:3'])
        ->and($segunda['ocorrencias_carregadas'])->toBe(3)->and($segunda['status'])->toBe('concluida')
        ->and($segunda['consulta_id'])->toBe($primeira['consulta_id'])
        ->and($busca->continuar($cursor, 1, 2))->toBe($segunda);
    Http::assertSentCount(3);
    expect(FonteChamada::where('provedor', 'onr_mapa')->count())->toBe(2);
});

it('cursor recusa outra conta, ator, adulteração, expiração ou contrato alterado', function (string $cenario) {
    Http::fake(['*/FeatureServer/0/query' => Http::response(onrPaginaFicticia([1, 2], true))]);
    $busca = app(BuscaMapa::class);
    $cursor = $busca->buscar($this->entradaMapa, 1, 2)['continuacoes']['rib'];
    if ($cenario === 'expirado') {
        $this->travel(11)->minutes();
    } elseif ($cenario === 'contrato') {
        config(['onr_mapa.por_pagina' => 3]);
    } elseif ($cenario === 'adulterado') {
        $cursor = str_repeat('x', 64);
    }
    expect(fn () => $busca->continuar($cursor, $cenario === 'conta' ? 3 : 1, $cenario === 'ator' ? 4 : 2))
        ->toThrow(ValidationException::class);
    Http::assertSentCount(2);
})->with(['conta', 'ator', 'adulterado', 'expirado', 'contrato']);

it('continuação preserva erro de outra camada e consulta continua parcial', function () {
    $this->entradaMapa['camadas'] = ['rib', 'transferencias'];
    Http::fake(['*/imoveis_georreferenciamento/FeatureServer/0/query' => Http::sequence()->push(onrPaginaFicticia([1, 2], true))->push(onrPaginaFicticia([3])),
        '*/layer_transacoes_6965161_1754671667/FeatureServer/0/query' => Http::response('', 503)]);
    $busca = app(BuscaMapa::class);
    $p1 = $busca->buscar($this->entradaMapa, 1, 2);
    $p2 = $busca->continuar($p1['continuacoes']['rib'], 1, 2);
    expect($p2['status'])->toBe('parcial')->and($p2['camadas_com_erro'])->toBe(['transferencias'])
        ->and($p2['camadas_solicitadas'])->toBe(['rib', 'transferencias']);
});

it('limite de ocorrências é compartilhado entre camadas e ramificações de cursor', function () {
    config(['onr_mapa.max_ocorrencias' => 5]);
    $this->entradaMapa['camadas'] = ['rib', 'transferencias'];
    Http::fake(['*/imoveis_georreferenciamento/FeatureServer/0/query' => Http::sequence()->push(onrPaginaFicticia([1, 2], true))->push(onrPaginaFicticia([3], true)),
        '*/layer_transacoes_6965161_1754671667/FeatureServer/0/query' => Http::response(onrPaginaFicticia([1, 2], true))]);
    $busca = app(BuscaMapa::class);
    $p1 = $busca->buscar($this->entradaMapa, 1, 2);
    $p2 = $busca->continuar($p1['continuacoes']['rib'], 1, 2);
    $p3 = $busca->continuar($p1['continuacoes']['transferencias'], 1, 2);
    expect($p2['ocorrencias_carregadas'])->toBe(5)->and($p3['status'])->toBe('parcial')
        ->and($p3['estados']['transferencias']['motivo'])->toBe('limite_consulta');
    Http::assertSentCount(4);
    Http::assertSent(fn ($req) => $req->method() === 'POST' && $req['resultOffset'] === 2 && $req['resultRecordCount'] === 1);
});

it('página vazia truncada não vira ausência nem gera loop de continuação', function () {
    Http::fake(['*/FeatureServer/0/query' => Http::response(onrPaginaFicticia([], true))]);
    $r = app(BuscaMapa::class)->buscar($this->entradaMapa, 1, 2);
    expect($r['status'])->toBe('parcial')->and($r['continuacoes'])->toBe([])->and($r['truncada'])->toBeTrue();
});

it('última página composta só por duplicatas não apaga resultado anterior', function () {
    Http::fake(['*/FeatureServer/0/query' => Http::sequence()->push(onrPaginaFicticia([1, 2], true))->push(onrPaginaFicticia([1, 2]))]);
    $busca = app(BuscaMapa::class);
    $p1 = $busca->buscar($this->entradaMapa, 1, 2);
    $p2 = $busca->continuar($p1['continuacoes']['rib'], 1, 2);
    expect($p2['status'])->toBe('concluida')->and($p2['ocorrencias'])->toBe([])->and($p2['ocorrencias_carregadas'])->toBe(2);
});

it('consulta repetida não produz alvos independentes e falha técnica alimenta saúde', function () {
    Http::fake(['*/FeatureServer/0/query' => Http::response('', 503)]);
    $provider = app(ProviderResolver::class)->resolver('onr_mapa');
    foreach ([0, 2, 4] as $offset) {
        $provider->consultar('mapa/rib', ['entrada' => $this->entradaMapa, 'offset' => $offset]);
    }
    expect(FonteSaudeEvento::where('chave', 'onr_mapa_rib')->where('tipo', FonteSaudeEvento::TIPO_FALHA)->distinct()->count('alvo_hash'))->toBe(1);
    $this->entradaMapa['latitude'] = -22.8;
    $provider->consultar('mapa/rib', ['entrada' => $this->entradaMapa]);
    $this->entradaMapa['latitude'] = -22.7;
    $provider->consultar('mapa/rib', ['entrada' => $this->entradaMapa]);
    expect(IntegracaoStatus::where('chave', 'onr_mapa_rib')->value('status'))->toBe('fora');
});

it('saúde e cooldown impedem rede antes da chamada', function (string $cenario) {
    if ($cenario === 'sem_linha') {
        IntegracaoStatus::where('chave', 'onr_mapa_rib')->delete();
        FonteSaudeService::esquecerMemo();
    } else {
        IntegracaoStatus::where('chave', 'onr_mapa_rib')->first()->update(['status' => 'fora', 'origem' => 'manual']);
    }
    $r = app(BuscaMapa::class)->buscar($this->entradaMapa, 1, 2);
    expect($r['status'])->toBe('parcial')->and($r['ocorrencias'])->toBe([]);
    Http::assertNothingSent();
})->with(['sem_linha', 'fora']);

it('vazio válido reabre saúde enquanto recusa de acesso permanece neutra', function (bool $vazio) {
    IntegracaoStatus::where('chave', 'onr_mapa_rib')->first()->update(['status' => 'fora', 'origem' => 'auto']);
    Http::fake(['*/FeatureServer/0/query' => Http::response($vazio ? onrPaginaFicticia() : ['error' => ['code' => 403]])]);
    app(ProviderResolver::class)->resolver('onr_mapa')->consultar('mapa/rib', ['entrada' => $this->entradaMapa]);
    expect(IntegracaoStatus::where('chave', 'onr_mapa_rib')->value('status'))->toBe($vazio ? 'operacional' : 'fora');
})->with([true, false]);

it('hash técnico não perde letras ao deduplicar alvos de saúde', function () {
    $saude = app(FonteSaudeService::class);
    foreach (['a', 'b', 'c'] as $letra) {
        $saude->registrar('onr_mapa_rib', new \App\Services\Consultas\Dto\RespostaProvider('retry', 503, [], billable: false),
            'tecnico:'.str_repeat($letra, 63).'1');
    }
    expect(FonteSaudeEvento::where('chave', 'onr_mapa_rib')->where('tipo', FonteSaudeEvento::TIPO_FALHA)->distinct()->count('alvo_hash'))->toBe(3)
        ->and(IntegracaoStatus::where('chave', 'onr_mapa_rib')->value('status'))->toBe('fora');
});

it('cooldown espacial recusa repetição sem consumir rede', function () {
    $saude = app(FonteSaudeService::class);
    $id = app(\App\Services\Consultas\Providers\OnrMapaProvider::class)->identidadeObservacao('mapa/rib', ['entrada' => $this->entradaMapa]);
    $saude->registrar('onr_mapa_rib', new \App\Services\Consultas\Dto\RespostaProvider('retry', 503, [], billable: false), $id);
    $r = app(BuscaMapa::class)->buscar($this->entradaMapa, 1, 2);
    expect($r['estados']['rib']['motivo'])->toBe('origem_em_pausa');
    Http::assertNothingSent();
});
