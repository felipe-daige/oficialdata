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

/**
 * Recusa SEM ato (2026-10-15, José/Barra do Garças): o nó prova que não houve pedido (formulário de
 * volta + lista vazia + saldo intacto) e diz o motivo. Captcha recusado = outro token e outra chave,
 * uma vez; recusa da origem = falha com o motivo real, nunca "o cartório não respondeu a tempo".
 */
function fakeVmRecusa(array $respostasPedido, array &$chaves): void
{
    Http::fake(function ($r) use (&$respostasPedido, &$chaves) {
        if (str_ends_with($r->url(), '/preparar')) {
            return Http::response(['estado' => 'SUCESSO', 'pedido_permitido' => true, 'emolumento' => 23.08, 'saldo' => 47.46, 'captcha' => 'sitekey', 'url' => 'https://ridigital.org.br/x']);
        }
        $chaves[] = [$r['chave_idempotencia'], $r['captcha_token']];

        return Http::response(array_shift($respostasPedido));
    });
}

it('captcha recusado sem ato tenta de novo uma vez, com outro token e outra chave', function () {
    // Troca de resolvedor entre tentativas: em 2026-10-15 o ONR recusou 4 tokens seguidos do capsolver.
    $m = $this->mock(App\Services\Captcha\RecaptchaV2Cascata::class);
    $m->shouldReceive('resolver')->once()->withArgs(fn ($k, $u, $solvers = null) => $solvers === ['twocaptcha'])->andReturn('tok-1');
    $m->shouldReceive('resolver')->once()->withArgs(fn ($k, $u, $solvers = null) => $solvers === ['capsolver'])->andReturn('tok-2');
    $chaves = [];
    fakeVmRecusa([['estado' => 'CAPTCHA_RECUSADO', 'mensagem' => 'Confirme que você não é um robô.'],
        ['estado' => 'PROTOCOLADO', 'protocolo' => 'VM031239929', 'emolumento_debitado' => 23.08]], $chaves);

    expect(app(MatriculaOnrPedidoService::class)->pedir($this->alvo)->status)->toBe('sucesso');
    expect($chaves)->toHaveCount(2)
        ->and($chaves[0][0])->not->toBe($chaves[1][0])
        ->and([$chaves[0][1], $chaves[1][1]])->toBe(['tok-1', 'tok-2'])
        ->and(CertidaoPedido::sole()->correlacao['chave_idempotencia'])->toBe($chaves[1][0]);
});

it('captcha recusado duas vezes desiste sem ato e diz que nada foi cobrado', function () {
    $this->mock(App\Services\Captcha\RecaptchaV2Cascata::class)->shouldReceive('resolver')->twice()->andReturn('tok-1', 'tok-2');
    $chaves = [];
    fakeVmRecusa([['estado' => 'CAPTCHA_RECUSADO'], ['estado' => 'NAO_PROTOCOLADO']], $chaves);

    $r = app(MatriculaOnrPedidoService::class)->pedir($this->alvo);
    expect($r->status)->toBe('fatal')->and($chaves)->toHaveCount(2)
        ->and(CertidaoPedido::sole()->estado)->toBe(CertidaoPedido::FALHOU)
        ->and(ProvedorCusto::where('provedor', 'ridigital')->count())->toBe(0);
});

/**
 * Solver que desiste ANTES do envio (lote 974, 2026-10-16: 2Captcha "estado desconhecido") não é
 * recusa do ONR — nenhum ato saiu, então o outro solver ganha a vez na mesma tentativa.
 */
it('solver que desiste antes do envio passa a vez ao outro, sem ato duplicado', function () {
    $m = $this->mock(App\Services\Captcha\RecaptchaV2Cascata::class);
    $m->shouldReceive('resolver')->once()->withArgs(fn ($k, $u, $solvers = null) => $solvers === ['twocaptcha'])->andReturnNull();
    $m->shouldReceive('resolver')->once()->withArgs(fn ($k, $u, $solvers = null) => $solvers === ['capsolver'])->andReturn('tok-2');
    $chaves = [];
    fakeVmRecusa([['estado' => 'PROTOCOLADO', 'protocolo' => 'VM031239929', 'emolumento_debitado' => 23.08]], $chaves);

    expect(app(MatriculaOnrPedidoService::class)->pedir($this->alvo)->status)->toBe('sucesso');
    expect($chaves)->toHaveCount(1)->and($chaves[0][1])->toBe('tok-2');
});

it('os dois solvers desistindo recusa sem ato e sem chamar o pedido', function () {
    $this->mock(App\Services\Captcha\RecaptchaV2Cascata::class)->shouldReceive('resolver')->twice()->andReturnNull();
    $chaves = [];
    fakeVmRecusa([], $chaves);

    $r = app(MatriculaOnrPedidoService::class)->pedir($this->alvo);
    expect($r->status)->toBe('fatal')->and($chaves)->toHaveCount(0)
        ->and(CertidaoPedido::sole()->estado)->toBe(CertidaoPedido::FALHOU)
        ->and(ProvedorCusto::where('provedor', 'ridigital')->count())->toBe(0);
});

it('recusa da origem devolve o motivo real e não tenta de novo', function () {
    $this->mock(App\Services\Captcha\RecaptchaV2Cascata::class)->shouldReceive('resolver')->once()->andReturn('tok-1');
    $chaves = [];
    fakeVmRecusa([['estado' => 'RECUSADO_ORIGEM', 'mensagem' => 'Matrícula não disponível para visualização.']], $chaves);

    $r = app(MatriculaOnrPedidoService::class)->pedir($this->alvo);
    expect($r->status)->toBe('fatal')
        ->and(CertidaoPedido::sole()->erro)->toContain('Matrícula não disponível para visualização.')
        ->and($chaves)->toHaveCount(1);
});
