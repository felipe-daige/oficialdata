<?php

use App\Models\Cliente;
use App\Models\Participante;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

function usuarioComEmpresaPropria(): array
{
    $user = User::factory()->create();

    $empresa = Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '44373108000600',
        'razao_social' => 'Minha empresa',
        'is_empresa_propria' => true,
    ]);

    return [$user, $empresa];
}

it('CNPJ avulso do monitoramento nasce vinculado à empresa própria, nunca órfão', function () {
    [$user, $empresa] = usuarioComEmpresaPropria();

    $this->actingAs($user)
        ->postJson(route('app.monitoramento.adicionar-cnpj'), ['cnpjs' => "97551165000193\n"])
        ->assertOk();

    $participante = Participante::where('user_id', $user->id)
        ->where('documento', '97551165000193')
        ->firstOrFail();

    expect($participante->cliente_id)->toBe($empresa->id);
});

it('CNPJ classificado como participante no XML herda o cliente da importação', function () {
    [$user, $empresa] = usuarioComEmpresaPropria();

    $cliente = Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '11444777000161',
        'razao_social' => 'Cliente da importação',
    ]);

    $importacaoId = DB::table('xml_importacoes')->insertGetId([
        'user_id' => $user->id,
        'cliente_id' => $cliente->id,
        'tipo_documento' => 'NFE',
        'status' => 'concluido',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->actingAs($user)
        ->postJson(route('app.importacao.xml.importacao.salvar-cnpjs', $importacaoId), [
            'cnpjs' => [[
                'cnpj' => '97551165000193',
                'salvar_como' => 'participante',
                'razao_social' => 'Contraparte',
            ]],
        ])
        ->assertOk();

    $participante = Participante::where('user_id', $user->id)
        ->where('documento', '97551165000193')
        ->firstOrFail();

    expect($participante->cliente_id)->toBe($cliente->id);
});

it('classificar sob um cliente real encerra a provisoriedade do vínculo', function () {
    [$user] = usuarioComEmpresaPropria();

    $cliente = Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '11444777000161',
        'razao_social' => 'Cliente da importação',
    ]);

    // Nasceu provisório numa importação anterior "decidir depois". Ao ser classificado sob um
    // cliente REAL, o vínculo deixa de ser placeholder — se o flag sobreviver, a reclassificação
    // daquela importação antiga ainda estaria autorizada a mover o participante de volta.
    $participante = Participante::create([
        'user_id' => $user->id,
        'cliente_id' => $user->clientes()->where('is_empresa_propria', true)->value('id'),
        'documento' => '97551165000193',
        'tipo_documento' => 'PJ',
        'razao_social' => 'Contraparte',
        'origem_ref' => ['dono_provisorio' => true],
    ]);

    $importacaoId = DB::table('xml_importacoes')->insertGetId([
        'user_id' => $user->id,
        'cliente_id' => $cliente->id,
        'tipo_documento' => 'NFE',
        'status' => 'concluido',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->actingAs($user)
        ->postJson(route('app.importacao.xml.importacao.salvar-cnpjs', $importacaoId), [
            'cnpjs' => [[
                'cnpj' => '97551165000193',
                'salvar_como' => 'participante',
                'razao_social' => 'Contraparte',
            ]],
        ])
        ->assertOk();

    $participante->refresh();

    expect($participante->cliente_id)->toBe($cliente->id)
        ->and(data_get($participante->origem_ref, 'dono_provisorio'))->toBeNull();
});

