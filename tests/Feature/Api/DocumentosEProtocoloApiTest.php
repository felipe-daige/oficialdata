<?php

use App\Jobs\AndarEProtocoloJob;
use App\Models\Account;
use App\Models\CertidaoPedido;
use App\Models\ConsultaLote;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Api\TokenApiService;
use App\Services\Consultas\Cartorio\EProtocolo as E;
use App\Support\Consultas\PrecoOnr;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

/*
 * e-Protocolo pela API de documentos (parceiro isento, Ficha do Imóvel, 09/12/2026): o título sobe em `/v1/anexos`, a
 * prenotação é cotada no robô como as certidões, a confirmação não debita e o acompanhamento segue a situação no cartório.
 */

/** @return array{0: Account, 1: User, 2: string} */
function epdApiConta(): array
{
    $owner = User::factory()->create(['credits' => 0, 'cpf' => null, 'cnpj' => null]);
    $conta = app(AccountService::class)->ensureForOwner($owner)->account;
    liberarApiTeste($owner);
    $texto = app(TokenApiService::class)->emitir($conta->fresh(), $owner, 'Ficha', ['consultas:todas'])['texto'];
    config(['api.relatorios.contas' => [$conta->id], 'api.relatorios.isentas' => [$conta->id]]);

    return [$conta->fresh(), $owner, $texto];
}

function epdApiH(string $t): array
{
    return ['Authorization' => 'Bearer '.$t, 'Accept' => 'application/json'];
}

function epdApiTitulo(object $teste, string $t): string
{
    return (string) $teste->post('/v1/anexos', ['arquivo' => UploadedFile::fake()->createWithContent('titulo.pdf', "%PDF-1.4\n1 0 obj << >> endobj\n%%EOF\n")],
        epdApiH($t))->assertOk()->json('data.0.anexo');
}

function epdApiDados(string $titulo, array $mais = []): array
{
    return $mais + ['uf' => 'SC', 'municipio' => 'Florianopolis', 'cartorio' => 1, 'servico' => '2', 'tipo_documento' => '2',
        'data_titulo' => '01/12/2026', 'titulo' => $titulo, 'solicitante' => ['documento' => '52998224725', 'nome' => 'Ana Souza']];
}

/** Título, cotação e pedido pela API; devolve o pedido e o protocolo. */
function epdApiPedido(object $teste, string $t): array
{
    $dados = epdApiDados(epdApiTitulo($teste, $t));
    $id = (int) $teste->postJson('/v1/orcamento/documento/protocolo-eletronico', $dados, epdApiH($t))->assertStatus(202)->json('data.0.cotacao');
    app(E::class)->registrarCotacao(CertidaoPedido::findOrFail($id), ['estado' => 'SUCESSO', 'valor' => 65.14]);
    $protocolo = (int) $teste->postJson('/v1/documentos/protocolo-eletronico', $dados + ['referencia' => 'ficha-8', 'emolumento_max' => 65.14, 'cotacao' => $id],
        epdApiH($t))->assertStatus(202)->json('data.0.protocolo');

    return [CertidaoPedido::findOrFail($id), $protocolo];
}

beforeEach(function () {
    Http::preventStrayRequests();
    Queue::fake();
    Storage::fake('local');
    config(['consultas.registradores.eprotocolo.habilitado' => true, 'consultas.registradores.eprotocolo.somente_admin' => false,
        'api.relatorios.isentas_teto_dia' => 500]);
    // A rota `/v1/anexos` só nasce com uma API que recebe documento aberta: as rotas leem a config ao carregar.
    Illuminate\Support\Facades\Route::middleware('api')->group(base_path('routes/api_publica.php'));
    app('router')->getRoutes()->refreshNameLookups();
});

it('o título sobe em /v1/anexos e a cotação abre sem cobrar', function () {
    [, $owner, $t] = epdApiConta();
    $titulo = epdApiTitulo($this, $t);
    $id = $this->postJson('/v1/orcamento/documento/protocolo-eletronico', epdApiDados($titulo), epdApiH($t))->assertStatus(202)
        ->assertJsonPath('data.0.status', 'cotando')->assertJsonPath('header.billable', false)->json('data.0.cotacao');

    $p = CertidaoPedido::findOrFail($id);
    expect($p->estado)->toBe(E::COTANDO)->and($p->correlacao['parceiro']['conta'] ?? null)->not->toBeNull()
        ->and($p->alvo_contexto['anexo']['arquivo'] ?? null)->not->toBeNull()->and(SaldoTransacao::count())->toBe(0)->and(ConsultaLote::count())->toBe(0);
    Queue::assertPushed(AndarEProtocoloJob::class, fn ($j) => $j->passo === 'cotar' && $j->pedidoId === (int) $id);
});

