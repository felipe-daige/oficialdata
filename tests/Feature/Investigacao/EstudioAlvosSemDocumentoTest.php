<?php

use App\Models\AccountMember;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\User;
use App\Services\Accounts\AccountService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

const GUARDADOS = '/app/investigacao/estudio/alvos/guardados';
const IMOVEL_ESTUDIO = ['uf' => 'SP', 'municipio' => 'São Paulo', 'cartorio' => '1', 'valor' => '45.210'];

beforeEach(function () {
    Http::preventStrayRequests();
    $this->admin = User::factory()->create(['is_admin' => true]);
    $this->actingAs($this->admin);
    $this->alvo = ['tipo' => 'placa', 'valor' => 'abc-1234', 'finalidade' => 'Análise de Risco'];
    $this->caso = DB::table('investigacoes')->insertGetId(['user_id' => $this->admin->id, 'nome' => 'Caso Horizonte',
        'alvo_tipo' => 'nome', 'alvo_nome' => 'Horizonte',
        'finalidade_lgpd' => 'Localizar Parte de Processo']);
});

afterEach(function () {
    Http::assertNothingSent();
    foreach (['credit_transactions', 'franquia_consumos', 'provedor_custos'] as $tabela) {
        $this->assertDatabaseCount($tabela, 0);
    }
});

it('reserva as quatro rotas ao administrador titular com Consultas', function () {
    $membro = User::factory()->create(['is_admin' => true]);
    $conta = app(AccountService::class)->ensureForOwner($this->admin)->account_id;
    AccountMember::create(['user_id' => $membro->id, 'account_id' => $conta, 'papel' => AccountMember::PAPEL_ADMIN]);

    // ResolveAccountContext apresenta o titular ao guard durante a requisição de membro.
    // Restaurar o login real a cada nova requisição, como no navegador.
    foreach ([User::factory()->create(), $membro] as $ator) {
        $this->actingAs($ator)->postJson(GUARDADOS, $this->alvo)->assertForbidden();
        $this->actingAs($ator)->getJson(GUARDADOS)->assertForbidden();
        $this->actingAs($ator)->patchJson(GUARDADOS.'/1/caso', ['caso_id' => null])->assertForbidden();
        $this->actingAs($ator)->deleteJson(GUARDADOS.'/1')->assertForbidden();
    }
    $this->assertDatabaseCount('alvos', 0);
});

it('normaliza um alvo sem criar ficha ou consulta e preserva o primeiro cadastro', function ($tipo, $entrada, $esperado) {
    $dados = ['tipo' => $tipo, 'valor' => $entrada, 'apelido' => 'Primeiro', 'finalidade' => 'Cobrança de Dívida'];
    $resposta = $this->postJson(GUARDADOS, $dados)->assertCreated()->assertJsonPath('criado', true)
        ->assertJsonPath('valor', $esperado)->assertJsonPath('pessoa_id', null)->assertJsonPath('caso_id', null)
        ->assertJsonStructure(['id', 'desfazer']);
    expect($resposta->headers->get('Cache-Control'))->toContain('no-store', 'private');
    $id = $resposta->json('id');
    $this->postJson(GUARDADOS, ['valor' => $esperado, 'apelido' => 'Outro', 'caso_id' => $this->caso] + $dados)
        ->assertOk()->assertJsonPath('id', $id)->assertJsonPath('criado', false)->assertJsonMissingPath('desfazer')
        ->assertJsonPath('apelido', 'Primeiro')->assertJsonPath('caso_id', null);
    $this->assertDatabaseHas('alvos', ['id' => $id, 'user_id' => $this->admin->id, 'tipo' => $tipo,
        'valor' => is_array($esperado) ? json_encode($esperado, JSON_UNESCAPED_UNICODE) : $esperado,
        'finalidade' => 'Cobrança de Dívida']);
    $this->getJson(GUARDADOS)->assertOk()->assertJsonCount(1, 'itens')->assertJsonPath('itens.0.valor', $esperado)
        ->assertJsonMissingPath('itens.0.desfazer')->assertJsonMissingPath('itens.0.finalidade')->assertJsonPath('mais', false);
    $this->assertDatabaseCount('pessoas', 0);
    $this->assertDatabaseCount('consulta_lotes', 0);
})->with([
    ['placa', ' abc-1234 ', 'ABC1234'],
    ['placa', 'abc1d23', 'ABC1D23'],
    ['telefone', '+55 (11) 98765-4321', '11987654321'],
    ['telefone', '(21) 3333-2222', '2133332222'],
    ['telefone', '11912345684', '11912345684'],
    ['email', 'Ana+Casa@EXAMPLE.ORG', 'ana+casa@example.org'],
    ['nome', ' Maria   das    Águas ', 'Maria das Águas'],
    ['imovel', ['valor' => ' 45.210 ', 'uf' => 'sp', 'municipio' => 'São  Paulo', 'cartorio' => 1], IMOVEL_ESTUDIO],
]);

