<?php

use App\Models\Account;
use App\Models\ConsultaLote;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Api\CartorioIsentoHoje;
use App\Services\Api\TokenApiService;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\PesquisaPreviaBensFonte;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

/*
 * Pesquisa prévia no Brasil inteiro para parceiro isento (Ficha do Imóvel, 09/12/2026): o mesmo preço do Gratuito da
 * prévia (a taxa uma vez, o cartório de cada estado), um lote de prévia por estado e um protocolo só, que junta o
 * andamento e os comprovantes num PDF. Nenhuma chamada paga: fontes falsas.
 */

/** @return array{0: Account, 1: User, 2: string} */
function nacContaParceira(): array
{
    $owner = User::factory()->create(['credits' => 0]);
    $conta = app(AccountService::class)->ensureForOwner($owner)->account;
    liberarApiTeste($owner);
    $conta->refresh();
    $texto = app(TokenApiService::class)->emitir($conta, $owner, 'Ficha', ['consultas:todas'])['texto'];
    config(['api.relatorios.contas' => [$conta->id], 'api.relatorios.isentas' => [$conta->id]]);

    return [$conta, $owner, $texto];
}

function nacH(string $t): array
{
    return ['Authorization' => 'Bearer '.$t, 'Accept' => 'application/json'];
}

function nacCorpo(array $s = []): array
{
    return array_replace(['documento' => '11144477735', 'nome' => 'MARIA DA SILVA', 'finalidade' => 'Compra de imóvel dela', 'ufs' => ['SP', 'MS']], $s);
}

/** Um PDF de verdade (o `pdfunite` não junta bytes quaisquer). */
function nacPdf(string $texto): string
{
    return \Barryvdh\DomPDF\Facade\Pdf::loadHTML('<p>'.$texto.'</p>')->output();
}

/** O lote de um estado já fechado, com o que a prévia deixou. */
function nacFilho(int $id, array $bloco, array $meta = []): void
{
    $lote = ConsultaLote::findOrFail($id);
    $lote->update(['status' => ConsultaLote::STATUS_CONCLUIDO]);
    App\Models\ConsultaResultado::where('consulta_lote_id', $id)->delete();
    $cliente = App\Models\Cliente::create(['user_id' => $lote->user_id, 'tipo_pessoa' => 'PF', 'documento' => '111444777'.random_int(10, 99), 'nome' => 'MARIA', 'ativo' => true]);
    App\Models\ConsultaResultado::create(['consulta_lote_id' => $id, 'cliente_id' => $cliente->id, 'alvo_tipo' => 'cliente',
        'resultado_dados' => ['pesquisa_previa_bens' => $bloco, '_fontes_meta' => $meta ? ['pesquisa_previa_bens' => $meta] : []],
        'status' => App\Models\ConsultaResultado::STATUS_SUCESSO, 'consultado_em' => now()]);
}

beforeEach(function () {
    Http::preventStrayRequests();
    Storage::fake('local');
    Bus::fake();
    config(['rpa.onr.cobertura_por_uf' => ['SP' => ['valor' => 7.62], 'MS' => ['valor' => 16.90], 'RJ' => ['valor' => 0]],
        'api.relatorios.isentas_teto_dia' => 500,
        'consultas.registradores.previa_nacional.habilitado' => true, 'consultas.registradores.previa_nacional.somente_admin' => false]);
    $cat = Mockery::mock(CatalogoFontesAvulsas::class, [app(FonteRegistry::class)])->makePartial();
    $cat->shouldReceive('chavesDisponiveis')->andReturn(['pesquisa_previa_bens']);
    app()->instance(CatalogoFontesAvulsas::class, $cat);
    $previa = Mockery::mock(PesquisaPreviaBensFonte::class);
    $previa->shouldReceive('motivoVendaBloqueada')->andReturn(null);
    $registry = Mockery::mock(FonteRegistry::class)->makePartial();
    $registry->shouldReceive('get')->andReturnUsing(fn (string $chave) => $chave === 'pesquisa_previa_bens' ? $previa : null);
    app()->instance(FonteRegistry::class, $registry);
});

it('orça pelo preço do Gratuito da prévia: a taxa uma vez e o cartório de cada estado, sem abrir lote', function () {
    [, , $t] = nacContaParceira();

    $this->postJson('/v1/orcamento/documento/pesquisa-nacional', nacCorpo(), nacH($t))->assertOk()
        ->assertJsonPath('data.0.taxa', 29.9)->assertJsonPath('data.0.execucao', 0.0)->assertJsonPath('data.0.emolumento', 24.52)
        ->assertJsonPath('data.0.total', 54.42)->assertJsonPath('data.0.desconto_sobre', 29.9)->assertJsonPath('data.0.piso', 9.9)
        ->assertJsonPath('data.0.liberado', true)
        ->assertJsonPath('data.0.estados', [['uf' => 'MS', 'valor' => 16.9], ['uf' => 'SP', 'valor' => 7.62]]);
    expect(ConsultaLote::count())->toBe(0);
});

