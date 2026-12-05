<?php

use App\Jobs\AndarCertidaoRiTipoJob;
use App\Models\CertidaoPedido;
use App\Models\ConsultaLote;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Api\CatalogoApisProprias;
use App\Services\Api\Contracts\EspecificacaoApi;
use App\Services\Api\EspecificacaoCertidaoRiTipo;
use App\Services\Api\TokenApiService;
use App\Services\Consultas\Cartorio\CertidaoRiTipoPedido as T;
use App\Services\SaldoService;
use App\Support\Consultas\MargemOnrResolver;
use App\Support\Consultas\PrecoOnr;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;

uses(RefreshDatabase::class);

/*
 * Certidões por tipo do RI Digital pela API PÚBLICA (05/12/2026): orçamento abre a cotação no robô (R$ 0),
 * o integrador lê o preço do canal API e confirma com a versão; o débito é único e o protocolo é o lote.
 * Robô falso: a cotação é gravada à mão, como nos testes da tela e do parceiro.
 */

function certPubAbrir(): void
{
    config(['consultas.registradores.certidoes_tipo.habilitado' => true, 'consultas.registradores.certidoes_tipo.somente_admin' => false,
        'consultas.registradores.certidoes_tipo.limite_pedidos' => -1, 'consultas.registradores.certidoes_tipo.fechadas' => []]);
    // As rotas nascem com o portão: recarrega o arquivo com ele aberto.
    Route::middleware('api')->group(base_path('routes/api_publica.php'));
    app('router')->getRoutes()->refreshNameLookups();
}

/** @return array{0: \App\Models\Account, 1: User, 2: string} */
function certPubConta(float $saldo = 500.0): array
{
    $owner = User::factory()->create(['empresa' => 'Conta API', 'cnpj' => '11222333000181', 'cpf' => null]);
    $conta = app(AccountService::class)->ensureForOwner($owner)->account;
    liberarApiTeste($owner);
    $texto = app(TokenApiService::class)->emitir($conta->fresh(), $owner, 'ERP', ['consultas:todas'])['texto'];
    if ($saldo > 0) {
        app(SaldoService::class)->add($owner, $saldo, type: 'purchase', description: 'Teste');
    }

    return [$conta->fresh(), $owner, $texto];
}

function certPubH(string $t): array
{
    return ['Authorization' => 'Bearer '.$t, 'Accept' => 'application/json'];
}

function certPubCorpo(array $mais = []): array
{
    return $mais + ['imovel_uf' => 'SP', 'imovel_municipio' => 'São Paulo', 'imovel_cartorio' => 1,
        'pedido_por' => '4', 'campos' => ['matricula' => '019.097']];
}

function certPubCotar(CertidaoPedido $p, float $emolumento = 57.57): void
{
    app(T::class)->registrarCotacao($p, ['estado' => 'SUCESSO', 'modo' => 'tabelado', 'emolumento' => $emolumento, 'prazo' => '5 Dia(s) útel(eis)']);
}

beforeEach(function () {
    Http::preventStrayRequests();
    Queue::fake();
    certPubAbrir();
});

it('as treze certidões abertas viram API BETA com endpoint; usucapião segue em breve e a fechada também', function () {
    $catalogo = app(CatalogoApisProprias::class);
    $abertas = array_keys(array_filter($catalogo->todas(), fn ($s) => $s instanceof EspecificacaoCertidaoRiTipo && $s->integravel()));

    expect($abertas)->toHaveCount(13)
        ->and($abertas)->toContain('certidao-onus-reais', 'certidao-vintenaria', 'certidao-por-quesitos', 'certidao-negativa-penhor', 'certidao-situacao-juridica')
        ->and($abertas)->not->toContain('certidao-usucapiao');
    expect($catalogo->porSlug('certidao-onus-reais')->estado())->toBe(EspecificacaoApi::BETA)
        ->and($catalogo->porSlug('certidao-usucapiao')->integravel())->toBeFalse();

    config(['consultas.registradores.certidoes_tipo.fechadas' => ['registradores_certidao_quesitos']]);
    expect($catalogo->porSlug('certidao-por-quesitos')->integravel())->toBeFalse();
    config(['consultas.registradores.certidoes_tipo.fechadas' => [], 'consultas.registradores.certidoes_tipo.somente_admin' => true]);
    expect($catalogo->porSlug('certidao-onus-reais')->integravel())->toBeFalse();
});

