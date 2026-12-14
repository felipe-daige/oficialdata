<?php

use App\Jobs\AndarCadeiaDominialJob;
use App\Jobs\AvisarPortaAdminJob;
use App\Jobs\QuitarCadeiaDominialJob;
use App\Models\CertidaoPedido;
use App\Models\ProvedorCusto;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Notifications\CadeiaDominialOrcamentoNotification;
use App\Services\Consultas\Cartorio\CadeiaDominialRobo;
use App\Services\Consultas\Cartorio\OrcamentoCadeiaDominial;
use App\Services\Rpa\AutorizacaoAtoPago;
use App\Services\Rpa\RpaClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    Queue::fake();
    Notification::fake();
    config(['consultas.registradores.cadeia_dominial.habilitado' => true]);
    $this->rpa = Mockery::mock(RpaClient::class);
    app()->instance(RpaClient::class, $this->rpa);
    $this->aut = Mockery::mock(AutorizacaoAtoPago::class);
    $this->aut->shouldReceive('autorizar')->andReturn(true)->byDefault();
    app()->instance(AutorizacaoAtoPago::class, $this->aut);
});

function quitarDono(): User
{
    $u = User::factory()->create(['credits' => 500, 'cnpj' => '19131243000197', 'cpf' => null]);
    SaldoTransacao::create(['user_id' => $u->id, 'type' => 'purchase', 'amount' => 500, 'balance_after' => 500]);

    return $u;
}

function quitarPedido(User $u, string $ate = 'aprovado'): CertidaoPedido
{
    $s = app(OrcamentoCadeiaDominial::class);
    $p = $s->solicitar($u, ['imovel_uf' => 'SP', 'imovel_municipio' => 'Taquaritinga', 'imovel_cartorio' => 1, 'imovel_matricula' => '1000']);
    $s->registrarProtocolo($p, 'P26110644881D');
    if ($ate === 'protocolado') {
        return $p->fresh();
    }
    $s->registrarOrcamento($p, 153.96, now());
    if ($ate === 'orcado') {
        return $p->fresh();
    }
    $s->aprovar($p->fresh(), $u, $p->fresh()->correlacao['orcamento']['versao']);

    return $p->fresh();
}

function estornos(CertidaoPedido $p): int
{
    return SaldoTransacao::where('source_type', CertidaoPedido::class)->where('source_id', $p->id)->where('type', 'consulta_refund')->count();
}

it('pedido R$ 0: autoriza com máximo 0 e grava o protocolo', function () {
    $u = quitarDono();
    $p = app(OrcamentoCadeiaDominial::class)->solicitar($u, ['imovel_uf' => 'SP', 'imovel_municipio' => 'Taquaritinga', 'imovel_cartorio' => 1, 'imovel_matricula' => '1000']);
    Queue::assertPushed(AndarCadeiaDominialJob::class, fn ($j) => $j->acao === 'pedir');
    $this->aut->shouldReceive('autorizar')->once()->with('cadeia-pedido', $p->correlacao['chave_pedido'], $p->consulta_lote_id, 0.0)->andReturn(true);
    $this->rpa->shouldReceive('riCadeiaPedido')->once()->andReturn(['estado' => 'PROTOCOLADO', 'protocolo' => 'P26110644881D']);
    app(CadeiaDominialRobo::class)->pedir($p);
    expect($p->fresh()->correlacao['numero_pedido'])->toBe('P26110644881D');
});

it('ORCADO grava valor e avisa uma vez; o carrinho não é reaberto para pedido já orçado', function () {
    $u = quitarDono();
    $p = quitarPedido($u, 'protocolado');
    $this->rpa->shouldReceive('riCadeiaCarrinho')->once()->andReturn(['estado' => 'ORCADO', 'valor' => 153.96, 'orcado_em' => now()->toIso8601String()]);
    $robo = app(CadeiaDominialRobo::class);
    $robo->conferirCarrinho($p);
    $robo->conferirCarrinho($p->fresh());
    $robo->avisar($p->fresh(), 'orcado');

    expect($p->fresh()->estado)->toBe('aguarda_aprovacao')->and($p->fresh()->correlacao['orcamento']['emolumento'])->toBe(153.96);
    Notification::assertSentToTimes($u, CadeiaDominialOrcamentoNotification::class, 1);
});