it('distingue matrículas iguais em cartórios diferentes', function () {
    foreach (['1', '2'] as $numero) {
        $this->postJson(GUARDADOS, ['tipo' => 'imovel', 'valor' => ['cartorio' => $numero] + IMOVEL_ESTUDIO,
            'finalidade' => 'Outro'])->assertCreated();
    }
    $this->getJson(GUARDADOS.'?q=45.210')->assertJsonCount(2, 'itens');
});

it('recusa formato, finalidade ou atribuição de dono inválidos', function () {
    foreach ([
        ['tipo' => 'cpf', 'valor' => '52998224725'], ['tipo' => 'email'], ['valor' => 'abc'],
        ['tipo' => 'nome', 'valor' => '123 Silva'], ['tipo' => 'telefone', 'valor' => '33334444'],
        ['tipo' => 'imovel', 'valor' => ['uf' => 'XX'] + IMOVEL_ESTUDIO],
        ['tipo' => 'imovel', 'valor' => ['valor' => '45.210']],
        ['finalidade' => null], ['finalidade' => 'Curioso'], ['finalidade' => '   Outro   x'], ['pessoa_id' => 1],
    ] as $invalido) {
        $this->postJson(GUARDADOS, $invalido + $this->alvo)->assertUnprocessable();
    }
    $this->assertDatabaseCount('alvos', 0);
});

it('aceita o motivo livre do campo canônico a partir do mínimo, como as buscas sensíveis', function () {
    $this->postJson(GUARDADOS, ['finalidade' => '  Conferir a garantia do contrato  '] + $this->alvo)->assertCreated();
    $this->assertDatabaseHas('alvos', ['tipo' => 'placa', 'finalidade' => 'Conferir a garantia do contrato']);
});

it('isola a lista, o vínculo, a gravação e o desfazer por conta', function () {
    $outro = User::factory()->create(['is_admin' => true]);
    $meu = $this->postJson(GUARDADOS, $this->alvo)->assertCreated()->json();
    $url = GUARDADOS.'/'.$meu['id'];
    $this->actingAs($outro)->getJson(GUARDADOS.'?user_id='.$this->admin->id)->assertOk()->assertJsonCount(0, 'itens');
    $this->getJson(GUARDADOS.'?caso_id='.$this->caso)->assertNotFound();
    $this->postJson(GUARDADOS, $this->alvo + ['caso_id' => $this->caso])->assertNotFound();
    $this->deleteJson($url, ['desfazer' => $meu['desfazer']])->assertNotFound();
    $this->patchJson($url.'/caso', ['caso_id' => null])->assertNotFound();
    $dele = $this->postJson(GUARDADOS, $this->alvo + ['user_id' => $this->admin->id])->assertCreated()->json('id');
    $this->patchJson(GUARDADOS."/$dele/caso", ['caso_id' => $this->caso])->assertNotFound();
    $this->assertDatabaseHas('alvos', ['id' => $dele, 'user_id' => $outro->id, 'investigacao_id' => null]);
    $this->getJson(GUARDADOS)->assertJsonCount(1, 'itens')->assertJsonPath('itens.0.id', $dele);
});

