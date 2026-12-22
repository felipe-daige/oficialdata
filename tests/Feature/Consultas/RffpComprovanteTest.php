<?php

use App\Jobs\ProcessarConsultaJob;
use App\Models\ConsultaResultado;
use App\Support\PdfTexto;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

/**
 * RFFP pelo job inteiro: o achado guarda o PDF da Receita como comprovante (e o base64 não fica no
 * resultado); o "nada consta" chega em texto e sai com o comprovante nosso. Nada chama a Receita.
 */
beforeEach(function () {
    Storage::fake('local');
    config([
        'consultas.comprovantes.arquivar' => true,
        'advocacia.fontes_publicas_liberadas' => ['rfb_representacao_penal'],
        'consultas.retry.auto.max_tentativas' => 0,
    ]);
    // O `pdftotext` é trocado pelo texto da fixture: o teste é do fluxo, o leitor tem teste próprio.
    app()->instance(PdfTexto::class, new class extends PdfTexto
    {
        public function extrair(string $pdf): string
        {
            return file_get_contents(base_path('tests/Fixtures/Rffp/relatorio-raiz.txt'));
        }
    });
});

function rodarRffpPj(string $tipo, string $corpo): array
{
    $base = 'https://servicos.receitafederal.gov.br/servico/rffp';
    Http::fake([
        $base.'/' => Http::response('<html></html>', 200, ['Content-Type' => 'text/html']),
        $base.'/rffp*' => Http::response($corpo, 200, ['Content-Type' => $tipo]),
    ]);

    $user = \App\Models\User::factory()->create();
    $clienteId = DB::table('clientes')->insertGetId([
        'user_id' => $user->id, 'razao_social' => 'ESCRITORIO', 'documento' => '00000000000100',
        'is_empresa_propria' => true, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $participanteId = DB::table('participantes')->insertGetId([
        'user_id' => $user->id, 'cliente_id' => $clienteId, 'documento' => '11222333000181',
        'razao_social' => 'EMPRESA EXEMPLO', 'created_at' => now(), 'updated_at' => now(),
    ]);
    $loteId = DB::table('consulta_lotes')->insertGetId([
        'user_id' => $user->id, 'cliente_id' => $clienteId, 'status' => 'processando',
        'total_participantes' => 1, 'creditos_cobrados' => 0, 'tab_id' => 'tab-rffp',
        'created_at' => now(), 'updated_at' => now(),
    ]);

    ProcessarConsultaJob::dispatchSync(
        loteId: $loteId,
        alvoTipo: 'participante',
        alvoId: $participanteId,
        userId: $user->id,
        tabId: 'tab-rffp',
        consultasIncluidas: ['rfb_representacao_penal'],
        alvo: ['cnpj' => '11222333000181', 'documento' => '11222333000181', 'tipo_pessoa' => 'PJ', 'razao_social' => 'EMPRESA EXEMPLO'],
        etapas: ['Preparando consulta', 'Integridade'],
    );

    $bloco = ConsultaResultado::where('consulta_lote_id', $loteId)->firstOrFail()
        ->resultado_dados['rfb_representacao_penal'] ?? [];

    return [$user->id, $bloco];
}

it('achado guarda o PDF da Receita como comprovante e tira o base64 do resultado', function () {
    [$userId, $bloco] = rodarRffpPj('application/pdf', '%PDF-1.6 relatorio da receita');

    expect($bloco['status'] ?? null)->toBe('Positiva')
        ->and($bloco['total_registros'] ?? null)->toBe(3)
        ->and($bloco)->not->toHaveKey('comprovante_bytes_base64')
        ->and($bloco)->not->toHaveKey('comprovante_sintetico')
        ->and($bloco['comprovante_arquivo'] ?? null)->toStartWith("comprovantes/{$userId}/");

    expect(Storage::disk('local')->get($bloco['comprovante_arquivo']))->toBe('%PDF-1.6 relatorio da receita');
});

it('nada consta sai Negativa com o comprovante nosso', function () {
    [$userId, $bloco] = rodarRffpPj('text/plain', 'nenhum_registro_encontrado');

    expect($bloco['status'] ?? null)->toBe('Negativa')
        ->and($bloco['comprovante_sintetico'] ?? null)->toBeTrue()
        ->and($bloco['comprovante_arquivo'] ?? null)->toStartWith("comprovantes/{$userId}/");

    Storage::disk('local')->assertExists($bloco['comprovante_arquivo']);
});
