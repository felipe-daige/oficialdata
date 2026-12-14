<?php

use App\Models\Account;
use App\Models\CertidaoPedido;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Api\TokenApiService;
use App\Services\Consultas\Cartorio\CertidaoRiTipoPedido as T;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

/* Certidões por tipo do RI Digital pela API de documentos (parceiro isento). Robô falso: a cotação é gravada à mão. */

/** @return array{0: Account, 1: string} */
function certApiConta(bool $isenta = true): array
{
    $owner = User::factory()->create(['credits' => 0, 'cpf' => null, 'cnpj' => null]);
    $conta = app(AccountService::class)->ensureForOwner($owner)->account;
    liberarApiTeste($owner);
    $texto = app(TokenApiService::class)->emitir($conta->fresh(), $owner, 'Ficha', ['consultas:todas'])['texto'];
    config(['api.relatorios.contas' => [$conta->id], 'api.relatorios.isentas' => $isenta ? [$conta->id] : []]);

    return [$conta->fresh(), $texto];
}

function certApiH(string $t): array
{
    return ['Authorization' => 'Bearer '.$t, 'Accept' => 'application/json'];
}

function certApiDados(array $mais = []): array
{
    return $mais + ['uf' => 'SP', 'municipio' => 'São Paulo', 'cartorio' => 1, 'pedido_por' => '4', 'campos' => ['matricula' => '019.097'], 'finalidade' => '2'];
}

function certApiCotar(CertidaoPedido $p, float $emolumento = 57.57): void
{
    app(T::class)->registrarCotacao($p, ['estado' => 'SUCESSO', 'modo' => 'tabelado', 'emolumento' => $emolumento, 'prazo' => '5 Dia(s) útel(eis)']);
}

beforeEach(function () {
    Http::preventStrayRequests();
    Queue::fake();
    Storage::fake('local');
    config(['consultas.registradores.certidoes_tipo.habilitado' => true, 'consultas.registradores.certidoes_tipo.somente_admin' => false,
        'consultas.registradores.certidoes_tipo.limite_pedidos' => -1, 'api.relatorios.isentas_teto_dia' => 500]);
    $this->url = '/v1/orcamento/certidao/registradores_certidao_onus';
    $this->pedir = '/v1/documentos/certidao/registradores_certidao_onus';
});

it('abre a cotação sem cobrar e responde cotando', function () {
    [, $t] = certApiConta();
    $id = $this->postJson($this->url, certApiDados(), certApiH($t))->assertStatus(202)
        ->assertJsonPath('data.0.status', 'cotando')->assertJsonPath('header.billable', false)->json('data.0.cotacao');

    expect(CertidaoPedido::findOrFail($id)->estado)->toBe(T::COTANDO)->and(SaldoTransacao::count())->toBe(0);
});

it('consulta a cotação: cotando, cotada com o preço do Gratuito, e vencida', function () {
    [, $t] = certApiConta();
    $id = $this->postJson($this->url, certApiDados(), certApiH($t))->json('data.0.cotacao');
    $this->getJson('/v1/orcamento/certidao/cotacoes/'.$id, certApiH($t))->assertOk()->assertJsonPath('data.0.status', 'cotando');

    certApiCotar(CertidaoPedido::findOrFail($id));
    $this->getJson('/v1/orcamento/certidao/cotacoes/'.$id, certApiH($t))->assertOk()
        ->assertJsonPath('data.0.status', 'cotada')->assertJsonPath('data.0.taxa', 39.9)->assertJsonPath('data.0.execucao', 0.0)
        ->assertJsonPath('data.0.emolumento', 57.57)->assertJsonPath('data.0.nosso', 39.9)->assertJsonPath('data.0.total', 97.47)
        ->assertJsonPath('data.0.desconto_sobre', 39.9)->assertJsonPath('data.0.piso', 19.9)->assertJsonPath('data.0.liberado', true)
        ->assertJsonPath('data.0.prazo', 'em até 5 dias úteis')->assertJsonPath('data.0.versao', fn ($v) => is_string($v) && $v !== '');

    $this->travel(61)->minutes();
    $this->getJson('/v1/orcamento/certidao/cotacoes/'.$id, certApiH($t))->assertOk()->assertJsonPath('data.0.status', 'vencida');
});

it('cotação que falhou diz o motivo, e a de outra conta não aparece', function () {
    [, $t] = certApiConta();
    $id = $this->postJson($this->url, certApiDados(), certApiH($t))->json('data.0.cotacao');
    app(T::class)->falharCotacao(CertidaoPedido::findOrFail($id), 'Este cartório não oferece esta certidão.');

    $this->getJson('/v1/orcamento/certidao/cotacoes/'.$id, certApiH($t))->assertOk()
        ->assertJsonPath('data.0.status', 'falhou')->assertJsonPath('data.0.motivo', 'Este cartório não oferece esta certidão.');
    app('auth')->forgetGuards();
    [, $outro] = certApiConta();
    $this->getJson('/v1/orcamento/certidao/cotacoes/'.$id, certApiH($outro))->assertNotFound();
});