it('cotada mostra a prenotação com a taxa do Gratuito; título que não é da conta é recusado', function () {
    [, , $t] = epdApiConta();
    $id = $this->postJson('/v1/orcamento/documento/protocolo-eletronico', epdApiDados(epdApiTitulo($this, $t)), epdApiH($t))->json('data.0.cotacao');
    app(E::class)->registrarCotacao(CertidaoPedido::findOrFail($id), ['estado' => 'SUCESSO', 'valor' => 65.14]);
    $gratuito = PrecoOnr::detalhar(PrecoOnr::CADEIA, 65.14, 0.0, ['user_id' => 0]);

    $this->getJson('/v1/orcamento/certidao/cotacoes/'.$id, epdApiH($t))->assertOk()
        ->assertJsonPath('data.0.status', 'cotada')->assertJsonPath('data.0.emolumento', 65.14)
        ->assertJsonPath('data.0.total', round((float) $gratuito['total'], 2))->assertJsonPath('data.0.taxa', round((float) $gratuito['taxa_servico'], 2))
        ->assertJsonPath('data.0.liberado', true);
    $this->postJson('/v1/orcamento/documento/protocolo-eletronico', epdApiDados('00000000-0000-4000-8000-000000000000'), epdApiH($t))->assertStatus(422);
});

it('pede com a cotação mostrada: lote a R$ 0, sem débito; a mesma referência devolve o mesmo; cartório que subiu recusa', function () {
    [, $owner, $t] = epdApiConta();
    [$p, $protocolo] = epdApiPedido($this, $t);

    $lote = ConsultaLote::findOrFail($protocolo);
    expect($p->fresh()->estado)->toBe(E::ENVIANDO)->and($lote->origem)->toBe(ConsultaLote::ORIGEM_PARCEIRO)->and((float) $lote->creditos_cobrados)->toBe(0.0)
        ->and(app(App\Services\SaldoService::class)->getBalance($owner->fresh()))->toEqual(0.0);
    Queue::assertPushed(AndarEProtocoloJob::class, fn ($j) => $j->passo === 'enviar' && $j->pedidoId === $p->id);

    $dados = epdApiDados(epdApiTitulo($this, $t));
    $id = (int) $this->postJson('/v1/orcamento/documento/protocolo-eletronico', $dados, epdApiH($t))->json('data.0.cotacao');
    app(E::class)->registrarCotacao(CertidaoPedido::findOrFail($id), ['estado' => 'SUCESSO', 'valor' => 80.00]);
    $this->postJson('/v1/documentos/protocolo-eletronico', $dados + ['referencia' => 'ficha-9', 'emolumento_max' => 65.14, 'cotacao' => $id], epdApiH($t))
        ->assertStatus(422)->assertJsonPath('errors.0', fn ($m) => str_contains($m, 'subiu'));
    expect(ConsultaLote::count())->toBe(1);
});

it('acompanha: processando no envio, protocolado com a situação, concluído no registro', function () {
    [, , $t] = epdApiConta();
    [$p, $protocolo] = epdApiPedido($this, $t);
    $this->getJson("/v1/documentos/{$protocolo}", epdApiH($t))->assertOk()->assertJsonPath('data.0.status', 'processando');

    app(E::class)->registrarProtocolo($p->fresh(), 'EP12345678');
    $this->getJson("/v1/documentos/{$protocolo}", epdApiH($t))->assertOk()
        ->assertJsonPath('data.0.status', 'protocolado')->assertJsonPath('data.0.protocolo_cartorio.protocolo_onr', 'EP12345678')
        ->assertJsonPath('data.0.protocolo_cartorio.situacao', 'andamento')->assertJsonPath('data.0.documento_url', null);

    app(E::class)->atualizarStatus($p->fresh(), ['status' => 'Nota de Exigência', 'nota_exigencia' => true]);
    $this->getJson("/v1/documentos/{$protocolo}", epdApiH($t))->assertOk()
        ->assertJsonPath('data.0.status', 'protocolado')->assertJsonPath('data.0.protocolo_cartorio.situacao', 'exigencia')
        ->assertJsonPath('data.0.protocolo_cartorio.status_cartorio', 'Nota de Exigência');

    app(E::class)->atualizarStatus($p->fresh(), ['status' => 'Registrado /Averbado']);
    $this->getJson("/v1/documentos/{$protocolo}", epdApiH($t))->assertOk()
        ->assertJsonPath('data.0.status', 'concluido')->assertJsonPath('data.0.protocolo_cartorio.situacao', 'registrado');
});

it('não enviado ao cartório: falhou, devolve tudo ao parceiro e não credita o saldo da conta parceira', function () {
    [, $owner, $t] = epdApiConta();
    [$p, $protocolo] = epdApiPedido($this, $t);

    expect(app(E::class)->estornarSemAto($p->fresh(), 'caixa do ONR'))->toBeTrue();
    $preco = (float) $p->fresh()->alvo_contexto['preco']['total'];
    $this->getJson("/v1/documentos/{$protocolo}", epdApiH($t))->assertOk()
        ->assertJsonPath('data.0.status', 'falhou')->assertJsonPath('data.0.devolvido', round($preco, 2))->assertJsonPath('data.0.em_conferencia', false);
    expect(app(App\Services\SaldoService::class)->getBalance($owner->fresh()))->toEqual(0.0)
        ->and(SaldoTransacao::where('type', 'consulta_refund')->count())->toBe(0);
});
