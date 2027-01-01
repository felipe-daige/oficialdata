<?php

use App\Models\AccountMember;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\Participante;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Support\Cnpj;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

const ALVOS_ESTUDIO = '/app/investigacao/estudio/alvos';

beforeEach(function () {
    Http::preventStrayRequests();
    config(['consultas.providers.minhareceita.base_url' => 'https://minhareceita.org',
        'consultas.providers.cnpjws.reserva_do_cadastro' => true]);
    $this->admin = User::factory()->create(['is_admin' => true]);
    $this->actingAs($this->admin);
    $this->urlEmpresa = null;
});

afterEach(function () {
    if ($this->urlEmpresa === null) {
        Http::assertNothingSent();
    } else {
        Http::assertSentCount(1);
        Http::assertSent(fn ($req) => $req->method() === 'GET' && $req->url() === $this->urlEmpresa);
    }
    $this->assertDatabaseCount('credit_transactions', 0);
    $this->assertDatabaseCount('franquia_consumos', 0);
    $this->assertDatabaseCount('provedor_custos', 0);
});

it('protege os cinco caminhos de alvos e não aceita um administrador como membro', function () {
    $assinante = User::factory()->create();
    $membro = User::factory()->create(['is_admin' => true]);
    $conta = app(AccountService::class)->ensureForOwner($this->admin)->account_id;
    AccountMember::create(['user_id' => $membro->id, 'account_id' => $conta, 'papel' => AccountMember::PAPEL_ADMIN]);

    foreach ([$assinante, $membro] as $ator) {
        foreach (['/reconhecer', '', '/lote/conferir', '/lote'] as $caminho) {
            $this->actingAs($ator)->postJson(ALVOS_ESTUDIO.$caminho, ['texto' => '52998224725', 'valor' => '52998224725'])
                ->assertForbidden();
        }
        $this->actingAs($ator)->deleteJson(ALVOS_ESTUDIO.'/1', ['desfazer' => 'qualquer'])->assertForbidden();
    }
    $this->assertDatabaseCount('pessoas', 0);
});

it('devolve 404 para caso ou ficha alheios antes de consultar ou gravar', function () {
    $outro = User::factory()->create(['is_admin' => true]);
    $caso = DB::table('investigacoes')->insertGetId(['user_id' => $outro->id, 'nome' => 'Outro']);
    $externa = $this->actingAs($outro)->postJson(ALVOS_ESTUDIO, ['valor' => '52998224725'])->assertCreated()->json();
    $this->actingAs($this->admin);
    foreach (['/reconhecer', '', '/lote/conferir', '/lote'] as $caminho) {
        $this->postJson(ALVOS_ESTUDIO.$caminho, [
            'texto' => '52998224725', 'valor' => '11222333000181', 'caso_id' => $caso, 'user_id' => $outro->id,
        ])->assertNotFound();
    }
    $this->deleteJson(ALVOS_ESTUDIO.'/'.$externa['id'], ['desfazer' => $externa['desfazer']])->assertNotFound();
    $this->assertDatabaseCount('pessoas', 1);
    $this->assertDatabaseCount('investigacao_pessoa', 0);
    $this->postJson(ALVOS_ESTUDIO.'/lote/conferir', ['texto' => '52998224725', 'user_id' => $outro->id])
        ->assertOk()->assertJsonCount(1, 'novos')->assertJsonCount(0, 'existentes');
    $local = $this->postJson(ALVOS_ESTUDIO, ['valor' => '52998224725', 'user_id' => $outro->id])->assertCreated()->json('id');
    expect($local)->not->toBe($externa['id']);
    $this->assertDatabaseHas('pessoas', ['id' => $local, 'user_id' => $this->admin->id]);
});

it('reconhece uma lista sem criar ficha e sem carregar a MinhaReceita', function () {
    $resposta = $this->postJson(ALVOS_ESTUDIO.'/reconhecer', [
        'texto' => "529.982.247-25;52998224725\n00.000.000/e08g-12,0000001-88.2024.8.26.0019\t11912345684;123.456.789-00",
    ])->assertOk()->assertJsonCount(5, 'itens')
        ->assertJsonPath('itens.0.valor', '52998224725')->assertJsonPath('itens.1.valor', '00000000E08G12')
        ->assertJsonPath('itens.2.tribunal', 'TJSP')->assertJsonPath('itens.3.ambiguo', true)
        ->assertJsonPath('itens.4.erro', 'O dígito final do CPF não confere. Confira os dois últimos números.');
    expect($resposta->headers->get('Cache-Control'))->toContain('no-store', 'private');
    $this->assertDatabaseCount('pessoas', 0);
    $this->assertDatabaseCount('consulta_lotes', 0);
    $this->assertDatabaseCount('processos', 0);
});

