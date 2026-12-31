<?php

use App\Jobs\ProcessarConsultaJob;
use App\Models\ConsultaResultado;
use App\Support\Pdf\Comprovante;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

/**
 * 🔴 Lote 628: o primeiro BCB positivo da base saiu sem comprovante. A InfoSimples só devolve
 * documento no `612` (sem valores); no `200` (com valores) o `site_receipt` vem `null` — medido em
 * smoke pago de 2026-09-13. O job arquivava o recibo quando havia e gerava evidência só para
 * "nada consta", então o achado, que é o desfecho que o cliente mais precisa guardar, ficava sem
 * peça.
 */
beforeEach(function () {
    Storage::fake('local');
    config([
        'consultas.comprovantes.arquivar' => true,
        'consultas.infosimples_ativo' => true,
        'consultas.providers.infosimples.token' => 'token-de-teste',
        'consultas.providers.infosimples.base_url' => 'https://api.infosimples.test/api/v2/consultas',
        'consultas.providers.infosimples.rate_limit_por_segundo' => 0,
        'consultas.fontes.bcb_valores_receber' => 1.00,
        'advocacia.fontes_publicas_liberadas' => ['bcb_valores_receber'],
        'consultas.retry.auto.max_tentativas' => 0,
    ]);
});

function rodarBcbPf(array $respostaInfoSimples): array
{
    Http::fake([
        '*bcb/valores-receber*' => Http::response($respostaInfoSimples),
        '*recibo-bcb*' => Http::response('%PDF-1.4 recibo da origem', 200, ['Content-Type' => 'application/pdf']),
    ]);

    $user = \App\Models\User::factory()->create();
    $clienteId = DB::table('clientes')->insertGetId([
        'user_id' => $user->id, 'razao_social' => 'ESCRITORIO', 'documento' => '00000000000100',
        'is_empresa_propria' => true, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $participanteId = DB::table('participantes')->insertGetId([
        'user_id' => $user->id, 'cliente_id' => $clienteId, 'documento' => '52998224725',
        'razao_social' => 'TITULAR DE TESTE', 'created_at' => now(), 'updated_at' => now(),
    ]);
    $loteId = DB::table('consulta_lotes')->insertGetId([
        'user_id' => $user->id, 'cliente_id' => $clienteId, 'status' => 'processando',
        'total_participantes' => 1, 'creditos_cobrados' => 0, 'tab_id' => 'tab-bcb',
        'created_at' => now(), 'updated_at' => now(),
    ]);

    ProcessarConsultaJob::dispatchSync(
        loteId: $loteId,
        alvoTipo: 'participante',
        alvoId: $participanteId,
        userId: $user->id,
        tabId: 'tab-bcb',
        consultasIncluidas: ['bcb_valores_receber'],
        alvo: [
            'cpf' => '52998224725', 'documento' => '52998224725', 'tipo_pessoa' => 'PF',
            'birthdate' => '1985-10-10', 'nome' => 'Titular de Teste',
        ],
        etapas: ['Preparando consulta', 'Patrimônio'],
    );

    $bloco = ConsultaResultado::where('consulta_lote_id', $loteId)->firstOrFail()
        ->resultado_dados['bcb_valores_receber'] ?? [];

    return [$user->id, $bloco];
}

it('BCB com valores a receber sai com comprovante próprio', function () {
    [$userId, $bloco] = rodarBcbPf([
        'code' => 200,
        'code_message' => 'A requisição foi processada com sucesso.',
        'errors' => [],
        'header' => ['billable' => true, 'price' => '0.2'],
        'data_count' => 1,
        'data' => [[
            'mensagem' => 'O CPF pesquisado tem valores a receber.',
            'possui_valores_receber' => true,
            'site_receipt' => null,
        ]],
        'site_receipts' => [],
    ]);

    expect($bloco['status'] ?? null)->toBe('Positiva')
        ->and($bloco['comprovante_sintetico'] ?? null)->toBeTrue()
        ->and($bloco['comprovante_arquivo'] ?? null)->toStartWith("comprovantes/{$userId}/");

    Storage::disk('local')->assertExists($bloco['comprovante_arquivo']);
});

it('BCB sem valores continua arquivando o recibo da origem, não o nosso', function () {
    [$userId, $bloco] = rodarBcbPf([
        'code' => 612,
        'code_message' => 'Sem dados na origem.',
        'errors' => ['Não foram encontrados valores a receber para os dados informados.'],
        'header' => ['billable' => true, 'price' => '0.2'],
        'data' => [],
        'site_receipts' => ['https://storage.infosimples.test/recibo-bcb.pdf'],
    ]);

    expect($bloco['status'] ?? null)->toBe('Negativa')
        ->and($bloco)->not->toHaveKey('comprovante_sintetico')
        ->and($bloco['comprovante_arquivo'] ?? null)->toStartWith("comprovantes/{$userId}/");

    Storage::disk('local')->assertExists($bloco['comprovante_arquivo']);
});

/**
 * Comprovante emitido DEPOIS da consulta (backfill de resultado já pago) data a consulta pela hora
 * em que ela aconteceu, não pela hora em que o papel foi impresso.
 */
it('o comprovante emitido depois data a consulta pela hora real dela', function () {
    $pdf = app(Comprovante::class)->gerar(1, 'bcb_valores_receber', [
        'documento' => '52998224725',
        'alvo_nome' => 'Titular de Teste',
        'mensagem' => 'O CPF pesquisado tem valores a receber.',
        'emitido_em' => \Carbon\CarbonImmutable::parse('2026-09-13T17:30:00-03:00'),
        'consultado_em' => '2026-09-13T19:46:13+00:00',
        'fichas' => (new \App\Services\Consultas\Fontes\Advocacia\BcbValoresReceberFonte)
            ->fichasComprovante(['possui_valores_receber' => true]),
    ]);
    $texto = (new \Symfony\Component\Process\Process(['pdftotext', '-raw', '-', '-']))->setInput($pdf)->mustRun()->getOutput();

    expect($texto)->toContain('13/09/2026 às 16:46', 'Emitido em 13/09/2026 às 17:30', 'Possui valores a receber');
});

it('mantém o resultado faturável e os dados do BCB se o gerador de comprovante lançar', function () {
    Http::preventStrayRequests();
    $this->mock(Comprovante::class)->shouldReceive('gerar')->once()->andThrow(new RuntimeException('Falha simulada no PDF'));

    [, $bloco] = rodarBcbPf([
        'code' => 200,
        'errors' => [],
        'header' => ['billable' => true, 'price' => '0.2'],
        'data_count' => 1,
        'data' => [['possui_valores_receber' => true, 'site_receipt' => null]],
        'site_receipts' => [],
    ]);

    expect($bloco)->toMatchArray(['status' => 'Positiva', 'possui_valores_receber' => true])
        ->not->toHaveKeys(['comprovante_arquivo', 'comprovante_sintetico']);
    expect(ConsultaResultado::sole()->status)->toBe(ConsultaResultado::STATUS_SUCESSO);
    expect(Storage::disk('local')->allFiles())->toBe([]);
    Http::assertSentCount(1);
});
