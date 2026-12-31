<?php

use App\Models\ConsultaLote;
use App\Models\Investigacao;
use App\Models\User;
use App\Services\Investigacao\FontesInvestigacaoCompleta;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    Illuminate\Support\Facades\Http::preventStrayRequests();
    config(['busca_bens.publica' => true, 'rfb.disponivel_forcado' => true]);
});

it('devolve o plano do blast sem cobrar nem criar lote', function () {
    $user = User::factory()->create(['credits' => 10]);
    $inv = Investigacao::create([
        'user_id' => $user->id, 'nome' => 'Alvo PJ', 'alvo_documento' => '19131243000197',
    ]);

    $r = $this->actingAs($user)->getJson("/app/investigacao/{$inv->id}/completa");

    $r->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonStructure([
            'alvo' => ['documento_formatado', 'tipo_pessoa'],
            'fontes' => [['chave', 'titulo', 'preco', 'incluso_no_plano', 'sensivel']],
            'fontes_opcionais',
            'total_estimado', 'exige_finalidade', 'finalidade_declarada',
        ]);

    expect(ConsultaLote::where('user_id', $user->id)->count())->toBe(0);
    expect($user->fresh()->credits)->toEqual(10);
});

it('expõe as fontes opcionais (extras blast-safe) separadas da base, sem somar no total', function () {
    $user = User::factory()->create();
    $inv = Investigacao::create([
        'user_id' => $user->id, 'nome' => 'Alvo PF', 'alvo_documento' => '11144477735',
    ]);

    $fake = Mockery::mock(FontesInvestigacaoCompleta::class);
    $fake->shouldReceive('para')->andReturn([
        ['chave' => 'investigativa_cpf', 'titulo' => 'Contatos', 'preco' => 1.98, 'incluso_no_plano' => false, 'sensivel' => false],
    ]);
    $fake->shouldReceive('opcionais')->andReturn([
        ['chave' => 'processos_cpf', 'titulo' => 'Processos judiciais', 'preco' => 2.0, 'incluso_no_plano' => false, 'sensivel' => false],
        ['chave' => 'protestos', 'titulo' => 'Protestos', 'preco' => 4.0, 'incluso_no_plano' => false, 'sensivel' => false],
    ]);
    $fake->shouldReceive('ofertaBuscaNacional')->andReturnNull();
    app()->instance(FontesInvestigacaoCompleta::class, $fake);

    $this->actingAs($user)->getJson("/app/investigacao/{$inv->id}/completa")
        ->assertOk()
        ->assertJsonPath('fontes_opcionais.0.chave', 'processos_cpf')
        ->assertJsonPath('fontes_opcionais.1.chave', 'protestos')
        ->assertJsonPath('total_estimado', 1.98); // total parte só da base pré-marcada
});

it('marca exige_finalidade quando há fonte sensível e nenhuma finalidade foi declarada', function () {
    $user = User::factory()->create();
    $inv = Investigacao::create([
        'user_id' => $user->id, 'nome' => 'Alvo PF', 'alvo_documento' => '11144477735',
    ]);

    $fake = Mockery::mock(FontesInvestigacaoCompleta::class);
    $fake->shouldReceive('para')->andReturn([
        ['chave' => 'investigativa_cpf', 'titulo' => 'Contatos', 'preco' => 0.0, 'incluso_no_plano' => true, 'sensivel' => false],
        ['chave' => 'serasa', 'titulo' => 'Serasa', 'preco' => 4.0, 'incluso_no_plano' => false, 'sensivel' => true],
    ]);
    $fake->shouldReceive('opcionais')->andReturn([]);
    $fake->shouldReceive('ofertaBuscaNacional')->andReturnNull();
    app()->instance(FontesInvestigacaoCompleta::class, $fake);

    $r = $this->actingAs($user)->getJson("/app/investigacao/{$inv->id}/completa");

    $r->assertOk()
        ->assertJsonPath('exige_finalidade', true)
        ->assertJsonPath('total_estimado', 4);
});

it('não exige finalidade quando ela já foi declarada no quadro', function () {
    $user = User::factory()->create();
    $inv = Investigacao::create([
        'user_id' => $user->id, 'nome' => 'Alvo PF', 'alvo_documento' => '11144477735',
        'finalidade_lgpd' => 'Diligência de localização para processo.',
    ]);

    $fake = Mockery::mock(FontesInvestigacaoCompleta::class);
    $fake->shouldReceive('para')->andReturn([
        ['chave' => 'serasa', 'titulo' => 'Serasa', 'preco' => 4.0, 'incluso_no_plano' => false, 'sensivel' => true],
    ]);
    $fake->shouldReceive('opcionais')->andReturn([]);
    $fake->shouldReceive('ofertaBuscaNacional')->andReturnNull();
    app()->instance(FontesInvestigacaoCompleta::class, $fake);

    $this->actingAs($user)->getJson("/app/investigacao/{$inv->id}/completa")
        ->assertOk()
        ->assertJsonPath('exige_finalidade', false)
        ->assertJsonPath('finalidade_declarada', true);
});

it('injeta a Busca processual nacional no topo das opcionais para conta comum', function () {
    $admin = App\Models\User::factory()->create(['is_admin' => false]);
    $inv = Investigacao::create(['user_id' => $admin->id, 'nome' => 'Alvo PF', 'alvo_documento' => '11144477735']);

    $esperado = App\Support\Api\PrecoBuscaNacional::cotar($admin->accountOwner(), [App\Support\Api\PrecoBuscaNacional::CHAVE_COTA]);

    $this->actingAs($admin)->getJson("/app/investigacao/{$inv->id}/completa")
        ->assertOk()
        ->assertJsonPath('fontes_opcionais.0.chave', 'busca_processual_nacional')
        ->assertJsonPath('fontes_opcionais.0.especial', true)
        ->assertJsonPath('fontes_opcionais.0.sensivel', true)
        ->assertJsonPath('fontes_opcionais.0.incluso_no_plano', $esperado['coberta'])
        ->assertJsonPath('fontes_opcionais.0.preco', $esperado['coberta'] ? 0 : $esperado['total']);
});

it('mostra a Busca Processual Nacional como restrita quando fechada na config', function () {
    config(['advocacia.fontes_liberacao_por_conta' => ['busca_processual_nacional']]);
    $comum = App\Models\User::factory()->create(['is_admin' => false]);
    $inv = Investigacao::create(['user_id' => $comum->id, 'nome' => 'Alvo PF', 'alvo_documento' => '11144477735']);

    $r = $this->actingAs($comum)->getJson("/app/investigacao/{$inv->id}/completa")->assertOk();
    $oferta = collect($r->json('fontes_opcionais'))->firstWhere('chave', 'busca_processual_nacional');
    expect($oferta)->toMatchArray(['estado' => 'restrita', 'estado_label' => 'Restrita'])
        ->not->toHaveKey('preco');
});
