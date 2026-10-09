<?php

use App\Models\CertidaoPedido;
use App\Models\ProvedorCusto;
use App\Services\Consultas\Cartorio\MatriculaOnrPedidoService;
use App\Services\Consultas\CertidaoPedidoService;
use App\Services\Consultas\FonteRegistry;
use App\Services\Provedores\RegistroCustoProvedor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    Queue::fake();
    config(['rpa.token' => 'test', 'rpa.onr.base_url' => 'http://rpa-onr:3000',
        'consultas.registradores.direta.protocolo.matricula' => true]);
    [$this->lote, $this->participante, $this->user] = montarLoteParticipante();
    app(RegistroCustoProvedor::class)->contexto('consulta', $this->lote);
    $this->alvo = ['uf' => 'SP', 'municipio' => 'Piraju', 'cartorio' => '1', 'matricula' => '8991',
        'finalidade' => '2', 'user_id' => $this->user, 'referencia_tipo' => 'participante',
        'referencia_id' => $this->participante, 'documento' => '19131243000197',
        'preco' => ['emolumento' => 23.08, 'total' => 44.00]];
});

afterEach(fn () => app(RegistroCustoProvedor::class)->esquecerContexto());

function fakeVmPedidoPago(string $estado = 'PROTOCOLADO'): void
{
    Http::fake(function ($r) use ($estado) {
        if (str_ends_with($r->url(), '/preparar')) {
            return Http::response(['estado' => 'SUCESSO', 'pedido_permitido' => true, 'emolumento' => 23.08, 'saldo' => 47.46, 'captcha' => null]);
        }
        $pedido = CertidaoPedido::sole();
        expect($pedido->correlacao['vm_fase'])->toBe('envio')->and($pedido->correlacao['chave_idempotencia'])->toBe($r['chave_idempotencia']);

        return Http::response(['estado' => $estado, 'protocolo' => $estado === 'PROTOCOLADO' ? 'VM031239929' : null,
            'emolumento_debitado' => $estado === 'PROTOCOLADO' ? 23.08 : null]);
    });
}

it('grava intenção antes do ato e mantém protocolo e ledger únicos no replay', function () {
    fakeVmPedidoPago();
    $s = app(MatriculaOnrPedidoService::class);
    expect($s->pedir($this->alvo)->status)->toBe('sucesso');
    expect($s->pedir($this->alvo)->status)->toBe('sucesso');
    expect(CertidaoPedido::count())->toBe(1)->and(ProvedorCusto::where('provedor', 'ridigital')->count())->toBe(1);
    Http::assertSentCount(2);
});

it('portão fechado não cria intenção, chama nó ou solver', function () {
    config(['consultas.registradores.direta.protocolo.matricula' => false]);
    expect(app(MatriculaOnrPedidoService::class)->pedir($this->alvo)->status)->toBe('fatal');
    expect(CertidaoPedido::count())->toBe(0);
    Http::assertNothingSent();
});

it('timeout ou estado ambíguo nunca repete o pedido e agenda reconciliação gratuita', function () {
    fakeVmPedidoPago('AMBIGUO');
    $s = app(MatriculaOnrPedidoService::class);
    expect($s->pedir($this->alvo)->status)->toBe('retry')->and($s->pedir($this->alvo)->status)->toBe('retry');
    Http::assertSentCount(2);
    expect(ProvedorCusto::count())->toBe(0);
    Queue::assertPushed(App\Jobs\AcompanharMatriculaOnrJob::class);
});

it('motor adota a intenção existente sem criar pedido ou custo novamente', function () {
    fakeVmPedidoPago();
    $r = app(MatriculaOnrPedidoService::class)->pedir($this->alvo);
    $fonte = app(FonteRegistry::class)->get('registradores_matricula_direta');
    $p = app(CertidaoPedidoService::class)->criar($fonte, [], $r->raw['data'][0], $this->user,
        'participante', $this->participante, '19131243000197', $this->lote, 44.00);
    expect($p->estado)->toBe('solicitada')->and($p->tipo)->toBe('registradores_matricula')
        ->and(CertidaoPedido::count())->toBe(1)->and(ProvedorCusto::count())->toBe(1);
});
