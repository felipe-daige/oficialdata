<?php

use App\Models\Cliente;
use App\Models\EfdImportacao;
use App\Models\EfdNota;
use App\Models\Participante;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

/** Documentos com DV válido (calculados) reutilizados nos casos. */
const DOC_CNPJ_A = '11444777000161';
const DOC_CNPJ_B = '11222333000181';
const DOC_CPF = '52998224725';

function resolverAlvo(User $user, array $payload)
{
    return actingAs($user)->postJson('/app/consulta/nova/alvo/resolver', $payload);
}

it('peek de documento novo pede associação sem criar nada', function () {
    $user = User::factory()->create();

    $res = resolverAlvo($user, ['documento' => DOC_CNPJ_A]);

    $res->assertOk()
        ->assertJson([
            'success' => true,
            'status' => 'novo',
            'requer_associacao' => true,
            'tipo_pessoa' => 'PJ',
        ]);
    expect($res->json('opcoes'))->toContain('propria', 'cliente', 'novo_cliente');
    expect(Participante::where('documento', DOC_CNPJ_A)->count())->toBe(0);
    expect(Cliente::where('documento', DOC_CNPJ_A)->count())->toBe(0);
});

it('cria participante da empresa-própria (a)', function () {
    $user = User::factory()->create();
    $empresa = Cliente::create([
        'user_id' => $user->id, 'documento' => DOC_CNPJ_B, 'tipo_pessoa' => 'PJ',
        'is_empresa_propria' => true, 'nome' => 'Minha Empresa', 'ativo' => true,
    ]);

    $res = resolverAlvo($user, ['documento' => DOC_CNPJ_A, 'associacao' => 'propria', 'nome' => 'Fornecedor Alvo']);

    $res->assertOk()->assertJson(['status' => 'criado', 'tipo' => 'participante']);
    $p = Participante::where('user_id', $user->id)->where('documento', DOC_CNPJ_A)->first();
    expect($p)->not->toBeNull();
    expect($p->cliente_id)->toBe($empresa->id);
    expect($p->tipo_documento)->toBe('PJ');
});

it('cria participante de um cliente escolhido (b)', function () {
    $user = User::factory()->create();
    $cliente = Cliente::create([
        'user_id' => $user->id, 'documento' => DOC_CNPJ_B, 'tipo_pessoa' => 'PJ',
        'nome' => 'Cliente Gerido', 'ativo' => true,
    ]);

    $res = resolverAlvo($user, [
        'documento' => DOC_CNPJ_A, 'associacao' => 'cliente', 'cliente_id' => $cliente->id, 'nome' => 'Fornecedor Alvo',
    ]);

    $res->assertOk()->assertJson(['status' => 'criado', 'tipo' => 'participante']);
    expect(Participante::where('documento', DOC_CNPJ_A)->first()->cliente_id)->toBe($cliente->id);
});

it('torna o documento um Cliente (c) — CNPJ', function () {
    $user = User::factory()->create();

    $res = resolverAlvo($user, [
        'documento' => DOC_CNPJ_A, 'associacao' => 'novo_cliente', 'nome' => 'Empresa Alvo',
    ]);

    $res->assertOk()->assertJson(['status' => 'criado', 'tipo' => 'cliente']);
    $c = Cliente::where('user_id', $user->id)->where('documento', DOC_CNPJ_A)->first();
    expect($c)->not->toBeNull();
    expect($c->tipo_pessoa)->toBe('PJ');
    expect($c->is_empresa_propria)->toBeFalse();
    // (c) não cria participante em paralelo.
    expect(Participante::where('documento', DOC_CNPJ_A)->count())->toBe(0);
});