it('aplica o motivo do caso e desfaz só o alvo em até quinze minutos', function () {
    $r = $this->postJson(GUARDADOS, $this->alvo + ['caso_id' => $this->caso])->assertCreated()
        ->assertJsonPath('caso_nome', 'Caso Horizonte')->json();
    $id = $r['id'];
    $this->assertDatabaseHas('alvos', ['id' => $id, 'finalidade' => 'Localizar Parte de Processo']);
    $this->postJson("/app/investigacao/estudio/caso/$this->caso")->assertOk()->assertJsonPath('outros_alvos.itens.0.id', $id);
    $this->getJson('/app/investigacao/estudio/lista?modo=lista')->assertJsonMissingPath('outros_alvos');
    $this->getJson('/app/investigacao/estudio/lista?modo=lista&outros_alvos=1&q=Horizonte')->assertJsonPath('outros_alvos.itens.0.id', $id);
    $this->getJson('/app/investigacao/estudio/lista?modo=seletor')->assertJsonMissingPath('outros_alvos');
    $this->deleteJson(GUARDADOS."/$id", ['desfazer' => $r['desfazer'].'x'])->assertUnprocessable();
    $this->deleteJson(GUARDADOS."/$id", ['desfazer' => $r['desfazer']])->assertNoContent();
    $this->assertDatabaseCount('alvos', 0);
    $this->assertDatabaseHas('investigacoes', ['id' => $this->caso]);
    $novo = $this->postJson(GUARDADOS, $this->alvo)->assertCreated()->json();
    $this->travel(15)->minutes();
    $this->deleteJson(GUARDADOS.'/'.$novo['id'], ['desfazer' => $novo['desfazer']])->assertUnprocessable();
    $this->assertDatabaseCount('alvos', 1);
});

it('liga e desliga o alvo sem exigir ficha, sem permitir desfazer um vínculo posterior', function () {
    $r = $this->postJson(GUARDADOS, $this->alvo)->assertCreated()->json();
    $url = GUARDADOS.'/'.$r['id'];
    $this->patchJson($url.'/caso', ['caso_id' => $this->caso])->assertOk()->assertJsonPath('caso_id', $this->caso);
    $this->patchJson($url.'/caso', [])->assertUnprocessable();
    $this->getJson(GUARDADOS.'?caso_id='.$this->caso)->assertJsonCount(1, 'itens');
    $this->deleteJson($url, ['desfazer' => $r['desfazer']])->assertConflict();
    $this->patchJson($url.'/caso', ['caso_id' => null])->assertOk()->assertJsonPath('caso_nome', null);
    $this->getJson(GUARDADOS.'?caso_id='.$this->caso)->assertJsonCount(0, 'itens');
    $this->assertDatabaseHas('alvos', ['id' => $r['id'], 'investigacao_id' => null, 'finalidade' => 'Localizar Parte de Processo']);
});

it('preserva a finalidade livre do caso e pede um motivo se o caso não tiver nenhum', function () {
    $dados = ['tipo' => 'email', 'valor' => 'teste@example.org', 'caso_id' => $this->caso];
    DB::table('investigacoes')->where('id', $this->caso)->update(['finalidade_lgpd' => null]);
    $this->postJson(GUARDADOS, $dados)->assertUnprocessable()->assertJsonValidationErrors('finalidade');
    $this->postJson(GUARDADOS, $dados + ['finalidade' => 'Outro'])->assertCreated();
    DB::table('investigacoes')->where('id', $this->caso)->update(['finalidade_lgpd' => 'Conferir garantia do contrato']);
    $this->postJson(GUARDADOS, ['valor' => 'outra@example.org'] + $dados)->assertCreated();
    $this->assertDatabaseHas('alvos', ['valor' => 'outra@example.org', 'finalidade' => 'Conferir garantia do contrato']);
});