it('lembrete único 24 h antes do prazo e vencido expira', function () {
    $u = quitarDono();
    $p = quitarPedido($u, 'orcado');
    $c = $p->correlacao;
    $c['orcamento']['vence_em'] = now()->addHours(5)->toIso8601String();
    $p->update(['correlacao' => $c]);
    $this->artisan('onr:conferir-orcamentos')->assertSuccessful();
    $this->artisan('onr:conferir-orcamentos')->assertSuccessful();
    Notification::assertSentToTimes($u, CadeiaDominialOrcamentoNotification::class, 1);

    $c['orcamento']['vence_em'] = now()->subMinute()->toIso8601String();
    $p->update(['correlacao' => $c]);
    $this->artisan('onr:conferir-orcamentos')->assertSuccessful();
    expect($p->fresh()->estado)->toBe('cancelado');
});

it('QUITADO: solicitada, custo ridigital do emolumento e conferência agendada', function () {
    $u = quitarDono();
    $p = quitarPedido($u);
    Queue::assertPushed(QuitarCadeiaDominialJob::class, 1);
    $this->aut->shouldReceive('autorizar')->once()->with('cadeia-quitar', $p->correlacao['chave_quitar'], $p->consulta_lote_id, 153.96)->andReturn(true);
    $this->rpa->shouldReceive('riCadeiaQuitar')->once()->andReturn(['estado' => 'QUITADO', 'creditos_antes' => 500, 'creditos_depois' => 346.04]);
    app(CadeiaDominialRobo::class)->quitar($p);

    $p->refresh();
    expect($p->estado)->toBe(CertidaoPedido::SOLICITADA)
        ->and($p->proxima_verificacao_em)->not->toBeNull()
        ->and(ProvedorCusto::where('provedor', 'ridigital')->where('fonte_chave', 'registradores_cadeia_dominial')->sum('custo_reais'))->toEqual(153.96)
        ->and(estornos($p))->toBe(0);
});

it('RECUSADO_SEM_ATO devolve uma vez, e nada repete', function () {
    $u = quitarDono();
    $p = quitarPedido($u);
    $this->rpa->shouldReceive('riCadeiaQuitar')->once()->andReturn(['estado' => 'RECUSADO_SEM_ATO', 'motivo' => 'VALOR_DIVERGENTE']);
    $robo = app(CadeiaDominialRobo::class);
    $robo->quitar($p);
    $robo->quitar($p->fresh());
    expect(estornos($p))->toBe(1)->and($p->fresh()->estado)->toBe('cancelado')
        ->and(round((float) $u->fresh()->credits, 2))->toBe(500.0);
    Queue::assertPushed(AvisarPortaAdminJob::class, 1);
});

// Fila, não recusa: o cliente já aprovou e pagou; créditos ONR curtos esperam a recarga até o prazo.
it('créditos ONR curtos esperam a recarga, avisam o admin uma vez e só devolvem no prazo', function () {
    $u = quitarDono();
    $p = quitarPedido($u);
    $this->rpa->shouldReceive('riCadeiaQuitar')->times(CadeiaDominialRobo::MAX_TENTATIVAS_QUITAR + 1)
        ->andReturn(['estado' => 'NAO_PRONTO', 'motivo' => 'CREDITOS_INSUFICIENTES', 'creditos_antes' => 100.0]);
    $robo = app(CadeiaDominialRobo::class);
    foreach (range(1, CadeiaDominialRobo::MAX_TENTATIVAS_QUITAR + 1) as $_) {
        $robo->quitar($p->fresh());
    }
    expect($p->fresh()->estado)->toBe('quitando')->and(estornos($p))->toBe(0)
        ->and($p->fresh()->correlacao['quitar_ultimo_motivo'])->toBe('CREDITOS_INSUFICIENTES');
    Queue::assertPushed(AvisarPortaAdminJob::class, fn ($j) => str_contains($j->texto, 'Comprar créditos'));
    Queue::assertPushed(AvisarPortaAdminJob::class, 1);

    $c = $p->fresh()->correlacao;
    $c['orcamento']['vence_em'] = now()->subMinute()->toIso8601String();
    $p->update(['correlacao' => $c]);
    $this->rpa->shouldReceive('riCadeiaQuitar')->once()->andReturn(['estado' => 'NAO_PRONTO', 'motivo' => 'CREDITOS_INSUFICIENTES', 'creditos_antes' => 100.0]);
    $robo->quitar($p->fresh());
    expect($p->fresh()->estado)->toBe('cancelado')->and(estornos($p))->toBe(1);
});

