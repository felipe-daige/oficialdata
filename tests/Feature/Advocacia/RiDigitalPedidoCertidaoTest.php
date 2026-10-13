<?php

use App\Jobs\AcompanharCertidaoOnrJob;
use App\Models\CertidaoPedido;
use App\Models\ProvedorCusto;
use App\Models\User;
use App\Notifications\PedidoProprioCertidaoAdmin;
use App\Services\Consultas\Cartorio\CertidaoOnrPedidoService;
use App\Services\Consultas\CertidaoPedidoService;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\RegistradoresCertidaoDiretaFonte;
use App\Services\Provedores\RegistroCustoProvedor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

/*
 * Pedido próprio da certidão de inteiro teor (F4) — docs/provedores/onr/pedido-proprio-certidao-plano.md.
 * Nenhum teste chama o robô de verdade nem gasta emolumento: o nó é sempre um Http::fake.
 */
uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    Queue::fake();
    Notification::fake();
    config(['rpa.token' => 'test', 'rpa.onr.base_url' => 'http://rpa-onr:3000',
        'consultas.registradores.direta.protocolo.certidao' => true,
        'consultas.registradores.direta.certidao.limite_pedidos' => 1]);
    [$this->lote, $this->participante, $this->user] = montarLoteParticipante();
    User::whereKey($this->user)->update(['is_admin' => true]);
    app(RegistroCustoProvedor::class)->contexto('consulta', $this->lote);
    $this->alvo = ['uf' => 'MS', 'municipio' => 'DOURADOS', 'cartorio' => '1', 'matricula' => '19097',
        'tipo_certidao' => 'Matricula - Inteiro Teor', 'finalidade' => '2', 'user_id' => $this->user,
        'referencia_tipo' => 'participante', 'referencia_id' => $this->participante, 'documento' => '19131243000197',
        'preco' => ['emolumento' => 57.57, 'total' => 72.56], 'prazo_minutos' => 240];
});

afterEach(fn () => app(RegistroCustoProvedor::class)->esquecerContexto());

/**
 * O nó inteiro num fake só: o 1º stub registrado ganha sempre (`Http::fake` empilha), então preparo,
 * ato e listagem do dia são decididos aqui, de uma vez.
 */
function fakeCertidaoNo(string $estado = 'PROTOCOLADO', array $preparo = [], array $doDia = []): void
{
    Http::fake(function ($r) use ($estado, $preparo, $doDia) {
        if (str_ends_with($r->url(), '/onr/certidao/do-dia')) {
            return Http::response(['estado' => 'SUCESSO', 'protocolos' => $doDia]);
        }
        if (str_ends_with($r->url(), '/onr/certidao/preparar')) {
            return Http::response($preparo + ['estado' => 'SUCESSO', 'pedido_permitido' => true, 'emolumento' => 57.57,
                'saldo' => 120.00, 'cns' => '062661', 'credito_disponivel' => true, 'finalidades' => ['1', '2', '3', '4', '5']]);
        }
        if (str_ends_with($r->url(), '/onr/certidao/pedido')) {
            $pedido = CertidaoPedido::sole();
            // A intenção já está gravada, com a fase de envio, antes do único HTTP que pode debitar.
            expect($pedido->correlacao['certidao_fase'])->toBe('envio')
                ->and($pedido->correlacao['chave_idempotencia'])->toBe($r['chave_idempotencia'])
                ->and($pedido->correlacao['certidao_cns'])->toBe('062661');

            return Http::response(['estado' => $estado, 'protocolo' => $estado === 'PROTOCOLADO' ? 'P26101312345D' : null,
                'emolumento_debitado' => $estado === 'PROTOCOLADO' ? 57.57 : null]);
        }

        return Http::response(['estado' => 'FALHA'], 500);
    });
}

it('portão fechado não cria intenção nem chama o nó', function () {
    config(['consultas.registradores.direta.protocolo.certidao' => false]);
    expect(app(CertidaoOnrPedidoService::class)->pedir($this->alvo)->status)->toBe('fatal');
    expect(CertidaoPedido::count())->toBe(0);
    Http::assertNothingSent();
});