it('a documentação publica as formas de pedir medidas, sem travessão e sem Idempotency-Key', function () {
    $spec = app(CatalogoApisProprias::class)->porSlug('certidao-documento-arquivado');
    $doc = json_encode([$spec->descricao(), $spec->notas(), $spec->parametros(), $spec->exemploRequisicao(), $spec->exemploResposta()], JSON_UNESCAPED_UNICODE);

    expect($doc)->toContain('pedido_por')->toContain('Número do protocolo')->toContain('Registro no Livro 3')
        ->not->toContain('—')->not->toContain('Idempotency');
    expect(array_column($spec->parametros(), 'nome'))->toContain('imovel_uf', 'imovel_municipio', 'imovel_cartorio', 'pedido_por', 'campos');
});

it('o orçamento abre a cotação sem cobrar e devolve onde ler o preço', function () {
    [, $owner, $t] = certPubConta();

    $r = $this->postJson('/v1/orcamento/certidao-onus-reais', certPubCorpo(), certPubH($t))
        ->assertStatus(202)->assertJsonPath('header.billable', false)->assertJsonPath('header.price', 0.0)
        ->assertJsonPath('data.0.status', 'cotando');
    $id = (int) $r->json('data.0.cotacao');
    expect($r->json('data.0.consultar_em'))->toBe("/v1/orcamento/cotacoes/{$id}");

    $p = CertidaoPedido::findOrFail($id);
    expect($p->tipo)->toBe('registradores_certidao_onus')->and($p->correlacao['canal'] ?? null)->toBe(MargemOnrResolver::CANAL_API)
        ->and(round((float) $owner->fresh()->credits, 2))->toBe(500.0);
    Queue::assertPushed(AndarCertidaoRiTipoJob::class);
});

it('a cotação pronta traz o preço do canal API, com versão e vencimento', function () {
    [, $owner, $t] = certPubConta();
    $id = (int) $this->postJson('/v1/orcamento/certidao-onus-reais', certPubCorpo(), certPubH($t))->json('data.0.cotacao');

    $this->getJson("/v1/orcamento/cotacoes/{$id}", certPubH($t))->assertOk()->assertJsonPath('data.0.status', 'cotando');

    certPubCotar(CertidaoPedido::findOrFail($id));
    $esperado = PrecoOnr::detalhar('registradores_certidao', 57.57,
        (float) app(\App\Services\Admin\ComercialParametroService::class)->valor('custo_api_repasse_cartorio', 0.48),
        ['user_id' => $owner->id, 'canal' => MargemOnrResolver::CANAL_API]);

    $r = $this->getJson("/v1/orcamento/cotacoes/{$id}", certPubH($t))->assertOk()
        ->assertJsonPath('data.0.status', 'cotada')
        ->assertJsonPath('data.0.orcamento.emolumento', 57.57)
        ->assertJsonPath('data.0.orcamento.total', round((float) $esperado['total'], 2));
    expect($r->json('data.0.orcamento.versao'))->toBeString()->not->toBe('')
        ->and($r->json('data.0.orcamento.vence_em'))->toBeString()
        ->and($r->json('data.0.pedir_em'))->toBe('/v1/consultas/certidao-onus-reais');
});

it('o pedido com a versão debita uma vez, abre o protocolo e o acompanhamento responde em andamento', function () {
    [, $owner, $t] = certPubConta();
    $id = (int) $this->postJson('/v1/orcamento/certidao-onus-reais', certPubCorpo(), certPubH($t))->json('data.0.cotacao');
    certPubCotar(CertidaoPedido::findOrFail($id));
    $p = CertidaoPedido::findOrFail($id);
    $total = round((float) $p->alvo_contexto['preco']['total'], 2);

    $r = $this->postJson('/v1/consultas/certidao-onus-reais', ['cotacao' => $id, 'versao' => $p->correlacao['versao']], certPubH($t))
        ->assertStatus(202)->assertJsonPath('header.billable', true)->assertJsonPath('header.price', $total);
    $protocolo = (string) $r->json('data.0.protocolo');
    $lote = ConsultaLote::findOrFail((int) $protocolo);
    expect($lote->origem)->toBe('api')->and(round((float) $owner->fresh()->credits, 2))->toBe(round(500 - $total, 2));

    // Repetir não cobra de novo e devolve o mesmo protocolo.
    $this->postJson('/v1/consultas/certidao-onus-reais', ['cotacao' => $id, 'versao' => $p->correlacao['versao']], certPubH($t))
        ->assertStatus(202)->assertJsonPath('data.0.protocolo', $protocolo);
    expect(round((float) $owner->fresh()->credits, 2))->toBe(round(500 - $total, 2));

    // Enviando ao cartório: em andamento, nunca 200 de concluído.
    $this->getJson("/v1/consultas/{$protocolo}", certPubH($t))->assertStatus(202)
        ->assertJsonPath('data.0.status_consulta', 'ENVIANDO');
});

