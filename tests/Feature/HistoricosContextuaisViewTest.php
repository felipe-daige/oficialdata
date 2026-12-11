<?php

use App\Models\Cliente;
use App\Models\ConsultaLote;
use App\Models\MonitoramentoPlano;
use App\Models\Participante;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

function historicoContextualLote(User $user, array $overrides = []): ConsultaLote
{
    return ConsultaLote::create(array_merge([
        'user_id' => $user->id,
        'plano_id' => null,
        'status' => ConsultaLote::STATUS_CONCLUIDO,
        'total_participantes' => 1,
        'creditos_cobrados' => 1,
        'resultado_resumo' => ['tier' => 'basico', 'fluxo_origem' => 'lote'],
        'processado_em' => now(),
    ], $overrides));
}

function historicoContextualAvulsaLegada(User $user): ConsultaLote
{
    $lote = historicoContextualLote($user, [
        'creditos_cobrados' => 14,
        'resultado_resumo' => ['engine' => 'laravel-clearance'],
    ]);

    DB::table('credit_transactions')->insert([
        'user_id' => $user->id,
        'amount' => -14,
        'balance_after' => 0,
        'type' => 'clearance_lote',
        'description' => 'Clearance NF-e avulsa · 1 documento(s)',
        'created_at' => $lote->created_at,
        'updated_at' => $lote->created_at,
    ]);

    return $lote;
}

it('Consulta CNPJ mostra somente lotes CNPJ do próprio usuário', function () {
    $user = User::factory()->create();
    $outro = User::factory()->create();
    $plano = MonitoramentoPlano::query()->firstOrFail();

    $cnpj = historicoContextualLote($user, [
        'plano_id' => $plano->id,
        'creditos_cobrados' => 3,
        'resultado_resumo' => null,
    ]);
    $clearance = historicoContextualLote($user);
    $cnpjAlheio = historicoContextualLote($outro, [
        'plano_id' => $plano->id,
        'creditos_cobrados' => 3,
        'resultado_resumo' => null,
    ]);

    actingAs($user)->get('/app/consultas')
        ->assertOk()
        ->assertSee('data-history-flow="consulta-cnpj"', false)
        ->assertSee("Lote #{$cnpj->id}")
        ->assertDontSee("Lote #{$clearance->id}")
        ->assertDontSee("Lote #{$cnpjAlheio->id}");
})->skip('O partial _historico-recente (data-history-flow) estava em nova.blade:985 e foi '
    .'desconectado quando o painel migrou para o seletor à la carte (fontes.blade, 2026-07-22). '
    .'Decisão de produto pendente: re-plugar o histórico recente no painel novo ou aposentar o '
    .'teste. Não mascarar — reavaliar com o Felipe.');
