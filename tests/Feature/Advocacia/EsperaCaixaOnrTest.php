<?php

use App\Jobs\AvisarPortaAdminJob;
use App\Jobs\RetomarPedidoOnrJob;
use App\Models\CertidaoPedido;
use App\Models\SaldoTransacao;
use App\Services\Consultas\Cartorio\CaixaOnr;
use App\Services\Consultas\Cartorio\CertidaoOnrPedidoService;
use App\Services\Consultas\Cartorio\EsperaCaixaOnr;
use App\Services\Consultas\Cartorio\MatriculaOnrPedidoService;
use App\Services\Consultas\CertidaoPedidoService;
use App\Services\Consultas\FonteRegistry;
use App\Services\Provedores\RegistroCustoProvedor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

/*
 * Falta de crédito NOSSO no ONR (Felipe, 10/12/2026): o pedido pago espera até 24 h, o robô retoma e o
 * admin é avisado; vencido, devolve. Nenhum teste chama robô de verdade: o nó é sempre Http::fake.
 */
uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    Queue::fake();
    Notification::fake();
    config(['rpa.token' => 'test', 'rpa.onr.base_url' => 'http://rpa-onr:3000', 'rpa.onr.espera_caixa_horas' => 24,
        'consultas.registradores.direta.protocolo.matricula' => true,
        'consultas.registradores.direta.protocolo.certidao' => true,
        'consultas.registradores.direta.certidao.somente_admin' => false,
        'consultas.registradores.direta.certidao.limite_pedidos' => -1]);
    [$this->lote, $this->participante, $this->user] = montarLoteParticipante();
    app(RegistroCustoProvedor::class)->contexto('consulta', $this->lote);
    $this->alvoVm = ['uf' => 'SP', 'municipio' => 'Piraju', 'cartorio' => '1', 'matricula' => '8991',
        'finalidade' => '2', 'user_id' => $this->user, 'referencia_tipo' => 'participante',
        'referencia_id' => $this->participante, 'documento' => '19131243000197',
        'preco' => ['emolumento' => 23.08, 'total' => 44.00]];
    $this->alvoCert = ['uf' => 'MS', 'municipio' => 'DOURADOS', 'cartorio' => '1', 'matricula' => '19097',
        'tipo_certidao' => 'Matricula - Inteiro Teor', 'finalidade' => '2', 'user_id' => $this->user,
        'referencia_tipo' => 'participante', 'referencia_id' => $this->participante, 'documento' => '19131243000197',
        'preco' => ['emolumento' => 57.57, 'total' => 72.56], 'prazo_minutos' => 240];
});

afterEach(fn () => app(RegistroCustoProvedor::class)->esquecerContexto());

function caixaOnrCurto(bool $curto = true): void
{
    test()->mock(CaixaOnr::class)->shouldReceive('motivoSemCaixa')->andReturn($curto ? CaixaOnr::MENSAGEM : null);
}

function fakeVmNo(float $saldo = 47.46, string $estado = 'PROTOCOLADO'): void
{
    Http::fake(function ($r) use ($saldo, $estado) {
        if (str_ends_with($r->url(), '/preparar')) {
            return Http::response(['estado' => 'SUCESSO', 'pedido_permitido' => true, 'emolumento' => 23.08, 'saldo' => $saldo, 'captcha' => null]);
        }

        return Http::response(['estado' => $estado, 'protocolo' => $estado === 'PROTOCOLADO' ? 'VM031239929' : null,
            'emolumento_debitado' => $estado === 'PROTOCOLADO' ? 23.08 : null]);
    });
}

