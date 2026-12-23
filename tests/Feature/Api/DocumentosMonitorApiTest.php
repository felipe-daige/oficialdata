<?php

use App\Jobs\AndarMonitorRegistralJob;
use App\Models\Account;
use App\Models\CertidaoPedido;
use App\Models\ConsultaLote;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Api\TokenApiService;
use App\Services\Consultas\Cartorio\MonitorRegistral as M;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

/*
 * Monitor registral pela API de documentos (parceiro isento, Ficha do Imóvel, 09/12/2026): a cotação no robô como
 * as certidões, a confirmação sem débito e o acompanhamento em `monitorando` até `concluido`. Robô falso.
 */

/** @return array{0: Account, 1: User, 2: string} */
function monApiConta(): array
{
    $owner = User::factory()->create(['credits' => 0, 'cpf' => null, 'cnpj' => null]);
    $conta = app(AccountService::class)->ensureForOwner($owner)->account;
    liberarApiTeste($owner);
    $texto = app(TokenApiService::class)->emitir($conta->fresh(), $owner, 'Ficha', ['consultas:todas'])['texto'];
    config(['api.relatorios.contas' => [$conta->id], 'api.relatorios.isentas' => [$conta->id]]);

    return [$conta->fresh(), $owner, $texto];
}

function monApiH(string $t): array
{
    return ['Authorization' => 'Bearer '.$t, 'Accept' => 'application/json'];
}

function monApiDados(array $mais = []): array
{
    return $mais + ['uf' => 'SP', 'municipio' => 'Sao Paulo', 'cartorio' => 1, 'matricula' => '12345',
        'solicitante' => ['documento' => '52998224725', 'nome' => 'Ana Souza']];
}

function monApiCotar(CertidaoPedido $p, float $valor = 70.40): void
{
    app(M::class)->registrarCotacao($p, ['estado' => 'SUCESSO', 'valor' => $valor, 'inicio' => '09/12/2026', 'termino' => '08/01/2027']);
}

/** Cota e confirma pela API; devolve o pedido e o protocolo. */
function monApiPedido(object $teste, string $t): array
{
    $id = (int) $teste->postJson('/v1/orcamento/documento/monitor-registral', monApiDados(), monApiH($t))->json('data.0.cotacao');
    monApiCotar(CertidaoPedido::findOrFail($id));
    $protocolo = (int) $teste->postJson('/v1/documentos/monitor-registral', monApiDados(['referencia' => 'ficha-7', 'emolumento_max' => 70.40, 'cotacao' => $id]),
        monApiH($t))->assertStatus(202)->json('data.0.protocolo');

    return [CertidaoPedido::findOrFail($id), $protocolo];
}

beforeEach(function () {
    Http::preventStrayRequests();
    Queue::fake();
    Storage::fake('local');
    config(['consultas.registradores.monitor.habilitado' => true, 'consultas.registradores.monitor.somente_admin' => false,
        'api.relatorios.isentas_teto_dia' => 500]);
});

it('abre a cotação sem cobrar e responde cotando', function () {
    [, $owner, $t] = monApiConta();
    $id = $this->postJson('/v1/orcamento/documento/monitor-registral', monApiDados(), monApiH($t))->assertStatus(202)
        ->assertJsonPath('data.0.status', 'cotando')->assertJsonPath('header.billable', false)->json('data.0.cotacao');

    $p = CertidaoPedido::findOrFail($id);
    expect($p->estado)->toBe(M::COTANDO)->and($p->correlacao['parceiro']['conta'] ?? null)->not->toBeNull()
        ->and($p->alvo_contexto['matricula'])->toBe('12345')->and(SaldoTransacao::count())->toBe(0)->and(ConsultaLote::count())->toBe(0);
    Queue::assertPushed(AndarMonitorRegistralJob::class, fn ($j) => $j->passo === 'cotar' && $j->pedidoId === (int) $id);
});

it('cotada mostra o preço do Gratuito (taxa do inteiro teor) e o período; vencida depois de 60 minutos', function () {
    [, , $t] = monApiConta();
    $id = $this->postJson('/v1/orcamento/documento/monitor-registral', monApiDados(), monApiH($t))->json('data.0.cotacao');
    $this->getJson('/v1/orcamento/certidao/cotacoes/'.$id, monApiH($t))->assertOk()->assertJsonPath('data.0.status', 'cotando');

    monApiCotar(CertidaoPedido::findOrFail($id));
    $this->getJson('/v1/orcamento/certidao/cotacoes/'.$id, monApiH($t))->assertOk()
        ->assertJsonPath('data.0.status', 'cotada')->assertJsonPath('data.0.taxa', 39.9)->assertJsonPath('data.0.emolumento', 70.4)
        ->assertJsonPath('data.0.total', 110.3)->assertJsonPath('data.0.desconto_sobre', 39.9)->assertJsonPath('data.0.piso', 19.9)
        ->assertJsonPath('data.0.liberado', true)->assertJsonPath('data.0.prazo', 'de 09/12/2026 a 08/01/2027');

    $this->travel(61)->minutes();
    $this->getJson('/v1/orcamento/certidao/cotacoes/'.$id, monApiH($t))->assertOk()->assertJsonPath('data.0.status', 'vencida');
});

