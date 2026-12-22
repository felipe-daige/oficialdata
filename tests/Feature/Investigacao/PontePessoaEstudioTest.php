<?php

use App\Models\Cliente;
use App\Models\Investigacao;
use App\Models\Participante;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Investigacao\CadastroPessoaEstudio;
use App\Services\Investigacao\PontePessoaEstudio;
use App\Support\AccountContext;
use App\Support\PapelParticipante;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    $this->dono = User::factory()->create(['is_admin' => true, 'cpf' => '11144477735']);
    $membership = app(AccountService::class)->ensureForOwner($this->dono);
    $this->conta = new AccountContext($this->dono, $this->dono, $membership->account, $membership);
    $this->ponte = app(PontePessoaEstudio::class);
    $this->pessoaId = app(CadastroPessoaEstudio::class)->cadastrar($this->dono->id, '52998224725', 'Marina Lima')['id'];
    $this->ficha = fn () => DB::table('pessoas')->where('id', $this->pessoaId)->firstOrFail();
});

afterEach(fn () => Http::assertNothingSent());

it('vincula uma única vez como investigado e usa o cadastro real da conta sem empresa própria', function () {
    expect($this->dono->empresaPropria())->toBeNull();
    $participante = $this->ponte->resolver($this->conta, $this->pessoaId, finalidade: 'Cobrança de Dívida');
    $repetido = $this->ponte->resolver($this->conta, $this->pessoaId);
    expect($participante)->toBeInstanceOf(Participante::class)
        ->and($participante->papel)->toBe(PapelParticipante::INVESTIGADO)
        ->and($participante->cliente_id)->toBe($this->dono->empresaPropria()->id)
        ->and($participante->origem_ref['lgpd']['finalidade'])->toBe('Cobrança de Dívida')
        ->and($repetido->is($participante))->toBeTrue()
        ->and(($this->ficha)()->participante_id)->toBe($participante->id)
        ->and(($this->ficha)()->cliente_id)->toBeNull()
        ->and(Cliente::sole()->documento)->toBe('11144477735');
    $this->assertDatabaseCount('participantes', 1);
});

it('usa o cadastro do titular sem duplicá-lo quando o próprio CPF é consultado', function () {
    $id = app(CadastroPessoaEstudio::class)->cadastrar($this->dono->id, '11144477735')['id'];
    $alvo = $this->ponte->resolver($this->conta, $id);
    expect($alvo)->toBeInstanceOf(Cliente::class)->and((bool) $alvo->is_empresa_propria)->toBeTrue();
    $this->assertDatabaseHas('pessoas', ['id' => $id, 'cliente_id' => $alvo->id, 'participante_id' => null]);
    $this->assertDatabaseCount('participantes', 0);
});

it('usa o documento do caso para a raiz e mantém os demais como investigados dela', function () {
    $caso = Investigacao::create(['user_id' => $this->dono->id, 'nome' => 'Contrato',
        'alvo_tipo' => 'documento', 'alvo_documento' => '52998224725', 'finalidade_lgpd' => 'Cobrança de Dívida']);
    $raiz = $this->ponte->resolver($this->conta, $this->pessoaId, $caso->id, 'Texto externo');
    expect($raiz)->toBeInstanceOf(Cliente::class)
        ->and($raiz->origem_ref['lgpd']['finalidade'])->toBe('Cobrança de Dívida')
        ->and($caso->refresh()->alvo_cliente_id)->toBe($raiz->id)
        ->and(($this->ficha)()->cliente_id)->toBe($raiz->id)
        ->and(($this->ficha)()->participante_id)->toBeNull();

    $id = app(CadastroPessoaEstudio::class)->cadastrar($this->dono->id, '11222333000181', 'Ponte Ltda.', $caso->id)['id'];
    $ligado = $this->ponte->resolver($this->conta, $id, $caso->id);
    expect($ligado)->toBeInstanceOf(Participante::class)
        ->and($ligado->cliente_id)->toBe($raiz->id)
        ->and($ligado->origem_tipo)->toBe('INVESTIGACAO')
        ->and($ligado->papel)->toBe(PapelParticipante::INVESTIGADO);
    $this->assertDatabaseCount('clientes', 1);
});

it('ignora cadastros alheios com o mesmo documento e o banco recusa vínculos cruzados ou duplos', function () {
    $outro = User::factory()->create();
    $cliente = Cliente::create(['user_id' => $outro->id, 'documento' => '52998224725', 'tipo_pessoa' => 'PF']);
    $alvo = $this->ponte->resolver($this->conta, $this->pessoaId);
    expect($alvo)->toBeInstanceOf(Participante::class)->and($alvo->user_id)->toBe($this->dono->id);
    $outra = Participante::create(['user_id' => $outro->id, 'cliente_id' => $cliente->id, 'documento' => '12345678909']);
    foreach ([
        ['cliente_id' => $cliente->id, 'participante_id' => null],
        ['participante_id' => $outra->id],
        ['cliente_id' => $alvo->cliente_id],
    ] as $dados) {
        expect(fn () => DB::transaction(fn () => DB::table('pessoas')->where('id', $this->pessoaId)->update($dados)))
            ->toThrow(QueryException::class);
    }
    expect(($this->ficha)()->participante_id)->toBe($alvo->id);
});

it('religa a pessoa durante a consolidação pelo gatilho e desvincula ao excluir sem apagar a pessoa', function () {
    $participante = $this->ponte->resolver($this->conta, $this->pessoaId);
    $cliente = Cliente::create(['user_id' => $this->dono->id, 'documento' => '52998224725', 'tipo_pessoa' => 'PF']);
    $this->assertDatabaseMissing('participantes', ['id' => $participante->id]);
    expect(($this->ficha)()->cliente_id)->toBe($cliente->id)
        ->and(($this->ficha)()->participante_id)->toBeNull()
        ->and($this->ponte->resolver($this->conta, $this->pessoaId)->is($cliente))->toBeTrue();
    $cliente->delete();
    expect(($this->ficha)()->cliente_id)->toBeNull()->and(($this->ficha)()->user_id)->toBe($this->dono->id);
});

it('refaz o vínculo se o documento do cadastro foi corrigido', function () {
    $anterior = $this->ponte->resolver($this->conta, $this->pessoaId);
    $anterior->update(['documento' => '12345678909']);
    $novo = $this->ponte->resolver($this->conta, $this->pessoaId);
    expect($novo->id)->not->toBe($anterior->id)->and($novo->documento)->toBe('52998224725')
        ->and(($this->ficha)()->participante_id)->toBe($novo->id);
});

it('recusa CNPJ mascarado antes de criar o cadastro da conta', function () {
    $id = DB::table('pessoas')->insertGetId(['user_id' => $this->dono->id, 'documento' => '00000958000105']);
    expect(fn () => $this->ponte->resolver($this->conta, $id))->toThrow(ValidationException::class, 'Documento mascarado');
    $this->assertDatabaseCount('clientes', 0);
    $this->assertDatabaseCount('participantes', 0);
});