it('sem crédito no ONR, a matrícula paga espera: sucesso sem protocolo, nada vai ao robô, admin avisado', function () {
    caixaOnrCurto();
    $r = app(MatriculaOnrPedidoService::class)->pedir($this->alvoVm);

    $p = CertidaoPedido::sole();
    expect($r->status)->toBe('sucesso')->and($r->raw['data'][0]['_aguardando_caixa'])->toBeTrue()
        ->and($p->estado)->toBe(MatriculaOnrPedidoService::PREPARANDO)
        ->and($p->correlacao['vm_fase'])->toBe('aguardando_caixa')
        ->and(EsperaCaixaOnr::aguardando($p))->toBeTrue()
        ->and(EsperaCaixaOnr::venceEm($p)->diffInHours(now(), true))->toBeGreaterThan(23.9);
    Http::assertNothingSent();
    Queue::assertPushed(AvisarPortaAdminJob::class, fn ($j) => str_contains(serialize($j), 'URGENTE'));

    // Replay da mesma compra: a mesma espera, nenhum pedido novo.
    expect(app(MatriculaOnrPedidoService::class)->pedir($this->alvoVm)->raw['data'][0]['_aguardando_caixa'])->toBeTrue()
        ->and(CertidaoPedido::count())->toBe(1);
});

it('o motor fecha o lote em emissão: card sem protocolo, sem falar do nosso crédito, e fora da etapa 2', function () {
    caixaOnrCurto();
    $r = app(MatriculaOnrPedidoService::class)->pedir($this->alvoVm);
    $fonte = app(FonteRegistry::class)->get('registradores_matricula_direta');

    $bloco = $fonte->normalizar($r->raw)[$fonte->chave()];
    expect($fonte->extrairCorrelacao($r->raw['data'][0]))->not->toBe([])
        ->and($bloco['status_consulta'])->toBe('EM_EMISSAO')
        ->and($bloco['mensagem'])->toContain('Pedido recebido')
        ->and(mb_strtolower($bloco['mensagem']))->not->toContain('crédito')->not->toContain('onr');

    $p = app(CertidaoPedidoService::class)->criar($fonte, [], $r->raw['data'][0], $this->user,
        'participante', $this->participante, '19131243000197', $this->lote, 44.00);
    expect($p->estado)->toBe(MatriculaOnrPedidoService::PREPARANDO)->and($p->proxima_verificacao_em)->toBeNull();
});

it('o portal lendo crédito abaixo do emolumento também espera, em vez de recusar', function () {
    fakeVmNo(saldo: 5.00);
    caixaOnrCurto(false);
    $r = app(MatriculaOnrPedidoService::class)->pedir($this->alvoVm);

    expect($r->raw['data'][0]['_aguardando_caixa'] ?? false)->toBeTrue()
        ->and(CertidaoPedido::sole()->estado)->not->toBe(CertidaoPedido::FALHOU);
});

it('retomada com crédito ainda curto não chama o robô e mantém o prazo original', function () {
    caixaOnrCurto();
    app(MatriculaOnrPedidoService::class)->pedir($this->alvoVm);
    $vence = EsperaCaixaOnr::venceEm(CertidaoPedido::sole());

    $this->travel(20)->minutes();
    (new RetomarPedidoOnrJob(CertidaoPedido::sole()->id))->handle(app(EsperaCaixaOnr::class), app(CaixaOnr::class), app(CertidaoPedidoService::class));

    $p = CertidaoPedido::sole();
    expect(EsperaCaixaOnr::aguardando($p))->toBeTrue()->and(EsperaCaixaOnr::venceEm($p)->eq($vence))->toBeTrue();
    Http::assertNothingSent();
});

it('crédito de volta: a retomada faz o ato, grava o protocolo e põe o pedido na etapa 2', function () {
    caixaOnrCurto();
    app(MatriculaOnrPedidoService::class)->pedir($this->alvoVm);
    caixaOnrCurto(false);
    fakeVmNo();

    (new RetomarPedidoOnrJob(CertidaoPedido::sole()->id))->handle(app(EsperaCaixaOnr::class), app(CaixaOnr::class), app(CertidaoPedidoService::class));

    $p = CertidaoPedido::sole();
    expect($p->correlacao['numero_pedido'])->toBe('VM031239929')
        ->and($p->estado)->toBe(CertidaoPedido::SOLICITADA)
        ->and(EsperaCaixaOnr::aguardando($p))->toBeFalse()
        ->and($p->correlacao[EsperaCaixaOnr::CHAVE]['desfecho'])->toBe('retomado');
});