it('classificar numa importação sem cliente mantém o vínculo provisório', function () {
    [$user, $empresa] = usuarioComEmpresaPropria();

    // Sem cliente na importação o dono cai na empresa própria — continua sendo placeholder à
    // espera da decisão, e precisa seguir marcado para que DefinirClienteXmlService possa movê-lo.
    $importacaoId = DB::table('xml_importacoes')->insertGetId([
        'user_id' => $user->id,
        'cliente_id' => null,
        'tipo_documento' => 'NFE',
        'status' => 'concluido',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->actingAs($user)
        ->postJson(route('app.importacao.xml.importacao.salvar-cnpjs', $importacaoId), [
            'cnpjs' => [[
                'cnpj' => '97551165000193',
                'salvar_como' => 'participante',
                'razao_social' => 'Contraparte',
            ]],
        ])
        ->assertOk();

    $participante = Participante::where('user_id', $user->id)
        ->where('documento', '97551165000193')
        ->firstOrFail();

    expect($participante->cliente_id)->toBe($empresa->id)
        ->and(data_get($participante->origem_ref, 'dono_provisorio'))->toBeTrue();
});

it('XML sem cliente na importação cai na empresa própria', function () {
    [$user, $empresa] = usuarioComEmpresaPropria();

    $importacaoId = DB::table('xml_importacoes')->insertGetId([
        'user_id' => $user->id,
        'cliente_id' => null,
        'tipo_documento' => 'NFE',
        'status' => 'concluido',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->actingAs($user)
        ->postJson(route('app.importacao.xml.importacao.salvar-cnpjs', $importacaoId), [
            'cnpjs' => [[
                'cnpj' => '97551165000193',
                'salvar_como' => 'participante',
            ]],
        ])
        ->assertOk();

    expect(Participante::where('user_id', $user->id)->where('documento', '97551165000193')->value('cliente_id'))
        ->toBe($empresa->id);
});

it('participante criado pela consulta sem cliente_id informado cai na empresa própria', function () {
    [$user, $empresa] = usuarioComEmpresaPropria();

    $this->actingAs($user)
        ->postJson(route('app.consulta.nova.adicionar-cnpj'), ['cnpj' => '97551165000193'])
        ->assertOk();

    expect(Participante::where('user_id', $user->id)->where('documento', '97551165000193')->value('cliente_id'))
        ->toBe($empresa->id);
});

it('cliente_id informado explicitamente vence o padrão', function () {
    [$user, $empresa] = usuarioComEmpresaPropria();

    $cliente = Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '11444777000161',
        'razao_social' => 'Cliente escolhido',
    ]);

    $this->actingAs($user)
        ->postJson(route('app.consulta.nova.adicionar-cnpj'), [
            'cnpj' => '97551165000193',
            'cliente_id' => $cliente->id,
        ])
        ->assertOk();

    expect(Participante::where('user_id', $user->id)->where('documento', '97551165000193')->value('cliente_id'))
        ->toBe($cliente->id);
});

it('o formulário recusa participante sem cliente dono', function () {
    [$user] = usuarioComEmpresaPropria();

    $this->actingAs($user)
        ->postJson(route('app.participante.novo.store'), [
            'tipo_documento' => 'PJ',
            'cnpj' => '97551165000193',
            'razao_social' => 'Contraparte',
        ])
        ->assertStatus(422)
        ->assertJsonPath('errors.cliente_id.0', 'Escolha onde guardar este documento.');

    expect(Participante::where('user_id', $user->id)->count())->toBe(0);
});

it('o formulário aceita quando o cliente dono é informado', function () {
    [$user, $empresa] = usuarioComEmpresaPropria();

    $this->actingAs($user)
        ->postJson(route('app.participante.novo.store'), [
            'tipo_documento' => 'PJ',
            'cnpj' => '97551165000193',
            'razao_social' => 'Contraparte',
            'cliente_id' => $empresa->id,
            // F2: `papel` passou a ser obrigatório no store — este teste é sobre o dono, não sobre
            // o papel, então declara o valor sem testar a regra (isso já é coberto por
            // PapelNasPortasTest).
            'papel' => \App\Support\PapelParticipante::INVESTIGADO,
        ])
        ->assertOk();

    expect(Participante::where('user_id', $user->id)->value('cliente_id'))->toBe($empresa->id);
});

it('as duas telas mostram o mesmo rótulo para o mesmo vínculo', function () {
    // O modal de busca por documento de /app/processos só renderiza com ao menos uma fonte
    // processual vendável (`TribunalRouter::fontesVendaveis()` filtra por `Fonte::pronta()`);
    // no container de teste `CONSULTAS_INFOSIMPLES_ATIVO=false` neutraliza todas — mesmo gate
    // que `BuscaPorDocumentoTest.php` já precisa destravar para testar esse modal.
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    // A revenda `tjsp_*_grau` saiu da prateleira e virou `tjsp_esaj_*_grau` (robô nosso).
    config()->set('advocacia.fontes_publicas_liberadas', ['tjsp_esaj_primeiro_grau', 'tjsp_esaj_segundo_grau']);

    [$user] = usuarioComEmpresaPropria();

    $titulo = collect(\App\Support\VinculoParticipante::opcoes())
        ->firstWhere('valor', 'propria')['titulo'];

    $this->actingAs($user)->get('/app/consultas')->assertOk()->assertSee($titulo);
    $this->actingAs($user)->get('/app/processos')->assertOk()->assertSee($titulo);
});

it('/app/consultas nasce com "Salvar como Cliente" primeiro e já marcado', function () {
    [$user] = usuarioComEmpresaPropria();

    // /app/consultas: radios. O primeiro `name="alvo-assoc"` é o padrão, e é o único marcado.
    $consultas = $this->actingAs($user)->get('/app/consultas')->assertOk()->getContent();
    preg_match_all('/<input[^>]*name="alvo-assoc"[^>]*>/', $consultas, $radios);
    expect($radios[0])->toHaveCount(3)
        ->and($radios[0][0])->toContain('value="novo_cliente"')->toContain('checked')
        ->and($radios[0][1])->not->toContain('checked')
        ->and($radios[0][2])->not->toContain('checked');

});

it('/app/processos nasce com "Salvar como Cliente" primeiro e selecionado, sem "Selecione…"', function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    // A revenda `tjsp_*_grau` saiu da prateleira e virou `tjsp_esaj_*_grau` (robô nosso).
    config()->set('advocacia.fontes_publicas_liberadas', ['tjsp_esaj_primeiro_grau', 'tjsp_esaj_segundo_grau']);

    [$user] = usuarioComEmpresaPropria();

    $processos = $this->actingAs($user)->get('/app/processos')->assertOk()->getContent();

    // O modal só existe com ao menos uma fonte processual vendável (`@if(count($fontesBusca) > 0)`).
    // Pular DIZENDO o motivo, nunca passar calado: um `expect` sobre string vazia daria verde falso.
    if (! str_contains($processos, 'id="select-associacao-busca"')) {
        $this->markTestSkipped('modal de busca por documento não renderiza: nenhuma fonte processual vendável neste ambiente');
    }

    preg_match('/<select id="select-associacao-busca".*?<\/select>/s', $processos, $select);
    preg_match_all('/<option[^>]*>/', $select[0], $opcoes);
    expect($opcoes[0])->toHaveCount(3)
        ->and($opcoes[0][0])->toContain('value="novo_cliente"')->toContain('selected');
});

it('o spinner do nome não carrega classe de display — senão a classe hidden para de esconder', function () {
    // No CSS buildado `.inline-block` vem DEPOIS de `.hidden`: com as duas no elemento ele girava
    // em todo estado, inclusive "Informe o nome ou use a busca opcional abaixo.".
    [$user] = usuarioComEmpresaPropria();

    $html = $this->actingAs($user)->get('/app/consultas')->assertOk()->getContent();
    preg_match('/<span id="alvo-assoc-prefill-spinner"[^>]*>/', $html, $spinner);

    expect($spinner[0] ?? '')->not->toBe('')
        ->and($spinner[0])->not->toMatch('/class="[^"]*\b(inline-block|inline-flex|block|flex)\b/')
        ->and($spinner[0])->toContain('display:none');
});

it('o formulário não oferece mais a opção de não associar', function () {
    [$user] = usuarioComEmpresaPropria();

    $this->actingAs($user)
        ->get(route('app.participante.novo'))
        ->assertOk()
        ->assertDontSee('Não associar')
        ->assertSee('Como guardar este documento');
});

it('o banco recusa participante sem cliente dono', function () {
    [$user] = usuarioComEmpresaPropria();

    // A trava é do SCHEMA, não só do controller: nenhuma porta futura consegue reabrir o buraco.
    // `DB::transaction` aninhada vira SAVEPOINT — a falha não aborta a transação do RefreshDatabase.
    $inserirOrfao = fn () => DB::transaction(fn () => DB::table('participantes')->insert([
        'user_id' => $user->id,
        'cliente_id' => null,
        'documento' => '97551165000193',
        'tipo_documento' => 'PJ',
        'created_at' => now(),
        'updated_at' => now(),
    ]));

    expect($inserirOrfao)->toThrow(\Illuminate\Database\QueryException::class);
});

it('o backfill adota os órfãos na empresa própria e é idempotente', function () {
    [$user, $empresa] = usuarioComEmpresaPropria();

    // O backfill existe para o acervo ANTERIOR à trava do schema; com o NOT NULL no lugar não há
    // como criar o órfão pelo caminho normal. O DDL é revertido junto com a transação do
    // RefreshDatabase no fim do teste (PostgreSQL tem DDL transacional).
    DB::statement('ALTER TABLE participantes ALTER COLUMN cliente_id DROP NOT NULL');

    $orfaoId = DB::table('participantes')->insertGetId([
        'user_id' => $user->id,
        'cliente_id' => null,
        'documento' => '97551165000193',
        'tipo_documento' => 'PJ',
        'razao_social' => 'Órfão',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $comDono = Participante::create([
        'user_id' => $user->id,
        'cliente_id' => $empresa->id,
        'documento' => '11444777000161',
        'tipo_documento' => 'PJ',
        'razao_social' => 'Já tem dono',
    ]);

    $this->artisan('participantes:backfill-sem-dono')->assertExitCode(0);

    expect(DB::table('participantes')->where('id', $orfaoId)->value('cliente_id'))->toBe($empresa->id)
        ->and($comDono->fresh()->cliente_id)->toBe($empresa->id);

    // Segunda passada não muda nada nem estoura.
    $this->artisan('participantes:backfill-sem-dono')->assertExitCode(0);

    expect(DB::table('participantes')->whereNull('cliente_id')->count())->toBe(0);
});

it('participante que volta de um cliente excluído deixa de ser provisório', function () {
    [$user, $empresa] = usuarioComEmpresaPropria();

    $cliente = Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '11444777000161',
        'razao_social' => 'Cliente que será excluído',
    ]);

    // Nasceu provisório numa importação "decidir depois" e depois foi classificado sob um cliente
    // real. Ao voltar para a empresa própria pela exclusão, as duas condições do guard de
    // DefinirClienteXmlService (flag presente E dono ser o padrão) valeriam de novo — e a
    // reclassificação de qualquer importação antiga moveria o participante outra vez, apagando
    // este histórico. Voltar de um cliente excluído é fato declarado, não placeholder.
    $participante = Participante::create([
        'user_id' => $user->id,
        'cliente_id' => $cliente->id,
        'documento' => '97551165000193',
        'tipo_documento' => 'PJ',
        'razao_social' => 'Contraparte',
        'origem_ref' => ['dono_provisorio' => true, 'fonte' => 'xml_importacao'],
    ]);

    $this->actingAs($user)
        ->deleteJson(route('app.cliente.destroy', $cliente->id))
        ->assertOk();

    $participante->refresh();

    expect($participante->cliente_id)->toBe($empresa->id)
        ->and(data_get($participante->origem_ref, 'dono_provisorio'))->toBeNull()
        ->and(data_get($participante->origem_ref, 'reatribuicao.motivo'))->toBe('cliente_excluido')
        ->and(data_get($participante->origem_ref, 'fonte'))->toBe('xml_importacao');
});

it('excluir cliente reatribui os participantes dele à empresa própria, com a origem registrada', function () {
    [$user, $empresa] = usuarioComEmpresaPropria();

    $cliente = Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '11444777000161',
        'razao_social' => 'Cliente que será excluído',
    ]);

    $participante = Participante::create([
        'user_id' => $user->id,
        'cliente_id' => $cliente->id,
        'documento' => '97551165000193',
        'tipo_documento' => 'PJ',
        'razao_social' => 'Contraparte',
    ]);

    $this->actingAs($user)
        ->deleteJson(route('app.cliente.destroy', $cliente->id))
        ->assertOk();

    $participante->refresh();

    expect($participante->cliente_id)->toBe($empresa->id)
        ->and(data_get($participante->origem_ref, 'reatribuicao.de_cliente_nome'))->toBe('Cliente que será excluído')
        ->and(data_get($participante->origem_ref, 'reatribuicao.motivo'))->toBe('cliente_excluido')
        ->and(data_get($participante->origem_ref, 'reatribuicao.em'))->not->toBeNull();

    // A proveniência precisa ser VISÍVEL: sem isso o participante aparece na empresa própria do
    // usuário sem que ele saiba de onde veio.
    $this->actingAs($user)
        ->get(route('app.participante', $participante->id))
        ->assertOk()
        ->assertSee('Veio do cliente')
        ->assertSee('Cliente que será excluído');
});

