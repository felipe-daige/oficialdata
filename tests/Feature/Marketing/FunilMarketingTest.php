<?php

// tests/Feature/Marketing/FunilMarketingTest.php
//
// A aba Funil e a exportação da lista. As duas leem a MESMA projeção fechada da tela: o que
// marketing não pode ver no painel também não pode sair no arquivo nem virar número agregado.

use App\Models\ContatoMarketing;
use App\Models\User;
use App\Services\Marketing\MensagensMarketing;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->marketing = User::factory()->create(['perfil' => User::PERFIL_MARKETING, 'is_admin' => false]);
    $this->admin = User::factory()->create(['is_admin' => true]);
    $this->cliente = User::factory()->create([
        'is_admin' => false,
        'name' => 'Joana',
        'sobrenome' => 'Prado',
        'telefone' => '67981625058',
        'empresa' => 'Prado Advogados',
        'persona' => 'advogado',
        'credits' => 250,
        'cpf' => '11122233344',
    ]);
});

it('perfil marketing abre o funil e o cliente comum não', function () {
    actingAs($this->marketing)->get('/app/marketing/funil')->assertOk();
    actingAs($this->admin)->get('/app/marketing/funil')->assertOk();
    actingAs($this->cliente)->get('/app/marketing/funil')->assertForbidden();
});

it('o funil conta cliente e ignora quem trabalha aqui', function () {
    $funil = app(\App\Services\Marketing\MarketingClientesService::class)->funil(30);

    // Três contas na base, uma só é cliente.
    expect($funil['cadastros'])->toBe(1)
        ->and($funil['contatados'])->toBe(0);
});

it('a etapa do funil é acumulada: quem converteu continua contando como respondeu', function () {
    // A etapa olha se o desfecho JÁ aconteceu, não o último resultado — senão um lead que
    // agendou e voltou para "aguardando" desapareceria da etapa que já tinha vencido.
    ContatoMarketing::create([
        'user_id' => $this->cliente->id, 'autor_id' => $this->marketing->id,
        'canal' => 'whatsapp', 'resultado' => 'convertido', 'contatado_em' => now()->subDay(),
    ]);
    ContatoMarketing::create([
        'user_id' => $this->cliente->id, 'autor_id' => $this->marketing->id,
        'canal' => 'email', 'resultado' => 'pendente', 'contatado_em' => now(),
    ]);

    $funil = app(\App\Services\Marketing\MarketingClientesService::class)->funil(30);

    expect($funil)->toMatchArray([
        'cadastros' => 1,
        'contatados' => 1,
        'responderam' => 1,
        'agendaram' => 1,
        'converteram' => 1,
    ]);
});

it('exporta a lista em CSV sem carregar dado fora da fronteira', function () {
    $resposta = actingAs($this->marketing)->get('/app/marketing/exportar.csv?dias=30');

    $resposta->assertOk();
    expect($resposta->headers->get('content-type'))->toContain('text/csv');

    $csv = $resposta->streamedContent();

    expect($csv)->toContain('Joana')
        ->toContain($this->cliente->email)
        // Saldo e documento não estão na projeção; o arquivo não pode inventá-los.
        ->not->toContain('250,00')
        ->not->toContain('11122233344')
        // Nem funcionário: o CSV é de leads.
        ->not->toContain($this->marketing->email);
});

it('a exportação respeita o filtro da tela', function () {
    ContatoMarketing::create([
        'user_id' => $this->cliente->id, 'autor_id' => $this->marketing->id,
        'canal' => 'whatsapp', 'resultado' => 'respondeu', 'contatado_em' => now(),
    ]);

    $csv = actingAs($this->marketing)
        ->get('/app/marketing/exportar.csv?situacao=sem_contato')
        ->streamedContent();

    expect($csv)->not->toContain($this->cliente->email);
});

it('cliente comum não exporta a lista', function () {
    actingAs($this->cliente)->get('/app/marketing/exportar.csv')->assertForbidden();
});

it('modelo de mensagem cai fora quando o cadastro não tem o campo que a frase usa', function () {
    $servico = app(MensagensMarketing::class);
    $clientes = app(\App\Services\Marketing\MarketingClientesService::class);

    $comEmpresa = $servico->paraCliente($clientes->cliente($this->cliente->id));
    expect(collect($comEmpresa)->pluck('slug'))->toContain('escritorio');

    // Sem empresa, o modelo que diz "como fica para o {empresa}" não pode ser oferecido com um
    // buraco no meio da frase.
    $this->cliente->update(['empresa' => null]);
    $semEmpresa = $servico->paraCliente($clientes->cliente($this->cliente->id));
    expect(collect($semEmpresa)->pluck('slug'))->not->toContain('escritorio');
});

it('o modelo não traz mais link de wa.me — o painel abre o WhatsApp interno (Task 6, 2026-09-22)', function () {
    $servico = app(MensagensMarketing::class);
    $clientes = app(\App\Services\Marketing\MarketingClientesService::class);

    $modelo = $servico->padrao($clientes->cliente($this->cliente->id));
    expect($modelo)->not->toHaveKey('whatsapp')
        ->and($modelo['mailto'])->toContain($this->cliente->email);

    // Coluna NOT NULL: cadastro sem telefone chega como string vazia, não como null. O modelo
    // continua servindo por e-mail mesmo assim — só o WhatsApp (interno, fora desta classe)
    // depende do telefone.
    $this->cliente->update(['telefone' => '']);
    $semTelefone = $servico->padrao($clientes->cliente($this->cliente->id));
    expect($semTelefone)->not->toHaveKey('whatsapp')
        ->and($semTelefone['mailto'])->toContain($this->cliente->email);
});