it('passadas 24 h sem crédito, o pedido falha e o valor volta ao cliente, com aviso ao admin', function () {
    caixaOnrCurto();
    app(MatriculaOnrPedidoService::class)->pedir($this->alvoVm);

    $this->travel(25)->hours();
    (new RetomarPedidoOnrJob(CertidaoPedido::sole()->id))->handle(app(EsperaCaixaOnr::class), app(CaixaOnr::class), app(CertidaoPedidoService::class));

    $p = CertidaoPedido::sole();
    expect($p->estado)->toBe(CertidaoPedido::FALHOU)
        ->and(SaldoTransacao::where('type', 'consulta_refund')->where('source_id', $p->id)->sum('amount'))->toEqual(44.00);
    Queue::assertPushed(AvisarPortaAdminJob::class, fn ($j) => str_contains(serialize($j), 'devolvido ao cliente'));
    Http::assertNothingSent();
});

it('o varredor retoma só quem venceu a vez e lembra 2 h antes do prazo', function () {
    caixaOnrCurto();
    app(MatriculaOnrPedidoService::class)->pedir($this->alvoVm);

    $this->artisan('onr:retomar-espera-caixa')->assertSuccessful();
    Queue::assertNotPushed(RetomarPedidoOnrJob::class);

    $this->travelTo(now()->addHours(22)->addMinutes(30));
    $this->artisan('onr:retomar-espera-caixa')->assertSuccessful();
    Queue::assertPushed(RetomarPedidoOnrJob::class);
    Queue::assertPushed(AvisarPortaAdminJob::class, fn ($j) => str_contains(serialize($j), 'devolve ao cliente'));
});

it('inteiro teor sem crédito espera fora das conciliações, e a admissão não recusa mais a venda', function () {
    caixaOnrCurto();
    $r = app(CertidaoOnrPedidoService::class)->pedir($this->alvoCert);

    $p = CertidaoPedido::sole();
    expect($r->status)->toBe('sucesso')->and($r->raw['data'][0]['_aguardando_caixa'])->toBeTrue()
        ->and($p->correlacao['certidao_fase'])->toBe('aguardando_caixa')
        ->and($p->correlacao['certidao_reconciliar_em'])->toBeNull()
        ->and($p->proxima_verificacao_em)->toBeNull();
    Http::assertNothingSent();

    $fonte = app(FonteRegistry::class)->get('registradores_certidao_direta');
    expect($fonte->normalizar($r->raw)[$fonte->chave()]['status_consulta'])->toBe('EM_EMISSAO')
        ->and($fonte->extrairCorrelacao($r->raw['data'][0]))->not->toBe([]);
});

it('com a espera desligada (0 h), volta a recusar antes de cobrar, como em 25/09', function () {
    config(['rpa.onr.espera_caixa_horas' => 0]);
    caixaOnrCurto();

    expect(app(MatriculaOnrPedidoService::class)->pedir($this->alvoVm)->status)->toBe('fatal')
        ->and(CertidaoPedido::count())->toBe(0);
});

