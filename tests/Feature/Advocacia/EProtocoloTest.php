<?php

use App\Jobs\AndarEProtocoloJob;
use App\Models\CertidaoPedido;
use App\Models\ProvedorCusto;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Services\Captcha\RecaptchaV2Cascata;
use App\Services\Consultas\Cartorio\CaixaOnr;
use App\Services\Consultas\Cartorio\EProtocolo as E;
use App\Services\Consultas\Cartorio\EProtocoloRobo;
use App\Services\Rpa\AutorizacaoAtoPago;
use App\Services\Rpa\RpaClient;
use App\Support\Consultas\PrecoOnr;
use App\Support\Onr\AnexosOnr;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

class EpRoboFalso extends RpaClient
{
    public array $chamadas = ['riEpPreparar' => [], 'riEpPedido' => [], 'riEpEstado' => []];

    public function __construct(public array $respostas = []) {}

    private function responder(string $metodo, array $corpo): array
    {
        $this->chamadas[$metodo][] = $corpo;

        return $this->respostas[$metodo] ?? ['estado' => 'FALHA'];
    }

    public function riEpPreparar(array $pedido): array
    {
        return $this->responder('riEpPreparar', $pedido);
    }

    public function riEpPedido(array $pedido): array
    {
        return $this->responder('riEpPedido', $pedido);
    }

    public function riEpEstado(string $chave): array
    {
        return $this->responder('riEpEstado', ['chave_idempotencia' => $chave]);
    }

    public function riEpListagem(?string $protocolo = null): array
    {
        return $this->responder('riEpListagem', ['protocolo' => $protocolo]);
    }
}

beforeEach(function () {
    Http::preventStrayRequests();
    Queue::fake();
    Mail::fake();
    Storage::fake('local');
    config(['consultas.registradores.eprotocolo.habilitado' => true, 'consultas.registradores.eprotocolo.somente_admin' => false]);
    app()->instance(CaixaOnr::class, Mockery::mock(CaixaOnr::class, ['motivoSemCaixa' => null]));
    app()->instance(RecaptchaV2Cascata::class, Mockery::mock(RecaptchaV2Cascata::class, ['resolver' => str_repeat('t', 40)]));
    $this->autorizacoes = [];
    $registro = &$this->autorizacoes;
    app()->instance(AutorizacaoAtoPago::class, new class($registro) extends AutorizacaoAtoPago
    {
        public function __construct(private array &$registro) {}

        public function autorizar(string $rota, string $chave, ?int $loteId, ?float $valorMaximo): bool
        {
            $this->registro[] = compact('rota', 'chave', 'loteId', 'valorMaximo');

            return $loteId !== null;
        }
    });
    User::factory()->create(['is_admin' => true, 'email' => 'equipe@exemplo.test']);
});

function epDono(): User
{
    $u = User::factory()->create(['credits' => 500, 'cnpj' => '19131243000197', 'cpf' => null]);
    SaldoTransacao::create(['user_id' => $u->id, 'type' => 'purchase', 'amount' => 500, 'balance_after' => 500]);

    return $u;
}

function epTitulo(User $u, string $nome = 'titulo.pdf'): string
{
    return AnexosOnr::guardar($u, UploadedFile::fake()->createWithContent($nome, "%PDF-1.4\n1 0 obj << >> endobj\n%%EOF\n"))['token'];
}

function epDados(User $u, array $mais = []): array
{
    return $mais + ['uf' => 'sc', 'municipio' => 'Florianópolis', 'cartorio' => 1, 'servico' => '1', 'tipo_documento' => '2',
        'data_titulo' => '01/12/2026', 'livro' => '', 'folhas' => '', 'titulo' => epTitulo($u), 'outorgantes' => [], 'outorgados' => []];
}

function epEscritura(User $u, array $mais = []): array
{
    return epDados($u, $mais + ['tipo_documento' => '1', 'outorgantes' => [['documento' => '529.982.247-25', 'nome' => 'Fulano de Tal']],
        'outorgados' => [['documento' => '63.112.970/0001-07', 'nome' => 'Empresa Compradora']],
        'tabeliao' => ['data_lavratura' => '28/11/2026', 'nome' => '1º Tabelionato', 'uf' => 'SC', 'cidade' => 'Florianópolis', 'comarca' => '', 'cns' => '', 'livro' => '', 'folha' => '']]);
}