it('exige a escolha entre CPF e celular e não confia em um tipo forçado', function () {
    $entrada = ['valor' => '11912345684'];
    $this->postJson(ALVOS_ESTUDIO, $entrada)->assertUnprocessable()->assertJsonPath('codigo', 'tipo_ambiguo')
        ->assertJsonPath('ambiguo', true)->assertJsonPath('candidatos.0.tipo', 'cpf')
        ->assertJsonPath('candidatos.1.subtipo', 'celular');
    $this->postJson(ALVOS_ESTUDIO, $entrada + ['tipo' => 'telefone'])->assertUnprocessable()
        ->assertJsonPath('codigo', 'tipo_sem_cadastro');
    $this->postJson(ALVOS_ESTUDIO, $entrada + ['tipo' => 'cnpj'])->assertUnprocessable()->assertJsonValidationErrors('tipo');
    $this->postJson(ALVOS_ESTUDIO, ['valor' => 'Ana Silva', 'tipo' => 'cpf'])->assertUnprocessable()->assertJsonValidationErrors('tipo');
    $this->postJson(ALVOS_ESTUDIO, ['valor' => 'CPF 123.456.789-44'])->assertUnprocessable()->assertJsonValidationErrors('valor');
    $this->postJson(ALVOS_ESTUDIO, ['valor' => '123.456.789-00'])->assertUnprocessable()->assertJsonValidationErrors('valor');
    $this->assertDatabaseCount('pessoas', 0);
    $this->postJson(ALVOS_ESTUDIO, $entrada + ['tipo' => 'cpf'])->assertCreated()->assertJsonPath('tipo', 'cpf');
    $this->assertDatabaseHas('pessoas', ['documento' => '11912345684', 'nome' => null]);
});

it('aceita o CPF pontuado e respeita a máscara de telefone até quando os dígitos são os mesmos', function () {
    $this->postJson(ALVOS_ESTUDIO, ['valor' => '(21) 90000-0172', 'tipo' => 'cpf'])
        ->assertUnprocessable()->assertJsonValidationErrors('tipo');
    $this->postJson(ALVOS_ESTUDIO, ['valor' => '2190000-0172'])->assertUnprocessable()
        ->assertJsonPath('codigo', 'tipo_sem_cadastro')->assertJsonPath('tipo', 'telefone');
    $this->assertDatabaseCount('pessoas', 0);
    $this->postJson(ALVOS_ESTUDIO, ['valor' => '219.000.001-72'])->assertCreated()
        ->assertJsonPath('tipo', 'cpf')->assertJsonMissingPath('aviso');
    $this->assertDatabaseHas('pessoas', ['documento' => '21900000172']);
    $this->postJson(ALVOS_ESTUDIO, ['valor' => '21900000172'])->assertUnprocessable()
        ->assertJsonPath('codigo', 'tipo_ambiguo');
});

it('informa o tipo reconhecido sem abrir ficha nem disparar buscas', function (string $valor, string $tipo, string $rotulo) {
    $this->postJson(ALVOS_ESTUDIO, compact('valor'))->assertUnprocessable()
        ->assertJsonPath('tipo', $tipo)->assertJsonPath('codigo', 'tipo_sem_cadastro')
        ->assertJsonPath('mensagem', fn ($m) => str_contains($m, $rotulo));
    $this->assertDatabaseCount('pessoas', 0);
    $this->assertDatabaseCount('consulta_lotes', 0);
})->with([
    ['abc-1234', 'placa', 'placa'],
    ['(11) 3333-4444', 'telefone', 'telefone'],
    ['a@exemplo.com', 'email', 'e-mail'],
    ['José da Silva', 'nome', 'nome'],
]);

it('mantém a resposta do cadastro anterior e o nome da primeira ficha', function () {
    $antiga = '/app/investigacao/estudio/pessoas';
    $id = $this->postJson($antiga, ['documento' => '52998224725', 'nome' => 'Ana Souza'])->assertCreated()->json('id');
    $this->postJson(ALVOS_ESTUDIO, ['valor' => '529.982.247-25', 'nome' => 'Outro nome'])
        ->assertOk()->assertExactJson(['id' => $id, 'criada' => false, 'tipo' => 'cpf']);
    $this->assertDatabaseHas('pessoas', ['id' => $id, 'nome' => 'Ana Souza']);
    $nova = $this->postJson(ALVOS_ESTUDIO, ['valor' => '123.456.789-09', 'nome' => 'Maria Clara'])
        ->assertCreated()->assertJsonStructure(['id', 'criada', 'tipo', 'desfazer'])->json();
    $this->postJson($antiga, ['documento' => '12345678909'])->assertOk()->assertExactJson(['id' => $nova['id'], 'criada' => false]);
    $this->assertDatabaseHas('pessoas', ['id' => $nova['id'], 'nome' => 'Maria Clara']);
    $this->assertDatabaseCount('pessoa_origens', 2);
    $this->assertDatabaseCount('consulta_lotes', 0);
});

it('preenche pela Receita a razão social da ficha de empresa sem nome e avisa quando ela não responde', function (bool $responde) {
    $id = DB::table('pessoas')->insertGetId(['user_id' => $this->admin->id, 'documento' => '11222333000181', 'nome' => null]);
    $rota = "/app/investigacao/estudio/alvos/$id/identidade";
    $this->urlEmpresa = 'https://minhareceita.org/11222333000181';
    Http::fake([$this->urlEmpresa => $responde
        ? Http::response(['cnpj' => '11222333000181', 'razao_social' => 'EMPRESA TESTE LTDA', 'qsa' => []]) : Http::response([], 503)]);

    $resposta = $this->patchJson($rota, ['receita' => true]);
    if ($responde) {
        $resposta->assertOk()->assertJsonPath('nome', 'EMPRESA TESTE LTDA');
        $this->getJson($rota)->assertOk()->assertExactJson(['falta' => []]);
    } else {
        $resposta->assertUnprocessable()->assertJsonPath('message', 'A Receita não respondeu agora. Tente de novo ou digite a razão social.');
        $this->assertDatabaseHas('pessoas', ['id' => $id, 'nome' => null]);
    }
})->with([true, false]);

