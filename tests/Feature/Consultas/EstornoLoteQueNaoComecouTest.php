<?php

use App\Jobs\ProcessarConsultaJob;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\User;
use App\Services\Consultas\FecharLoteService;
use App\Services\Consultas\Persistencia\PersistenciaCnpj;
use App\Services\SaldoService;
use Illuminate\Support\Facades\Http;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/*
 * O lote cujo job morre ANTES da primeira linha de `consulta_resultados` (lote 1167, 23/11/2026).
 *
 * A rede "cobrou e não entregou nada" exigia ao menos uma linha de alvo, que é o job quem grava.
 * Com a fila quebrada nenhum job chegou lá: o lote expirou como erro e o dinheiro ficou retido.
 */
function loteCobradoSemResultado(array $sobrescreve = []): array
{
    [$loteId, $participanteId, $userId] = montarLoteParticipante();
    ConsultaLote::find($loteId)->forceFill(array_merge([
        'fontes_selecionadas' => ['cnd_federal'],
        'creditos_cobrados' => 69.58,
        'resultado_resumo' => ['modo' => 'avulsa_fontes', 'engine' => 'laravel'],
    ], $sobrescreve))->save();

    return [$loteId, $participanteId, $userId];
}

function saldoDoUsuario(int $userId): float
{
    return round((float) app(SaldoService::class)->getBalance(User::find($userId)), 2);
}

it('devolve o lote inteiro quando o job morreu antes de gravar qualquer resultado', function () {
    [$loteId, , $userId] = loteCobradoSemResultado();
    $antes = saldoDoUsuario($userId);

    app(FecharLoteService::class)->fechar($loteId);

    expect(saldoDoUsuario($userId))->toBe(round($antes + 69.58, 2))
        ->and(ConsultaLote::find($loteId)->totalEstornado())->toBe(69.58);
});

it('a expiração devolve o valor uma vez só e marca o lote como erro', function () {
    config(['consultas.lote.stale_minutos' => 20]);
    [$loteId, , $userId] = loteCobradoSemResultado(['created_at' => now()->subMinutes(45)]);
    $antes = saldoDoUsuario($userId);

    $this->artisan('consultas:expirar-travados')->assertSuccessful();
    app(FecharLoteService::class)->fechar($loteId);

    expect(saldoDoUsuario($userId))->toBe(round($antes + 69.58, 2))
        ->and(ConsultaLote::find($loteId)->error_code)->toBe('lote_expirado');
});

it('lote já encerrado antes da correção não é estornado em retroativo', function () {
    [$loteId, , $userId] = loteCobradoSemResultado([
        'status' => ConsultaLote::STATUS_ERRO, 'error_code' => 'lote_expirado',
    ]);
    $antes = saldoDoUsuario($userId);

    app(FecharLoteService::class)->fechar($loteId);

    expect(saldoDoUsuario($userId))->toBe($antes);
});

// Clearance entrega em nfe_consultas/cte_consultas; página adicional e ficha da JUCESP entregam no
// resultado de ORIGEM. Nenhum dos três grava linha no próprio lote, e cada um tem estorno próprio.
it('lote que entrega fora de consulta_resultados não é devolvido por falta de linha', function (array $lote) {
    [$loteId, , $userId] = loteCobradoSemResultado($lote);
    $antes = saldoDoUsuario($userId);

    app(FecharLoteService::class)->fechar($loteId);

    expect(saldoDoUsuario($userId))->toBe($antes);
})->with([
    'clearance' => [['fontes_selecionadas' => null, 'resultado_resumo' => ['tier' => 'basico']]],
    'páginas adicionais' => [['resultado_resumo' => ['modo' => 'expansao_paginas', 'resultado_origem_id' => 1]]],
    'ficha da JUCESP' => [['resultado_resumo' => ['modo' => 'emissao_ficha_jucesp', 'resultado_origem_id' => 1]]],
]);

function rodarJobAvulso(int $loteId, int $participanteId, int $userId): void
{
    ProcessarConsultaJob::dispatchSync(
        loteId: $loteId, alvoTipo: 'participante', alvoId: $participanteId, userId: $userId, tabId: 'tab-test',
        consultasIncluidas: ['cnd_federal'], alvo: ['cnpj' => '19131243000197'],
        etapas: ['Preparando', 'Federais'], somenteFontes: ['cnd_federal'],
    );
}

// O lote à la carte sempre leva `somenteFontes`, então o guard da passada original não o alcança: o job
// que só estava na fila rodaria (e pagaria emolumento) depois de o valor ter voltado ao cliente.
it('job à la carte que chega depois de o lote expirar sem resultado não chama provedor', function () {
    [$loteId, $participanteId, $userId] = loteCobradoSemResultado([
        'status' => ConsultaLote::STATUS_ERRO, 'error_code' => 'lote_expirado',
    ]);
    config(['consultas.infosimples_ativo' => true, 'consultas.providers.infosimples.token' => 'tok']);
    Http::fake();

    rodarJobAvulso($loteId, $participanteId, $userId);

    Http::assertNothingSent();
    expect(ConsultaResultado::where('consulta_lote_id', $loteId)->exists())->toBeFalse();
});

it('o reteste de uma fonte em lote expirado que chegou a rodar continua valendo', function () {
    [$loteId, $participanteId, $userId] = loteCobradoSemResultado([
        'status' => ConsultaLote::STATUS_ERRO, 'error_code' => 'lote_expirado',
    ]);
    app(PersistenciaCnpj::class)->gravarContextoAlvo($loteId, 'participante', $participanteId, [
        'documento' => '19131243000197', 'tipo_pessoa' => 'PJ',
    ]);
    config(['consultas.infosimples_ativo' => true, 'consultas.providers.infosimples.token' => 'tok']);
    Http::fake(['api.infosimples.com/*' => Http::response([
        'code' => 612, 'code_message' => 'Nada encontrado',
        'header' => ['billable' => true, 'price' => '0.25'], 'errors' => ['x'], 'data' => [],
    ], 200)]);

    rodarJobAvulso($loteId, $participanteId, $userId);

    Http::assertSentCount(1);
});