function epRobo(array $respostas): EpRoboFalso
{
    $r = new EpRoboFalso($respostas + ['riEpPreparar' => ['estado' => 'SUCESSO', 'valor' => 45.30]]);
    app()->instance(RpaClient::class, $r);

    return $r;
}

function epCotado(User $u, array $dados = []): CertidaoPedido
{
    $p = app(E::class)->pedirCotacao($u, $dados ?: epDados($u));
    app(EProtocoloRobo::class)->cotar($p);

    return $p->fresh();
}

function epDebitos(User $u): float
{
    return -(float) SaldoTransacao::where('user_id', $u->id)->where('type', 'consulta_lote')->sum('amount');
}

function epDevolvido(User $u): float
{
    return (float) SaldoTransacao::where('user_id', $u->id)->where('type', 'consulta_refund')->sum('amount');
}

it('fechado: tela some e a cotação é recusada', function () {
    config(['consultas.registradores.eprotocolo.habilitado' => false]);
    $u = epDono();
    $this->actingAs($u)->get('/app/consultas/protocolo-eletronico')->assertNotFound();
    expect(fn () => app(E::class)->pedirCotacao($u, epDados($u)))->toThrow(ValidationException::class)->and(CertidaoPedido::count())->toBe(0);
});

it('valida o pedido antes de qualquer ida ao ONR', function () {
    $u = epDono();
    $outro = epDono();
    $casos = [
        epDados($u, ['uf' => 'AC']), epDados($u, ['data_titulo' => '01/01/2099']), epDados($u, ['tipo_documento' => '3']),
        epDados($u, ['servico' => '9']), epDados($u, ['titulo' => epTitulo($outro)]), epDados($u, ['livro' => 'A;B']),
        epEscritura($u, ['outorgados' => []]), epEscritura($u, ['tabeliao' => ['data_lavratura' => '', 'nome' => '', 'uf' => 'SC']]),
        epDados($u, ['outorgantes' => [['documento' => '111.111.111-11', 'nome' => 'Fulano']]]),
    ];
    foreach ($casos as $dados) {
        expect(fn () => app(E::class)->pedirCotacao($u, $dados))->toThrow(ValidationException::class);
    }
    $p = app(E::class)->pedirCotacao($u, epEscritura($u));
    expect($p->estado)->toBe(E::COTANDO)->and($p->alvo_contexto['outorgantes'][0])->toBe(['documento' => '52998224725', 'nome' => 'FULANO DE TAL'])
        ->and($p->alvo_contexto['anexo']['arquivo'])->toStartWith('anexos-onr/'.$u->id.'/');
    Queue::assertPushed(AndarEProtocoloJob::class, fn ($j) => $j->passo === 'cotar');
});

it('cotação leva o título, o captcha e a chave ao robô; preço = prenotação + taxa da cadeia', function () {
    $robo = epRobo([]);
    $u = epDono();
    $p = epCotado($u, epEscritura($u));
    $corpo = $robo->chamadas['riEpPreparar'][0];
    expect($p->estado)->toBe(E::COTADA)
        ->and($p->alvo_contexto['preco']['total'])->toBe(PrecoOnr::detalhar(PrecoOnr::CADEIA, 45.3, 0.0, ['user_id' => $u->id])['total'])
        ->and($corpo['captcha_token'])->toBe(str_repeat('t', 40))->and($corpo['anexo']['sha256'])->toBe($p->alvo_contexto['anexo']['sha256'])
        ->and($corpo['chave_idempotencia'])->toBe($p->correlacao['chave_idempotencia'])->and($corpo['tabeliao']['uf'])->toBe('SC');

    epRobo(['riEpPreparar' => ['estado' => 'DADOS_RECUSADOS', 'mensagem' => 'Data de Título inválida']]);
    $q = epCotado($u);
    expect($q->estado)->toBe(CertidaoPedido::FALHOU)->and($q->erro)->toContain('Data de Título inválida')->and(epDebitos($u))->toBe(0.0);

    app()->instance(RecaptchaV2Cascata::class, Mockery::mock(RecaptchaV2Cascata::class, ['resolver' => null]));
    $r = epCotado($u);
    expect($r->estado)->toBe(CertidaoPedido::FALHOU)->and($r->erro)->toContain('desafio');
});