it('só complementa o CNPJ novo e devolve o quadro societário sem criar sócios', function (string $entrada, string $cnpj) {
    $this->urlEmpresa = 'https://minhareceita.org/'.$cnpj;
    Http::fake([$this->urlEmpresa => Http::response([
        'cnpj' => $cnpj, 'razao_social' => 'EMPRESA TESTE LTDA', 'qsa' => [
            ['nome_socio' => 'Ana Souza', 'cnpj_cpf_do_socio' => '***123456**', 'identificador_de_socio' => 2,
                'qualificacao_socio' => 'Administradora', 'nome_representante_legal' => 'Não enviar'],
            ['nome_socio' => 'Outra Empresa', 'cnpj_cpf_do_socio' => '04252011000110', 'identificador_de_socio' => '1',
                'qualificacao_socio' => 'Sócia'],
        ],
    ])]);
    $ficha = $this->postJson(ALVOS_ESTUDIO, ['valor' => $entrada])->assertCreated()
        ->assertJsonPath('tipo', 'cnpj')->assertJsonPath('criada', true)->assertJsonMissingPath('aviso')->json();
    expect($ficha['socios'])->toBe([
        ['nome' => 'Ana Souza', 'documento_ou_mascara' => '***123456**', 'tipo' => 'PF', 'qualificacao' => 'Administradora'],
        ['nome' => 'Outra Empresa', 'documento_ou_mascara' => '04252011000110', 'tipo' => 'PJ', 'qualificacao' => 'Sócia'],
    ]);
    $this->postJson(ALVOS_ESTUDIO, ['valor' => $cnpj])->assertOk()
        ->assertExactJson(['tipo' => 'cnpj', 'id' => $ficha['id'], 'criada' => false]);
    $this->assertDatabaseHas('pessoas', ['documento' => $cnpj, 'nome' => 'EMPRESA TESTE LTDA']);
    $this->assertDatabaseCount('pessoas', 1);
    $this->assertDatabaseCount('pessoa_origens', 1);
    $this->assertDatabaseCount('consulta_lotes', 0);
})->with([
    ['11.222.333/0001-81', '11222333000181'],
    ['00.000.000/e08g-12', '00000000E08G12'],
]);

it('preserva a ficha sem nome e avisa se a MinhaReceita falhar ou devolver outra empresa', function (string $falha) {
    $url = 'https://minhareceita.org/11222333000181';
    Http::fake([$url => match ($falha) {
        'rede' => fn () => throw new ConnectionException('Sem rede'),
        'outra' => Http::response(['cnpj' => '04252011000110', 'razao_social' => 'Empresa errada']),
        'vazio' => Http::response([]),
        'envelope' => Http::response(['message' => ['erro' => 'Fora do ar']], 502),
        default => Http::response([], 503),
    }]);
    // Uma exceção de conexão não produz par requisição/resposta no histórico do fake.
    if ($falha !== 'rede') {
        $this->urlEmpresa = $url;
    }
    $this->postJson(ALVOS_ESTUDIO, ['valor' => '11222333000181'])->assertCreated()
        ->assertJsonPath('criada', true)->assertJsonPath('socios', [])->assertJsonStructure(['aviso', 'desfazer']);
    $this->assertDatabaseHas('pessoas', ['documento' => '11222333000181', 'nome' => null]);
})->with(['503', 'rede', 'vazio', 'outra', 'envelope']);

it('lê o preço da conferência de CNJ sem criar processo, pasta, consulta ou ficha', function () {
    config(['consultas.infosimples_ativo' => true, 'consultas.providers.infosimples.token' => 'teste',
        'advocacia.fontes_publicas_liberadas' => ['tjsp_primeiro_grau', 'tjsp_segundo_grau']]);
    $numero = '0000001-88.2024.8.26.0019';
    $previa = $this->postJson('/app/processos/lote-cnj/conferir', ['texto' => $numero])->assertOk()->json();
    expect($previa['custo_agora'])->toBeGreaterThan(0);
    $this->postJson(ALVOS_ESTUDIO, ['valor' => $numero, 'preco_confirmado' => 99])->assertOk()
        ->assertJsonPath('tipo', 'processo')->assertJsonPath('tribunal', 'TJSP')
        ->assertJsonPath('preco', $previa['custo_agora'])->assertJsonPath('grupo', $previa['itens'][0]['grupo'])
        ->assertJsonPath('custo_mensal_estimado', $previa['custo_mensal_estimado'])->assertJsonMissingPath('id');
    $this->assertDatabaseCount('pessoas', 0);
    $this->assertDatabaseCount('processos', 0);
    $this->assertDatabaseCount('processo_pastas', 0);
    $this->assertDatabaseCount('consulta_lotes', 0);
});

