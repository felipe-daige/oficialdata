<?php

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(SubscriptionPlanSeeder::class);
    Storage::fake('local');
});

/** Lote do DONO com o comprovante da CNDT arquivado no disco dele. */
function comprovanteDoDono(App\Models\User $dono): ConsultaResultado
{
    $lote = ConsultaLote::create(['user_id' => $dono->id, 'fontes_selecionadas' => ['cndt'], 'status' => 'concluido',
        'total_participantes' => 1, 'creditos_cobrados' => 0, 'tab_id' => 'comprovante-membro']);
    $path = 'comprovantes/'.$dono->id.'/2026/11/cndt.pdf';
    Storage::disk('local')->put($path, "%PDF-1.4\n%exemplo\n");

    return ConsultaResultado::create(['consulta_lote_id' => $lote->id, 'alvo_tipo' => 'participante', 'alvo_documento' => '00000000000191',
        'status' => 'sucesso', 'resultado_dados' => ['cndt' => ['status' => 'Negativa', 'comprovante_arquivo' => $path]]]);
}

it('membro do escritório abre o comprovante de um lote do dono, inline e em download', function () {
    // 20/11/2026: o cartão da Clara linka este comprovante. A rota compara `lote.user_id` com
    // `Auth::id()`, o que PARECE barrar o membro; não barra, porque `ResolveAccountContext` troca o
    // usuário autenticado pelo dono em `/app/*`. Este teste prende essa ponte: se ela mudar, o
    // membro passa a levar 404 no PDF (chat e tela do lote) e aqui fica vermelho.
    [$dono, $colaborador] = contaComColaborador();
    $resultado = comprovanteDoDono($dono);
    $url = '/app/consulta/resultado/'.$resultado->id.'/comprovante/cndt';

    $this->actingAs($colaborador)->get($url)->assertOk();
    $this->actingAs($colaborador)->get($url.'?preview=1')->assertOk();
});

it('quem é de outra conta continua sem acesso ao comprovante', function () {
    [$dono] = contaComColaborador();
    $resultado = comprovanteDoDono($dono);
    $estranho = App\Models\User::factory()->create();

    $this->actingAs($estranho)->get('/app/consulta/resultado/'.$resultado->id.'/comprovante/cndt')->assertNotFound();
});
