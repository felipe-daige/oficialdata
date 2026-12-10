<?php

use App\Models\EfdImportacao;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

// A atividade recente nasce abaixo da dobra nas três visões, e custa três consultas. Desde
// 2026-10-27 o painel manda só a moldura e o `x-bloco-adiado` busca as linhas quando o bloco
// chega perto da dobra. docs/plataforma/carregamento.md

it('manda a moldura da atividade com o bloco adiado, sem as linhas', function () {
    $user = User::factory()->create(['dashboard_prefs' => ['visao' => 'advogado']]);

    EfdImportacao::create([
        'user_id' => $user->id,
        'filename' => 'sped-fiscal-marco.txt',
        'tipo_efd' => 'EFD ICMS/IPI',
        'status' => 'concluido',
    ]);

    $html = $this->actingAs($user)->get('/app/dashboard?painel=1')->assertOk()->getContent();

    expect($html)->toContain('Atividade recente')
        ->toContain('data-motion-adiado="/app/dashboard/atividade"')
        // A linha só existe depois da busca: se ela viesse junto, a consulta teria sido feita.
        ->not->toContain('sped-fiscal-marco.txt');
});

it('devolve o miolo da atividade, nunca a página inteira', function () {
    $user = User::factory()->create();

    EfdImportacao::create([
        'user_id' => $user->id,
        'filename' => 'sped-fiscal-marco.txt',
        'tipo_efd' => 'EFD ICMS/IPI',
        'status' => 'concluido',
    ]);

    $html = $this->actingAs($user)
        ->get('/app/dashboard/atividade', ['X-Requested-With' => 'XMLHttpRequest'])
        ->assertOk()
        ->getContent();

    expect($html)->toContain('sped-fiscal-marco.txt')
        ->toContain('/app/importacao/efd/')
        // Layout aninhado dentro do card é a armadilha do contrato do bloco adiado.
        ->not->toContain('<html')
        ->not->toContain('id="app"');
});

it('não entrega a atividade de outra conta', function () {
    $dono = User::factory()->create();
    $outro = User::factory()->create();

    EfdImportacao::create([
        'user_id' => $outro->id,
        'filename' => 'sped-de-outra-conta.txt',
        'tipo_efd' => 'EFD ICMS/IPI',
        'status' => 'concluido',
    ]);

    $this->actingAs($dono)
        ->get('/app/dashboard/atividade', ['X-Requested-With' => 'XMLHttpRequest'])
        ->assertOk()
        ->assertDontSee('sped-de-outra-conta.txt');
});

it('manda quem não está logado para o login', function () {
    $this->get('/app/dashboard/atividade')->assertRedirect('/login');
});
