<?php

use App\Jobs\ProcessarConsultaJob;
use App\Models\ConsultaResultado;
use App\Services\Consultas\ComprovanteArquivador;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

/**
 * Lotes 1036/1037 (2026-10-20, API): o comprovante do CAR pelo caminho próprio saiu com o cabeçalho
 * "Car Imovel" e "Data/hora da consulta: Não informada no registro", embora o bloco tivesse
 * `consultado_em`. O job não repassava o carimbo ao comprovante sintético da fonte sem documento
 * da origem — valia para toda fonte nesse caminho que não ganha tela da origem depois.
 */
it('o comprovante do CAR próprio leva o rótulo legível, a ficha e a hora da consulta', function () {
    Storage::fake('local');
    config([
        'consultas.comprovantes.arquivar' => true,
        'consultas.car_imovel_provider' => 'sicar_wfs',
        'consultas.providers.sicar_wfs.base_url' => 'https://sicar.test/wfs',
        'advocacia.fontes_publicas_liberadas' => ['car_imovel'],
        'consultas.retry.auto.max_tentativas' => 0,
    ]);
    Http::fake(['sicar.test/*' => Http::response((string) file_get_contents(base_path('tests/Fixtures/Sicar/wfs-mg-aracuai.json')), 200)]);

    $espiao = new class extends ComprovanteArquivador
    {
        public ?string $rotulo = null;

        public array $contexto = [];

        public function arquivarEvidenciaNadaConsta(int $userId, string $chaveFonte, string $rotulo, array $contexto = []): ?array
        {
            $this->rotulo = $rotulo;
            $this->contexto = $contexto;

            return ['path' => 'comprovantes/car.pdf', 'arquivado_em' => now()->toIso8601String()];
        }
    };
    app()->instance(ComprovanteArquivador::class, $espiao);

    $user = \App\Models\User::factory()->create();
    $clienteId = DB::table('clientes')->insertGetId([
        'user_id' => $user->id, 'razao_social' => 'ESCRITORIO', 'documento' => '00000000000100',
        'is_empresa_propria' => true, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $participanteId = DB::table('participantes')->insertGetId([
        'user_id' => $user->id, 'cliente_id' => $clienteId, 'documento' => '11222333000181',
        'razao_social' => 'FAZENDA TESTE LTDA', 'created_at' => now(), 'updated_at' => now(),
    ]);
    $loteId = DB::table('consulta_lotes')->insertGetId([
        'user_id' => $user->id, 'cliente_id' => $clienteId, 'status' => 'processando',
        'total_participantes' => 1, 'creditos_cobrados' => 0, 'tab_id' => 'tab-car',
        'created_at' => now(), 'updated_at' => now(),
    ]);

    ProcessarConsultaJob::dispatchSync(
        loteId: $loteId,
        alvoTipo: 'participante',
        alvoId: $participanteId,
        userId: $user->id,
        tabId: 'tab-car',
        consultasIncluidas: ['car_imovel'],
        alvo: [
            'cnpj' => '11222333000181', 'documento' => '11222333000181', 'tipo_pessoa' => 'PJ',
            'nome' => 'FAZENDA TESTE LTDA', 'car' => 'MG-3103405-4266.D811.310B.4471.B6F1.8330.051D.1255',
        ],
        etapas: ['Preparando consulta', 'Imóveis'],
    );

    $bloco = ConsultaResultado::where('consulta_lote_id', $loteId)->firstOrFail()->resultado_dados['car_imovel'] ?? [];

    expect($bloco['status_consulta'] ?? null)->toBe('SUCESSO')
        ->and($bloco['comprovante_sintetico'] ?? null)->toBeTrue()
        ->and($espiao->rotulo)->toStartWith('CAR Imóvel Rural (SICAR)')
        ->and($espiao->contexto['consultado_em'] ?? null)->toBe($bloco['consultado_em'])
        ->and($espiao->contexto['fichas'][0]['titulo'] ?? null)->toBe('Imóvel no Cadastro Ambiental Rural (SICAR)');
});