it('vincula ao caderno uma única vez, sem criar relação probatória', function () {
    $caso = DB::table('investigacoes')->insertGetId(['user_id' => $this->admin->id, 'nome' => 'Caso']);
    $dados = ['valor' => '52998224725', 'caso_id' => $caso];
    $id = $this->postJson(ALVOS_ESTUDIO, $dados)->assertCreated()->json('id');
    $this->postJson(ALVOS_ESTUDIO, $dados)->assertOk()->assertJsonPath('id', $id)->assertJsonMissingPath('desfazer');
    $this->assertDatabaseCount('investigacao_pessoa', 1);
    $this->assertDatabaseCount('pessoa_origens', 2);
    $this->assertDatabaseHas('pessoa_origens', ['user_id' => $this->admin->id, 'pessoa_id' => $id, 'investigacao_id' => $caso,
        'fonte' => 'Caderno', 'tipo' => 'caso', 'papel' => 'Incluída manualmente']);
    $this->assertDatabaseCount('investigacao_relacoes', 0);
});

it('assume CPF com aviso na prévia, na gravação e no reenvio de um lote com dígitos ambíguos', function () {
    $dados = ['texto' => '11912345684'];
    $cpf = ['tipo' => 'cpf', 'valor' => '11912345684', 'aviso' => 'Também vale como celular'];
    $this->postJson(ALVOS_ESTUDIO.'/lote/conferir', $dados)->assertOk()->assertExactJson([
        'novos' => [$cpf], 'existentes' => [], 'invalidos' => [], 'sem_cadastro' => [],
    ]);
    $this->assertDatabaseCount('pessoas', 0);
    $ficha = $this->postJson(ALVOS_ESTUDIO.'/lote', $dados)->assertOk()
        ->assertJsonCount(1, 'novos')->assertJsonPath('invalidos', [])
        ->assertJsonStructure(['novos' => [['id', 'desfazer']]])->json('novos.0');
    expect($ficha)->toMatchArray($cpf + ['criada' => true]);

    $repetido = ['texto' => '119.123.456-84;11912345684;(11) 91234-5684'];
    foreach (['/lote/conferir', '/lote'] as $caminho) {
        $this->postJson(ALVOS_ESTUDIO.$caminho, $repetido)->assertOk()->assertExactJson([
            'novos' => [], 'existentes' => [$cpf + ['criada' => false, 'id' => $ficha['id']]], 'invalidos' => [],
            'sem_cadastro' => [['tipo' => 'telefone', 'valor' => '11912345684', 'subtipo' => 'celular']],
        ]);
    }
    $this->assertDatabaseCount('pessoas', 1);
    $this->assertDatabaseCount('pessoa_origens', 1);
});

it('confere e cadastra os documentos do lote, com repetição e vínculo idempotentes', function () {
    $caso = DB::table('investigacoes')->insertGetId(['user_id' => $this->admin->id, 'nome' => 'Caso']);
    $existente = $this->postJson(ALVOS_ESTUDIO, ['valor' => '52998224725', 'nome' => 'Ana Teste'])->json('id');
    $dados = [
        'texto' => "12345678909;529.982.247-25,00.000.000/e08g-12\t11912345684\n00000000E08G12\n123.456.789-00\n".
            "11.222.333/0001-81;123.456.789-09\nABC-1234,ABC1C34\nAna Silva;0000001-88.2024.8.26.0019",
        'caso_id' => $caso,
    ];
    $previa = $this->postJson(ALVOS_ESTUDIO.'/lote/conferir', $dados)->assertOk()
        ->assertJsonCount(4, 'novos')->assertJsonMissingPath('novos.0.id')->assertJsonCount(1, 'existentes')
        ->assertJsonPath('existentes.0.id', $existente)->assertJsonCount(1, 'invalidos')
        ->assertJsonPath('novos.2.tipo', 'cpf')->assertJsonPath('novos.2.aviso', 'Também vale como celular')
        ->assertJsonPath('invalidos.0.motivo', 'O dígito final do CPF não confere. Confira os dois últimos números.')
        ->assertJsonCount(3, 'sem_cadastro')->assertJsonPath('sem_cadastro.2.tribunal', 'TJSP')->json();
    expect(array_column($previa['novos'], 'valor'))->toBe(['12345678909', '00000000E08G12', '11912345684', '11222333000181']);
    $this->assertDatabaseCount('pessoas', 1);
    $this->assertDatabaseCount('investigacao_pessoa', 0);
    $lote = $this->postJson(ALVOS_ESTUDIO.'/lote', $dados)->assertOk()->assertJsonCount(4, 'novos')
        ->assertJsonPath('existentes.0.id', $existente)->assertJsonMissingPath('existentes.0.desfazer')
        ->assertJsonStructure(['novos' => [['id', 'criada', 'tipo', 'valor', 'desfazer']]])->json();
    expect($lote['invalidos'])->toBe($previa['invalidos'])->and($lote['sem_cadastro'])->toBe($previa['sem_cadastro']);
    $this->postJson(ALVOS_ESTUDIO.'/lote', $dados)->assertOk()->assertJsonCount(0, 'novos')
        ->assertJsonCount(5, 'existentes')->assertJsonPath('existentes.0.id', $lote['novos'][0]['id'])
        ->assertJsonMissingPath('existentes.0.desfazer');
    $this->assertDatabaseCount('pessoas', 5);
    $this->assertDatabaseHas('pessoas', ['id' => $existente, 'nome' => 'Ana Teste']);
    $this->assertDatabaseHas('pessoas', ['documento' => '00000000E08G12', 'nome' => null]);
    $this->assertDatabaseCount('investigacao_pessoa', 5);
    $this->assertDatabaseCount('pessoa_origens', 10);
    $this->assertDatabaseCount('processos', 0);
    $this->assertDatabaseCount('consulta_lotes', 0);
});

