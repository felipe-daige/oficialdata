<?php

use App\Models\Cliente;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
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

const PONTE_ESTUDIO = '/app/investigacao/estudio/consultas/alvos';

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

it('cota sem cadastrar e só confirma as pessoas do lote uma vez, na ordem apresentada', function () {
    $this->actingAs($this->dono);
    $pessoas = [['id' => $this->pessoaId], ['documento' => '11.222.333/0001-81', 'nome' => 'Exemplo'], ['documento' => '52998224725']];
    $this->postJson(PONTE_ESTUDIO, ['previa' => true, 'pessoas' => $pessoas])->assertOk()
        ->assertJsonCount(2, 'nao_encontrados')->assertJsonCount(0, 'encontrados');
    $this->assertDatabaseCount('pessoas', 1);
    $this->assertDatabaseCount('participantes', 0);
    $pedido = ['previa' => false, 'pessoas' => $pessoas, 'finalidade' => 'Análise de Risco'];
    $retorno = $this->postJson(PONTE_ESTUDIO, $pedido)->assertOk()
        ->assertJsonCount(2, 'encontrados')->assertJsonPath('encontrados.0.pessoa_id', $this->pessoaId)
        ->assertJsonPath('encontrados.1.nome', 'Exemplo')->assertJsonPath('encontrados.1.documento', '11222333000181')->json();
    $this->postJson(PONTE_ESTUDIO, $pedido)->assertOk()->assertExactJson($retorno);
    // As duas fichas e o cadastro da conta (CPF do dono) que passou a ser dono dos participantes.
    $this->assertDatabaseCount('pessoas', 3);
    $this->assertDatabaseHas('pessoas', ['user_id' => $this->dono->id, 'documento' => '11144477735', 'propria' => true]);
    $this->assertDatabaseCount('participantes', 2);
    $this->assertDatabaseCount('consulta_lotes', 0);
});

it('recusa pessoa, caso e documento divergentes e impede que o navegador escolha o vínculo', function () {
    $this->actingAs($this->dono);
    $outro = User::factory()->create();
    $pessoa = app(CadastroPessoaEstudio::class)->cadastrar($outro->id, '52998224725');
    $caso = Investigacao::create(['user_id' => $outro->id, 'nome' => 'Outro', 'alvo_tipo' => 'documento', 'alvo_documento' => '52998224725']);
    $base = ['previa' => false];
    $pedido = ['pessoas' => [['id' => $this->pessoaId]]] + $base;
    $this->postJson(PONTE_ESTUDIO, $pedido)->assertUnprocessable()->assertJsonValidationErrors('finalidade');
    $this->postJson(PONTE_ESTUDIO, ['pessoas' => [['id' => $pessoa['id']]]] + $base)->assertNotFound();
    $this->postJson(PONTE_ESTUDIO, ['caso_id' => $caso->id] + $pedido)->assertNotFound();
    foreach ([['id' => $this->pessoaId, 'documento' => '12345678909'], ['id' => $this->pessoaId, 'tipo' => 'cliente'],
        ['documento' => '00000958000105'], []] as $invalida) {
        $this->postJson(PONTE_ESTUDIO, ['pessoas' => [$invalida]] + $base)->assertUnprocessable();
    }
    $this->actingAs($outro)->postJson(PONTE_ESTUDIO, $pedido)->assertForbidden();
    expect(($this->ficha)()->participante_id)->toBeNull();
    $this->assertDatabaseCount('participantes', 0);
});

