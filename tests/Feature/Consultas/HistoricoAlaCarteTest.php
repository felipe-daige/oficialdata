<?php

use App\Models\ConsultaLote;
use App\Models\MonitoramentoPlano;
use App\Models\User;
use Database\Seeders\MonitoramentoPlanoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;

// Isolação: sem trait, os ConsultaLotes/Users criados aqui vazavam pra outros testes na suíte
// completa (ex.: ValidacaoBuscarNfe via 6 lotes onde esperava 0). Pest.php não aplica
// RefreshDatabase global (linha comentada), então cada teste que escreve precisa declarar.
uses(RefreshDatabase::class);

/**
 * Regressão: com a migração da consulta para o modelo à la carte, o lote nasce com
 * `plano_id` null e o histórico (que filtrava por `whereNotNull('plano_id')`) parou de
 * exibi-lo. O discriminador correto é `fontes_selecionadas`, que separa o lote avulso de
 * consulta do lote de clearance (plano null + fontes null).
 */
function historicoCriarLote(User $user, ?int $planoId, ?array $fontes): ConsultaLote
{
    return ConsultaLote::create([
        'user_id' => $user->id,
        'plano_id' => $planoId,
        'fontes_selecionadas' => $fontes,
        'status' => ConsultaLote::STATUS_FINALIZADO,
        'total_participantes' => 1,
        'creditos_cobrados' => $fontes === null ? 1 : 2,
        'tab_id' => 'tab-hist-'.uniqid(),
    ]);
}

it('histórico exibe lote à la carte (sem plano) e esconde lote de clearance', function () {
    $this->seed(MonitoramentoPlanoSeeder::class);

    $user = User::factory()->create();
    $plano = MonitoramentoPlano::porCodigo('gratuito') ?? MonitoramentoPlano::firstOrFail();

    $comPlano = historicoCriarLote($user, $plano->id, null);
    $alaCarte = historicoCriarLote($user, null, ['cnd_federal', 'certidao_stj']);
    $clearance = historicoCriarLote($user, null, null);

    $resp = actingAs($user)->get('/app/consulta/historico')->assertOk();

    $ids = collect($resp->viewData('lotes')->items())->pluck('id');

    expect($ids)->toContain($alaCarte->id)
        ->and($ids)->toContain($comPlano->id)
        ->and($ids)->not->toContain($clearance->id);
});

it('preview do lote à la carte usa badge curto e joga o volume na linha de apoio', function () {
    $this->seed(MonitoramentoPlanoSeeder::class);

    $user = User::factory()->create();
    $lote = historicoCriarLote($user, null, ['cnd_federal', 'certidao_stj']);

    $resp = actingAs($user)->get('/app/consulta/historico')->assertOk();

    $preview = $resp->viewData('previewsLotes')[$lote->id];

    // Badge curto é o que impede o texto de invadir a coluna Resultado.
    expect($preview['produto']['nome'])->toBe('Avulsa')
        ->and($preview['produto']['detalhe'])->toBe('2 fontes')
        ->and($preview['produto']['detalhe_titulo'])->toContain('·');
});

it('lote de plano mantém o nome do plano no badge, sem linha de fontes', function () {
    $this->seed(MonitoramentoPlanoSeeder::class);

    $user = User::factory()->create();
    $plano = MonitoramentoPlano::porCodigo('gratuito') ?? MonitoramentoPlano::firstOrFail();
    $lote = historicoCriarLote($user, $plano->id, null);

    $preview = actingAs($user)->get('/app/consulta/historico')->assertOk()
        ->viewData('previewsLotes')[$lote->id];

    expect($preview['produto']['nome'])->toBe($plano->nome)
        ->and($preview['produto']['detalhe'])->toBeNull();
});