it('torna CPF um Cliente (c) — pessoa física gerida (com finalidade LGPD)', function () {
    $user = User::factory()->create();

    $res = resolverAlvo($user, [
        'documento' => DOC_CPF, 'associacao' => 'novo_cliente', 'nome' => 'Fulano de Tal',
        'finalidade' => 'Análise de contraparte para contrato de prestação.',
    ]);

    $res->assertOk()->assertJson(['status' => 'criado', 'tipo' => 'cliente', 'tipo_pessoa' => 'PF']);
    expect(Cliente::where('documento', DOC_CPF)->first()->tipo_pessoa)->toBe('PF');
});

it('F5: criar alvo PF sem finalidade retorna 422 e não cria', function () {
    $user = User::factory()->create();

    resolverAlvo($user, ['documento' => DOC_CPF, 'associacao' => 'novo_cliente', 'nome' => 'Sem Finalidade'])
        ->assertStatus(422)
        ->assertJson(['success' => false, 'requer_finalidade_pf' => true]);
    expect(Cliente::where('documento', DOC_CPF)->count())->toBe(0);
});

it('F5: criar participante PF (a) sem finalidade retorna 422', function () {
    $user = User::factory()->create();
    Cliente::create([
        'user_id' => $user->id, 'documento' => DOC_CNPJ_B, 'tipo_pessoa' => 'PJ',
        'is_empresa_propria' => true, 'nome' => 'Minha Empresa', 'ativo' => true,
    ]);

    resolverAlvo($user, ['documento' => DOC_CPF, 'associacao' => 'propria'])
        ->assertStatus(422)->assertJson(['requer_finalidade_pf' => true]);
    expect(App\Models\Participante::where('documento', DOC_CPF)->count())->toBe(0);
});

it('F5: finalidade PF é gravada como trilha LGPD no origem_ref', function () {
    $user = User::factory()->create();

    resolverAlvo($user, [
        'documento' => DOC_CPF, 'associacao' => 'novo_cliente', 'nome' => 'Fulano de Tal',
        'finalidade' => 'Diligência do processo nº 123 para exercício de direitos.',
    ])->assertOk();

    $lgpd = Cliente::where('documento', DOC_CPF)->first()->origem_ref['lgpd'] ?? null;
    expect($lgpd)->not->toBeNull();
    expect($lgpd['finalidade'])->toBe('Diligência do processo nº 123 para exercício de direitos.');
    expect($lgpd['base_legal'])->not->toBeEmpty();
    expect($lgpd)->toHaveKey('declarado_em');
});

it('F5: criar alvo PJ não exige finalidade (dado empresarial)', function () {
    $user = User::factory()->create();

    resolverAlvo($user, ['documento' => DOC_CNPJ_A, 'associacao' => 'novo_cliente', 'nome' => 'Empresa Alvo'])
        ->assertOk()->assertJson(['status' => 'criado', 'tipo' => 'cliente']);
    // PJ não grava trilha LGPD.
    expect(Cliente::where('documento', DOC_CNPJ_A)->first()->origem_ref)->not->toHaveKey('lgpd');
});

it('F4: promover participante PF a cliente NÃO exige finalidade (reclassificação de dado já cadastrado)', function () {
    $user = User::factory()->create();
    App\Models\Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id, 'documento' => DOC_CPF, 'tipo_documento' => 'PF', 'razao_social' => 'Fulano',
    ]);

    // Sem finalidade: a PF já está no sistema; promover é reclassificação, não novo tratamento.
    resolverAlvo($user, ['documento' => DOC_CPF, 'associacao' => 'novo_cliente'])
        ->assertOk()->assertJson(['status' => 'criado', 'tipo' => 'cliente', 'consolidado' => true]);
    // participante SÓ cadastro consolida no cliente
    expect(App\Models\Participante::where('documento', DOC_CPF)->count())->toBe(0);
    expect(Cliente::where('documento', DOC_CPF)->count())->toBe(1);
});

