<?php

use App\Models\Cliente;
use App\Models\Participante;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * O seletor de alvos do modal "Buscar processos por CPF/CNPJ" (`/app/processos`).
 *
 * 🔴 Este teste existe por causa de um ACOPLAMENTO, não de uma regra de negócio: o modal do
 * monitoramento lista a base pelos MESMOS endpoints do painel de consulta
 * (`/app/consulta/nova/clientes` e `/app/consulta/nova/participantes`) — decisão deliberada, pela
 * mesma razão que a busca paga reusa `alvo/resolver` + `fontes/executar` em vez de ter endpoint
 * próprio. Um gate novo naquele grupo de rotas (entitlement, plano, visão) deixaria o seletor
 * vazio SEM erro visível: a lista simplesmente não abriria, e o usuário concluiria que a carteira
 * dele sumiu.
 *
 * Spec: docs/produtos/monitoramento-processos/busca-por-documento.md
 */
beforeEach(function () {
    $this->user = User::factory()->create();

    $this->propria = Cliente::create([
        'user_id' => $this->user->id,
        'documento' => '11222333000181',
        'razao_social' => 'ESCRITORIO PROPRIO LTDA',
        'tipo_pessoa' => 'PJ',
        'is_empresa_propria' => true,
        'ativo' => true,
    ]);

    $this->cliente = Cliente::create([
        'user_id' => $this->user->id,
        'documento' => '02558157000162',
        'razao_social' => 'VIVO SA',
        'tipo_pessoa' => 'PJ',
        'is_empresa_propria' => false,
        'ativo' => true,
    ]);

    $this->participante = Participante::create([
        'user_id' => $this->user->id,
        'cliente_id' => $this->cliente->id,
        'documento' => '33000167000101',
        'razao_social' => 'PETROBRAS SA',
        'tipo_documento' => 'PJ',
    ]);
});

test('a lista de clientes responde ao usuario do monitoramento e traz a empresa propria marcada', function () {
    $r = $this->actingAs($this->user)
        ->getJson('/app/consulta/nova/clientes')
        ->assertOk()
        ->assertJson(['success' => true]);

    $dados = collect($r->json('data'));

    // A empresa própria é a única linha que o modal promove ao topo ("Sua empresa"): ela precisa
    // vir NESTE endpoint (o de participantes a exclui de propósito) e vir marcada.
    expect($dados->firstWhere('id', $this->propria->id))
        ->not->toBeNull()
        ->and($dados->firstWhere('id', $this->propria->id)['is_empresa_propria'])->toBeTrue()
        ->and($dados->firstWhere('id', $this->cliente->id)['is_empresa_propria'])->toBeFalse();
});

test('a lista de participantes exclui a empresa propria e diz de qual cliente cada um e', function () {
    $r = $this->actingAs($this->user)
        ->getJson('/app/consulta/nova/participantes')
        ->assertOk()
        ->assertJson(['success' => true]);

    $dados = collect($r->json('data'));
    $linha = $dados->firstWhere('id', $this->participante->id);

    expect($linha)->not->toBeNull()
        // O que a linha enxuta do modal escreve: documento formatado + vínculo com o cliente.
        ->and($linha['documento_formatado'])->toBe('33.000.167/0001-01')
        ->and($linha['cliente']['razao_social'] ?? null)->toBe('VIVO SA')
        // Empresa própria não pode aparecer duas vezes na mesma lista.
        ->and($dados->pluck('documento'))->not->toContain('11222333000181');
});

test('o termo digitado filtra as duas listas pelo nome', function () {
    $clientes = collect(
        $this->actingAs($this->user)
            ->getJson('/app/consulta/nova/clientes?busca=vivo')
            ->assertOk()
            ->json('data')
    );

    expect($clientes->pluck('id'))->toContain($this->cliente->id)
        ->and($clientes->pluck('id'))->not->toContain($this->propria->id);

    $participantes = collect(
        $this->actingAs($this->user)
            ->getJson('/app/consulta/nova/participantes?busca=petrobras')
            ->assertOk()
            ->json('data')
    );

    expect($participantes->pluck('id'))->toContain($this->participante->id);
});

test('a lista nunca vaza alvo de outra conta', function () {
    $outro = User::factory()->create();

    $clientes = collect(
        $this->actingAs($outro)->getJson('/app/consulta/nova/clientes')->assertOk()->json('data')
    );

    expect($clientes->pluck('id'))
        ->not->toContain($this->cliente->id)
        ->not->toContain($this->propria->id);
});

test('o modal renderiza o campo e o painel que o seletor do processos.js procura', function () {
    // `ligarBuscaPorDocumento` acha os dois por id e desiste em silêncio se faltarem: sem esta
    // âncora, renomear um deles na blade mataria o seletor sem derrubar teste nenhum — a lista
    // simplesmente nunca abriria.
    config()->set('advocacia.fontes_publicas_liberadas', ['tjsp_esaj_primeiro_grau']);

    $html = $this->actingAs($this->user)->get('/app/processos')->assertOk()->getContent();

    expect($html)->toContain('id="alvos-busca"');

    // A asserção é sobre ESTE campo, não sobre a página: a mesma tela tem o campo do número
    // CNJ, que continua sendo numérico puro e deve continuar com o teclado de dígitos.
    preg_match('/<input[^>]*id="input-documento-busca"[^>]*>/', $html, $m);

    expect($m)->not->toBeEmpty()
        // O campo virou híbrido (nome OU documento): teclado numérico trava a busca por nome no
        // celular, e `maxlength=18` cortaria razão social.
        ->and($m[0])->not->toContain('inputmode="numeric"')
        ->and($m[0])->not->toContain('maxlength="18"')
        ->and($m[0])->toContain('placeholder="Nome, CPF ou CNPJ"');
});
