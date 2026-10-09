<?php

use App\Jobs\AcompanharMatriculaOnrJob;
use App\Models\CertidaoPedido;
use App\Models\ProvedorCusto;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function () {
    Queue::fake();
    Http::preventStrayRequests();
    config(['rpa.token' => 'test', 'rpa.onr.base_url' => 'http://rpa-onr:3000']);
    [$lote, $participante, $user] = montarLoteParticipante();
    $this->pedido = CertidaoPedido::create(['user_id' => $user, 'participante_id' => $participante,
        'alvo_tipo' => 'participante', 'alvo_documento' => '19131243000197',
        'tipo' => 'registradores_matricula', 'slug_obter' => 'ri/vm/conferir', 'estado' => 'vm_protocolando',
        'consulta_lote_id' => $lote, 'solicitado_em' => now(),
        'correlacao' => ['vm_escopo' => 'fixture', 'vm_fase' => 'envio', 'chave_idempotencia' => '00000000-0000-4000-8000-000000000001'],
        'alvo_contexto' => ['matricula' => '8991', 'cartorio' => '1', 'municipio' => 'Piraju', 'uf' => 'SP',
            'preco' => ['total' => 44.00, 'emolumento' => 23.08]]]);
});

it('reconcilia protocolo único do dia, registra emolumento uma vez e ativa etapa 2', function () {
    Http::fake(['rpa-onr:3000/onr/vm/listagem' => Http::response(['estado' => 'SUCESSO', 'pedidos' => [[
        'numero_pedido' => 'VM031239929', 'data' => now()->timezone('America/Sao_Paulo')->format('d/m/Y'),
        'cartorio' => '01º - PIRAJU - SP', 'matricula' => '8991', 'valor' => 'R$ 23,08',
    ]]])]);
    app()->call([new AcompanharMatriculaOnrJob($this->pedido->id), 'handle']);
    app()->call([new AcompanharMatriculaOnrJob($this->pedido->id), 'handle']);
    expect($this->pedido->refresh()->estado)->toBe('solicitada')
        ->and($this->pedido->correlacao['numero_pedido'])->toBe('VM031239929')
        ->and(ProvedorCusto::where('provedor', 'ridigital')->count())->toBe(1);
    Http::assertSentCount(1);
    Http::assertNotSent(fn ($r) => str_contains($r->url(), '/pedido') || str_contains($r->url(), 'infosimples'));
});

it('leitura transitória ou ausência não regride protocolo pago nem registra custo presumido', function (array $r) {
    $this->pedido->update(['estado' => 'solicitada', 'correlacao' => $this->pedido->correlacao + ['numero_pedido' => 'VM031239929']]);
    Http::fake(['rpa-onr:3000/onr/vm/listagem' => Http::response($r)]);
    app()->call([new AcompanharMatriculaOnrJob($this->pedido->id), 'handle']);
    expect($this->pedido->refresh()->estado)->toBe('solicitada')
        ->and($this->pedido->correlacao['numero_pedido'])->toBe('VM031239929')->and(ProvedorCusto::count())->toBe(0);
    Queue::assertPushed(AcompanharMatriculaOnrJob::class);
})->with([[['estado' => 'VAZIO', 'pedidos' => []]], [['estado' => 'FALHA', 'codigo' => 'SESSAO_EXPIRADA']]]);
