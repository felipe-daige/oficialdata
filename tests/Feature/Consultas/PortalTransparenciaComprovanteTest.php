<?php

use App\Jobs\ProcessarConsultaJob;
use App\Models\ConsultaResultado;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

/**
 * A CGU não emite certidão por esta API — o comprovante é o print do motor. O ramo InfoSimples
 * carregava `site_receipt` no envelope; o ramo `portal_transparencia` devolve só JSON, então sem
 * um branch sintético o desfecho POSITIVO (com sanção) saía sem nenhum documento de arquivo.
 *
 * As 4 fontes precisam da MESMA cobertura porque não partilham o caminho todo: CEIS/CNEP usam o
 * trait `RelacaoSancaoCgu` e `camposResumo()` incondicional; CEPIM/leniência usam
 * `SancaoPortalTransparencia`, `camposResumo()` gated no provider e ainda passam por
 * `validadaParaPublico()`. O provider casa o alvo item a item com lógica por FAMÍLIA
 * (`ceis_cnep`/`cepim`/`leniencia`).
 */
beforeEach(function () {
    Storage::fake('local');
    config([
        'consultas.comprovantes.arquivar' => true,
        'consultas.ceis_provider' => 'portal_transparencia',
        'consultas.cnep_provider' => 'portal_transparencia',
        'consultas.cepim_provider' => 'portal_transparencia',
        'consultas.leniencia_provider' => 'portal_transparencia',
        'consultas.providers.portal_transparencia.api_key' => 'k',
        'consultas.providers.portal_transparencia.base_url' => 'https://api.portaldatransparencia.gov.br/api-de-dados',
        'consultas.providers.portal_transparencia.pausa_ms' => 0,
        'consultas.providers.portal_transparencia.max_registros' => 2000,
        'consultas.fontes.ceis' => 1.00,
        'consultas.fontes.cnep' => 1.00,
        'consultas.fontes.cepim' => 1.00,
        'consultas.fontes.leniencia' => 1.00,
        'advocacia.fontes_publicas_liberadas' => ['ceis', 'cnep', 'cepim', 'leniencia'],
        'consultas.retry.auto.max_tentativas' => 0,
    ]);
});

function loteParaDocumento(string $documento): array
{
    $user = \App\Models\User::factory()->create();
    $clienteId = DB::table('clientes')->insertGetId([
        'user_id' => $user->id, 'razao_social' => 'EMP', 'documento' => '00000000000100',
        'is_empresa_propria' => true, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $participanteId = DB::table('participantes')->insertGetId([
        'user_id' => $user->id, 'cliente_id' => $clienteId, 'documento' => $documento, 'razao_social' => 'ALVO LTDA',
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $loteId = DB::table('consulta_lotes')->insertGetId([
        'user_id' => $user->id, 'cliente_id' => $clienteId, 'status' => 'processando',
        'total_participantes' => 1, 'creditos_cobrados' => 0, 'tab_id' => 'tab-test',
        'created_at' => now(), 'updated_at' => now(),
    ]);

    return [$loteId, $participanteId, $user->id];
}

/** Responde os itens na página 1 e fecha a relação numa página 2 vazia. */
function fakeCgu(array $itens): void
{
    Http::fake(function ($request) use ($itens) {
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $q);

        return Http::response(($q['pagina'] ?? '1') === '1' ? $itens : []);
    });
}

function rodarConsultaCgu(string $chave, string $documento, string $tabId): array
{
    [$loteId, $participanteId, $userId] = loteParaDocumento($documento);

    ProcessarConsultaJob::dispatchSync(
        loteId: $loteId,
        alvoTipo: 'participante',
        alvoId: $participanteId,
        userId: $userId,
        tabId: $tabId,
        consultasIncluidas: [$chave],
        alvo: ['cnpj' => $documento, 'documento' => $documento, 'tipo_pessoa' => 'PJ'],
        etapas: ['Preparando consulta', 'Sanções'],
    );

    $bloco = ConsultaResultado::where('consulta_lote_id', $loteId)->firstOrFail()->resultado_dados[$chave] ?? [];

    return [$userId, $bloco];
}

/**
 * chave => [fixture, CNPJ do alvo]. O CNPJ tem de bater com o `itemBateComAlvo` do provider:
 * CEIS/CNEP em `pessoa.cnpjFormatado`, CEPIM em `pessoaJuridica.cnpjFormatado`, leniência em
 * `sancoes[].cnpj` (o `05144757000172` está nos 3 acordos da fixture — o guard exige TODOS).
 */
dataset('fontes cgu', [
    'CEIS' => ['ceis', 'ceis-positivo.json', '26427482000154'],
    'CNEP' => ['cnep', 'cnep-positivo.json', '10435582000192'],
    'CEPIM' => ['cepim', 'cepim-positivo.json', '01002877000184'],
    'leniência' => ['leniencia', 'leniencia-positivo.json', '05144757000172'],
]);

it('desfecho POSITIVO pela CGU nativa arquiva o comprovante sintético', function (string $chave, string $fixture, string $documento) {
    $itens = json_decode(
        file_get_contents(base_path("tests/Fixtures/Consultas/portal-transparencia/{$fixture}")),
        true,
    );
    fakeCgu($itens);

    [$userId, $bloco] = rodarConsultaCgu($chave, $documento, "tab-{$chave}-pos");

    expect($bloco['status'] ?? null)->toBe('Positiva')
        ->and($bloco['comprovante_sintetico'] ?? null)->toBeTrue()
        ->and($bloco['comprovante_arquivo'] ?? null)->toStartWith("comprovantes/{$userId}/")
        ->and($bloco['comprovante_arquivado_em'] ?? null)->not->toBeEmpty();

    Storage::disk('local')->assertExists($bloco['comprovante_arquivo']);
})->with('fontes cgu');

it('desfecho NEGATIVO pela CGU nativa também sai com comprovante sintético', function (string $chave, string $fixture, string $documento) {
    fakeCgu([]);

    [$userId, $bloco] = rodarConsultaCgu($chave, $documento, "tab-{$chave}-neg");

    expect($bloco['status'] ?? null)->toBe('Negativa')
        ->and($bloco['comprovante_arquivo'] ?? null)->toStartWith("comprovantes/{$userId}/");

    Storage::disk('local')->assertExists($bloco['comprovante_arquivo']);
})->with('fontes cgu');