it('confirmar debita uma vez; envio protocolado autoriza com a prenotação e grava protocolo e custo', function () {
    $robo = epRobo(['riEpPedido' => ['estado' => 'PROTOCOLADO', 'protocolo' => 'EP12345678']]);
    $u = epDono();
    $p = epCotado($u);
    app(E::class)->confirmar($p, $u, $p->correlacao['versao']);
    app(E::class)->confirmar($p->fresh(), $u, $p->correlacao['versao']);
    expect(epDebitos($u))->toBe((float) $p->alvo_contexto['preco']['total']);
    app(EProtocoloRobo::class)->enviar($p->fresh());
    $f = $p->fresh();
    expect($f->estado)->toBe(E::PROTOCOLADO)->and($f->correlacao['numero_pedido'])->toBe('EP12345678')
        ->and($this->autorizacoes[0]['rota'])->toBe('ep-pedido')->and($this->autorizacoes[0]['valorMaximo'])->toBe(45.3)
        ->and($robo->chamadas['riEpPedido'][0]['valor_autorizado'])->toBe(45.3)
        ->and(ProvedorCusto::where('fonte_chave', E::TIPO)->count())->toBe(1);
    app(EProtocoloRobo::class)->enviar($f);
    expect(count($robo->chamadas['riEpPedido']))->toBe(1);
});

it('recusa provada antes do clique devolve tudo; dúvida depois do clique vai à equipe sem devolver', function () {
    epRobo(['riEpPedido' => ['estado' => 'NAO_ENVIADO', 'motivo' => 'página 2 do e-Protocolo sem o envio do título']]);
    $u = epDono();
    $p = epCotado($u);
    app(E::class)->confirmar($p, $u, $p->correlacao['versao']);
    app(EProtocoloRobo::class)->enviar($p->fresh());
    expect($p->fresh()->estado)->toBe(CertidaoPedido::FALHOU)->and(epDevolvido($u))->toBe(epDebitos($u));

    epRobo(['riEpPedido' => ['estado' => 'AMBIGUO'], 'riEpEstado' => ['estado' => 'AMBIGUO']]);
    $v = epDono();
    $q = epCotado($v);
    app(E::class)->confirmar($q, $v, $q->correlacao['versao']);
    app(EProtocoloRobo::class)->enviar($q->fresh());
    app(EProtocoloRobo::class)->reconciliar($q->fresh());
    expect($q->fresh()->estado)->toBe(E::ENVIANDO)->and($q->fresh()->correlacao['ep_conferencia_humana'])->toBeTrue()->and(epDevolvido($v))->toBe(0.0);
});

it('a tela recebe só PDF de título e lista os protocolos', function () {
    epRobo([]);
    $u = epDono();
    $this->actingAs($u)->post('/app/consultas/protocolo-eletronico/titulo', ['arquivo' => UploadedFile::fake()->createWithContent('t.pdf', "%PDF-1.4\n%%EOF")],
        ['Accept' => 'application/json'])->assertOk()->assertJsonStructure(['token']);
    $this->actingAs($u)->post('/app/consultas/protocolo-eletronico/titulo', ['arquivo' => UploadedFile::fake()->createWithContent('t.jpg', "\xFF\xD8\xFF\xE0xxxx")],
        ['Accept' => 'application/json'])->assertStatus(422);
    $p = epCotado($u);
    $this->actingAs($u)->get('/app/consultas/protocolo-eletronico')->assertOk()->assertSee('Protocolo eletrônico')->assertSee('#'.$p->id)
        ->assertSee('Valor pronto para confirmar');
});

/** Pedido protocolado no ONR com o número `EP12345678`. */
function epProtocolado(User $u): CertidaoPedido
{
    $p = epCotado($u);
    app(E::class)->confirmar($p, $u, $p->correlacao['versao']);
    app(EProtocoloRobo::class)->enviar($p->fresh());

    return $p->fresh();
}

