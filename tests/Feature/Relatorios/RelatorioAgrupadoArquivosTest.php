<?php

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\RelatorioPedido;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('local');
    (new Database\Seeders\SubscriptionPlanSeeder)->run();
});

/**
 * Cada lote de um relatório arquiva os próprios comprovantes, e o PDF do relatório já os traz
 * anexados. Na central isso eram N arquivos soltos por compra. Agora: um item (o PDF), com os
 * comprovantes no retrátil dele.
 */
function relArqLoteComComprovante(User $user, string $fonte, string $path): ConsultaLote
{
    $lote = ConsultaLote::create([
        'user_id' => $user->id, 'fontes_selecionadas' => [$fonte], 'status' => ConsultaLote::STATUS_FINALIZADO,
        'total_participantes' => 1, 'creditos_cobrados' => 0, 'tab_id' => 'tab-'.uniqid(),
        'origem' => ConsultaLote::ORIGEM_RELATORIO,
    ]);
    Storage::disk('local')->put($path, '%PDF');
    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id, 'status' => ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => [$fonte => ['comprovante_arquivo' => $path]],
    ]);

    return $lote;
}

it('agrupa o PDF do relatório e os comprovantes dele num item só', function () {
    $user = User::factory()->create();

    $a = relArqLoteComComprovante($user, 'cnd_federal', "comprovantes/{$user->id}/2026/10/CND Federal__01REL1.pdf");
    $b = relArqLoteComComprovante($user, 'ceis', "comprovantes/{$user->id}/2026/10/CEIS__01REL2.pdf");
    $pdf = "arquivos/{$user->id}/relatorio-banco-do-brasil-sa-7-20261007-101010.pdf";
    Storage::disk('local')->put($pdf, '%PDF-relatorio');
    RelatorioPedido::create([
        'user_id' => $user->id, 'documento' => '00000000000191', 'tipo_pessoa' => 'PJ', 'ufs' => ['DF'],
        'finalidade' => 'Análise.', 'status' => RelatorioPedido::STATUS_PRONTO, 'preco_cobrado' => 39,
        'dados_identificacao' => ['nome' => 'BANCO DO BRASIL SA'], 'arquivo_path' => $pdf,
        'lotes' => ['identificacao' => [$a->id], 'principal' => [$b->id]],
    ]);

    // Arquivo solto, fora de relatório, segue como item próprio.
    Storage::disk('local')->put("arquivos/{$user->id}/contrato.pdf", '%PDF-upload');

    $resp = $this->actingAs($user)->get(route('app.arquivos.index'))->assertOk();
    $itens = collect($resp->viewData('arquivos')->items());

    expect($itens)->toHaveCount(2);
    $grupo = $itens->firstWhere('path', $pdf);
    expect($grupo['origem'])->toBe('relatorio')
        ->and($grupo['pode_excluir'])->toBeFalse()
        ->and(collect($grupo['relatorio']['filhos'])->pluck('path')->sort()->values()->all())
        ->toBe(collect(["comprovantes/{$user->id}/2026/10/CEIS__01REL2.pdf", "comprovantes/{$user->id}/2026/10/CND Federal__01REL1.pdf"])->sort()->values()->all());

    $resp->assertSee('2 certidões e comprovantes deste relatório')
        ->assertSee('2 resultado(s)');

    // A busca enxerga o que está dentro do grupo.
    $busca = collect($this->actingAs($user)->get(route('app.arquivos.index', ['q' => 'CEIS']))->viewData('arquivos')->items());
    expect($busca->pluck('path')->all())->toBe([$pdf]);

    $user->is_admin = true;
    $estudio = $this->actingAs($user)->get('/app/arquivos?estudio=1&origem=comprovante');
    $estudio->assertOk()->assertSee('Ver anexos (2)')->assertSee('id="attachments-0"', false)
        ->assertSee('Limpar filtros')->assertDontSee('contrato.pdf');

    // A cota continua contando todos os arquivos físicos.
    expect($resp->viewData('resumoArquivos')['total_comprovantes'])->toBe(2);
});

it('relatório ainda sem PDF agrupa os comprovantes sob um item sem download', function () {
    $user = User::factory()->create();
    $a = relArqLoteComComprovante($user, 'cnd_federal', "comprovantes/{$user->id}/2026/10/CND__01REL9.pdf");
    RelatorioPedido::create([
        'user_id' => $user->id, 'documento' => '00000000000191', 'tipo_pessoa' => 'PJ', 'ufs' => ['DF'],
        'finalidade' => 'Análise.', 'status' => RelatorioPedido::STATUS_PROCESSANDO, 'preco_cobrado' => 39,
        'dados_identificacao' => ['nome' => 'BANCO DO BRASIL SA'], 'lotes' => ['identificacao' => [$a->id]],
    ]);

    $itens = collect($this->actingAs($user)->get(route('app.arquivos.index'))->assertOk()->viewData('arquivos')->items());

    expect($itens)->toHaveCount(1)
        ->and($itens[0]['origem'])->toBe('relatorio')
        ->and($itens[0]['baixavel'])->toBeFalse()
        ->and($itens[0]['relatorio']['filhos'])->toHaveCount(1);
});