it('recusa 501 entradas antes de eliminar repetições, mesmo na mesma linha', function (string $caminho) {
    foreach (["\r\n", ';', ',', "\t"] as $separador) {
        $texto = implode($separador, array_fill(0, 501, '52998224725'));
        $this->postJson(ALVOS_ESTUDIO.$caminho, compact('texto'))->assertUnprocessable()->assertJsonValidationErrors('texto');
    }
    $this->postJson(ALVOS_ESTUDIO.$caminho, ['texto' => " \t,; \n"])->assertUnprocessable()->assertJsonValidationErrors('texto');
    $this->assertDatabaseCount('pessoas', 0);
})->with(['/reconhecer', '/lote/conferir', '/lote']);

it('aceita 500 CNPJs de uma vez sem uma consulta SQL ou externa por documento', function () {
    $texto = implode("\r\n", array_map(fn ($i) => Cnpj::daRaiz(sprintf('%08d', $i)), range(1, 500)));
    $this->postJson(ALVOS_ESTUDIO.'/reconhecer', compact('texto'))->assertOk()->assertJsonCount(500, 'itens');
    $this->postJson(ALVOS_ESTUDIO.'/lote/conferir', compact('texto'))->assertOk()->assertJsonCount(500, 'novos');
    DB::enableQueryLog();
    $this->postJson(ALVOS_ESTUDIO.'/lote', compact('texto'))->assertOk()->assertJsonCount(500, 'novos');
    $consultas = collect(DB::getQueryLog())->pluck('query');
    DB::disableQueryLog();
    expect($consultas->filter(fn ($q) => str_contains($q, 'pg_advisory_xact_lock')))->toHaveCount(1)
        ->and($consultas->filter(fn ($q) => str_contains($q, 'pessoa_origens')))->toHaveCount(1);
    $this->assertDatabaseCount('pessoas', 500);
    $this->assertDatabaseCount('pessoa_origens', 500);
});

it('reverte fichas, origens e vínculos se a gravação do caderno falhar', function () {
    $caso = DB::table('investigacoes')->insertGetId(['user_id' => $this->admin->id, 'nome' => 'Caso']);
    DB::listen(function ($evento) {
        if (str_contains($evento->sql, 'insert into investigacao_pessoa')) {
            throw new RuntimeException('Falha simulada ao vincular');
        }
    });
    $this->withoutExceptionHandling();
    expect(fn () => $this->postJson(ALVOS_ESTUDIO.'/lote', ['texto' => "12345678909\n11222333000181", 'caso_id' => $caso]))
        ->toThrow(RuntimeException::class, 'Falha simulada ao vincular');
    $this->assertDatabaseCount('pessoas', 0);
    $this->assertDatabaseCount('pessoa_origens', 0);
    $this->assertDatabaseCount('investigacao_pessoa', 0);
});

it('limita a frequência de lotes sem consumir o limite de reconhecimento', function () {
    $dados = ['texto' => '52998224725'];
    foreach (range(1, 10) as $_) {
        $this->postJson(ALVOS_ESTUDIO.'/lote', $dados)->assertOk();
    }
    $this->postJson(ALVOS_ESTUDIO.'/lote', $dados)->assertTooManyRequests();
    $this->postJson(ALVOS_ESTUDIO.'/reconhecer', $dados)->assertOk();
    $this->assertDatabaseCount('pessoas', 1);
});

it('desfaz o cadastro feito dentro do caso e atualiza o caderno', function () {
    $this->freezeTime();
    $caso = DB::table('investigacoes')->insertGetId(['user_id' => $this->admin->id, 'nome' => 'Caso']);
    $ficha = $this->postJson(ALVOS_ESTUDIO, ['valor' => '52998224725', 'caso_id' => $caso])->assertCreated()->json();
    $id = $ficha['id'];
    $antes = DB::table('investigacoes')->where('id', $caso)->value('updated_at');
    $this->assertDatabaseHas('investigacao_pessoa', ['investigacao_id' => $caso, 'pessoa_id' => $id]);
    $this->assertDatabaseCount('pessoa_origens', 2);

    $this->travel(1)->minute();
    $this->deleteJson(ALVOS_ESTUDIO.'/'.$id, ['desfazer' => $ficha['desfazer']])->assertNoContent();

    $this->assertDatabaseMissing('pessoas', ['id' => $id]);
    $this->assertDatabaseMissing('investigacao_pessoa', ['pessoa_id' => $id]);
    $this->assertDatabaseMissing('pessoa_origens', ['pessoa_id' => $id]);
    $this->assertDatabaseCount('investigacao_relacoes', 0);
    expect(DB::table('investigacoes')->where('id', $caso)->value('updated_at'))->toBeGreaterThan($antes);
});