it('estado sem valor de cartório conhecido ou fora da lista é recusado na porta', function (array $ufs) {
    [, , $t] = nacContaParceira();

    $this->postJson('/v1/orcamento/documento/pesquisa-nacional', nacCorpo(['ufs' => $ufs]), nacH($t))->assertStatus(422);
})->with([[['RJ']], [['XX']], [[]]]);

it('pede: um protocolo só, um lote de prévia por estado, a R$ 0; a mesma referência devolve o mesmo', function () {
    [$conta, $owner, $t] = nacContaParceira();
    $corpo = nacCorpo(['referencia' => 'ficha-9', 'emolumento_max' => 24.52]);

    $protocolo = (int) $this->postJson('/v1/documentos/pesquisa-nacional', $corpo, nacH($t))->assertStatus(202)
        ->assertJsonPath('data.0.status', 'processando')->json('data.0.protocolo');
    $this->postJson('/v1/documentos/pesquisa-nacional', $corpo, nacH($t))->assertStatus(202)->assertJsonPath('data.0.protocolo', (string) $protocolo);

    $mae = ConsultaLote::findOrFail($protocolo);
    $lotes = (array) data_get($mae->resultado_resumo, 'documento_parceiro.nacional.lotes');
    expect(ConsultaLote::count())->toBe(3)->and(array_keys($lotes))->toBe(['MS', 'SP'])
        ->and(ConsultaLote::findOrFail($lotes['SP'])->tab_id)->toBe('doc-ficha-9-SP')
        ->and(ConsultaLote::findOrFail($lotes['SP'])->origem)->toBe(ConsultaLote::ORIGEM_PARCEIRO)
        ->and(data_get($mae->resultado_resumo, 'documento_parceiro.preco.total'))->toEqual(54.42)
        ->and(app(App\Services\SaldoService::class)->getBalance($owner->fresh()))->toEqual(0.0)
        // O teto do dia conta o cartório uma vez: os estados, não o protocolo que os junta.
        ->and(app(CartorioIsentoHoje::class)->valor($conta))->toBe(24.52);
    Bus::assertBatchCount(2);
    $this->postJson('/v1/andamentos', ['documentos' => [$protocolo]], nacH($t))->assertOk()
        ->assertJsonPath("data.0.documentos.{$protocolo}.status", 'processando')
        ->assertJsonCount(1, 'data.0.documentos');
});

it('recusa se o cartório subiu depois do Pix, sem abrir nada', function () {
    [, , $t] = nacContaParceira();

    $this->postJson('/v1/documentos/pesquisa-nacional', nacCorpo(['referencia' => 'ficha-9', 'emolumento_max' => 20]), nacH($t))
        ->assertStatus(422)->assertJsonPath('errors.0', fn ($m) => str_contains($m, 'subiu'));
    expect(ConsultaLote::count())->toBe(0);
});

it('processando até o último estado; pronto junta os comprovantes num PDF e devolve só o cartório do estado que não saiu', function () {
    [, $owner, $t] = nacContaParceira();
    $protocolo = (int) $this->postJson('/v1/documentos/pesquisa-nacional', nacCorpo(['referencia' => 'ficha-9', 'emolumento_max' => 24.52]), nacH($t))
        ->json('data.0.protocolo');
    $lotes = (array) data_get(ConsultaLote::findOrFail($protocolo)->resultado_resumo, 'documento_parceiro.nacional.lotes');

    $this->getJson("/v1/documentos/{$protocolo}", nacH($t))->assertOk()->assertJsonPath('data.0.status', 'processando');

    Storage::disk('local')->put($sp = "comprovantes/{$owner->id}/previa-sp.pdf", nacPdf('SP'));
    nacFilho($lotes['SP'], ['comprovante_arquivo' => $sp, 'status_consulta' => 'CONCLUIDO']);
    $this->getJson("/v1/documentos/{$protocolo}", nacH($t))->assertOk()->assertJsonPath('data.0.status', 'processando');

    nacFilho($lotes['MS'], ['mensagem' => 'O cartório não respondeu.'], ['billable' => false, 'status' => 'fatal']);
    $this->getJson("/v1/documentos/{$protocolo}", nacH($t))->assertOk()
        ->assertJsonPath('data.0.status', 'pronto')->assertJsonPath('data.0.devolvido', 16.9)->assertJsonPath('data.0.devolvido_cartorio', 16.9)
        ->assertJsonPath('data.0.em_conferencia', false)->assertJsonPath('data.0.documento_url', "/v1/documentos/{$protocolo}/arquivo");
    expect($this->get("/v1/documentos/{$protocolo}/arquivo", nacH($t))->assertOk()->streamedContent())->toStartWith('%PDF-');
});

