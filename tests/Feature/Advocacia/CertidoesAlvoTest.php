<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

it('devolve html vazio (sem consulta anterior) sem estourar', function () {
    $user = User::factory()->create();
    $pid = DB::table('participantes')->insertGetId([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id, 'documento' => '19131243000197', 'razao_social' => 'PART',
        'created_at' => now(), 'updated_at' => now(),
    ]);

    $this->actingAs($user)->getJson("/app/consulta/alvo/participante/{$pid}/certidoes")
        ->assertOk()
        ->assertJson(['success' => true, 'tem_consulta' => false]);
});

it('devolve a ficha cadastral do CNPJ mesmo sem consulta anterior', function () {
    $user = User::factory()->create();
    $pid = DB::table('participantes')->insertGetId([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id,
        'documento' => '19131243000197',
        'razao_social' => 'ACME COMERCIO LTDA',
        'situacao_cadastral' => 'ATIVA',
        'regime_tributario' => 'Simples Nacional',
        'municipio' => 'CAMPO GRANDE',
        'uf' => 'MS',
        'porte' => 'ME',
        'cnae_principal' => '6920601',
        'cnae_principal_descricao' => 'Atividades de contabilidade',
        'capital_social' => 50000,
        'created_at' => now(), 'updated_at' => now(),
    ]);

    $json = $this->actingAs($user)->getJson("/app/consulta/alvo/participante/{$pid}/certidoes")
        ->assertOk()
        ->assertJson(['success' => true, 'tem_consulta' => false])
        ->json();

    // A ficha existe sem consulta nenhuma: é cadastro, não resultado de consulta.
    expect($json['ficha_html'])->toContain('Ficha cadastral')
        ->toContain('ACME COMERCIO LTDA')
        ->toContain('19.131.243/0001-97')
        ->toContain('Situação cadastral: ATIVA')
        ->toContain('Regime tributário: Simples Nacional')
        ->toContain('CAMPO GRANDE/MS')
        ->toContain('6920601 - Atividades de contabilidade')
        ->toContain('R$');
});

it('deixa IE e IM editaveis e o resto da ficha read-only', function () {
    $user = User::factory()->create();
    $pid = DB::table('participantes')->insertGetId([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id, 'documento' => '19131243000197', 'razao_social' => 'ACME',
        'porte' => 'ME', 'cnae_principal' => '6920601', 'situacao_cadastral' => 'ATIVA',
        'inscricao_estadual' => '283456789',
        'created_at' => now(), 'updated_at' => now(),
    ]);

    $html = $this->actingAs($user)->getJson("/app/consulta/alvo/participante/{$pid}/certidoes")
        ->assertOk()->json('ficha_html');

    // IE/IM saem da grade read-only e viram input (a RFB não publica nenhuma das duas).
    expect($html)->toContain('data-ficha-inscricao="inscricao_estadual"')
        ->toContain('data-ficha-inscricao="inscricao_municipal"')
        ->toContain('value="283456789"');

    // Campo da RFB não vira input: valor digitado por cima blindaria o campo contra a fonte
    // oficial (AtualizarFichaCadastralService é preenche-se-vazio).
    expect($html)->not->toContain('data-ficha-inscricao="porte"')
        ->not->toContain('data-ficha-inscricao="razao_social"')
        ->not->toContain('data-ficha-inscricao="situacao_cadastral"');
});

it('oferece a consulta cadastral gratis quando o CNPJ nunca foi enriquecido', function () {
    $user = User::factory()->create();
    $pid = DB::table('participantes')->insertGetId([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id, 'documento' => '19131243000197', 'razao_social' => 'CRU LTDA',
        'created_at' => now(), 'updated_at' => now(),
    ]);

    $html = $this->actingAs($user)->getJson("/app/consulta/alvo/participante/{$pid}/certidoes")
        ->assertOk()->json('ficha_html');

    expect($html)->toContain('data-ficha-consultar-cadastro')->toContain('Grátis');
});

