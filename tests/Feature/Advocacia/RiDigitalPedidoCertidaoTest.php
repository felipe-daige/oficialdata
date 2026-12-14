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
        'consultas.registradores.direta.certidao.somente_admin' => true,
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
function fakeCertidaoNo(string $estado = 'PROTOCOLADO', array $preparo = [], array $doDia = [], array $persistido = []): void
{
    Http::fake(function ($r) use ($estado, $preparo, $doDia, $persistido) {
        if (str_ends_with($r->url(), '/onr/certidao/estado')) {
            return Http::response($persistido + ['estado' => 'AMBIGUO', 'chave_idempotencia' => $r['chave_idempotencia'],
                'alvo' => ['uf' => 'MS', 'municipio' => 'DOURADOS', 'cartorio' => 1, 'matricula' => '19097'],
                'cns' => '062661', 'finalidade' => '2', 'emolumento_cotado' => 57.57, 'emolumento_debitado' => 57.57]);
        }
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

it('piloto administrativo impede emissão por cliente antes de criar intenção ou chamar o nó', function () {
    User::whereKey($this->user)->update(['is_admin' => false]);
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
    'portão do robô desligado' => [['pedido_permitido' => false]],
    'CNS ilegível' => [['cns' => '']],
]);

// Falta de crédito NOSSO não é defeito do pedido (Felipe, 10/12/2026): espera até 24 h (EsperaCaixaOnr).
// Com a espera desligada, a recusa antes do ato de antes.
it('saldo ou créditos abaixo do emolumento esperam o crédito, sem ato; com a espera desligada, recusam', function (array $preparo) {
    fakeCertidaoNo('PROTOCOLADO', $preparo);
    $r = app(CertidaoOnrPedidoService::class)->pedir($this->alvo);
    $pedido = CertidaoPedido::sole();
    expect($r->status)->toBe('sucesso')->and($r->raw['data'][0]['_aguardando_caixa'])->toBeTrue()
        ->and($pedido->estado)->toBe(CertidaoOnrPedidoService::PREPARANDO)
        ->and($pedido->correlacao['certidao_fase'])->toBe('aguardando_caixa')
        ->and(ProvedorCusto::count())->toBe(0);
    Http::assertNotSent(fn ($req) => str_ends_with($req->url(), '/onr/certidao/pedido'));

    $pedido->delete();
    config(['rpa.onr.espera_caixa_horas' => 0]);
    expect(app(CertidaoOnrPedidoService::class)->pedir($this->alvo)->status)->toBe('fatal')
        ->and(CertidaoPedido::sole()->correlacao['certidao_fase'])->toBe('recusado_sem_ato');
})->with([
    'saldo abaixo do emolumento' => [['saldo' => 38.01]],
    'créditos não cobrem' => [['credito_disponivel' => false]],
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

it('acompanhamento recupera só o protocolo da mesma intenção durável e ativa a conferência', function () {
    fakeCertidaoNo('AMBIGUO', [], [], ['estado' => 'PROTOCOLADO', 'protocolo' => 'P26101399999D']);
    app(CertidaoOnrPedidoService::class)->pedir($this->alvo);
    $pedido = CertidaoPedido::sole();
    CertidaoPedido::create(['user_id' => $this->user, 'alvo_tipo' => 'participante', 'participante_id' => $this->participante,
        'alvo_documento' => '19131243000197', 'tipo' => 'registradores_certidao', 'slug_obter' => 'ri/certidao/conferir',
        'estado' => CertidaoPedido::SOLICITADA, 'correlacao' => ['numero_pedido' => 'P26101300001D'], 'solicitado_em' => now()]);
    $this->travel(2)->minutes();
    (new AcompanharCertidaoOnrJob($pedido->id))->handle(app(CertidaoOnrPedidoService::class), app(App\Services\Consultas\Cartorio\ReconciliacaoCertidaoOnr::class));
    $pedido->refresh();
    expect($pedido->correlacao['numero_pedido'])->toBe('P26101399999D')
        ->and($pedido->estado)->toBe(CertidaoPedido::SOLICITADA)
        ->and((float) ProvedorCusto::where('provedor', 'ridigital')->sole()->custo_reais)->toBe(57.57);
});

it('listagem do mesmo dia não identifica imóvel e a reconciliação fica persistida para o sweep', function () {
    fakeCertidaoNo('AMBIGUO', [], ['P26101399998D', 'P26101399999D']);
    app(CertidaoOnrPedidoService::class)->pedir($this->alvo);
    $pedido = CertidaoPedido::sole();
    Queue::fake();
    $this->travel(2)->minutes();
    (new AcompanharCertidaoOnrJob($pedido->id))->handle(app(CertidaoOnrPedidoService::class), app(App\Services\Consultas\Cartorio\ReconciliacaoCertidaoOnr::class));
    expect($pedido->refresh()->correlacao['numero_pedido'] ?? null)->toBeNull();
    expect($pedido->correlacao['certidao_reconciliacoes'])->toBe(1)
        ->and($pedido->correlacao['certidao_reconciliar_em'])->not->toBeNull();
    Http::assertNotSent(fn ($r) => str_ends_with($r->url(), '/onr/certidao/do-dia'));
    $this->travel(2)->minutes();
    $this->artisan('certidoes:verificar-pedidos')->assertSuccessful();
    Queue::assertPushed(AcompanharCertidaoOnrJob::class);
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

it('replay de pedido existente continua legível depois de fechar o gate, sem outro ato', function () {
    fakeCertidaoNo();
    $service = app(CertidaoOnrPedidoService::class);
    $service->pedir($this->alvo);
    config(['consultas.registradores.direta.protocolo.certidao' => false]);
    expect($service->pedir($this->alvo)->status)->toBe('sucesso');
    Http::assertSentCount(2);
    expect(ProvedorCusto::count())->toBe(1);
});

it('limite cheio recusa antes do preparo sem criar intenção nem comprar fallback', function () {
    config(['consultas.registradores.direta.certidao.limite_pedidos' => 0]);
    expect(app(CertidaoOnrPedidoService::class)->pedir($this->alvo)->status)->toBe('fatal');
    expect(CertidaoPedido::count())->toBe(0);
    Http::assertNothingSent();
});

it('cutover de inteiro teor mantém emissão e conferência próprias mesmo sem liberação transitória', function () {
    config(['advocacia.fontes_publicas_liberadas' => [], 'rpa.token' => '', 'rpa.onr.base_url' => '']);
    $fonte = app(FonteRegistry::class)->get('registradores_certidao');
    $resolver = app(App\Services\Consultas\CaminhoDiretoResolver::class);
    expect($resolver->efetiva($fonte, [])->provider())->toBe('rpa_ridigital_certidao')
        ->and($resolver->conferenteDaEtapa2($fonte)->provider())->toBe('rpa_ridigital_certidao');
    Http::assertNothingSent();
});

it('reconciliação não adota protocolo com chave, imóvel, finalidade, cotação ou CNS diferentes', function (array $persistido) {
    fakeCertidaoNo('AMBIGUO', [], [], $persistido + ['estado' => 'PROTOCOLADO', 'protocolo' => 'P26101399999D']);
    app(CertidaoOnrPedidoService::class)->pedir($this->alvo);
    $pedido = CertidaoPedido::sole();
    $this->travel(2)->minutes();
    (new AcompanharCertidaoOnrJob($pedido->id))->handle(app(CertidaoOnrPedidoService::class), app(App\Services\Consultas\Cartorio\ReconciliacaoCertidaoOnr::class));
    expect($pedido->refresh()->correlacao['numero_pedido'] ?? null)->toBeNull()
        ->and(ProvedorCusto::count())->toBe(0);
})->with([
    'chave' => [['chave_idempotencia' => '00000000-0000-4000-8000-000000000000']],
    'imóvel' => [['alvo' => ['uf' => 'MS', 'municipio' => 'DOURADOS', 'cartorio' => 1, 'matricula' => '19098']]],
    'finalidade' => [['finalidade' => '4']],
    'cotação' => [['emolumento_cotado' => 1.00]],
    'CNS' => [['cns' => '123456']],
]);

it('protocolo de certidão já pertencente a outro pedido nunca é apropriado', function () {
    fakeCertidaoNo();
    $service = app(CertidaoOnrPedidoService::class);
    $service->pedir($this->alvo);
    $outro = CertidaoPedido::sole()->replicate();
    $outro->correlacao = ['certidao_escopo' => 'outro', 'chave_idempotencia' => (string) Illuminate\Support\Str::uuid()];
    $outro->save();
    expect(fn () => $service->confirmar($outro, 'P26101312345D', 57.57))->toThrow(LogicException::class);
    expect($outro->refresh()->correlacao['numero_pedido'] ?? null)->toBeNull()
        ->and(ProvedorCusto::count())->toBe(1);
});

it('CNM com dezesseis dígitos e zero inicial chega intacto ao robô', function () {
    $this->alvo['matricula'] = '0626610000019097';
    fakeCertidaoNo();
    expect(app(CertidaoOnrPedidoService::class)->pedir($this->alvo)->status)->toBe('sucesso');
    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/onr/certidao/pedido') && $r['matricula'] === '0626610000019097');
});