it('liga apenas o proprietário e o titular confirmados no próprio acervo, antes ou depois do cadastro', function () {
    $this->postJson(GUARDADOS, $this->alvo)->assertCreated();
    foreach ([$this->admin, User::factory()->create(['is_admin' => true])] as $user) {
        $lote = ConsultaLote::create(['user_id' => $user->id, 'status' => 'concluido', 'total_participantes' => 1]);
        ConsultaResultado::create(['consulta_lote_id' => $lote->id, 'status' => 'sucesso', 'consultado_em' => now(),
            'resultado_dados' => [
                'confirmacao_veicular' => ['placa' => 'ABC-1234', 'proprietario_documento' => '11144477735',
                    'proprietario_nome' => 'Bia Teste', 'possuidor_documento' => '52998224725', 'possuidor_nome' => 'Ana Teste'],
                'titular_telefone' => ['telefone' => '+55 (11) 98765-4321', 'titular_documento' => '12345678909', 'titular_nome' => 'Caio Teste'],
            ]]);
        $this->actingAs($user)->postJson('/app/investigacao/estudio/sincronizar', ['apos' => 0])->assertOk();
    }
    $this->actingAs($this->admin);
    $conta = $this->admin->id;
    $ids = DB::table('pessoas')->where('user_id', $conta)->pluck('id', 'documento');
    $this->postJson(GUARDADOS, ['tipo' => 'telefone', 'valor' => '11987654321'] + $this->alvo)
        ->assertCreated()->assertJsonPath('pessoa_id', $ids['12345678909'])->assertJsonPath('dono', 'Caio Teste');
    $this->getJson(GUARDADOS.'?q=abc-1234')->assertOk()->assertJsonPath('itens.0.dono', 'Bia Teste')
        ->assertJsonPath('itens.0.pessoa_id', $ids['11144477735']);
    $this->postJson(GUARDADOS, ['tipo' => 'email', 'valor' => 'caio@example.org'] + $this->alvo)->assertJsonPath('pessoa_id', null);
    // Em Pessoas, sem busca, Outros Alvos traz só o que não tem dono. A busca acha também o que tem.
    $this->getJson(GUARDADOS.'?sem_dono=1')->assertOk()->assertJsonCount(1, 'itens')->assertJsonPath('itens.0.pessoa_id', null);
    $this->getJson('/app/investigacao/estudio/lista?modo=lista&outros_alvos=1')->assertOk()
        ->assertJsonCount(1, 'outros_alvos.itens')->assertJsonPath('outros_alvos.itens.0.pessoa_id', null);
    $this->getJson('/app/investigacao/estudio/lista?modo=lista&outros_alvos=1&q=abc-1234')->assertOk()
        ->assertJsonPath('outros_alvos.itens.0.dono', 'Bia Teste');
    DB::table('pessoas')->where('id', $ids['12345678909'])->delete();
    $this->assertDatabaseHas('alvos', ['user_id' => $conta, 'valor' => '11987654321', 'pessoa_id' => null]);
});

it('impede o vínculo cruzado também nas chaves do banco e verifica o tipo', function () {
    $outra = User::factory()->create()->id;
    $pessoa = DB::table('pessoas')->insertGetId(['user_id' => $outra, 'documento' => '52998224725']);
    $caso = DB::table('investigacoes')->insertGetId(['user_id' => $outra, 'nome' => 'Externo']);
    foreach ([['pessoa_id' => $pessoa], ['investigacao_id' => $caso], ['tipo' => 'cpf'], ['finalidade' => '']] as $campos) {
        expect(fn () => DB::transaction(fn () => DB::table('alvos')->insert(
            $campos + ['user_id' => $this->admin->id] + $this->alvo
        )))->toThrow(QueryException::class);
    }
});

it('lista por cursor sem repetir a primeira página e preserva o alvo se o caso sair', function () {
    foreach (range(1, 41) as $i) {
        DB::table('alvos')->insert(['user_id' => $this->admin->id, 'investigacao_id' => $this->caso,
            'tipo' => 'email', 'valor' => "teste$i@example.org", 'finalidade' => 'Outro']);
    }
    $fim = $this->getJson(GUARDADOS)->assertJsonCount(40, 'itens')->assertJsonPath('mais', true)->json('itens.39.id');
    $this->getJson(GUARDADOS."?antes=$fim")->assertJsonCount(1, 'itens')->assertJsonPath('mais', false)
        ->assertJsonPath('itens.0.valor', 'teste1@example.org');
    DB::table('investigacoes')->where('id', $this->caso)->delete();
    expect(DB::table('alvos')->whereNull('investigacao_id')->count())->toBe(41);
});