it('grava IE e IM do alvo pela ficha', function () {
    $user = User::factory()->create();
    $pid = DB::table('participantes')->insertGetId([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id, 'documento' => '19131243000197', 'razao_social' => 'ACME',
        'created_at' => now(), 'updated_at' => now(),
    ]);

    $this->actingAs($user)->postJson("/app/consulta/alvo/participante/{$pid}/inscricoes", [
        'inscricao_estadual' => ' 283456789 ',
        'inscricao_municipal' => '12345',
    ])->assertOk()->assertJson(['success' => true, 'salvo' => true]);

    $this->assertDatabaseHas('participantes', [
        'id' => $pid, 'inscricao_estadual' => '283456789', 'inscricao_municipal' => '12345',
    ]);
});

it('apaga a inscricao como NULL (nao string vazia) para a cadeia do resolver de IM', function () {
    $user = User::factory()->create();
    $pid = DB::table('participantes')->insertGetId([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id, 'documento' => '19131243000197', 'razao_social' => 'ACME',
        'inscricao_municipal' => '999', 'created_at' => now(), 'updated_at' => now(),
    ]);

    $this->actingAs($user)->postJson("/app/consulta/alvo/participante/{$pid}/inscricoes", [
        'inscricao_municipal' => '',
    ])->assertOk();

    expect(DB::table('participantes')->where('id', $pid)->value('inscricao_municipal'))->toBeNull();
});

it('em CPF aceita a IM e recusa a IE', function () {
    // A regra era "IE/IM só se aplica a CNPJ". O smoke pago de 2026-08-22 derrubou metade dela:
    // Ribeirão Preto EXIGE `inscricao_municipal` também para CPF (mesmo 606 billable nos dois
    // documentos), e o autônomo inscrito no cadastro mobiliário tem esse número. A inscrição
    // ESTADUAL continua PJ-only — é cadastro de contribuinte de ICMS.
    $user = User::factory()->create();
    $pid = DB::table('participantes')->insertGetId([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id, 'documento' => '11144477735', 'tipo_documento' => 'PF',
        'razao_social' => 'FULANO', 'created_at' => now(), 'updated_at' => now(),
    ]);

    $this->actingAs($user)->postJson("/app/consulta/alvo/participante/{$pid}/inscricoes", [
        'inscricao_municipal' => '123',
    ])->assertOk();

    expect(DB::table('participantes')->where('id', $pid)->value('inscricao_municipal'))->toBe('123');

    $this->actingAs($user)->postJson("/app/consulta/alvo/participante/{$pid}/inscricoes", [
        'inscricao_estadual' => '283456789',
    ])->assertStatus(422);

    expect(DB::table('participantes')->where('id', $pid)->value('inscricao_estadual'))->toBeNull();
});

it('nao grava inscricao em alvo de outro usuario (404)', function () {
    $dono = User::factory()->create();
    $outro = User::factory()->create();
    $pid = DB::table('participantes')->insertGetId([
        'cliente_id' => donoTeste($dono->id),
        'user_id' => $dono->id, 'documento' => '19131243000197', 'razao_social' => 'ACME',
        'created_at' => now(), 'updated_at' => now(),
    ]);

    $this->actingAs($outro)->postJson("/app/consulta/alvo/participante/{$pid}/inscricoes", [
        'inscricao_municipal' => '123',
    ])->assertNotFound();

    $this->assertDatabaseHas('participantes', ['id' => $pid, 'inscricao_municipal' => null]);
});

it('marca o regime como nao consultado quando o cadastro nao tem', function () {
    $user = User::factory()->create();
    $pid = DB::table('participantes')->insertGetId([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id, 'documento' => '19131243000197', 'razao_social' => 'SEM DADO LTDA',
        'created_at' => now(), 'updated_at' => now(),
    ]);

    $json = $this->actingAs($user)->getJson("/app/consulta/alvo/participante/{$pid}/certidoes")->assertOk()->json();

    expect($json['ficha_html'])->toContain('Regime tributário: Não consultado')
        ->toContain('Cadastro ainda sem dados da Receita');
});

it('nao repete o regime na ficha de CPF', function () {
    $user = User::factory()->create();
    $pid = DB::table('participantes')->insertGetId([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id, 'documento' => '11144477735', 'tipo_documento' => 'PF',
        'razao_social' => 'FULANO DE TAL',
        'created_at' => now(), 'updated_at' => now(),
    ]);

    $json = $this->actingAs($user)->getJson("/app/consulta/alvo/participante/{$pid}/certidoes")->assertOk()->json();

    expect($json['ficha_html'])->toContain('111.444.777-35')
        ->not->toContain('Regime tributário');
});

