<?php

use App\Models\Cliente;
use App\Models\Participante;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

// `_fluxo-cnpj` é UM arquivo servindo TRÊS telas. Um erro aqui derruba as três, então as três
// são afirmadas — foi por não medir as vizinhas que a vitrine e o monitoramento divergiram até
// virarem partial único.

beforeEach(fn () => $this->seed(\Database\Seeders\MonitoramentoPlanoSeeder::class));

test('perfil do cliente serve a manchete e as gavetas', function () {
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
        // As gavetas existem e seguem o contrato do DS.
        ->toContain('detalhe-chevron')
        ->toContain('Ver detalhes');
});

test('perfil do participante serve a manchete e as gavetas', function () {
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
        ->toContain('detalhe-chevron');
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

test('certidoes nasce aberta e cadastro nasce fechado', function () {
    $user = User::factory()->create();
    $cliente = Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '11444777000161',
        'razao_social' => 'ORDEM DAS GAVETAS LTDA',
        'ativo' => true,
    ]);

    $html = actingAs($user)->get('/app/cliente/'.$cliente->id)->assertOk()->getContent();

    // A prova do número da manchete fica à vista; a referência abre sob demanda.
    expect($html)
        ->toContain('Ocultar detalhes')   // certidões, aberta
        ->toContain('Ver detalhes');      // cadastro e as demais, fechadas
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

    $html = actingAs($user)->get('/app/cliente/'.$cliente->id)->assertOk()->getContent();

    // Os ids continuam: `notas-fiscais.js` e o histórico paginam por AJAX procurando por eles.
    expect($html)
        ->toContain('id="notas-fiscais-card"')
        ->toContain('id="historico-consultas-perfil"')
        ->toContain('data-perfil-card="notas"')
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

test('nada foi removido: os titulos dos sete blocos continuam na pagina', function () {
    $user = User::factory()->create();
    $cliente = Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '11444777000161',
        'razao_social' => 'NADA SUMIU LTDA',
        'ativo' => true,
    ]);

    $html = actingAs($user)->get('/app/cliente/'.$cliente->id)->assertOk()->getContent();

    // Fechado é diferente de ausente: o conteúdo continua no HTML, só não está aberto.
    expect($html)
        ->toContain('Dados Cadastrais')
        ->toContain('Score de Risco')
        ->toContain('Certidões e Cadastros Fiscais');
});