it('mostra o nome sem CPF como ficha em Pessoas, avisa o nome repetido e aceita homônimo', function () {
    $dados = ['tipo' => 'nome', 'valor' => 'Mária Teles', 'finalidade' => 'Cobrança de Dívida'];
    $id = $this->postJson(GUARDADOS, $dados)->assertCreated()->json('id');
    $this->postJson(GUARDADOS, ['valor' => 'MARIA  TELES'] + $dados)->assertOk()->assertJsonPath('id', $id);
    $previa = $this->postJson('/app/investigacao/estudio/alvos/previa', ['valor' => 'maria teles'])->assertOk();
    $previa->assertJsonCount(1, 'mesmo_nome')->assertJsonPath('mesmo_nome.0.alvo', $id)->assertJsonPath('mesmo_nome.0.documento', null);
    $outra = $this->postJson(GUARDADOS, $dados + ['outra' => true, 'caso_id' => $this->caso])->assertCreated()->json('id');
    expect($outra)->not->toBe($id);

    $lista = '/app/investigacao/estudio/lista?modo=lista&cartoes=1&outros_alvos=1';
    $this->getJson($lista)->assertJsonCount(2, 'sem_cpf')->assertJsonPath('sem_cpf.0.caso_nome', 'Caso Horizonte')
        ->assertJsonPath('total_pessoas', 2)->assertJsonPath('contagens.PF', 2)->assertJsonPath('contagens.todas', 2)
        ->assertJsonCount(0, 'outros_alvos.itens');
    $this->getJson($lista.'&q=maria')->assertJsonCount(2, 'sem_cpf')->assertJsonCount(0, 'outros_alvos.itens');
    $this->getJson($lista.'&q=joana')->assertJsonCount(0, 'sem_cpf');
    $this->getJson($lista.'&tipo=PJ')->assertJsonMissingPath('sem_cpf')->assertJsonPath('total_pessoas', 0)->assertJsonPath('contagens.PF', 2);
    $this->getJson(GUARDADOS."/$id")->assertOk()->assertJsonPath('finalidade', 'Cobrança de Dívida')->assertJsonStructure(['busca' => ['disponivel']]);
    // As outras chaves continuam únicas.
    $this->postJson(GUARDADOS, $this->alvo)->assertCreated();
    $this->postJson(GUARDADOS, $this->alvo + ['outra' => true])->assertOk()->assertJsonPath('criado', false);
});

it('confirma o CPF no mesmo caso, guarda o motivo e junta com a ficha que já existe', function () {
    $dados = ['tipo' => 'nome', 'valor' => 'Maria Teles', 'finalidade' => 'Cobrança de Dívida'];
    $id = $this->postJson(GUARDADOS, $dados + ['caso_id' => $this->caso])->assertCreated()->json('id');
    $this->postJson(GUARDADOS."/$id/cpf", ['cpf' => '529.982.247-26'])->assertUnprocessable()->assertJsonValidationErrors('cpf');
    $this->postJson(GUARDADOS."/$id/cpf", ['cpf' => '529.982.247-25', 'nascimento' => '31/02/1988'])->assertJsonValidationErrors('nascimento');
    $this->assertDatabaseCount('pessoas', 0);
    $ficha = $this->postJson(GUARDADOS."/$id/cpf", ['cpf' => '529.982.247-25', 'nascimento' => '22/07/1988'])->assertOk()
        ->assertJsonPath('criada', true)->assertJsonPath('documento', '52998224725')->assertJsonPath('nome', 'Maria Teles')->json('id');
    expect(app(\App\Services\PrivCpfDataService::class)->identidadeConhecida('52998224725')['birthdate'])->toBe('1988-07-22');
    $this->assertDatabaseHas('investigacao_pessoa', ['investigacao_id' => $this->caso, 'pessoa_id' => $ficha]);
    $this->assertDatabaseHas('alvos', ['id' => $id, 'pessoa_id' => $ficha, 'finalidade' => 'Localizar Parte de Processo']);
    $this->postJson(GUARDADOS."/$id/cpf", ['cpf' => '529.982.247-25'])->assertConflict();
    $this->postJson("/app/investigacao/estudio/caso/$this->caso")->assertJsonCount(0, 'outros_alvos.itens');
    $this->getJson('/app/investigacao/estudio/lista?modo=lista&cartoes=1')->assertJsonCount(0, 'sem_cpf')->assertJsonPath('total_pessoas', 1);

    // O mesmo CPF em outra ficha só com o nome: vira a mesma pessoa.
    $solta = $this->postJson(GUARDADOS, $dados)->assertCreated()->json('id');
    $this->postJson(GUARDADOS."/$solta/cpf", ['cpf' => '52998224725'])->assertOk()->assertJsonPath('id', $ficha)->assertJsonPath('criada', false);
    $this->assertDatabaseCount('pessoas', 1);

    $outro = User::factory()->create(['is_admin' => true]);
    $this->actingAs($outro)->getJson(GUARDADOS."/$id")->assertNotFound();
    $this->postJson(GUARDADOS."/$id/cpf", ['cpf' => '52998224725'])->assertNotFound();
});