it('usa o motivo do caso sem reenviar a finalidade e desfaz o lote se uma pessoa não pertence ao caso', function () {
    $this->actingAs($this->dono);
    $caso = Investigacao::create(['user_id' => $this->dono->id, 'nome' => 'Contrato', 'alvo_tipo' => 'documento',
        'alvo_documento' => '52998224725', 'finalidade_lgpd' => 'Análise de Risco']);
    $pedido = ['previa' => false, 'caso_id' => $caso->id, 'pessoas' => [['id' => $this->pessoaId]]];
    $comOutra = $pedido;
    $comOutra['pessoas'][] = ['documento' => '98765432100'];
    $this->postJson(PONTE_ESTUDIO, $comOutra)->assertNotFound();
    $this->assertDatabaseCount('pessoas', 1);
    expect(($this->ficha)()->cliente_id)->toBeNull();
    $this->postJson(PONTE_ESTUDIO, $pedido)->assertOk()->assertJsonPath('encontrados.0.tipo', 'cliente');
    expect(Cliente::findOrFail(($this->ficha)()->cliente_id)->origem_ref['lgpd']['finalidade'])->toBe('Análise de Risco');
});

it('mostra o resultado gravado só pela chave interna na ficha, no histórico, no quadro e na lista de casos', function (string $tipo) {
    $this->actingAs($this->dono);
    config(['mapas.ativo' => false, 'rfb.enriquecimento_max' => 0]);
    $base = '/app/investigacao/estudio';
    $pedido = ['previa' => false, 'pessoas' => [['id' => $this->pessoaId]], 'finalidade' => 'Análise de Risco'];
    $abrir = fn () => $this->postJson("$base/novo", ['documento' => '52998224725', 'finalidade' => 'Análise de Risco'])
        ->assertOk()->json('id');
    if ($tipo === 'cliente') {
        $pedido['caso_id'] = $abrir();
    }

    $id = $this->postJson(PONTE_ESTUDIO, $pedido)->assertOk()->assertJsonPath('encontrados.0.tipo', $tipo)
        ->assertJsonPath('encontrados.0.pessoa_id', $this->pessoaId)->json('encontrados.0.id');
    $caso = $pedido['caso_id'] ?? $abrir();
    $lote = ConsultaLote::create([
        'user_id' => $this->dono->id, 'status' => 'concluido', 'origem' => 'consulta',
        'total_participantes' => 1, 'creditos_cobrados' => 0, 'fontes_selecionadas' => ['cadastro_quod'],
    ]);
    $lote->resultados()->create([
        $tipo.'_id' => $id, 'status' => ConsultaResultado::STATUS_SUCESSO, 'consultado_em' => now(),
        'resultado_dados' => ['cadastro_quod' => ['status' => 'Positiva', 'total_registros' => 1,
            'registros' => [['tipo' => 'Telefone', 'contato' => '(19) 98888-0123', 'visto_em' => '16/12/2026']]]],
    ]);
    $conferir = function () use ($base, $lote, $caso) {
        $this->getJson("$base/ficha/{$this->pessoaId}")->assertOk()->assertJsonPath('dados.historico.0.chave', 'cadastro_quod');
        $this->getJson("$base/consultas/fichas")->assertOk()->assertJsonPath('pessoas.0.historico.0.chave', 'cadastro_quod');
        $this->postJson("$base/consultas/historico")->assertOk()->assertJsonPath('itens.0.lote', $lote->id);
        $this->getJson("$base/lista?modo=casos&page=1")->assertOk()->assertJsonPath('casos.0.fontes.0.chave', 'cadastro_quod')
            ->assertJsonPath('casos.0.fontes.0.achou', true);
        $this->postJson("$base/perfil/{$this->pessoaId}", ['caso' => $caso])->assertOk()->assertJsonFragment(['tipo_informacao' => 'telefone']);
        $this->postJson("$base/caso/$caso")->assertOk()->assertJsonPath('fichas.0.id', $this->pessoaId)
            ->assertJsonFragment(['tipo_informacao' => 'telefone']);
        $this->getJson("$base/resumo/$caso")->assertOk()->assertJsonPath('fichas.0.id', $this->pessoaId);
    };
    $conferir();
    if ($tipo === 'participante') {
        Cliente::create(['user_id' => $this->dono->id, 'documento' => '52998224725', 'tipo_pessoa' => 'PF']);
        $conferir();
    }
})->with(['cliente', 'participante']);
