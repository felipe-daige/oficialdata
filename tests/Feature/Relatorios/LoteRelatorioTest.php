<?php

use App\Jobs\ProcessarConsultaJob;
use App\Models\ConsultaLote;
use App\Models\RelatorioPedido;
use App\Models\User;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\FonteRegistry;
use App\Services\Relatorios\AlvoRelatorio;
use App\Services\Relatorios\LoteRelatorio;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

/* O lote a R$ 0 do relatório, com o motor de verdade e o job retido. */

beforeEach(function () {
    Http::preventStrayRequests();
    Bus::fake();
    $cat = Mockery::mock(CatalogoFontesAvulsas::class, [app(FonteRegistry::class)])->makePartial();
    $cat->shouldReceive('chavesDisponiveis')->andReturn(['registradores_matricula']);
    app()->instance(CatalogoFontesAvulsas::class, $cat);
});

function loteRelPedido(string $tipo = 'imovel'): array
{
    $user = User::factory()->create(['cnpj' => '11222333000181', 'empresa' => 'Escritório Teste']);
    $alvo = app(AlvoRelatorio::class)->resolver($user, '52998224725', 'PF', 'MARIA DA SILVA', 'Compra de imóvel da família.');
    $pedido = RelatorioPedido::create(['user_id' => $user->id, 'documento' => '52998224725', 'tipo_pessoa' => 'PF', 'tipo' => $tipo, 'ufs' => ['MS'],
        'finalidade' => 'Compra de imóvel da família.', 'status' => RelatorioPedido::STATUS_PROCESSANDO, 'etapa' => RelatorioPedido::ETAPA_IDENTIFICACAO,
        'etapa_iniciada_em' => now(), 'preco_cobrado' => 129, 'alvo_tipo' => $alvo['tipo'], 'alvo_id' => $alvo['id']]);

    return [$pedido, ['tipo' => $alvo['tipo'], 'id' => $alvo['id'], 'tipo_pessoa' => 'PF', 'documento' => '52998224725', 'uf' => 'MS', 'user_id' => $user->id,
        'imovel_matricula' => '555', 'imovel_cartorio' => '1', 'imovel_municipio' => 'Campo Grande', 'imovel_uf' => 'MS']];
}

it('abre o lote do relatório a R$ 0, registrado na etapa, com o job de preço zero', function () {
    [$pedido, $alvo] = loteRelPedido();

    $lote = app(LoteRelatorio::class)->abrir($pedido, $alvo, ['registradores_matricula'], RelatorioPedido::ETAPA_IDENTIFICACAO);

    expect($lote->origem)->toBe(ConsultaLote::ORIGEM_RELATORIO)->and($lote->tab_id)->toBe('relatorio-'.$pedido->id.'-'.RelatorioPedido::ETAPA_IDENTIFICACAO)
        ->and((float) $lote->creditos_cobrados)->toBe(0.0)->and($lote->fontes_selecionadas)->toBe(['registradores_matricula'])
        ->and($pedido->fresh()->lotes[RelatorioPedido::ETAPA_IDENTIFICACAO])->toBe([$lote->id]);
    Bus::assertBatched(function ($batch) use ($lote, $pedido) {
        $job = $batch->jobs->first();

        return $batch->jobs->count() === 1 && $job instanceof ProcessarConsultaJob
            && $batch->name === 'relatorio-'.$pedido->id.'-'.RelatorioPedido::ETAPA_IDENTIFICACAO.'-'.$lote->id
            && data_get($job, 'precosVenda') === ['registradores_matricula' => 0.0] && data_get($job, 'alvo.referencia_id') === null;
    });
});

it('no relatório de bens o job leva a referência do lote', function () {
    [$pedido, $alvo] = loteRelPedido('bens');

    $lote = app(LoteRelatorio::class)->abrir($pedido, $alvo, ['registradores_matricula'], 'principal');

    Bus::assertBatched(fn ($batch) => data_get($batch->jobs->first(), 'alvo.referencia_tipo') === 'consulta_lote'
        && data_get($batch->jobs->first(), 'alvo.referencia_id') === $lote->id);
});

it('a origem de cada pedido decide a fila do lote mesmo para a mesma conta', function () {
    [$pedido, $alvo] = loteRelPedido();
    $servico = app(LoteRelatorio::class);
    $tela = $servico->abrir($pedido, $alvo, ['registradores_matricula'], 'tela');
    $pedido->update(['composicao' => ['referencia_parceiro' => 'ficha-1']]);
    $api = $servico->abrir($pedido, $alvo, ['registradores_matricula'], 'api');

    Bus::assertBatched(fn ($batch) => $batch->jobs->first()->loteId === $tela->id && ($batch->queue() ?? 'default') === 'default');
    Bus::assertBatched(fn ($batch) => $batch->jobs->first()->loteId === $api->id && $batch->queue() === 'parceiro');
    expect($tela->filaParceiro())->toBeNull()->and($api->filaParceiro())->toBe('parceiro');
    app(App\Services\Consultas\FecharLoteService::class)->fechar($api->id);
    expect($api->fresh()->filaParceiro())->toBe('parceiro');
});