it('o pedido adota a cotação válida e confirma sem cobrar; a mesma referência devolve o mesmo protocolo', function () {
    [, $t] = certApiConta();
    $id = $this->postJson($this->url, certApiDados(), certApiH($t))->json('data.0.cotacao');
    certApiCotar(CertidaoPedido::findOrFail($id));
    $corpo = certApiDados(['referencia' => 'ficha-1', 'emolumento_max' => 57.57, 'cotacao' => $id, 'solicitante' => ['documento' => '52998224725', 'nome' => 'ANA']]);

    $a = $this->postJson($this->pedir, $corpo, certApiH($t))->assertStatus(202)->assertJsonPath('data.0.status', 'processando')->json('data.0.protocolo');
    $b = $this->postJson($this->pedir, $corpo, certApiH($t))->assertStatus(202)->json('data.0.protocolo');

    $lote = ConsultaLote::findOrFail((int) $a);
    expect($b)->toBe($a)->and($lote->origem)->toBe(ConsultaLote::ORIGEM_PARCEIRO)->and(ConsultaLote::count())->toBe(1)
        ->and(CertidaoPedido::findOrFail($id)->estado)->toBe(T::ENVIANDO)->and(SaldoTransacao::count())->toBe(0);
});

it('sem cotação válida o pedido cota de novo e responde cotando; cotado, confirma', function () {
    [, $t] = certApiConta();
    $corpo = certApiDados(['referencia' => 'ficha-2', 'emolumento_max' => 60, 'solicitante' => ['documento' => '52998224725', 'nome' => 'ANA']]);

    $this->postJson($this->pedir, $corpo, certApiH($t))->assertStatus(202)->assertJsonPath('data.0.status', 'cotando')->assertJsonPath('data.0.protocolo', null);
    $this->postJson($this->pedir, $corpo, certApiH($t))->assertStatus(202)->assertJsonPath('data.0.status', 'cotando');
    $nova = CertidaoPedido::where('correlacao->parceiro->referencia', 'ficha-2')->sole();
    certApiCotar($nova);

    $this->postJson($this->pedir, $corpo, certApiH($t))->assertStatus(202)->assertJsonPath('data.0.status', 'processando')
        ->assertJsonPath('data.0.protocolo', fn ($p) => $p !== null);
    expect($nova->fresh()->estado)->toBe(T::ENVIANDO);
});

it('cotação vencida na hora do pedido é refeita; cotação que falhou recusa', function () {
    [, $t] = certApiConta();
    $id = $this->postJson($this->url, certApiDados(), certApiH($t))->json('data.0.cotacao');
    certApiCotar(CertidaoPedido::findOrFail($id));
    $this->travel(61)->minutes();
    $corpo = certApiDados(['referencia' => 'ficha-3', 'emolumento_max' => 57.57, 'cotacao' => $id, 'solicitante' => ['documento' => '52998224725', 'nome' => 'ANA']]);

    $this->postJson($this->pedir, $corpo, certApiH($t))->assertStatus(202)->assertJsonPath('data.0.status', 'cotando');
    $refeita = CertidaoPedido::where('correlacao->parceiro->referencia', 'ficha-3')->sole();
    expect($refeita->id)->not->toBe($id);

    app(T::class)->falharCotacao($refeita, 'Este cartório calcula o valor depois do pedido.');
    $this->postJson($this->pedir, $corpo, certApiH($t))->assertStatus(422)->assertJsonPath('errors.0', 'Este cartório calcula o valor depois do pedido.');
});

it('o cartório acima do que o cliente pagou recusa, sem lote', function () {
    [, $t] = certApiConta();
    $id = $this->postJson($this->url, certApiDados(), certApiH($t))->json('data.0.cotacao');
    certApiCotar(CertidaoPedido::findOrFail($id), 70.00);

    $this->postJson($this->pedir, certApiDados(['referencia' => 'ficha-4', 'emolumento_max' => 57.57, 'cotacao' => $id,
        'solicitante' => ['documento' => '52998224725', 'nome' => 'ANA']]), certApiH($t))->assertStatus(422);
    expect(ConsultaLote::count())->toBe(0);
});