it('restaura a participação e a ficha se falhar a atualização do caso ao desfazer', function () {
    $caso = DB::table('investigacoes')->insertGetId(['user_id' => $this->admin->id, 'nome' => 'Caso']);
    $ficha = $this->postJson(ALVOS_ESTUDIO, ['valor' => '52998224725', 'caso_id' => $caso])->assertCreated()->json();
    $this->travel(1)->minute();
    DB::listen(function ($evento) {
        if (str_starts_with($evento->sql, 'update "investigacoes"')) {
            throw new RuntimeException('Falha ao atualizar o caso');
        }
    });
    $this->withoutExceptionHandling();
    expect(fn () => $this->deleteJson(ALVOS_ESTUDIO.'/'.$ficha['id'], ['desfazer' => $ficha['desfazer']]))
        ->toThrow(RuntimeException::class, 'Falha ao atualizar o caso');
    $this->assertDatabaseHas('pessoas', ['id' => $ficha['id']]);
    $this->assertDatabaseHas('investigacao_pessoa', ['investigacao_id' => $caso, 'pessoa_id' => $ficha['id']]);
    $this->assertDatabaseCount('pessoa_origens', 2);
});

it('mantém a ficha quando ela entra em outro caso, mesmo se o primeiro sair', function (bool $removerPrimeiro) {
    $conta = $this->admin->id;
    $primeiro = DB::table('investigacoes')->insertGetId(['user_id' => $conta, 'nome' => 'Primeiro']);
    $outro = DB::table('investigacoes')->insertGetId(['user_id' => $conta, 'nome' => 'Outro']);
    $dados = ['valor' => '52998224725'];
    $ficha = $this->postJson(ALVOS_ESTUDIO, $dados + ['caso_id' => $primeiro])->assertCreated()->json();
    $this->postJson(ALVOS_ESTUDIO, $dados + ['caso_id' => $outro])->assertOk()->assertJsonPath('id', $ficha['id']);
    if ($removerPrimeiro) {
        DB::table('investigacoes')->where('id', $primeiro)->delete();
    }

    $this->deleteJson(ALVOS_ESTUDIO.'/'.$ficha['id'], ['desfazer' => $ficha['desfazer']])->assertConflict();
    $this->assertDatabaseHas('pessoas', ['id' => $ficha['id']]);
    $this->assertDatabaseCount('investigacao_pessoa', $removerPrimeiro ? 1 : 2);
    $this->assertDatabaseCount('pessoa_origens', $removerPrimeiro ? 2 : 3);
})->with([false, true]);

it('protege o cadastro no caso quando houve uso ou o código venceu', function (string $uso) {
    $this->freezeTime();
    $conta = $this->admin->id;
    $doc = '52998224725';
    $caso = DB::table('investigacoes')->insertGetId(['user_id' => $conta, 'nome' => 'Caso']);
    $ficha = $this->postJson(ALVOS_ESTUDIO, ['valor' => $doc, 'caso_id' => $caso])->assertCreated()->json();
    $id = $ficha['id'];
    $token = $ficha['desfazer'];
    if ($uso === 'raiz') {
        DB::table('investigacoes')->where('id', $caso)->update(['alvo_documento' => $doc]);
    } elseif ($uso === 'consulta') {
        $lote = ConsultaLote::create(['user_id' => $conta, 'total_participantes' => 1]);
        ConsultaResultado::create(['consulta_lote_id' => $lote->id, 'alvo_documento' => $doc, 'status' => 'pendente']);
    } elseif ($uso === 'perfil') {
        $this->putJson('/app/investigacao/estudio/perfil/'.$id, ['nota' => 'Guardar', 'marcas' => [], 'revisao' => 0])->assertOk();
    } elseif ($uso === 'origem') {
        app(\App\Services\Investigacao\AcervoInvestigativo::class)->registrar($conta, $doc, null, 'resultado', '1', 'Consulta', 'Consultado');
    } elseif ($uso === 'vencido') {
        $this->travel(15)->minutes();
    } else {
        $token = str_replace(".$caso.", '.999999.', $token);
    }

    $this->deleteJson(ALVOS_ESTUDIO.'/'.$id, ['desfazer' => $token])
        ->assertStatus(in_array($uso, ['vencido', 'adulterado']) ? 422 : 409);
    $this->assertDatabaseHas('pessoas', ['id' => $id]);
    $this->assertDatabaseHas('investigacao_pessoa', ['investigacao_id' => $caso, 'pessoa_id' => $id]);
    $this->assertDatabaseCount('pessoa_origens', $uso === 'origem' ? 3 : 2);
})->with(['raiz', 'consulta', 'perfil', 'origem', 'vencido', 'adulterado']);