it('documento já existente como participante não duplica — carrega', function () {
    $user = User::factory()->create();
    $p = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id, 'documento' => DOC_CNPJ_A,
        'tipo_documento' => 'PJ', 'razao_social' => 'Já Cadastrada',
    ]);

    // Peek (sem associação): carrega o participante existente — não duplica, não promove.
    $res = resolverAlvo($user, ['documento' => DOC_CNPJ_A]);

    $res->assertOk()->assertJson([
        'status' => 'existente', 'tipo' => 'participante', 'id' => $p->id, 'nome' => 'Já Cadastrada',
    ]);
    expect(Participante::where('documento', DOC_CNPJ_A)->count())->toBe(1);
    expect(Cliente::where('documento', DOC_CNPJ_A)->count())->toBe(0);
});

it('documento já existente como cliente carrega como tipo cliente', function () {
    $user = User::factory()->create();
    $c = Cliente::create([
        'user_id' => $user->id, 'documento' => DOC_CNPJ_A, 'tipo_pessoa' => 'PJ',
        'razao_social' => 'Cliente X', 'ativo' => true,
    ]);

    $res = resolverAlvo($user, ['documento' => DOC_CNPJ_A]);

    $res->assertOk()->assertJson(['status' => 'existente', 'tipo' => 'cliente', 'id' => $c->id]);
});

it('rejeita CPF com DV inválido (422) sem criar', function () {
    $user = User::factory()->create();

    resolverAlvo($user, ['documento' => '52998224700', 'associacao' => 'propria'])
        ->assertStatus(422)
        ->assertJson(['success' => false]);
    expect(Participante::count())->toBe(0);
});

it('rejeita CNPJ com DV inválido (422)', function () {
    $user = User::factory()->create();

    resolverAlvo($user, ['documento' => '11444777000100', 'associacao' => 'novo_cliente'])
        ->assertStatus(422)->assertJson(['success' => false]);
    expect(Cliente::where('documento', '11444777000100')->count())->toBe(0);
});

it('rejeita CNPJ mascarado (422) e não cria entidade', function () {
    $user = User::factory()->create();

    resolverAlvo($user, ['documento' => '00000958000105', 'associacao' => 'novo_cliente'])
        ->assertStatus(422)->assertJson(['success' => false]);
    expect(Cliente::where('documento', '00000958000105')->count())->toBe(0);
    expect(Participante::where('documento', '00000958000105')->count())->toBe(0);
});

it('associação cliente sem cliente_id retorna 422', function () {
    $user = User::factory()->create();

    resolverAlvo($user, ['documento' => DOC_CNPJ_A, 'associacao' => 'cliente'])
        ->assertStatus(422)->assertJson(['success' => false]);
});

it('cliente_id de outro usuário é barrado (403)', function () {
    $user = User::factory()->create();
    $outro = User::factory()->create();
    $clienteAlheio = Cliente::create([
        'user_id' => $outro->id, 'documento' => DOC_CNPJ_B, 'tipo_pessoa' => 'PJ', 'ativo' => true,
    ]);

    resolverAlvo($user, [
        'documento' => DOC_CNPJ_A, 'associacao' => 'cliente', 'cliente_id' => $clienteAlheio->id, 'nome' => 'Empresa Alvo',
    ])->assertStatus(403);
    expect(Participante::where('documento', DOC_CNPJ_A)->count())->toBe(0);
});

it('F4: promove participante SÓ cadastro a Cliente (consolida)', function () {
    $user = User::factory()->create();
    Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id, 'documento' => DOC_CNPJ_A,
        'tipo_documento' => 'PJ', 'razao_social' => 'Contraparte',
    ]);

    $res = resolverAlvo($user, ['documento' => DOC_CNPJ_A, 'associacao' => 'novo_cliente']);

    $res->assertOk()->assertJson(['status' => 'criado', 'tipo' => 'cliente', 'consolidado' => true]);
    // Sem notas, o participante consolida no cliente (a invariante apaga a linha de participante).
    expect(Participante::where('documento', DOC_CNPJ_A)->count())->toBe(0);
    expect(Cliente::where('user_id', $user->id)->where('documento', DOC_CNPJ_A)->count())->toBe(1);
});