it('protocolo: intenção antes do ato, custo e protocolo únicos no replay, equipe avisada', function () {
    fakeCertidaoNo();
    $s = app(CertidaoOnrPedidoService::class);
    $r = $s->pedir($this->alvo);
    expect($r->status)->toBe('sucesso')
        ->and($r->raw['data'][0]['numero_pedido'])->toBe('P26101312345D')
        ->and($s->pedir($this->alvo)->status)->toBe('sucesso');
    $pedido = CertidaoPedido::sole();
    expect($pedido->tipo)->toBe('registradores_certidao')
        ->and($pedido->correlacao['certidao_fase'])->toBe('confirmado')
        ->and($pedido->alvo_contexto['prazo_minutos'])->toBe(240)
        ->and((float) ProvedorCusto::where('provedor', 'ridigital')->sole()->custo_reais)->toBe(57.57);
    Http::assertSentCount(2);
    Notification::assertSentTimes(PedidoProprioCertidaoAdmin::class, 2);
    Queue::assertPushed(AcompanharCertidaoOnrJob::class);
});

it('cotação, saldo, crédito, CNS ou portão do robô divergentes recusam ANTES do ato', function (array $preparo) {
    fakeCertidaoNo('PROTOCOLADO', $preparo);
    expect(app(CertidaoOnrPedidoService::class)->pedir($this->alvo)->status)->toBe('fatal');
    $pedido = CertidaoPedido::sole();
    expect($pedido->estado)->toBe(CertidaoPedido::FALHOU)->and($pedido->correlacao['certidao_fase'])->toBe('recusado_sem_ato')
        ->and(ProvedorCusto::count())->toBe(0);
    Http::assertNotSent(fn ($req) => str_ends_with($req->url(), '/onr/certidao/pedido'));
    Notification::assertSentTimes(PedidoProprioCertidaoAdmin::class, 1);
})->with([
    'cotação divergente' => [['emolumento' => 60.00]],
    'saldo abaixo do emolumento' => [['saldo' => 38.01]],
    'créditos não cobrem' => [['credito_disponivel' => false]],
    'portão do robô desligado' => [['pedido_permitido' => false]],
    'CNS ilegível' => [['cns' => '']],
]);

it('recusa do robô antes do ato vira fatal sem custo', function () {
    fakeCertidaoNo('JA_EXISTE_NA_ORIGEM');
    expect(app(CertidaoOnrPedidoService::class)->pedir($this->alvo)->status)->toBe('fatal');
    expect(CertidaoPedido::sole()->correlacao['certidao_fase'])->toBe('recusado_sem_ato')->and(ProvedorCusto::count())->toBe(0);
});

it('ato ambíguo nunca é repetido e agenda o acompanhamento gratuito', function () {
    fakeCertidaoNo('AMBIGUO');
    $s = app(CertidaoOnrPedidoService::class);
    expect($s->pedir($this->alvo)->status)->toBe('retry')->and($s->pedir($this->alvo)->status)->toBe('retry');
    Http::assertSentCount(2); // um preparo e um ato; o replay não chama o nó
    expect(ProvedorCusto::count())->toBe(0);
    Queue::assertPushed(AcompanharCertidaoOnrJob::class);
    Notification::assertSentTimes(PedidoProprioCertidaoAdmin::class, 2);
});

it('acompanhamento adota o protocolo único e sem dono da listagem do dia, e ativa a conferência', function () {
    fakeCertidaoNo('AMBIGUO', [], ['P26101300001D', 'P26101399999D']);
    app(CertidaoOnrPedidoService::class)->pedir($this->alvo);
    $pedido = CertidaoPedido::sole();
    CertidaoPedido::create(['user_id' => $this->user, 'alvo_tipo' => 'participante', 'participante_id' => $this->participante,
        'alvo_documento' => '19131243000197', 'tipo' => 'registradores_certidao', 'slug_obter' => 'ri/certidao/conferir',
        'estado' => CertidaoPedido::SOLICITADA, 'correlacao' => ['numero_pedido' => 'P26101300001D'], 'solicitado_em' => now()]);
    (new AcompanharCertidaoOnrJob($pedido->id))->handle(app(CertidaoOnrPedidoService::class), app(App\Services\Consultas\Cartorio\ReconciliacaoCertidaoOnr::class));
    $pedido->refresh();
    expect($pedido->correlacao['numero_pedido'])->toBe('P26101399999D')
        ->and($pedido->estado)->toBe(CertidaoPedido::SOLICITADA)
        ->and((float) ProvedorCusto::where('provedor', 'ridigital')->sole()->custo_reais)->toBe(57.57);
});