function epLinha(string $status, array $mais = []): array
{
    return ['estado' => 'SUCESSO', 'pedidos' => [$mais + ['protocolo' => 'EP12345678', 'data_pedido' => '06/12/2026', 'status' => $status,
        'data_status' => '07/12/2026', 'pagamentos' => false, 'nota_exigencia' => false, 'mensagem' => false]]];
}

it('depois do protocolo, o acompanhamento lê a listagem do ONR: exigência, pagamento e registro aparecem na tela', function () {
    $robo = epRobo(['riEpPedido' => ['estado' => 'PROTOCOLADO', 'protocolo' => 'EP12345678'], 'riEpListagem' => epLinha('Prenotado')]);
    $u = epDono();
    $p = epProtocolado($u);
    expect($p->proxima_verificacao_em)->not->toBeNull();

    app(EProtocoloRobo::class)->acompanhar($p);
    $f = $p->fresh();
    expect($robo->chamadas['riEpListagem'][0]['protocolo'])->toBe('EP12345678')
        ->and($f->correlacao['status_onr'])->toBe('Prenotado')
        ->and(E::rotulo($f))->toBe('Prenotado no cartório')
        ->and($f->proxima_verificacao_em->isFuture())->toBeTrue();

    $robo->respostas['riEpListagem'] = epLinha('Nota de Exigência', ['nota_exigencia' => true]);
    app(EProtocoloRobo::class)->acompanhar($p->fresh());
    $f = $p->fresh();
    $card = \App\Models\ConsultaResultado::where('consulta_lote_id', $f->consulta_lote_id)->first()->resultado_dados[E::TIPO];
    expect(E::rotulo($f))->toBe('Exigência do cartório')
        ->and($f->correlacao['ep_sinais']['nota_exigencia'])->toBeTrue()
        ->and($card['mensagem'])->toContain('nota de exigência');
    $this->actingAs($u)->get('/app/consultas/protocolo-eletronico')->assertOk()->assertSee('Exigência do cartório');

    $robo->respostas['riEpListagem'] = epLinha('Aguardando Pagamento', ['pagamentos' => true]);
    app(EProtocoloRobo::class)->acompanhar($p->fresh());
    expect(E::rotulo($p->fresh()))->toBe('Aguardando o pagamento do registro');

    $robo->respostas['riEpListagem'] = epLinha('Registrado /Averbado');
    app(EProtocoloRobo::class)->acompanhar($p->fresh());
    $f = $p->fresh();
    expect(E::rotulo($f))->toBe('Registrado')->and($f->correlacao['ep_final'])->toBeTrue()
        ->and($f->proxima_verificacao_em)->toBeNull()->and($f->concluido_em)->not->toBeNull();

    app(EProtocoloRobo::class)->acompanhar($f);
    expect(count($robo->chamadas['riEpListagem']))->toBe(4);
});

it('listagem fora do ar ou sem a linha não muda nada e tenta de novo mais tarde', function () {
    $robo = epRobo(['riEpPedido' => ['estado' => 'PROTOCOLADO', 'protocolo' => 'EP12345678'], 'riEpListagem' => ['estado' => 'FALHA']]);
    $u = epDono();
    $p = epProtocolado($u);
    $p->update(['proxima_verificacao_em' => now()->subMinute()]);

    app(EProtocoloRobo::class)->acompanhar($p);
    $f = $p->fresh();
    expect($f->correlacao['status_onr'] ?? null)->toBeNull()->and(E::rotulo($f))->toBe('Prenotado no cartório')
        ->and($f->proxima_verificacao_em->between(now()->addMinutes(50), now()->addMinutes(70)))->toBeTrue();

    $robo->respostas['riEpListagem'] = ['estado' => 'SUCESSO', 'pedidos' => []];
    app(EProtocoloRobo::class)->acompanhar($f);
    expect($p->fresh()->proxima_verificacao_em->between(now()->addHours(2), now()->addHours(4)))->toBeTrue()
        ->and($p->fresh()->correlacao['status_onr'] ?? null)->toBeNull();
});