it('F4: promove participante COM movimento — sobrevive e carimba contraparte', function () {
    $user = User::factory()->create();
    $dono = Cliente::create([
        'user_id' => $user->id, 'documento' => DOC_CNPJ_B, 'tipo_pessoa' => 'PJ',
        'is_empresa_propria' => true, 'nome' => 'Dono da Escrituração', 'ativo' => true,
    ]);
    $p = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id, 'documento' => DOC_CNPJ_A,
        'tipo_documento' => 'PJ', 'razao_social' => 'Contraparte',
    ]);
    $imp = EfdImportacao::create(['user_id' => $user->id, 'tipo_efd' => 'EFD ICMS/IPI']);
    $nota = EfdNota::create([
        'user_id' => $user->id, 'cliente_id' => $dono->id, 'participante_id' => $p->id,
        'importacao_id' => $imp->id, 'modelo' => '55', 'numero' => 1,
        'tipo_operacao' => 'entrada', 'valor_total' => 100,
    ]);

    $res = resolverAlvo($user, ['documento' => DOC_CNPJ_A, 'associacao' => 'novo_cliente']);

    $res->assertOk()->assertJson(['status' => 'criado', 'tipo' => 'cliente', 'consolidado' => false]);
    // Participante com movimento sobrevive; o vínculo de cliente é carimbado na nota.
    expect(Participante::whereKey($p->id)->exists())->toBeTrue();
    $novoCli = Cliente::where('user_id', $user->id)->where('documento', DOC_CNPJ_A)->first();
    expect($nota->fresh()->contraparte_cliente_id)->toBe($novoCli->id);
});

/**
 * Nome obrigatório na criação (2026-08-20).
 *
 * Era opcional porque a razão social do PJ chega de graça na 1ª consulta (`CadastroFonte` roda em
 * todo plano) — mas isso só vale quando a consulta INCLUI a fonte cadastro, e na à la carte ela
 * pode nem ser comprada. O alvo nascia anônimo e assim ficava: "Sem razão social" na lista do lote,
 * no PDF do comprovante e no e-mail de alerta, com o usuário sem saber de quem era o documento.
 */
it('recusa criar alvo sem nome, e não deixa entidade anônima no banco', function () {
    $user = User::factory()->create();

    resolverAlvo($user, ['documento' => DOC_CNPJ_A, 'associacao' => 'novo_cliente'])
        ->assertStatus(422)
        ->assertJson(['success' => false, 'campo' => 'nome']);

    resolverAlvo($user, ['documento' => DOC_CNPJ_A, 'associacao' => 'novo_cliente', 'nome' => '   '])
        ->assertStatus(422)->assertJson(['campo' => 'nome']);

    expect(Cliente::where('documento', DOC_CNPJ_A)->count())->toBe(0)
        ->and(Participante::where('documento', DOC_CNPJ_A)->count())->toBe(0);
});

it('a sondagem inicial (só documento) continua respondendo, sem exigir nome', function () {
    // 🔴 A MESMA rota é chamada antes de qualquer cadastro, só com o documento, para descobrir se o
    // alvo já existe. Pôr `required` na regra do request quebraria esta chamada — o guard vive
    // depois do retorno de `requer_associacao`, e este teste é o que impede a volta do atalho.
    $user = User::factory()->create();

    resolverAlvo($user, ['documento' => DOC_CNPJ_A])
        ->assertOk()
        ->assertJson(['status' => 'novo', 'requer_associacao' => true]);
});

it('a LGPD é cobrada antes do nome quando faltam os dois', function () {
    // Finalidade é exigência legal; nome é higiene de cadastro. Com as duas ausentes, quem aparece
    // na tela é a que impede o tratamento do dado pessoal.
    $user = User::factory()->create();

    resolverAlvo($user, ['documento' => DOC_CPF, 'associacao' => 'novo_cliente'])
        ->assertStatus(422)->assertJson(['requer_finalidade_pf' => true]);
});
