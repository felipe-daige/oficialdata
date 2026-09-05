<?php

use App\Models\Cliente;
use App\Models\Participante;
use App\Models\User;
use App\Support\Crt;
use App\Support\PapelParticipante;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

it('oferece os quatro codigos de CRT no cadastro do participante', function () {
    $user = User::factory()->create();
    $p = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id, 'documento' => '19131243000197', 'razao_social' => 'ACME LTDA',
    ]);

    $html = $this->actingAs($user)->get("/app/participante/{$p->id}/editar")->assertOk()->getContent();

    // CRT 4 (MEI) entrou no layout com a NT 2025.002 — sem ele, MEI só cabia como Simples.
    expect($html)->toContain('4 - Simples Nacional — MEI')
        ->toContain('1 - Simples Nacional')
        ->toContain('3 - Regime Normal');
});

it('sugere o CRT pelo regime consultado quando o cadastro nunca teve CRT', function () {
    $user = User::factory()->create();
    $p = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id, 'documento' => '19131243000197', 'razao_social' => 'ACME LTDA',
        'regime_tributario' => 'Lucro Presumido',
    ]);

    $html = $this->actingAs($user)->get("/app/participante/{$p->id}/editar")->assertOk()->getContent();

    expect($html)->toContain('value="3" selected')
        ->toContain('Sugerido pelo regime consultado (Lucro Presumido)')
        // CRT 3 não distingue Lucro Real de Presumido: o regime da RFB vai junto, read-only.
        ->toContain('Regime Tributário (Receita Federal)');
});

it('nao sugere CRT por cima do que ja esta gravado', function () {
    $user = User::factory()->create();
    $p = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id, 'documento' => '19131243000197', 'razao_social' => 'ACME LTDA',
        'regime_tributario' => 'Lucro Presumido', 'crt' => Crt::SIMPLES_EXCESSO,
    ]);

    $html = $this->actingAs($user)->get("/app/participante/{$p->id}/editar")->assertOk()->getContent();

    expect($html)->toContain('value="2" selected')
        ->not->toContain('Sugerido pelo regime consultado');
});

it('aceita gravar CRT 4 (MEI) no participante', function () {
    $user = User::factory()->create();
    $cliente = Cliente::create([
        'user_id' => $user->id, 'documento' => '44373108000600', 'razao_social' => 'Minha empresa',
        'nome' => 'Minha empresa', 'tipo_pessoa' => 'PJ', 'is_empresa_propria' => true,
    ]);
    $p = Participante::create([
        'user_id' => $user->id, 'documento' => '19131243000197', 'razao_social' => 'ACME LTDA',
        'cliente_id' => $cliente->id,
    ]);

    $this->actingAs($user)->putJson("/app/participante/{$p->id}", [
        'documento' => '19131243000197',
        'tipo_documento' => 'PJ',
        'razao_social' => 'ACME LTDA',
        'crt' => Crt::MEI,
        'cliente_id' => $cliente->id,
        // F2: `papel` passou a ser obrigatório no update. CRT é código de regime tributário
        // usado na emissão/recebimento de notas fiscais — este participante é uma contraparte
        // comercial pela própria natureza do que está sendo testado (não é sobre papel).
        'papel' => PapelParticipante::CONTRAPARTE_COMERCIAL,
    ])->assertSuccessful();

    expect($p->fresh()->crt)->toBe(Crt::MEI);
});

it('oferece os quatro codigos e sugere o CRT no cadastro do cliente', function () {
    $user = User::factory()->create();
    $c = Cliente::create([
        'user_id' => $user->id, 'documento' => '19131243000197', 'razao_social' => 'ACME LTDA',
        'nome' => 'ACME', 'tipo_pessoa' => 'PJ', 'regime_tributario' => 'Simples Nacional',
    ]);

    $html = $this->actingAs($user)->get("/app/cliente/{$c->id}/editar")->assertOk()->getContent();

    expect($html)->toContain('4 - Simples Nacional — MEI')
        ->toContain('value="1" selected')
        ->toContain('Sugerido pelo regime consultado (Simples Nacional)');
});

it('renderiza os formularios de criacao (sem ficha, sem regime)', function () {
    $user = User::factory()->create();

    // Guarda contra variável indefinida: $crtVal/$regimeRfb nascem no bloco do formulário
    // e são reusados no preview lateral, que roda depois no mesmo blade.
    $this->actingAs($user)->get('/app/participante/novo')->assertOk()
        ->assertSee('4 - Simples Nacional — MEI', false)
        ->assertDontSee('Sugerido pelo regime consultado');

    $this->actingAs($user)->get('/app/cliente/novo')->assertOk()
        ->assertSee('4 - Simples Nacional — MEI', false);
});