it('pelo motor: o lote fecha em emissão, o cliente fica cobrado e nada é estornado', function () {
    config(['advocacia.fontes_publicas_liberadas' => ['registradores_matricula', 'registradores_matricula_direta'],
        'consultas.infosimples_ativo' => true, 'consultas.providers.infosimples.token' => 'tok',
        'consultas.providers.infosimples.base_url' => 'https://api.infosimples.com/api/v2/consultas',
        'consultas.registradores.login' => 'conta@exemplo.com', 'consultas.registradores.senha' => 'segredo']);
    $this->mock(\App\Services\Consultas\Cartorio\CotacaoRiDigital::class)
        ->shouldReceive('emolumento')->andReturn(23.08)
        ->shouldReceive('prazoTexto')->andReturn('4 HORA(S) ÚTIL(EIS)');
    caixaOnrCurto();
    app(RegistroCustoProvedor::class)->esquecerContexto();
    // O `Queue::fake()` do arquivo engoliria o `dispatchSync` (ele passa pela conexão sync da fila).
    Queue::fake([AvisarPortaAdminJob::class, RetomarPedidoOnrJob::class]);

    \App\Jobs\ProcessarConsultaJob::dispatchSync(
        loteId: $this->lote, alvoTipo: 'participante', alvoId: $this->participante, userId: $this->user,
        tabId: 'tab-test', consultasIncluidas: ['registradores_matricula'],
        alvo: ['cnpj' => '19131243000197', 'documento' => '19131243000197', 'imovel_matricula' => '21916',
            'imovel_cartorio' => '1', 'imovel_municipio' => 'Taquaritinga', 'imovel_uf' => 'SP', 'imovel_finalidade' => '2'],
        etapas: ['Preparando consulta', 'Matrícula do imóvel'],
    );

    $dados = (array) \App\Models\ConsultaResultado::where('consulta_lote_id', $this->lote)->first()->resultado_dados;
    $bloco = $dados['registradores_matricula'] ?? $dados['registradores_matricula_direta'] ?? [];
    $p = CertidaoPedido::sole();
    expect($bloco['status_consulta'] ?? null)->toBe('EM_EMISSAO')
        ->and(EsperaCaixaOnr::aguardando($p))->toBeTrue()
        ->and($p->estado)->toBe(MatriculaOnrPedidoService::PREPARANDO)
        ->and(SaldoTransacao::where('type', 'consulta_refund')->count())->toBe(0);
    Http::assertNothingSent();
});

it('a venda não é mais recusada na admissão; com a espera desligada é, e o admin fica sabendo', function () {
    $this->mock(\App\Services\Consultas\Cartorio\CotacaoRiDigital::class)
        ->shouldReceive('emolumento')->andReturn(23.08)
        ->shouldReceive('prazoTexto')->andReturn('4 HORA(S) ÚTIL(EIS)');
    caixaOnrCurto();
    $alvo = ['tipo_pessoa' => 'PF', 'cpf' => '01540022838', 'documento' => '01540022838', 'imovel_matricula' => '98244',
        'imovel_cartorio' => '1', 'imovel_municipio' => 'CAMPO GRANDE', 'imovel_uf' => 'MS'];
    $fonte = new \App\Services\Consultas\Fontes\Advocacia\RegistradoresMatriculaFonte;

    expect($fonte->motivoVendaBloqueada($alvo))->toBeNull();
    Queue::assertNotPushed(AvisarPortaAdminJob::class);

    config(['rpa.onr.espera_caixa_horas' => 0]);
    expect($fonte->motivoVendaBloqueada($alvo))->toBe(CaixaOnr::MENSAGEM)
        ->and($fonte->motivoVendaBloqueada($alvo))->toBe(CaixaOnr::MENSAGEM);
    Queue::assertPushed(AvisarPortaAdminJob::class, 1);
    Queue::assertPushed(AvisarPortaAdminJob::class, fn ($j) => str_contains(serialize($j), 'venda de cartório recusada'));
});

it('a retomada de caixa respeita o canal do lote', function (string $origem, array $resumo, ?string $fila) {
    caixaOnrCurto();
    App\Models\ConsultaLote::whereKey($this->lote)->update(['origem' => $origem, 'resultado_resumo' => $resumo]);
    app(MatriculaOnrPedidoService::class)->pedir($this->alvoVm);
    $this->travel(16)->minutes();
    $this->artisan('onr:retomar-espera-caixa')->assertSuccessful();
    Queue::assertPushed(RetomarPedidoOnrJob::class, fn ($job) => $job->queue === $fila);
    Http::assertNothingSent();
})->with([
    ['parceiro', [], 'parceiro'],
    ['relatorio', ['relatorio_parceiro' => true], 'parceiro'],
    ['relatorio', [], null],
]);