it('respeita as marcas e posições da ficha no quadro', function (string $uso) {
    $conta = $this->admin->id;
    $caso = DB::table('investigacoes')->insertGetId(['user_id' => $conta, 'nome' => 'Caso']);
    $ficha = $this->postJson(ALVOS_ESTUDIO, ['valor' => '52998224725', 'caso_id' => $caso])->assertCreated()->json();
    $id = $ficha['id'];
    $chave = ['user_id' => $conta, 'investigacao_id' => $caso];
    DB::table('investigacao_painel')->insert($chave);
    $meio = 'info_telefone_demo';
    DB::table('investigacao_relacoes')->insert($chave + [
        'natureza' => 'cruzamento', 'de' => 'pf_52998224725', 'para' => $meio,
        'tipo' => 'telefone_compartilhado', 'evento' => 'pista', 'evidencia' => '{}',
    ]);
    $xy = ['x' => 32, 'y' => -10];
    $layout = match ($uso) {
        'confirmado', 'descartado' => ['marcas' => [$meio => $uso]],
        'evidência' => ['marcas' => ["e_pf_52998224725__{$meio}__telefone" => 'confirmado']],
        'centro' => ['posicoes' => ["ficha_$id" => $xy]],
        'cartão' => ['posicoes' => ["ficha_$id:telefones" => $xy]],
        'lateral' => ['posicoes' => ["pf_11144477735:pessoa:ficha_$id" => $xy]],
        'rede' => ['posicoes' => ['pf_52998224725' => $xy]],
        'outra ficha' => ['posicoes' => ["ficha_{$id}0" => $xy], 'marcas' => ['outro_contato' => 'descartado']],
    };
    $this->putJson('/app/investigacao/estudio/caso/'.$caso, ['layout' => $layout, 'revisao' => 0])->assertOk();
    $antes = DB::table('investigacao_painel')->where($chave)->value('layout');
    $this->deleteJson(ALVOS_ESTUDIO.'/'.$id, ['desfazer' => $ficha['desfazer']])->assertStatus($uso === 'outra ficha' ? 204 : 409);
    expect(DB::table('investigacao_painel')->where($chave)->value('layout'))->toBe($antes);
    $this->assertDatabaseCount('investigacao_pessoa', $uso === 'outra ficha' ? 0 : 1);
    $this->assertDatabaseCount('pessoa_origens', $uso === 'outra ficha' ? 0 : 2);
})->with(['confirmado', 'descartado', 'evidência', 'centro', 'cartão', 'lateral', 'rede', 'outra ficha']);

it('mantém as duas pontas de um vínculo registrado no Caderno', function () {
    $caso = $this->postJson('/app/investigacao/estudio/novo', [
        'documento' => '11144477735', 'finalidade' => 'Conferir vínculos no caso',
    ])->assertOk()->json('id');
    [$a, $b] = $this->postJson(ALVOS_ESTUDIO.'/lote', ['texto' => '52998224725,00000000E08G12', 'caso_id' => $caso])
        ->assertOk()->json('novos');
    $this->postJson("/app/investigacao/estudio/caso/$caso/vinculo", [
        'de' => $a['id'], 'para' => $b['id'], 'rotulo' => 'Representante',
    ])->assertOk();
    foreach ([$a, $b] as $ficha) {
        $this->deleteJson(ALVOS_ESTUDIO.'/'.$ficha['id'], ['desfazer' => $ficha['desfazer']])->assertConflict();
        $this->assertDatabaseHas('investigacao_pessoa', ['pessoa_id' => $ficha['id'], 'investigacao_id' => $caso]);
    }
    $this->assertDatabaseHas('investigacao_relacoes', ['natureza' => 'manual', 'de' => 'pf_52998224725', 'para' => 'pj_00000000E08G12']);
});

it('desfaz a ficha e a origem imediatamente e ignora usos do documento em outra conta', function () {
    $outra = User::factory()->create(['is_admin' => true]);
    $doc = '52998224725';
    DB::table('investigacoes')->insert(['user_id' => $outra->id, 'nome' => 'Outro', 'alvo_documento' => $doc]);
    $lote = ConsultaLote::create(['user_id' => $outra->id, 'total_participantes' => 1]);
    ConsultaResultado::create(['consulta_lote_id' => $lote->id, 'alvo_documento' => $doc, 'status' => 'sucesso']);
    $ficha = $this->postJson(ALVOS_ESTUDIO, ['valor' => $doc])->assertCreated()->json();
    $url = ALVOS_ESTUDIO.'/'.$ficha['id'];
    $dados = ['desfazer' => $ficha['desfazer']];
    $this->deleteJson($url, $dados)->assertNoContent();
    $this->assertDatabaseCount('pessoas', 0);
    $this->assertDatabaseCount('pessoa_origens', 0);
    $this->deleteJson($url, $dados)->assertNotFound();
    $this->getJson('/app/investigacao/estudio/lista?modo=lista')->assertOk()->assertJsonCount(0, 'pessoas');
    $this->assertDatabaseCount('consulta_resultados', 1);
});

it('recusa código ausente, adulterado, de outra ficha ou vencido e permite desfazer item de lote', function () {
    [$a, $b] = $this->postJson(ALVOS_ESTUDIO.'/lote', ['texto' => '52998224725,11222333000181'])->assertOk()->json('novos');
    $url = ALVOS_ESTUDIO.'/'.$a['id'];
    $this->deleteJson($url)->assertUnprocessable();
    $this->deleteJson($url, ['desfazer' => $a['desfazer'].'a'])->assertUnprocessable();
    $this->deleteJson($url, ['desfazer' => $b['desfazer']])->assertUnprocessable();
    $this->assertDatabaseCount('pessoas', 2);
    $this->deleteJson(ALVOS_ESTUDIO.'/'.$b['id'], ['desfazer' => $b['desfazer']])->assertNoContent();
    $this->travel(16)->minutes();
    $this->deleteJson($url, ['desfazer' => $a['desfazer']])->assertUnprocessable();
    $this->assertDatabaseHas('pessoas', ['id' => $a['id']]);
});