it('o vigia despacha o acompanhamento só quando vence, e nunca para pedido encerrado', function () {
    epRobo(['riEpPedido' => ['estado' => 'PROTOCOLADO', 'protocolo' => 'EP12345678']]);
    $u = epDono();
    $p = epProtocolado($u);
    Queue::fake();

    $p->update(['proxima_verificacao_em' => now()->addHour()]);
    $this->artisan('onr:conferir-eprotocolos')->assertSuccessful();
    Queue::assertNotPushed(AndarEProtocoloJob::class, fn ($j) => $j->passo === 'acompanhar');

    $p->update(['proxima_verificacao_em' => now()->subMinute()]);
    $this->artisan('onr:conferir-eprotocolos')->assertSuccessful();
    Queue::assertPushed(AndarEProtocoloJob::class, fn ($j) => $j->passo === 'acompanhar' && $j->pedidoId === $p->id);
    expect($p->fresh()->proxima_verificacao_em->isFuture())->toBeTrue();

    Queue::fake();
    $p->update(['proxima_verificacao_em' => now()->subMinute(), 'correlacao' => ['ep_final' => true] + (array) $p->fresh()->correlacao]);
    $this->artisan('onr:conferir-eprotocolos')->assertSuccessful();
    Queue::assertNotPushed(AndarEProtocoloJob::class);
});

// Falta de crédito NOSSO no ONR (Felipe, 11/12/2026): o envio espera, a varredura não devolve, a retomada
// envia quando o crédito volta, e passadas 24 h devolve (EsperaCaixaOnr).
it('sem crédito nosso no ONR o envio espera; a retomada envia quando o crédito volta ou devolve no prazo', function () {
    $robo = epRobo(['riEpPedido' => ['estado' => 'PROTOCOLADO', 'protocolo' => 'EP12345678']]);
    app()->instance(CaixaOnr::class, Mockery::mock(CaixaOnr::class, ['motivoSemCaixa' => 'sem caixa']));
    $u = epDono();
    $p = epCotado($u);
    app(E::class)->confirmar($p, $u, $p->correlacao['versao']);
    app(EProtocoloRobo::class)->enviar($p->fresh());

    expect($robo->chamadas['riEpPedido'])->toHaveCount(0)->and($p->fresh()->estado)->toBe(E::ENVIANDO)
        ->and(\App\Services\Consultas\Cartorio\EsperaCaixaOnr::aguardando($p->fresh()))->toBeTrue()->and(epDevolvido($u))->toBe(0.0);
    $this->travel(40)->minutes();
    $this->artisan('onr:conferir-eprotocolos')->assertSuccessful();
    expect($p->fresh()->estado)->toBe(E::ENVIANDO)->and(epDevolvido($u))->toBe(0.0);

    app()->instance(CaixaOnr::class, Mockery::mock(CaixaOnr::class, ['motivoSemCaixa' => null]));
    app(\App\Jobs\RetomarPedidoOnrJob::class, ['pedidoId' => $p->id])->handle(app(\App\Services\Consultas\Cartorio\EsperaCaixaOnr::class),
        app(CaixaOnr::class), app(\App\Services\Consultas\CertidaoPedidoService::class));
    expect($robo->chamadas['riEpPedido'])->toHaveCount(1)->and($p->fresh()->estado)->toBe(E::PROTOCOLADO);
});

it('e-Protocolo esperando crédito além de 24 h devolve tudo sem ato', function () {
    $robo = epRobo([]);
    app()->instance(CaixaOnr::class, Mockery::mock(CaixaOnr::class, ['motivoSemCaixa' => 'sem caixa']));
    $u = epDono();
    $p = epCotado($u);
    app(E::class)->confirmar($p, $u, $p->correlacao['versao']);
    app(EProtocoloRobo::class)->enviar($p->fresh());

    $this->travel(25)->hours();
    app(\App\Jobs\RetomarPedidoOnrJob::class, ['pedidoId' => $p->id])->handle(app(\App\Services\Consultas\Cartorio\EsperaCaixaOnr::class),
        app(CaixaOnr::class), app(\App\Services\Consultas\CertidaoPedidoService::class));
    expect($p->fresh()->estado)->toBe(CertidaoPedido::FALHOU)->and(epDevolvido($u))->toBe((float) $p->alvo_contexto['preco']['total'])
        ->and($robo->chamadas['riEpPedido'])->toHaveCount(0);
});