it('sem saldo responde 402 e nada é debitado nem enviado', function () {
    [, $owner, $t] = certPubConta(1.0);
    $id = (int) $this->postJson('/v1/orcamento/certidao-onus-reais', certPubCorpo(), certPubH($t))->json('data.0.cotacao');
    certPubCotar(CertidaoPedido::findOrFail($id));
    $p = CertidaoPedido::findOrFail($id);

    $this->postJson('/v1/consultas/certidao-onus-reais', ['cotacao' => $id, 'versao' => $p->correlacao['versao']], certPubH($t))->assertStatus(402);
    expect($p->fresh()->estado)->toBe(T::COTADA)->and(round((float) $owner->fresh()->credits, 2))->toBe(1.0);
});

it('versão errada, cotação de outra conta e cotação de outra certidão são recusadas sem cobrar', function () {
    [, $owner, $t] = certPubConta();
    $id = (int) $this->postJson('/v1/orcamento/certidao-onus-reais', certPubCorpo(), certPubH($t))->json('data.0.cotacao');
    certPubCotar(CertidaoPedido::findOrFail($id));

    $this->postJson('/v1/consultas/certidao-onus-reais', ['cotacao' => $id, 'versao' => 'outra'], certPubH($t))->assertStatus(409);
    $this->postJson('/v1/consultas/certidao-vintenaria', ['cotacao' => $id, 'versao' => CertidaoPedido::find($id)->correlacao['versao']], certPubH($t))
        ->assertStatus(404);

    [, , $t2] = certPubConta();
    Illuminate\Support\Facades\Auth::forgetGuards();
    $this->getJson("/v1/orcamento/cotacoes/{$id}", certPubH($t2))->assertNotFound();
    $this->postJson('/v1/consultas/certidao-onus-reais', ['cotacao' => $id, 'versao' => CertidaoPedido::find($id)->correlacao['versao']], certPubH($t2))
        ->assertNotFound();
    expect(round((float) $owner->fresh()->credits, 2))->toBe(500.0);
});

it('forma de pedir ou campo inválido é 422 sem abrir cotação', function () {
    [, , $t] = certPubConta();

    $this->postJson('/v1/orcamento/certidao-onus-reais', certPubCorpo(['pedido_por' => '6']), certPubH($t))->assertStatus(422);
    $this->postJson('/v1/orcamento/certidao-onus-reais', certPubCorpo(['campos' => ['nome' => 'X']]), certPubH($t))->assertStatus(422);
    expect(CertidaoPedido::count())->toBe(0);
});

it('a cotação da tela e a da API não se confundem: mesmo imóvel, preços de canais diferentes', function () {
    [, $owner, $t] = certPubConta();
    $tela = app(T::class)->pedirCotacao($owner, ['produto' => 'registradores_certidao_onus', 'uf' => 'SP', 'municipio' => 'São Paulo',
        'cartorio' => 1, 'pedido_por' => '4', 'campos' => ['matricula' => '019.097'], 'finalidade' => '2']);
    $id = (int) $this->postJson('/v1/orcamento/certidao-onus-reais', certPubCorpo(), certPubH($t))->json('data.0.cotacao');

    expect($id)->not->toBe($tela->id);
    certPubCotar($tela);
    expect(ConsultaLote::count())->toBe(0);
    $this->postJson('/v1/consultas/certidao-onus-reais', ['cotacao' => $tela->id, 'versao' => $tela->fresh()->correlacao['versao']], certPubH($t))
        ->assertNotFound();
});

it('com cpf_cnpj o pedido fica no consulente; a finalidade vai como imovel_finalidade', function () {
    [, , $t] = certPubConta();
    $id = (int) $this->postJson('/v1/orcamento/certidao-onus-reais', certPubCorpo(['cpf_cnpj' => '191.312.430/0019-7', 'imovel_finalidade' => '1']), certPubH($t))
        ->assertStatus(202)->json('data.0.cotacao');
    $p = CertidaoPedido::findOrFail($id);
    expect($p->alvo_documento)->toBe('19131243000197')->and($p->alvo_contexto['finalidade'])->toBe('1');

    certPubCotar($p);
    $protocolo = (int) $this->postJson('/v1/consultas/certidao-onus-reais', ['cotacao' => $id, 'versao' => $p->fresh()->correlacao['versao']], certPubH($t))
        ->assertStatus(202)->json('data.0.protocolo');
    expect(\App\Models\ConsultaResultado::where('consulta_lote_id', $protocolo)->value('alvo_documento'))->toBe('19131243000197');

    // Documento inválido: recusado sem abrir cotação.
    $this->postJson('/v1/orcamento/certidao-vintenaria', certPubCorpo(['cpf_cnpj' => '11111111111']), certPubH($t))->assertStatus(422);
});