it('a situação do lote vem do pedido da certidão', function () {
    [$conta, $t] = certApiConta();
    $id = $this->postJson($this->url, certApiDados(), certApiH($t))->json('data.0.cotacao');
    certApiCotar(CertidaoPedido::findOrFail($id));
    $protocolo = $this->postJson($this->pedir, certApiDados(['referencia' => 'ficha-6', 'emolumento_max' => 57.57, 'cotacao' => $id,
        'solicitante' => ['documento' => '52998224725', 'nome' => 'ANA']]), certApiH($t))->json('data.0.protocolo');
    $p = CertidaoPedido::findOrFail($id);
    $ver = fn () => $this->getJson('/v1/documentos/'.$protocolo, certApiH($t))->assertOk();

    // Enviando ao cartório: em andamento, nunca falha.
    $ver()->assertJsonPath('data.0.status', 'processando');

    // Protocolado: em emissão.
    app(T::class)->registrarProtocolo($p, 'P26120100001D');
    $ver()->assertJsonPath('data.0.status', 'processando');

    // Falhou depois do protocolo: o cartório cobrou, a equipe decide.
    $p->fresh()->update(['estado' => CertidaoPedido::FALHOU]);
    $ver()->assertJsonPath('data.0.status', 'falhou')->assertJsonPath('data.0.em_conferencia', true)->assertJsonPath('data.0.devolvido', 0.0);

    // Entregue com o comprovante: pronto.
    $caminho = "comprovantes/{$conta->owner_user_id}/onus.pdf";
    Storage::disk('local')->put($caminho, '%PDF-1.4 onus');
    $r = ConsultaResultado::where('consulta_lote_id', (int) $protocolo)->firstOrFail();
    $r->update(['resultado_dados' => [$p->tipo => ['status_consulta' => 'CONCLUIDO', 'comprovante_arquivo' => $caminho]]]);
    $p->fresh()->update(['estado' => CertidaoPedido::BAIXADA]);
    $ver()->assertJsonPath('data.0.status', 'pronto');
});

it('estornada sem ato: falhou com tudo de volta ao parceiro', function () {
    [, $t] = certApiConta();
    $id = $this->postJson($this->url, certApiDados(), certApiH($t))->json('data.0.cotacao');
    certApiCotar(CertidaoPedido::findOrFail($id));
    $protocolo = $this->postJson($this->pedir, certApiDados(['referencia' => 'ficha-7', 'emolumento_max' => 57.57, 'cotacao' => $id,
        'solicitante' => ['documento' => '52998224725', 'nome' => 'ANA']]), certApiH($t))->json('data.0.protocolo');

    app(T::class)->estornarSemAto(CertidaoPedido::findOrFail($id), 'o robô recusou antes do ato');

    $this->getJson('/v1/documentos/'.$protocolo, certApiH($t))->assertOk()->assertJsonPath('data.0.status', 'falhou')
        ->assertJsonPath('data.0.em_conferencia', false)->assertJsonPath('data.0.devolvido', 97.47);
});

it('conta não isenta recebe 403', function () {
    [, $t] = certApiConta(isenta: false);
    $this->postJson($this->url, certApiDados(), certApiH($t))->assertForbidden();
});

it('a certidão por tipo sai sem o requerente, como a matrícula e o inteiro teor', function () {
    foreach (App\Support\Onr\CertidoesRiTipo::PRODUTOS as $chave => $_) {
        expect(App\Services\Consultas\Cartorio\DocumentoSemRequerente::aceitaFonte($chave))->toBeTrue();
    }

    [$conta, $t] = certApiConta();
    $id = $this->postJson($this->url, certApiDados(), certApiH($t))->json('data.0.cotacao');
    certApiCotar(CertidaoPedido::findOrFail($id));
    $protocolo = $this->postJson($this->pedir, certApiDados(['referencia' => 'ficha-8', 'emolumento_max' => 57.57, 'cotacao' => $id,
        'solicitante' => ['documento' => '52998224725', 'nome' => 'ANA']]), certApiH($t))->json('data.0.protocolo');
    $caminho = "comprovantes/{$conta->owner_user_id}/onus.pdf";
    Storage::disk('local')->put($caminho, '%PDF-1.4 onus');
    ConsultaResultado::where('consulta_lote_id', (int) $protocolo)->firstOrFail()
        ->update(['resultado_dados' => ['registradores_certidao_onus' => ['comprovante_arquivo' => $caminho]]]);
    $cortado = tempnam(sys_get_temp_dir(), 'doc');
    file_put_contents($cortado, '%PDF-1.4 sem requerente');
    $corte = Mockery::mock(App\Services\Consultas\Cartorio\DocumentoSemRequerente::class);
    $corte->shouldReceive('resposta')->once()->andReturn(new Symfony\Component\HttpFoundation\BinaryFileResponse($cortado));
    app()->instance(App\Services\Consultas\Cartorio\DocumentoSemRequerente::class, $corte);

    $r = $this->get('/v1/documentos/'.$protocolo.'/arquivo', certApiH($t))->assertOk();
    expect($r->baseResponse->getFile()->getContent())->toBe('%PDF-1.4 sem requerente');
});