// Pedido #181: 126 leituras em "0 linhas", só no log. Agora o admin sabe na 4ª.
it('carrinho que não acha o pedido avisa o admin uma vez; o cartório ainda orçando zera a conta', function () {
    $p = quitarPedido(quitarDono(), 'protocolado');
    $this->rpa->shouldReceive('riCadeiaCarrinho')->andReturn(['estado' => 'DESCONHECIDO', 'status' => '0 linhas']);
    $robo = app(CadeiaDominialRobo::class);
    foreach (range(1, CadeiaDominialRobo::AVISO_CARRINHO_DESCONHECIDO + 2) as $_) {
        $robo->conferirCarrinho($p->fresh());
    }
    Queue::assertPushed(AvisarPortaAdminJob::class, 1);
    Queue::assertPushed(AvisarPortaAdminJob::class, fn ($j) => str_contains($j->texto, 'P26110644881D'));
    expect($p->fresh()->estado)->toBe('orcamento');
});

it('o aviso de orçamento ao cliente dá o total, sem separar a nossa taxa', function () {
    $u = quitarDono();
    $p = quitarPedido($u, 'orcado');
    $n = new CadeiaDominialOrcamentoNotification($p->id, 'orcado');
    $whats = $n->toWhatsapp($u)->texto;
    $mail = implode("\n", $n->toMail($u)->introLines);
    $total = CadeiaDominialOrcamentoNotification::reais((float) $p->correlacao['orcamento']['total']);
    expect($whats)->toContain($total)->not->toContain('Taxa')->not->toContain('taxa')
        ->and($mail)->toContain($total)->not->toContain('Taxa')->not->toContain('taxa');
});

it('AMBIGUO, FALHA HTTP ou exceção: conferência humana, sem estorno e sem repetir', function () {
    foreach ([fn () => ['estado' => 'AMBIGUO', 'motivo' => 'o portal pediu forma de pagamento'],
        fn () => ['estado' => 'FALHA', 'codigo' => 'RPA_INALCANCAVEL'],
        fn () => throw new RuntimeException('timeout')] as $resposta) {
        $u = quitarDono();
        $p = quitarPedido($u);
        $this->rpa->shouldReceive('riCadeiaQuitar')->once()->andReturnUsing($resposta);
        $robo = app(CadeiaDominialRobo::class);
        $robo->quitar($p);
        $robo->quitar($p->fresh());
        $p->refresh();
        expect($p->correlacao['cadeia_conferencia_humana'])->toBeTrue()
            ->and($p->estado)->toBe('quitando')->and(estornos($p))->toBe(0);
    }
    // O comando também não redespacha pedido em conferência humana.
    Queue::fake();
    $this->artisan('onr:conferir-orcamentos')->assertSuccessful();
    Queue::assertNotPushed(QuitarCadeiaDominialJob::class);
});

it('NAO_PRONTO de sessão reagenda sem estorno; job morto vira conferência humana', function () {
    $u = quitarDono();
    $p = quitarPedido($u);
    $this->rpa->shouldReceive('riCadeiaQuitar')->once()->andReturn(['estado' => 'NAO_PRONTO', 'motivo' => 'SESSAO_EXPIRADA']);
    app(CadeiaDominialRobo::class)->quitar($p);
    expect($p->fresh()->correlacao['quitar_proxima_em'])->not->toBeNull()->and(estornos($p))->toBe(0)->and($p->fresh()->estado)->toBe('quitando');

    (new QuitarCadeiaDominialJob($p->id))->failed(new RuntimeException('killed'));
    expect($p->fresh()->correlacao['cadeia_conferencia_humana'])->toBeTrue()->and(estornos($p))->toBe(0);
});

it('depois de quitada, a conferência do PDF roda pela fonte da cadeia (trilha do inteiro teor)', function () {
    $u = quitarDono();
    $p = quitarPedido($u);
    $f = app(\App\Services\Consultas\FonteRegistry::class)->get($p->tipo);
    expect($f)->toBeInstanceOf(\App\Services\Consultas\Contracts\FonteDuasEtapas::class)
        ->and($f->slugObter([]))->toBe(\App\Services\Consultas\Providers\RpaRiDigitalCertidaoProvider::SLUG_CONFERIR)
        ->and(app(\App\Services\Consultas\CaminhoDiretoResolver::class)->conferenteDaEtapa2($f)->chave())->toBe('registradores_cadeia_dominial');
});

