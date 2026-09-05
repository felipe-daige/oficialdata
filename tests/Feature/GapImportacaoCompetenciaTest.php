<?php

use App\Models\Alerta;
use App\Models\Cliente;
use App\Models\EfdImportacao;
use App\Models\User;
use App\Services\AlertaCentralService;

/**
 * O alerta gap_importacao deve medir por COMPETÊNCIA (período da EFD), não pela
 * data de upload (created_at). Janela = últimos 12 meses a partir de hoje (nudge
 * de obrigação recorrente).
 */
// Isolação: sem trait, os registros criados aqui vazavam para outros testes na suíte
// completa (Pest.php não aplica RefreshDatabase global). Cada teste que escreve declara.
uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
    $this->service = app(AlertaCentralService::class);
});

afterEach(function () {
    $uid = $this->user->id;
    Alerta::where('user_id', $uid)->delete();
    EfdImportacao::where('user_id', $uid)->delete();
    Cliente::where('user_id', $uid)->forceDelete();
    $this->user->forceDelete();
});

it('conta gap por competência, ignorando a data de upload', function () {
    $cliente = Cliente::create([
        'user_id' => $this->user->id,
        'documento' => '11222333000181',
        'nome' => 'X',
        'razao_social' => 'X',
        'is_empresa_propria' => true,
    ]);

    // Competência 20 meses atrás (fora da janela de 12m), mas upload HOJE.
    // Bug antigo (created_at) marcaria o mês atual como entregue => 11 faltantes.
    // Correto (competência): nenhum dos 12 meses recentes foi entregue => 12.
    EfdImportacao::create([
        'user_id' => $this->user->id,
        'cliente_id' => $cliente->id,
        'tipo_efd' => 'EFD PIS/COFINS',
        'status' => 'concluido',
        'periodo_inicio' => now()->subMonths(20)->startOfMonth()->toDateString(),
        'periodo_fim' => now()->subMonths(20)->endOfMonth()->toDateString(),
        'created_at' => now(),
    ]);

    $this->service->recalcular($this->user->id);

    $alerta = Alerta::where('user_id', $this->user->id)
        ->where('tipo', 'gap_importacao')
        ->first();

    expect($alerta)->not->toBeNull();
    expect($alerta->total_afetados)->toBe(12);
});

it('não acusa gap quando as 12 competências recentes foram entregues', function () {
    $cliente = Cliente::create([
        'user_id' => $this->user->id,
        'documento' => '11222333000181',
        'nome' => 'X',
        'razao_social' => 'X',
        'is_empresa_propria' => true,
    ]);

    for ($i = 0; $i <= 11; $i++) {
        // `startOfMonth()` DEPOIS de `subMonths()` colide quando hoje é dia 29-31: subtrair 5 meses
        // de 30/07 cai em 30/02, que não existe, e o Carbon transborda para 02/03 — a competência
        // 03 é gerada duas vezes e viola `efd_importacoes_periodo_unique`. Teste vermelho só em
        // ~3 dias do mês. Ancorar no 1º dia ANTES de subtrair.
        $competencia = now()->startOfMonth()->subMonths($i);

        EfdImportacao::create([
            'user_id' => $this->user->id,
            'cliente_id' => $cliente->id,
            'tipo_efd' => 'EFD PIS/COFINS',
            'status' => 'concluido',
            'periodo_inicio' => $competencia->toDateString(),
            'periodo_fim' => $competencia->copy()->endOfMonth()->toDateString(),
        ]);
    }

    $this->service->recalcular($this->user->id);

    $alerta = Alerta::where('user_id', $this->user->id)
        ->where('tipo', 'gap_importacao')
        ->first();

    expect($alerta)->toBeNull();
});