it('acompanhamento com dois candidatos sem dono não adota ninguém e reagenda', function () {
    fakeCertidaoNo('AMBIGUO', [], ['P26101399998D', 'P26101399999D']);
    app(CertidaoOnrPedidoService::class)->pedir($this->alvo);
    $pedido = CertidaoPedido::sole();
    Queue::fake();
    (new AcompanharCertidaoOnrJob($pedido->id))->handle(app(CertidaoOnrPedidoService::class), app(App\Services\Consultas\Cartorio\ReconciliacaoCertidaoOnr::class));
    expect($pedido->refresh()->correlacao['numero_pedido'] ?? null)->toBeNull();
    Queue::assertPushed(AcompanharCertidaoOnrJob::class, fn ($job) => $job->tentativa === 1);
});

it('motor adota a intenção existente sem criar pedido nem custo de novo', function () {
    fakeCertidaoNo();
    $r = app(CertidaoOnrPedidoService::class)->pedir($this->alvo);
    $fonte = app(FonteRegistry::class)->get('registradores_certidao_direta');
    $p = app(CertidaoPedidoService::class)->criar($fonte, [], $r->raw['data'][0], $this->user,
        'participante', $this->participante, '19131243000197', $this->lote, 72.56);
    expect($p->estado)->toBe('solicitada')->and($p->tipo)->toBe('registradores_certidao')
        ->and(CertidaoPedido::count())->toBe(1)->and(ProvedorCusto::count())->toBe(1);
});

it('protocoloPronto exige a liberação da conferência E a chave do protocolo', function () {
    $fonte = app(FonteRegistry::class)->get('registradores_certidao_direta');
    config(['advocacia.fontes_publicas_liberadas' => ['registradores_certidao_direta']]);
    expect($fonte->protocoloPronto())->toBeTrue();
    config(['consultas.registradores.direta.protocolo.certidao' => false]);
    expect($fonte->protocoloPronto())->toBeFalse();
    config(['consultas.registradores.direta.protocolo.certidao' => true, 'advocacia.fontes_publicas_liberadas' => []]);
    expect($fonte->protocoloPronto())->toBeFalse();
});

it('finalidade do portal: 1 e 2 iguais, titular (3) vira 4, padrão 2', function () {
    expect(RegistradoresCertidaoDiretaFonte::finalidadeCertidao(['imovel_finalidade' => 1]))->toBe('1')
        ->and(RegistradoresCertidaoDiretaFonte::finalidadeCertidao(['imovel_finalidade' => 3]))->toBe('4')
        ->and(RegistradoresCertidaoDiretaFonte::finalidadeCertidao([]))->toBe('2')
        ->and(RegistradoresCertidaoDiretaFonte::finalidadeCertidao(['imovel_finalidade' => 9]))->toBe('2');
});

it('limite vigiado conta pedidos próprios e não tira do caminho próprio quem já tem intenção', function () {
    $alvoDoMotor = ['user_id' => $this->user, 'referencia_tipo' => 'participante', 'referencia_id' => $this->participante];
    $escopo = CertidaoOnrPedidoService::escopoDe(['uf' => 'MS', 'municipio' => 'DOURADOS', 'cartorio' => '1', 'matricula' => '19097',
        'finalidade' => '2'] + $alvoDoMotor, $this->lote);
    expect(CertidaoOnrPedidoService::pedidosProprios())->toBe(0);
    CertidaoPedido::create(['user_id' => $this->user, 'alvo_tipo' => 'participante', 'participante_id' => $this->participante,
        'alvo_documento' => '19131243000197', 'tipo' => 'registradores_certidao', 'slug_obter' => 'ri/certidao/conferir',
        'estado' => CertidaoOnrPedidoService::PREPARANDO, 'correlacao' => ['certidao_escopo' => $escopo], 'solicitado_em' => now()]);
    expect(CertidaoOnrPedidoService::pedidosProprios())->toBe(1)
        ->and(CertidaoOnrPedidoService::intencaoDe($escopo))->not->toBeNull()
        ->and(CertidaoOnrPedidoService::intencaoDe(CertidaoOnrPedidoService::escopoDe(['matricula' => '1'] + $alvoDoMotor, $this->lote)))->toBeNull();
});
