<?php

use App\Models\User;
use App\Services\Investigacao\IdentificacaoDaPessoa;
use App\Services\PrivCpfDataService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

const IDF_ALVOS = '/app/investigacao/estudio/alvos';
const IDF_CPF = '52998224725';

beforeEach(function () {
    Http::preventStrayRequests();
    $this->actingAs($this->admin = User::factory()->create(['is_admin' => true]));
    $this->ficha = fn (string $doc = IDF_CPF, ?string $nome = null, ?User $dono = null) => DB::table('pessoas')
        ->insertGetId(['user_id' => ($dono ?? $this->admin)->id, 'documento' => $doc, 'nome' => $nome]);
});

afterEach(function () {
    Http::assertNothingSent();
    foreach (['credit_transactions', 'franquia_consumos', 'provedor_custos', 'consulta_lotes'] as $tabela) {
        $this->assertDatabaseCount($tabela, 0);
    }
});

it('diz o que falta na ficha criada só com o CPF e oferece a busca com o preço', function () {
    config(['telegram.ponte.ativa' => true, 'telegram.skynet.comandos.cpf' => '/cpf3']);
    $id = ($this->ficha)();

    $this->getJson(IDF_ALVOS."/$id/identidade")->assertOk()->assertJsonPath('falta', ['nome', 'nascimento'])
        ->assertJsonPath('busca.disponivel', true)->assertJsonPath('busca.conhecida', false)
        ->assertJsonStructure(['busca' => ['preco', 'na_cota']])->assertJsonMissingPath('busca.fonte');
});

it('oferece o Quod quando a busca de identidade está desligada', function () {
    config(['telegram.ponte.ativa' => false]);
    $id = ($this->ficha)();

    $busca = $this->getJson(IDF_ALVOS."/$id/identidade")->assertOk()->json('busca');
    expect($busca['disponivel'])->toBe(isset($busca['fonte']))->and($busca['fonte'] ?? 'cadastro_quod')->toBe('cadastro_quod');
});

it('salva o nome e o nascimento digitados e a ficha passa a mostrar a data', function () {
    $id = ($this->ficha)();

    $this->patchJson(IDF_ALVOS."/$id/identidade", ['nome' => ' Marina Teles ', 'nascimento' => '03/02/1975'])
        ->assertOk()->assertJsonPath('nome', 'Marina Teles')->assertJsonPath('documento', IDF_CPF);

    expect(app(PrivCpfDataService::class)->identidadeConhecida(IDF_CPF))->toBe(['birthdate' => '1975-02-03']);
    $this->getJson(IDF_ALVOS."/$id/identidade")->assertOk()->assertExactJson(['falta' => []]);
    $this->getJson("/app/investigacao/estudio/ficha/$id")->assertOk()
        ->assertJsonPath('dados.informados', [['campo' => 'nascimento', 'label' => 'Nascimento', 'valor' => '03/02/1975']]);
});

it('não troca o nome gravado nem a data que já veio de fonte', function () {
    $id = ($this->ficha)(nome: 'Marina Teles');
    app(PrivCpfDataService::class)->registrarNomeOficial(IDF_CPF, 'MARINA TELES', '1975-02-03');

    $this->patchJson(IDF_ALVOS."/$id/identidade", ['nome' => 'Outra Pessoa', 'nascimento' => '01/01/1990'])
        ->assertOk()->assertJsonPath('nome', 'Marina Teles');
    $pf = app(PrivCpfDataService::class)->identidadesConhecidas([IDF_CPF], $this->admin->id)[IDF_CPF]['dados_pf'];
    expect($pf['birthdate'])->toBe('1975-02-03')->and($pf)->not->toHaveKey('nascimento');
});

it('recusa entrada vazia e data impossível, e na empresa aceita só a razão social digitada', function () {
    $id = ($this->ficha)();
    $this->patchJson(IDF_ALVOS."/$id/identidade", [])->assertUnprocessable()->assertJsonValidationErrors('nome');
    $this->patchJson(IDF_ALVOS."/$id/identidade", ['nome' => 'Marina Teles', 'nascimento' => '31/02/1975'])
        ->assertUnprocessable()->assertJsonValidationErrors('nascimento');
    expect(DB::table('pessoas')->where('id', $id)->value('nome'))->toBeNull();

    $pj = ($this->ficha)('11222333000181');
    $this->getJson(IDF_ALVOS."/$pj/identidade")->assertOk()->assertJsonPath('falta', ['nome'])
        ->assertJsonPath('busca', ['disponivel' => true, 'preco' => 0, 'na_cota' => false, 'receita' => true]);
    $this->patchJson(IDF_ALVOS."/$pj/identidade", ['nascimento' => '03/02/1975'])->assertUnprocessable();
    $this->patchJson(IDF_ALVOS."/$pj/identidade", ['nome' => 'Atlas Comércio LTDA'])->assertOk()->assertJsonPath('nome', 'Atlas Comércio LTDA');
    $this->getJson(IDF_ALVOS."/$pj/identidade")->assertOk()->assertExactJson(['falta' => []]);
});

it('não lê nem grava a ficha de outra conta', function () {
    $outra = User::factory()->create(['is_admin' => true]);
    $id = ($this->ficha)(dono: $outra);

    $this->getJson(IDF_ALVOS."/$id/identidade")->assertNotFound();
    $this->patchJson(IDF_ALVOS."/$id/identidade", ['nome' => 'Marina Teles', 'nascimento' => '03/02/1975'])->assertNotFound();
    expect(DB::table('pessoas')->where('id', $id)->value('nome'))->toBeNull()
        ->and(app(IdentificacaoDaPessoa::class)->daFicha($outra->id, IDF_CPF))->toBe([]);
});