it('pede com a cotação mostrada: lote a R$ 0, sem débito, e a mesma referência devolve o mesmo', function () {
    [, $owner, $t] = monApiConta();
    [$p, $protocolo] = monApiPedido($this, $t);

    $this->postJson('/v1/documentos/monitor-registral', monApiDados(['referencia' => 'ficha-7', 'emolumento_max' => 70.40, 'cotacao' => $p->id]), monApiH($t))
        ->assertStatus(202)->assertJsonPath('data.0.protocolo', (string) $protocolo);
    $lote = ConsultaLote::findOrFail($protocolo);
    expect($p->fresh()->estado)->toBe(M::ENVIANDO)->and($lote->origem)->toBe(ConsultaLote::ORIGEM_PARCEIRO)
        ->and((float) $lote->creditos_cobrados)->toBe(0.0)->and(data_get($lote->resultado_resumo, 'documento_parceiro.preco.total'))->toEqual(110.3)
        ->and(app(App\Services\SaldoService::class)->getBalance($owner->fresh()))->toEqual(0.0)
        ->and(ConsultaLote::count())->toBe(1);
    Queue::assertPushed(AndarMonitorRegistralJob::class, fn ($j) => $j->passo === 'enviar' && $j->pedidoId === $p->id && $j->queue === 'parceiro');
});

it('cartório subiu depois do Pix, ou fora da lista: recusa sem abrir nada', function () {
    [, , $t] = monApiConta();
    $this->postJson('/v1/orcamento/documento/monitor-registral', monApiDados(['cartorio' => 999]), monApiH($t))->assertStatus(422);
    $this->postJson('/v1/orcamento/documento/monitor-registral', monApiDados(['uf' => 'BA', 'municipio' => 'Salvador']), monApiH($t))->assertStatus(422);
    $id = (int) $this->postJson('/v1/orcamento/documento/monitor-registral', monApiDados(), monApiH($t))->json('data.0.cotacao');
    monApiCotar(CertidaoPedido::findOrFail($id), 80.00);

    $this->postJson('/v1/documentos/monitor-registral', monApiDados(['referencia' => 'ficha-7', 'emolumento_max' => 70.40, 'cotacao' => $id]), monApiH($t))
        ->assertStatus(422)->assertJsonPath('errors.0', fn ($m) => str_contains($m, 'subiu'));
    expect(ConsultaLote::count())->toBe(0);
});

it('acompanha: processando no envio, monitorando com o protocolo e o período, concluído com o motivo', function () {
    [, , $t] = monApiConta();
    [$p, $protocolo] = monApiPedido($this, $t);
    $this->getJson("/v1/documentos/{$protocolo}", monApiH($t))->assertOk()->assertJsonPath('data.0.status', 'processando');

    $this->travel(10)->seconds();
    app(M::class)->registrarProtocolo($p->fresh(), 'MR123456');
    $this->postJson('/v1/andamentos', ['documentos' => [(int) $protocolo]], monApiH($t))->assertOk()
        ->assertJsonPath("data.0.documentos.{$protocolo}.status", 'monitorando')
        ->assertJsonPath("data.0.documentos.{$protocolo}.atualizado_em", $p->fresh()->updated_at->toIso8601String());
    $this->getJson("/v1/documentos/{$protocolo}", monApiH($t))->assertOk()
        ->assertJsonPath('data.0.status', 'monitorando')->assertJsonPath('data.0.monitor.protocolo_onr', 'MR123456')
        ->assertJsonPath('data.0.monitor.inicio', '09/12/2026')->assertJsonPath('data.0.monitor.termino', '08/01/2027')
        ->assertJsonPath('data.0.documento_url', null);

    $this->travelTo(\Carbon\Carbon::create(2026, 12, 20, 12, 0, 0, 'America/Sao_Paulo'));
    app(M::class)->atualizarStatus($p->fresh(), 'Finalizado');
    $this->getJson("/v1/documentos/{$protocolo}", monApiH($t))->assertOk()
        ->assertJsonPath('data.0.status', 'concluido')->assertJsonPath('data.0.monitor.encerramento', 'ocorrencia')
        ->assertJsonPath('data.0.devolvido', 0.0);
});

it('não enviado ao cartório: falhou, devolve tudo ao parceiro e não credita o saldo da conta parceira', function () {
    [, $owner, $t] = monApiConta();
    [$p, $protocolo] = monApiPedido($this, $t);

    expect(app(M::class)->estornarSemAto($p->fresh(), 'caixa do ONR'))->toBeTrue();
    $this->getJson("/v1/documentos/{$protocolo}", monApiH($t))->assertOk()
        ->assertJsonPath('data.0.status', 'falhou')->assertJsonPath('data.0.devolvido', 110.3)->assertJsonPath('data.0.em_conferencia', false);
    expect(app(App\Services\SaldoService::class)->getBalance($owner->fresh()))->toEqual(0.0)
        ->and(SaldoTransacao::where('type', 'consulta_refund')->count())->toBe(0);
});