it('conta as consultas realizadas contra as possiveis no cabecalho retratil', function () {
    $user = User::factory()->create();
    $pid = DB::table('participantes')->insertGetId([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id, 'documento' => '19131243000197', 'razao_social' => 'ACME',
        'created_at' => now(), 'updated_at' => now(),
    ]);

    $lote = \App\Models\ConsultaLote::create([
        'user_id' => $user->id, 'plano_id' => null,
        'fontes_selecionadas' => ['cnd_federal'],
        'status' => \App\Models\ConsultaLote::STATUS_CONCLUIDO,
        'total_participantes' => 1, 'creditos_cobrados' => 1.00, 'tab_id' => 't',
    ]);
    $lote->participantes()->attach($pid);

    \App\Models\ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'participante_id' => $pid,
        'user_id' => $user->id,
        'status' => 'sucesso',
        'consultado_em' => now(),
        'resultado_dados' => [
            'razao_social' => 'ACME',
            'cnd_federal' => ['status' => 'Negativa'],
            'consultas_realizadas' => ['cnd_federal'],
        ],
    ]);

    $json = $this->actingAs($user)->getJson("/app/consulta/alvo/participante/{$pid}/certidoes")
        ->assertOk()
        ->assertJson(['success' => true, 'tem_consulta' => true])
        ->json();

    // O mosaico lista as consultas possíveis (o universo depende do gate de fontes do ambiente);
    // o contrato do cabeçalho é "realizadas ≤ possíveis", com só a CND Federal trazendo dado.
    expect($json['consultas_realizadas'])->toBe(1)
        ->and($json['consultas_possiveis'])->toBeGreaterThanOrEqual(1)
        ->and($json['ficha_html'])->toContain('Ficha cadastral');
});

it('nao vaza alvo de outro usuario (404)', function () {
    $dono = User::factory()->create();
    $outro = User::factory()->create();
    $pid = DB::table('participantes')->insertGetId([
        'cliente_id' => donoTeste($dono->id),
        'user_id' => $dono->id, 'documento' => '19131243000197', 'razao_social' => 'P',
        'created_at' => now(), 'updated_at' => now(),
    ]);

    $this->actingAs($outro)->getJson("/app/consulta/alvo/participante/{$pid}/certidoes")->assertNotFound();
});

it('rejeita tipo de alvo invalido na rota', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->getJson('/app/consulta/alvo/fornecedor/1/certidoes')->assertNotFound();
});

test('a aba de certidões do alvo mostra documento do REGISTRO que o lote não tem', function () {
    // 🔴 Certidão de 2 etapas fecha DIAS depois do lote que a pediu. Se o cliente consultar o mesmo
    // alvo de novo, a ficha passa a exibir o lote mais recente — e o documento emitido, pago e
    // vigente voltava a aparecer como "Não consultada". Medido em 2026-08-30 no alvo do dono.
    $user = \App\Models\User::factory()->create();
    $cliente = \App\Models\Cliente::create([
        'user_id' => $user->id, 'documento' => '19131243000197',
        'nome' => 'ACME', 'razao_social' => 'ACME LTDA',
    ]);

    \App\Models\Certidao::create([
        'user_id' => $user->id, 'cliente_id' => $cliente->id, 'alvo_tipo' => 'cliente',
        'alvo_documento' => '19131243000197', 'tipo' => 'certidao_tjsp_falencias',
        'orgao' => 'TJSP', 'status' => 'Negativa', 'certidao_codigo' => '4276280',
        'emitida_em' => now(), 'arquivo_path' => 'comprovantes/'.$user->id.'/2026/08/cert.pdf',
    ]);

    $json = $this->actingAs($user)
        ->getJson("/app/consulta/alvo/cliente/{$cliente->id}/certidoes")
        ->assertOk()
        ->json();

    expect($json['tem_consulta'])->toBeTrue()
        ->and($json['consultas_realizadas'])->toBe(1)
        // O card traz o número e o link do PDF em Meus Arquivos — não um placeholder.
        ->and($json['html'])->toContain('4276280')
        ->and($json['html'])->toContain('/app/arquivos/')
        ->and($json['html'])->not->toContain('Não consultada');
});