it('dois estados prontos saem num PDF só, com as páginas dos dois', function () {
    [, $owner, $t] = nacContaParceira();
    $protocolo = (int) $this->postJson('/v1/documentos/pesquisa-nacional', nacCorpo(['referencia' => 'ficha-9', 'emolumento_max' => 24.52]), nacH($t))
        ->json('data.0.protocolo');
    $lotes = (array) data_get(ConsultaLote::findOrFail($protocolo)->resultado_resumo, 'documento_parceiro.nacional.lotes');
    foreach ($lotes as $uf => $id) {
        Storage::disk('local')->put($p = "comprovantes/{$owner->id}/previa-{$uf}.pdf", nacPdf($uf));
        nacFilho($id, ['comprovante_arquivo' => $p, 'status_consulta' => 'CONCLUIDO']);
    }

    $this->getJson("/v1/documentos/{$protocolo}", nacH($t))->assertOk()->assertJsonPath('data.0.status', 'pronto')->assertJsonPath('data.0.devolvido', 0.0);
    $pdf = $this->get("/v1/documentos/{$protocolo}/arquivo", nacH($t))->assertOk()->streamedContent();
    expect(preg_match_all('#/Type\s*/Page[^s]#', $pdf))->toBe(2);
});

it('nenhum estado saiu sem cobrança: falhou e devolve tudo; com sinal de cobrança, fica em conferência', function () {
    [, $owner, $t] = nacContaParceira();
    $protocolo = (int) $this->postJson('/v1/documentos/pesquisa-nacional', nacCorpo(['referencia' => 'ficha-9', 'emolumento_max' => 24.52]), nacH($t))
        ->json('data.0.protocolo');
    $lotes = (array) data_get(ConsultaLote::findOrFail($protocolo)->resultado_resumo, 'documento_parceiro.nacional.lotes');
    foreach ($lotes as $id) {
        nacFilho($id, ['mensagem' => 'Não respondeu.'], ['billable' => false, 'status' => 'fatal']);
    }
    $this->getJson("/v1/documentos/{$protocolo}", nacH($t))->assertOk()
        ->assertJsonPath('data.0.status', 'falhou')->assertJsonPath('data.0.devolvido', 54.42)->assertJsonPath('data.0.devolvido_cartorio', 24.52);

    App\Models\ProvedorCusto::create(['provedor' => 'onr', 'slug' => 'previa', 'fonte_chave' => 'pesquisa_previa_bens', 'custo_reais' => 7.62,
        'billable' => true, 'consulta_lote_id' => $lotes['SP'], 'created_at' => now()]);
    $this->getJson("/v1/documentos/{$protocolo}", nacH($t))->assertOk()
        ->assertJsonPath('data.0.status', 'falhou')->assertJsonPath('data.0.em_conferencia', true)->assertJsonPath('data.0.devolvido', 16.9);
});

it('fechada a pesquisa nacional, o parceiro também não pede', function () {
    [, , $t] = nacContaParceira();
    config(['consultas.registradores.previa_nacional.somente_admin' => true]);

    $this->postJson('/v1/orcamento/documento/pesquisa-nacional', nacCorpo(), nacH($t))->assertOk()->assertJsonPath('data.0.liberado', false);
    $this->postJson('/v1/documentos/pesquisa-nacional', nacCorpo(['referencia' => 'ficha-9', 'emolumento_max' => 24.52]), nacH($t))->assertStatus(422);
    expect(ConsultaLote::count())->toBe(0);
});

it('o teto segura a pesquisa nacional inteira e retoma as UFs uma vez', function () {
    [$conta, , $t] = nacContaParceira();
    config(['api.relatorios.isentas_teto_dia' => 20]);
    $corpo = nacCorpo(['referencia' => 'ficha-9', 'emolumento_max' => 24.52]);
    $this->postJson('/v1/documentos/pesquisa-nacional', $corpo, nacH($t))->assertStatus(202)
        ->assertJsonPath('data.0.espera', 'cartorio');
    Bus::assertNothingBatched();
    $this->artisan('parceiro:liberar-teto 10')->assertSuccessful();
    $this->artisan('parceiro:retomar-teto')->assertSuccessful();
    Bus::assertBatchCount(2);
    expect(app(CartorioIsentoHoje::class)->valor($conta))->toBe(24.52);
});