it('a ficha explica a reatribuição do XML e não inventa data quando ela falta', function () {
    [$user, $empresa] = usuarioComEmpresaPropria();

    $participante = Participante::create([
        'user_id' => $user->id,
        'cliente_id' => $empresa->id,
        'documento' => '97551165000193',
        'tipo_documento' => 'PJ',
        'razao_social' => 'Contraparte',
        'origem_ref' => ['reatribuicao' => [
            'motivo' => 'cliente_da_importacao_definido',
            'de_cliente_nome' => 'Empresa provisória',
            // sem `em`: registro truncado não pode virar a data de HOJE na tela.
        ]],
    ]);

    // A frase termina no ponto: se a data tivesse sido inventada, viria " em dd/mm/aaaa." antes.
    $this->actingAs($user)
        ->get(route('app.participante', $participante->id))
        ->assertOk()
        ->assertSee('ao definir o cliente da importação.');
});

it('exclusão que falha depois de reatribuir não deixa participante trocado de dono', function () {
    [$user, $empresa] = usuarioComEmpresaPropria();

    $cliente = Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '11444777000161',
        'razao_social' => 'Cliente travado',
    ]);

    $meu = Participante::create([
        'user_id' => $user->id,
        'cliente_id' => $cliente->id,
        'documento' => '97551165000193',
        'tipo_documento' => 'PJ',
        'razao_social' => 'Contraparte',
    ]);

    // Participante de OUTRO usuário preso ao mesmo cliente: a reatribuição filtra por user_id e não
    // o alcança, então a FK `restrict` derruba o delete DEPOIS da reatribuição já ter rodado. É
    // exatamente o meio do caminho que precisa ser atômico.
    $outro = User::factory()->create();
    Participante::create([
        'user_id' => $outro->id,
        'cliente_id' => $cliente->id,
        'documento' => '97551165000193',
        'tipo_documento' => 'PJ',
        'razao_social' => 'Preso de outro usuário',
    ]);

    $this->actingAs($user)
        ->deleteJson(route('app.cliente.destroy', $cliente->id))
        ->assertStatus(500);

    expect($meu->fresh()->cliente_id)->toBe($cliente->id)
        ->and(Cliente::whereKey($cliente->id)->exists())->toBeTrue();
});