it('C1: com outra quitação em voo não chama o robô; reserva velha vira conferência humana', function () {
    $u = quitarDono();
    $p = quitarPedido($u);
    $c = $p->correlacao;
    $c['quitar_em_voo'] = now()->toIso8601String();
    $p->update(['correlacao' => $c]);
    $this->rpa->shouldNotReceive('riCadeiaQuitar');
    app(CadeiaDominialRobo::class)->quitar($p->fresh());
    expect($p->fresh()->correlacao['cadeia_conferencia_humana'] ?? false)->toBeFalse();

    $c['quitar_em_voo'] = now()->subMinutes(30)->toIso8601String();
    $p->update(['correlacao' => $c]);
    app(CadeiaDominialRobo::class)->quitar($p->fresh());
    expect($p->fresh()->correlacao['cadeia_conferencia_humana'])->toBeTrue()->and(estornos($p))->toBe(0);
});

it('C1: débito que chega para pedido já encerrado alerta URGENTE e fica registrado', function () {
    $u = quitarDono();
    $p = quitarPedido($u);
    $this->rpa->shouldReceive('riCadeiaQuitar')->once()->andReturnUsing(function () use ($p) {
        CertidaoPedido::whereKey($p->id)->update(['estado' => 'cancelado']); // estorno concorrente

        return ['estado' => 'QUITADO', 'creditos_antes' => 500, 'creditos_depois' => 346.04];
    });
    app(CadeiaDominialRobo::class)->quitar($p);
    expect($p->fresh()->correlacao['quitacao_orfa']['estado'] ?? null)->toBe('QUITADO');
    Queue::assertPushed(AvisarPortaAdminJob::class, fn ($j) => str_contains($j->texto, 'URGENTE'));
});

it('C1: conferência humana trava o estorno automático; o comando não redespacha quitação em voo', function () {
    $u = quitarDono();
    $p = quitarPedido($u);
    app(OrcamentoCadeiaDominial::class)->marcarConferenciaHumana($p, ['estado' => 'AMBIGUO']);
    app(OrcamentoCadeiaDominial::class)->estornarSemAto($p->fresh(), 'teste');
    expect(estornos($p))->toBe(0)->and($p->fresh()->estado)->toBe('quitando');

    $p2 = quitarPedido(quitarDono());
    $c = $p2->correlacao;
    $c['quitar_tentativas'] = 1;
    $c['quitar_proxima_em'] = now()->subMinute()->toIso8601String();
    $c['quitar_em_voo'] = now()->toIso8601String();
    $p2->update(['correlacao' => $c]);
    Queue::fake();
    $this->artisan('onr:conferir-orcamentos')->assertSuccessful();
    Queue::assertNotPushed(QuitarCadeiaDominialJob::class);
});

it('I2: portão ligado com cache de rotas sem a tela não derruba o catálogo', function () {
    $this->rpa->shouldIgnoreMissing(); // o catálogo consulta outras fontes que usam o RpaClient
    $nova = new Illuminate\Routing\RouteCollection;
    foreach (app('router')->getRoutes() as $rota) {
        if (! str_starts_with((string) $rota->getName(), 'app.consulta.cadeia-dominial')) {
            $nova->add($rota);
        }
    }
    app('router')->setRoutes($nova);
    app('url')->setRoutes($nova);
    $u = quitarDono();
    $card = collect(app(\App\Services\Advocacia\CatalogoFontesAvulsas::class)->grupos(null, $u->id))->pluck('fontes')->flatten(1)->keyBy('chave')['registradores_cadeia_dominial'];
    expect($card['orcamento_disponivel'])->toBeFalse()->and($card['orcamento_url'])->toBeNull();
});

// Desconto por volume no mês (07/12/2026): a cadeia aprovada ocupa uma posição e o estorno sem ato a libera.
it('volume: aprovar registra a posição e o estorno sem ato a libera', function () {
    $u = quitarDono();
    $p = quitarPedido($u);
    $linha = \App\Models\FranquiaConsumoRegistro::find($p->correlacao['volume_registro_id'] ?? 0);
    expect($linha?->eixo)->toBe(\App\Support\Consultas\EixoFranquia::VOLUME_CARTORIO);

    $this->rpa->shouldReceive('riCadeiaQuitar')->once()->andReturn(['estado' => 'RECUSADO_SEM_ATO', 'motivo' => 'VALOR_DIVERGENTE']);
    app(CadeiaDominialRobo::class)->quitar($p);

    expect($linha->fresh()->estornado_em)->not->toBeNull();
});