it('passa o caso que nasceu do nome para o CPF confirmado', function () {
    $novo = ['tipo' => 'nome', 'valor' => 'Maria Teles', 'finalidade' => 'Cobrança de Dívida'];
    $solta = $this->postJson(GUARDADOS, $novo)->assertCreated()->json('id');
    $caso = $this->postJson('/app/investigacao/estudio/novo', $novo)->assertOk()->json('id');
    $this->assertDatabaseHas('alvos', ['id' => $solta, 'investigacao_id' => $caso]);
    $ficha = $this->postJson(GUARDADOS."/$solta/cpf", ['cpf' => '52998224725'])->assertOk()->json('id');
    $this->assertDatabaseHas('investigacoes', ['id' => $caso, 'alvo_tipo' => 'documento', 'alvo_documento' => '52998224725', 'alvo_nome_canonico' => null]);
    $this->assertDatabaseHas('investigacao_pessoa', ['investigacao_id' => $caso, 'pessoa_id' => $ficha, 'raiz' => true]);
});

it('mostra a ficha sem CPF nas listas de escolher, no lugar da data dela', function () {
    $dados = ['tipo' => 'nome', 'finalidade' => 'Cobrança de Dívida'];
    $pessoa = fn (string $documento, string $quando) => DB::table('pessoas')->insert(['user_id' => $this->admin->id,
        'documento' => $documento, 'nome' => 'Pessoa '.$documento, 'created_at' => DB::raw("now() + interval '$quando'")]);
    $pessoa('52998224725', '-1 day');
    $pessoa('11144477735', '1 day');
    $id = $this->postJson(GUARDADOS, $dados + ['valor' => 'Marina Teles'])->assertCreated()->json('id');

    $lista = '/app/investigacao/estudio/consultas/fichas';
    $this->getJson($lista)->assertOk()->assertJsonCount(2, 'pessoas')->assertJsonCount(1, 'sem_cpf')
        ->assertJsonPath('sem_cpf.0.id', $id)->assertJsonPath('sem_cpf.0.valor', 'Marina Teles')
        ->assertJsonPath('sem_cpf.0.antes', '52998224725');
    $this->getJson("$lista?q=marina")->assertJsonCount(1, 'sem_cpf')->assertJsonPath('sem_cpf.0.antes', null);
    $this->getJson("$lista?q=joana")->assertJsonCount(0, 'sem_cpf');
    $this->getJson("$lista?tipo=PJ")->assertJsonCount(0, 'sem_cpf');
    $this->getJson("$lista?page=2")->assertJsonCount(0, 'sem_cpf');
    $this->getJson('/app/investigacao/estudio/lista?modo=seletor&q=marina')->assertOk()->assertJsonPath('sem_cpf.0.id', $id);

    // Com o CPF confirmado, ela é uma ficha como as outras.
    $this->postJson(GUARDADOS."/$id/cpf", ['cpf' => '39053344705'])->assertOk();
    $this->getJson("$lista?q=marina")->assertJsonCount(0, 'sem_cpf')->assertJsonPath('pessoas.0.documento', '39053344705');

    // A de outra conta não aparece.
    $this->postJson(GUARDADOS, $dados + ['valor' => 'Paula Reis'])->assertCreated();
    $this->actingAs(User::factory()->create(['is_admin' => true]))->getJson($lista)->assertJsonCount(0, 'sem_cpf');
});