it('exclusão em lote é atômica: falha em um cliente não apaga os outros', function () {
    [$user, $empresa] = usuarioComEmpresaPropria();

    $ok = Cliente::create([
        'user_id' => $user->id, 'tipo_pessoa' => 'PJ',
        'documento' => '11444777000161', 'razao_social' => 'Cliente OK',
    ]);
    $travado = Cliente::create([
        'user_id' => $user->id, 'tipo_pessoa' => 'PJ',
        'documento' => '11222333000181', 'razao_social' => 'Cliente travado',
    ]);

    $participanteOk = Participante::create([
        'user_id' => $user->id, 'cliente_id' => $ok->id,
        'documento' => '97551165000193', 'tipo_documento' => 'PJ', 'razao_social' => 'Contraparte',
    ]);

    $outro = User::factory()->create();
    Participante::create([
        'user_id' => $outro->id, 'cliente_id' => $travado->id,
        'documento' => '97551165000193', 'tipo_documento' => 'PJ', 'razao_social' => 'Preso',
    ]);

    $this->actingAs($user)
        ->deleteJson(route('app.clientes.bulk-delete'), ['ids' => [$ok->id, $travado->id]])
        ->assertStatus(500);

    expect(Cliente::whereKey($ok->id)->exists())->toBeTrue()
        ->and(Cliente::whereKey($travado->id)->exists())->toBeTrue()
        ->and($participanteOk->fresh()->cliente_id)->toBe($ok->id);
});

it('cliente sem empresa própria para acolher os participantes não é excluído', function () {
    $user = User::factory()->create();

    $cliente = Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '11444777000161',
        'razao_social' => 'Cliente sem destino',
    ]);

    Participante::create([
        'user_id' => $user->id,
        'cliente_id' => $cliente->id,
        'documento' => '97551165000193',
        'tipo_documento' => 'PJ',
        'razao_social' => 'Contraparte',
    ]);

    $this->actingAs($user)
        ->deleteJson(route('app.cliente.destroy', $cliente->id))
        ->assertStatus(422);

    expect(Cliente::whereKey($cliente->id)->exists())->toBeTrue();
});