it('permite desfazer uma ficha sem uso por quinze minutos', function (int $minutos, int $status) {
    $this->freezeTime();
    $ficha = $this->postJson(ALVOS_ESTUDIO, ['valor' => '52998224725'])->assertCreated()->json();
    // Abrir o Histórico guarda a visita, e isso não é uso.
    $this->putJson('/app/investigacao/estudio/perfil/'.$ficha['id'], ['visita' => true])->assertSuccessful();
    $this->travel($minutos)->minutes();
    $this->deleteJson(ALVOS_ESTUDIO.'/'.$ficha['id'], ['desfazer' => $ficha['desfazer']])->assertStatus($status);
    $this->assertDatabaseCount('pessoas', $status === 204 ? 0 : 1);
    $this->assertDatabaseCount('pessoa_origens', $status === 204 ? 0 : 1);
})->with([[14, 204], [15, 422], [16, 422]]);

it('não desfaz depois de caso, alteração no perfil ou nova origem', function (string $uso) {
    $doc = '52998224725';
    $conta = $this->admin->id;
    $ficha = $this->postJson(ALVOS_ESTUDIO, ['valor' => $doc])->assertCreated()->json();
    $id = $ficha['id'];
    if ($uso === 'perfil') {
        $this->putJson('/app/investigacao/estudio/perfil/'.$id, ['nota' => 'Guardar', 'marcas' => [], 'revisao' => 0])->assertOk();
    } elseif ($uso === 'origem') {
        app(\App\Services\Investigacao\AcervoInvestigativo::class)->registrar($conta, $doc, null, 'resultado', '1', 'Consulta', 'Consultado');
    } else {
        $caso = DB::table('investigacoes')->insertGetId(['user_id' => $conta, 'nome' => 'Caso',
            'alvo_documento' => $uso === 'raiz' ? $doc : null]);
        if ($uso === 'caderno') {
            $this->postJson(ALVOS_ESTUDIO, ['valor' => $doc, 'caso_id' => $caso])->assertOk();
        } elseif ($uso === 'vinculo') {
            DB::table('investigacao_pessoa')->insert(['user_id' => $conta, 'investigacao_id' => $caso, 'pessoa_id' => $id]);
        }
    }
    $this->deleteJson(ALVOS_ESTUDIO.'/'.$id, ['desfazer' => $ficha['desfazer']])->assertConflict();
    $this->assertDatabaseHas('pessoas', ['id' => $id]);
})->with(['perfil', 'origem', 'caderno', 'vinculo', 'raiz']);

it('não desfaz com consulta da conta, mesmo pendente ou anterior à sincronização', function (string $tipo) {
    $conta = $this->admin->id;
    $doc = '52998224725';
    $ficha = $this->postJson(ALVOS_ESTUDIO, ['valor' => $doc])->assertCreated()->json();
    $lote = ConsultaLote::create(['user_id' => $conta, 'total_participantes' => 1]);
    $alvo = match ($tipo) {
        'participante' => ['participante_id' => Participante::create([
            'user_id' => $conta, 'cliente_id' => donoTeste($conta), 'tipo_documento' => 'PF',
            'documento' => $doc, 'razao_social' => 'Ana Teste',
        ])->id],
        'formatado' => ['alvo_documento' => '529.982.247-25'],
        'contexto' => ['resultado_dados' => ['_alvo_contexto' => ['documento' => '529.982.247-25']]],
        'cliente' => ['cliente_id' => donoTeste($conta)],
        default => ['alvo_documento' => $doc],
    };
    if ($tipo === 'cliente') {
        DB::table('clientes')->where('id', $alvo['cliente_id'])->update(['documento' => $doc]);
    }
    ConsultaResultado::create(['consulta_lote_id' => $lote->id, 'status' => 'pendente'] + $alvo);
    $this->deleteJson(ALVOS_ESTUDIO.'/'.$ficha['id'], ['desfazer' => $ficha['desfazer']])->assertConflict();
    $this->assertDatabaseHas('pessoas', ['id' => $ficha['id']]);
    $this->assertDatabaseCount('consulta_resultados', 1);
})->with(['direto', 'formatado', 'participante', 'cliente', 'contexto']);

it('mantém a ficha desde a abertura de uma consulta ainda sem resultado', function () {
    $conta = $this->admin->id;
    $ficha = $this->postJson(ALVOS_ESTUDIO, ['valor' => '52998224725'])->assertCreated()->json();
    $participante = Participante::create(['user_id' => $conta, 'cliente_id' => donoTeste($conta),
        'tipo_documento' => 'PF', 'documento' => '52998224725', 'razao_social' => 'Ana Teste']);
    $lote = ConsultaLote::create(['user_id' => $conta, 'status' => 'processando', 'total_participantes' => 1]);
    $lote->participantes()->attach($participante->id);
    $this->deleteJson(ALVOS_ESTUDIO.'/'.$ficha['id'], ['desfazer' => $ficha['desfazer']])->assertConflict();
    $this->assertDatabaseCount('consulta_resultados', 0);
    $this->assertDatabaseHas('pessoas', ['id' => $ficha['id']]);
});
