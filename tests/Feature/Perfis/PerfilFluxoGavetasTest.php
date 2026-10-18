<?php

use App\Models\Cliente;
use App\Models\Participante;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

// Clientes/participantes usam a navegação executiva; empresa própria conserva as gavetas.

beforeEach(fn () => $this->seed(\Database\Seeders\MonitoramentoPlanoSeeder::class));

test('perfil do cliente serve a manchete e a navegacao executiva', function () {
    $user = User::factory()->create();
    $cliente = Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '11444777000161',
        'razao_social' => 'ALVO DA MANCHETE LTDA',
        'ativo' => true,
    ]);

    $html = actingAs($user)->get('/app/cliente/'.$cliente->id)->assertOk()->getContent();

    expect($html)
        ->toContain('data-perfil-manchete')
        // Sem consulta nenhuma, a manchete diz o estado certo.
        ->toContain('data-perfil-manchete-estado="nunca_consultado"')
        ->toContain('data-perfil-executivo')
        ->toContain('Ver todas as consultas');
});

test('perfil do participante serve a manchete e a navegacao executiva', function () {
    $user = User::factory()->create();
    $participante = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id,
        'documento' => '22333444000155',
        'razao_social' => 'PARTICIPANTE DA MANCHETE',
    ]);

    $html = actingAs($user)->get('/app/participante/'.$participante->id)->assertOk()->getContent();

    expect($html)
        ->toContain('data-perfil-manchete')
        ->toContain('data-perfil-executivo');
});

test('minha empresa serve a manchete e as gavetas', function () {
    $user = User::factory()->create();
    // Sem empresa própria a rota é 404 — é ela que a tela mostra.
    Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '12345678000199',
        'nome' => 'Empresa Propria',
        'razao_social' => 'Empresa Propria Ltda',
        'is_empresa_propria' => true,
    ]);

    $html = actingAs($user)->get('/app/minha-empresa')->assertOk()->getContent();

    expect($html)
        ->toContain('data-perfil-manchete')
        ->toContain('detalhe-chevron');
});

test('fontes aparecem no resumo e cadastro completo tem pagina propria', function () {
    $user = User::factory()->create();
    $cliente = Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '11444777000161',
        'razao_social' => 'ORDEM DAS GAVETAS LTDA',
        'ativo' => true,
    ]);

    $html = actingAs($user)->get('/app/cliente/'.$cliente->id)->assertOk()->getContent();

    expect($html)
        ->toContain('perfil-fontes-titulo')
        ->toContain('?secao=cadastro');
    actingAs($user)->get('/app/cliente/'.$cliente->id.'?secao=cadastro')
        ->assertOk()->assertSee('Registro Jurídico e Econômico')->assertSee('Ocultar detalhes');
});

test('notas e historico tambem abrem sob demanda, sem perder o id que o JS procura', function () {
    $user = User::factory()->create();
    $cliente = Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '11444777000161',
        'razao_social' => 'GAVETA DAS NOTAS LTDA',
        'ativo' => true,
    ]);

    $fiscal = actingAs($user)->get('/app/cliente/'.$cliente->id.'?secao=fiscal')->assertOk()->getContent();
    $historico = actingAs($user)->get('/app/cliente/'.$cliente->id.'?secao=historico')->assertOk()->getContent();
    expect($fiscal)
        ->toContain('id="notas-fiscais-card"')
        ->toContain('data-perfil-card="notas"');
    expect($historico)
        ->toContain('id="historico-consultas-perfil"')
        ->toContain('data-perfil-card="historico"');
});

test('a manchete vem antes das acoes de manutencao do cadastro', function () {
    $user = User::factory()->create();
    $cliente = Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '11444777000161',
        'razao_social' => 'ORDEM DA PAGINA LTDA',
        'ativo' => true,
    ]);

    actingAs($user)->get('/app/cliente/'.$cliente->id)
        ->assertOk()
        // Quem abre o perfil quer saber se há pendência, não editar o cadastro.
        ->assertSeeInOrder(['data-perfil-manchete', 'Editar cadastro'], false);
});

test('cadastro e score continuam disponiveis nas secoes do perfil', function () {
    $user = User::factory()->create();
    $cliente = Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '11444777000161',
        'razao_social' => 'NADA SUMIU LTDA',
        'ativo' => true,
    ]);

    $html = actingAs($user)->get('/app/cliente/'.$cliente->id.'?secao=cadastro')->assertOk()->getContent();

    expect($html)
        ->toContain('Dados Cadastrais')
        ->toContain('Score de risco')
        ->toContain('?secao=consultas');
});
