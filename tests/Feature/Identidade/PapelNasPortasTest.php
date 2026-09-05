<?php

use App\Models\Cliente;
use App\Models\Participante;
use App\Models\User;
use App\Support\PapelParticipante;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

// NOME PRÓPRIO de propósito: helper do Pest é função GLOBAL, e
// tests/Feature/Identidade/PortasDeEntradaTest.php já declara `usuarioComEmpresaPropria()`.
// Redeclarar seria fatal (Cannot redeclare).
function usuarioComEmpresaPropriaParaPapel(): array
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

it('CNPJ avulso do monitoramento nasce investigado — não tem nota nem processo', function () {
    [$user] = usuarioComEmpresaPropriaParaPapel();

    $this->actingAs($user)
        ->postJson(route('app.monitoramento.adicionar-cnpj'), ['cnpjs' => "97551165000193\n"])
        ->assertOk();

    expect(Participante::where('documento', '97551165000193')->firstOrFail()->papel)
        ->toBe(PapelParticipante::INVESTIGADO);
});

it('alvo criado pelo modal de consulta nasce investigado', function () {
    [$user, $empresa] = usuarioComEmpresaPropriaParaPapel();

    $this->actingAs($user)
        ->postJson(route('app.consulta.nova.alvo.resolver'), [
            'documento' => '97551165000193',
            'associacao' => 'propria',
            // Nome é obrigatório na criação desde 2026-08-20 (alvo anônimo virava "Sem razão
            // social" no lote, no PDF e no e-mail de alerta).
            'nome' => 'ALVO DA PORTA LTDA',
        ])
        ->assertOk();

    expect(Participante::where('documento', '97551165000193')->firstOrFail())
        ->papel->toBe(PapelParticipante::INVESTIGADO)
        ->cliente_id->toBe($empresa->id);
});

it('alvo criado pelo modal de processos nasce parte_processual', function () {
    [$user] = usuarioComEmpresaPropriaParaPapel();

    $this->actingAs($user)
        ->postJson(route('app.consulta.nova.alvo.resolver'), [
            'documento' => '97551165000193',
            'associacao' => 'propria',
            'nome' => 'ALVO DA PORTA LTDA',
            'papel' => PapelParticipante::PARTE_PROCESSUAL,
        ])
        ->assertOk();

    expect(Participante::where('documento', '97551165000193')->firstOrFail()->papel)
        ->toBe(PapelParticipante::PARTE_PROCESSUAL);
});

it('papel fora do enum é recusado com 422 — o front declara, o backend valida', function () {
    [$user] = usuarioComEmpresaPropriaParaPapel();

    $this->actingAs($user)
        ->postJson(route('app.consulta.nova.alvo.resolver'), [
            'documento' => '97551165000193',
            'associacao' => 'propria',
            'papel' => 'dono_do_mundo',
        ])
        ->assertStatus(422);

    expect(Participante::where('documento', '97551165000193')->exists())->toBeFalse();
});

it('o formulário recusa participante sem papel declarado', function () {
    [$user, $empresa] = usuarioComEmpresaPropriaParaPapel();

    $this->actingAs($user)
        ->postJson(route('app.participante.novo.store'), [
            'tipo_documento' => 'PJ',
            'cnpj' => '97551165000193',
            'razao_social' => 'Alvo Ltda',
            'cliente_id' => $empresa->id,
        ])
        ->assertStatus(422)
        ->assertJsonPath('errors.papel.0', 'Escolha que tipo de parte é esta.');
});

it('o formulário grava o papel escolhido pelo usuário', function () {
    [$user, $empresa] = usuarioComEmpresaPropriaParaPapel();

    $this->actingAs($user)
        ->postJson(route('app.participante.novo.store'), [
            'tipo_documento' => 'PJ',
            'cnpj' => '97551165000193',
            'razao_social' => 'Alvo Ltda',
            'cliente_id' => $empresa->id,
            'papel' => PapelParticipante::PARTE_PROCESSUAL,
        ])
        ->assertOk();

    expect(Participante::where('documento', '97551165000193')->firstOrFail()->papel)
        ->toBe(PapelParticipante::PARTE_PROCESSUAL);
});

it('editar a ficha troca o papel declarado', function () {
    [$user, $empresa] = usuarioComEmpresaPropriaParaPapel();

    $participante = Participante::create([
        'user_id' => $user->id,
        'cliente_id' => $empresa->id,
        'documento' => '97551165000193',
        'tipo_documento' => 'PJ',
        'razao_social' => 'Alvo Ltda',
        'papel' => PapelParticipante::INVESTIGADO,
    ]);

    $this->actingAs($user)
        ->putJson(route('app.participante.update', $participante->id), [
            'razao_social' => 'Alvo Ltda',
            'cliente_id' => $empresa->id,
            'papel' => PapelParticipante::CONTRAPARTE_COMERCIAL,
        ])
        ->assertOk();

    expect($participante->fresh()->papel)->toBe(PapelParticipante::CONTRAPARTE_COMERCIAL);
});

it('reclassificar uma importação XML não sobrescreve o papel já declarado', function () {
    // `updateOrCreate` aplica o array de valores TAMBÉM no ramo de update. Sem o guard de
    // `wasRecentlyCreated`, reabrir a tela de uma importação antiga jogaria o participante de
    // volta para `contraparte_comercial`, apagando a declaração do usuário em silêncio.
    [$user, $empresa] = usuarioComEmpresaPropriaParaPapel();

    $participante = Participante::create([
        'user_id' => $user->id,
        'cliente_id' => $empresa->id,
        'documento' => '11444777000161',
        'tipo_documento' => 'PJ',
        'papel' => PapelParticipante::PARTE_PROCESSUAL,
    ]);

    $importacaoId = \Illuminate\Support\Facades\DB::table('xml_importacoes')->insertGetId([
        'user_id' => $user->id,
        'filename' => 'lote.zip',
        'status' => 'concluido',
        'tipo_documento' => 'NFE',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->actingAs($user)
        ->postJson(route('app.importacao.xml.importacao.salvar-cnpjs', $importacaoId), [
            'cnpjs' => [[
                'cnpj' => '11444777000161',
                'salvar_como' => 'participante',
                'razao_social' => 'Contraparte Ltda',
            ]],
        ])
        ->assertOk();

    expect($participante->fresh()->papel)->toBe(PapelParticipante::PARTE_PROCESSUAL);
});

it('o backfill classifica os três casos e respeita a precedência', function () {
    [$user, $empresa] = usuarioComEmpresaPropriaParaPapel();

    // O backfill existe para o acervo ANTERIOR à trava do schema; com o NOT NULL no lugar não há
    // como criar a linha sem papel pelo caminho normal (mesmo padrão de
    // PortasDeEntradaTest::"o backfill adota os órfãos..." pra cliente_id). O DDL é revertido
    // junto com a transação do RefreshDatabase no fim do teste (PostgreSQL tem DDL transacional).
    \Illuminate\Support\Facades\DB::statement('ALTER TABLE participantes ALTER COLUMN papel DROP NOT NULL');

    $base = fn (string $doc) => Participante::create([
        'user_id' => $user->id,
        'cliente_id' => $empresa->id,
        'documento' => $doc,
        'tipo_documento' => 'PJ',
        'papel' => null,
    ]);

    $semNada = $base('97551165000193');
    $comNota = $base('11444777000161');
    $comProcesso = $base('60701190000104');
    $comAmbos = $base('07298800000180');

    // `criarNotaEfd` é helper GLOBAL já existente em tests/Pest.php:231 — cuida das colunas
    // NOT NULL de efd_notas (importacao_id, numero, tipo_operacao, valor_total) e cria a
    // EfdImportacao necessária. Não escrever insert cru.
    foreach ([$comNota, $comAmbos] as $p) {
        criarNotaEfd($user, $p, 'entrada', '2024-01-15', 1000.0);
    }

    foreach ([$comProcesso, $comAmbos] as $p) {
        \Illuminate\Support\Facades\DB::table('processos')->insert([
            'user_id' => $user->id,
            'participante_id' => $p->id,
            // numero_cnj é varchar(20), só dígitos (convenção do repo, ex.: VinculosENumerosTest) —
            // o formato pontuado do brief (25 chars) estoura a coluna.
            'numero_cnj' => sprintf('%07d', $p->id).'00'.'2024'.'8'.'26'.'0100',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    $this->artisan('participantes:backfill-papel')->assertExitCode(0);

    expect($semNada->fresh()->papel)->toBe(PapelParticipante::INVESTIGADO);
    expect($comNota->fresh()->papel)->toBe(PapelParticipante::CONTRAPARTE_COMERCIAL);
    expect($comProcesso->fresh()->papel)->toBe(PapelParticipante::PARTE_PROCESSUAL);
    // O caso da USINA: nota E processo. Litígio vence (Felipe, 2026-08-06).
    expect($comAmbos->fresh()->papel)->toBe(PapelParticipante::PARTE_PROCESSUAL);
});

it('o backfill é idempotente e nunca sobrescreve papel já declarado', function () {
    [$user, $empresa] = usuarioComEmpresaPropriaParaPapel();

    $declarado = Participante::create([
        'user_id' => $user->id,
        'cliente_id' => $empresa->id,
        'documento' => '11444777000161',
        'tipo_documento' => 'PJ',
        // Usuário disse "investigado" apesar de ter nota. É declaração, não erro.
        'papel' => PapelParticipante::INVESTIGADO,
    ]);

    criarNotaEfd($user, $declarado, 'entrada', '2024-01-15', 1000.0);

    $this->artisan('participantes:backfill-papel')->assertExitCode(0);
    $this->artisan('participantes:backfill-papel')->assertExitCode(0);

    expect($declarado->fresh()->papel)->toBe(PapelParticipante::INVESTIGADO);
});

it('o dry-run não escreve nada', function () {
    [$user, $empresa] = usuarioComEmpresaPropriaParaPapel();

    // Mesmo padrão de "o backfill classifica os três casos" acima: sem o DROP NOT NULL não dá
    // pra montar a linha sem papel que o dry-run precisa inspecionar sem alterar.
    \Illuminate\Support\Facades\DB::statement('ALTER TABLE participantes ALTER COLUMN papel DROP NOT NULL');

    $p = Participante::create([
        'user_id' => $user->id,
        'cliente_id' => $empresa->id,
        'documento' => '97551165000193',
        'tipo_documento' => 'PJ',
        'papel' => null,
    ]);

    $this->artisan('participantes:backfill-papel --dry-run')->assertExitCode(0);

    expect($p->fresh()->papel)->toBeNull();
});

it('o filtro por papel devolve só o balde pedido', function () {
    [$user, $empresa] = usuarioComEmpresaPropriaParaPapel();

    Participante::create([
        'user_id' => $user->id, 'cliente_id' => $empresa->id,
        'documento' => '11444777000161', 'tipo_documento' => 'PJ',
        'razao_social' => 'Comercial Ltda',
        'papel' => PapelParticipante::CONTRAPARTE_COMERCIAL,
    ]);

    Participante::create([
        'user_id' => $user->id, 'cliente_id' => $empresa->id,
        'documento' => '60701190000104', 'tipo_documento' => 'PJ',
        'razao_social' => 'Litigante S.A.',
        'papel' => PapelParticipante::PARTE_PROCESSUAL,
    ]);

    $this->actingAs($user)
        ->get(route('app.participantes', ['papel' => PapelParticipante::PARTE_PROCESSUAL]))
        ->assertOk()
        ->assertSee('Litigante S.A.')
        ->assertDontSee('Comercial Ltda')
        // Fix 6 do fix-wave F2: badge do papel declarado renomeado de `papel_label`/`papel_hex`
        // para `papel_participante_label`/`papel_participante_hex` (ParteOperacaoPresenter já
        // usa `papel_hex` com outro significado). Se o blade ainda referenciasse o nome antigo,
        // o atributo viria vazio e o rótulo não apareceria na página.
        ->assertSee('Parte processual');
});

it('o "selecionar todos" respeita o filtro de papel — mesma paridade da listagem', function () {
    // Regressão: todosIds() espelha os outros 12 filtros da tela (importacao, cliente, origem,
    // busca, regime, situacao, uf, tipo_documento, relacao, status_consulta, regularidade,
    // monitorado), mas nasceu sem `papel`. Sem este teste, a tela mostra "2" no botão
    // "Selecionar todos" enquanto a ação em lote (ou o dossiê "respeitando os filtros ativos")
    // silenciosamente opera sobre TODOS os participantes do usuário.
    [$user, $empresa] = usuarioComEmpresaPropriaParaPapel();

    $litigante = Participante::create([
        'user_id' => $user->id, 'cliente_id' => $empresa->id,
        'documento' => '60701190000104', 'tipo_documento' => 'PJ',
        'razao_social' => 'Litigante S.A.',
        'papel' => PapelParticipante::PARTE_PROCESSUAL,
    ]);

    // Dois participantes de OUTRO papel: um filtro quebrado devolveria os 3 ids, não só o do
    // litigante — este teste vê a diferença.
    Participante::create([
        'user_id' => $user->id, 'cliente_id' => $empresa->id,
        'documento' => '11444777000161', 'tipo_documento' => 'PJ',
        'razao_social' => 'Comercial Ltda',
        'papel' => PapelParticipante::CONTRAPARTE_COMERCIAL,
    ]);

    Participante::create([
        'user_id' => $user->id, 'cliente_id' => $empresa->id,
        'documento' => '07298800000180', 'tipo_documento' => 'PJ',
        'razao_social' => 'Diligenciado Ltda',
        'papel' => PapelParticipante::INVESTIGADO,
    ]);

    $response = $this->actingAs($user)
        ->getJson(route('app.participantes.todos-ids', ['papel' => PapelParticipante::PARTE_PROCESSUAL]))
        ->assertOk();

    expect($response->json('ids'))->toBe([$litigante->id])
        ->and($response->json('total'))->toBe(1);
});

it('papel inválido na URL é ignorado, não dá erro', function () {
    // Mesmo padrão dos outros filtros da tela (whitelist, form-submit, sem 422).
    [$user, $empresa] = usuarioComEmpresaPropriaParaPapel();

    Participante::create([
        'user_id' => $user->id, 'cliente_id' => $empresa->id,
        'documento' => '11444777000161', 'tipo_documento' => 'PJ',
        'razao_social' => 'Comercial Ltda',
        'papel' => PapelParticipante::CONTRAPARTE_COMERCIAL,
    ]);

    $this->actingAs($user)
        ->get(route('app.participantes', ['papel' => 'dono_do_mundo']))
        ->assertOk()
        ->assertSee('Comercial Ltda');
});

it('o backfill detecta nota via xml_notas nos dois lados — emit e dest são colunas independentes', function () {
    // Não existe helper global pra xml_notas (só `criarNotaEfd` cobre efd_notas). Insert cru com as
    // colunas NOT NULL sem default reais do schema (conferidas via information_schema): user_id,
    // tipo_documento, numero_documento, data_emissao, valor_total, tipo_nota, emit_documento,
    // dest_documento. `chave_acesso` fica de fora — é nullable e o unique (user_id, chave_acesso)
    // aceita múltiplos NULL no Postgres.
    //
    // Dois participantes SEPARADOS, um só em emit_participante_id e outro só em
    // dest_participante_id: se um refactor derrubar uma das duas colunas do OR da query, exatamente
    // um destes dois falha — um único participante nos dois lados não pegaria isso.
    [$user, $empresa] = usuarioComEmpresaPropriaParaPapel();

    // Mesmo padrão de "o backfill classifica os três casos" acima.
    \Illuminate\Support\Facades\DB::statement('ALTER TABLE participantes ALTER COLUMN papel DROP NOT NULL');

    $viaEmit = Participante::create([
        'user_id' => $user->id,
        'cliente_id' => $empresa->id,
        'documento' => '11444777000161',
        'tipo_documento' => 'PJ',
        'papel' => null,
    ]);

    $viaDest = Participante::create([
        'user_id' => $user->id,
        'cliente_id' => $empresa->id,
        'documento' => '60701190000104',
        'tipo_documento' => 'PJ',
        'papel' => null,
    ]);

    \Illuminate\Support\Facades\DB::table('xml_notas')->insert([
        'user_id' => $user->id,
        'tipo_documento' => 'NFE',
        'numero_documento' => 1,
        'data_emissao' => '2024-01-15 00:00:00',
        'valor_total' => 100,
        'tipo_nota' => \App\Models\XmlNota::TIPO_SAIDA,
        'emit_documento' => '11444777000161',
        'dest_documento' => '00000000000000',
        'emit_participante_id' => $viaEmit->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    \Illuminate\Support\Facades\DB::table('xml_notas')->insert([
        'user_id' => $user->id,
        'tipo_documento' => 'NFE',
        'numero_documento' => 2,
        'data_emissao' => '2024-01-15 00:00:00',
        'valor_total' => 100,
        'tipo_nota' => \App\Models\XmlNota::TIPO_ENTRADA,
        'emit_documento' => '00000000000000',
        'dest_documento' => '60701190000104',
        'dest_participante_id' => $viaDest->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->artisan('participantes:backfill-papel')->assertExitCode(0);

    expect($viaEmit->fresh()->papel)->toBe(PapelParticipante::CONTRAPARTE_COMERCIAL);
    expect($viaDest->fresh()->papel)->toBe(PapelParticipante::CONTRAPARTE_COMERCIAL);
});

it('a auditoria acusa quem declarou investigado tendo nota, e não corrige', function () {
    [$user, $empresa] = usuarioComEmpresaPropriaParaPapel();

    $p = Participante::create([
        'user_id' => $user->id, 'cliente_id' => $empresa->id,
        'documento' => '11444777000161', 'tipo_documento' => 'PJ',
        'papel' => PapelParticipante::INVESTIGADO,
    ]);

    criarNotaEfd($user, $p, 'entrada', '2024-01-15', 1000.0);

    $achados = app(\App\Console\Commands\AuditarPapelParticipantes::class)->auditar($user->id);

    expect($achados)->toHaveCount(1);
    expect($achados[0]['tipo'])->toBe('divergente');
    expect($achados[0]['declarado'])->toBe(PapelParticipante::INVESTIGADO);
    expect($achados[0]['observado'])->toBe(PapelParticipante::CONTRAPARTE_COMERCIAL);

    // Regra dura: reporta, não corrige (Felipe, decisão nº 4).
    expect($p->fresh()->papel)->toBe(PapelParticipante::INVESTIGADO);
});

it('a auditoria reporta o fato múltiplo mesmo quando a precedência bate', function () {
    // O caso da USINA: declarado parte_processual (correto pela precedência) mas com 1.078 notas.
    // Não é divergência — é informação que o usuário deve poder ver.
    [$user, $empresa] = usuarioComEmpresaPropriaParaPapel();

    $p = Participante::create([
        'user_id' => $user->id, 'cliente_id' => $empresa->id,
        'documento' => '07298800000180', 'tipo_documento' => 'PJ',
        'papel' => PapelParticipante::PARTE_PROCESSUAL,
    ]);

    criarNotaEfd($user, $p, 'entrada', '2024-01-15', 1000.0);
    \Illuminate\Support\Facades\DB::table('processos')->insert([
        'user_id' => $user->id, 'participante_id' => $p->id,
        // numero_cnj é varchar(20), só dígitos (convenção do repo) — o formato pontuado do
        // brief (25 chars) estoura a coluna, mesmo fix já aplicado no teste do backfill acima.
        'numero_cnj' => sprintf('%07d', $p->id).'00'.'2024'.'8'.'26'.'0100',
        'created_at' => now(), 'updated_at' => now(),
    ]);

    $achados = app(\App\Console\Commands\AuditarPapelParticipantes::class)->auditar($user->id);

    expect($achados)->toHaveCount(1);
    expect($achados[0]['tipo'])->toBe('multiplo');
    expect($achados[0]['declarado'])->toBe(PapelParticipante::PARTE_PROCESSUAL);
});

it('a auditoria fica quieta quando declarado e observado batem', function () {
    [$user, $empresa] = usuarioComEmpresaPropriaParaPapel();

    Participante::create([
        'user_id' => $user->id, 'cliente_id' => $empresa->id,
        'documento' => '97551165000193', 'tipo_documento' => 'PJ',
        'papel' => PapelParticipante::INVESTIGADO,
    ]);

    expect(app(\App\Console\Commands\AuditarPapelParticipantes::class)->auditar($user->id))
        ->toBeEmpty();
});

it('o banco recusa papel fora do enum', function () {
    [$user, $empresa] = usuarioComEmpresaPropriaParaPapel();

    expect(fn () => \Illuminate\Support\Facades\DB::table('participantes')->insert([
        'user_id' => $user->id,
        'cliente_id' => $empresa->id,
        'documento' => '97551165000193',
        'tipo_documento' => 'PJ',
        'papel' => 'dono_do_mundo',
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(\Illuminate\Database\QueryException::class);
});

it('--user com lixo é recusado nos dois comandos, não silenciosamente tratado como 0', function () {
    // Fix 4 do fix-wave F2: `(int) '--user=abc'` virava 0 em silêncio — casava com NENHUM
    // participante e imprimia a mesma mensagem de sucesso de um run corretamente escopado.
    [$user, $empresa] = usuarioComEmpresaPropriaParaPapel();

    \Illuminate\Support\Facades\DB::statement('ALTER TABLE participantes ALTER COLUMN papel DROP NOT NULL');
    Participante::create([
        'user_id' => $user->id, 'cliente_id' => $empresa->id,
        'documento' => '97551165000193', 'tipo_documento' => 'PJ',
        'papel' => null,
    ]);

    $this->artisan('participantes:backfill-papel --user=abc')
        ->assertExitCode(1);

    $this->artisan('participantes:auditar-papel --user=abc')
        ->assertExitCode(1);
});

it('o banco dá papel padrão a quem nasce sem declaração', function () {
    // Escritor futuro que esquecer de declarar não cria linha inválida — cai em `investigado`,
    // que é o valor que a auditoria denuncia se o participante tiver movimento.
    [$user, $empresa] = usuarioComEmpresaPropriaParaPapel();

    \Illuminate\Support\Facades\DB::table('participantes')->insert([
        'user_id' => $user->id,
        'cliente_id' => $empresa->id,
        'documento' => '97551165000193',
        'tipo_documento' => 'PJ',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(Participante::where('documento', '97551165000193')->firstOrFail()->papel)
        ->toBe(PapelParticipante::PADRAO);
});

it('a contraparte nova, criada ao reclassificar uma importação XML, nasce contraparte_comercial', function () {
    // 8ª porta de criação de Participante, achada DEPOIS do Task 6: DefinirClienteXmlService
    // também cria via `firstOrNew` (igual XmlNotaImporter), mas não declarava papel — o grep de
    // planejamento que contou "7 portas" não pegava `firstOrNew`. Mesmo raciocínio de
    // XmlNotaImporter::participante(): saiu de uma nota fiscal, é contraparte comercial por
    // construção, não por palpite.
    [$user] = usuarioComEmpresaPropriaParaPapel();

    $imp = \App\Models\XmlImportacao::create([
        'user_id' => $user->id,
        'tipo_documento' => 'NFE',
        'modo_envio' => 'xml',
        'status' => 'concluido',
        'iniciado_em' => now(),
    ]);

    \Illuminate\Support\Facades\DB::table('xml_notas')->insert([
        'user_id' => $user->id,
        'importacao_xml_id' => $imp->id,
        'tipo_documento' => 'NFE',
        'numero_documento' => 1,
        'data_emissao' => now(),
        'valor_total' => 100,
        'tipo_nota' => \App\Models\XmlNota::TIPO_SAIDA,
        'emit_documento' => '11444777000161', // vira Cliente novo (dono do lado 'emit')
        'emit_razao_social' => 'Emit Ltda',
        'dest_documento' => '60701190000104', // contraparte nunca vista — nasce Participante aqui
        'dest_razao_social' => 'Contraparte Nova Ltda',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    app(\App\Services\Xml\DefinirClienteXmlService::class)->execute($imp, 'emit');

    expect(Participante::where('user_id', $user->id)->where('documento', '60701190000104')->firstOrFail()->papel)
        ->toBe(PapelParticipante::CONTRAPARTE_COMERCIAL);
});

it('reclassificar uma importação XML não sobrescreve o papel de uma contraparte já declarada', function () {
    // Mesmo guard do teste "reclassificar uma importação XML não sobrescreve o papel já
    // declarado" (acima, para XmlImportacaoController::salvarCnpjs), agora para o OUTRO caminho
    // de reclassificação: DefinirClienteXmlService::participanteContraparte só declara papel
    // dentro do `if (! $participante->exists)` — quem já existe não passa por ali.
    [$user, $empresa] = usuarioComEmpresaPropriaParaPapel();

    $participante = Participante::create([
        'user_id' => $user->id,
        'cliente_id' => $empresa->id,
        'documento' => '60701190000104',
        'tipo_documento' => 'PJ',
        'papel' => PapelParticipante::PARTE_PROCESSUAL,
    ]);

    $imp = \App\Models\XmlImportacao::create([
        'user_id' => $user->id,
        'tipo_documento' => 'NFE',
        'modo_envio' => 'xml',
        'status' => 'concluido',
        'iniciado_em' => now(),
    ]);

    \Illuminate\Support\Facades\DB::table('xml_notas')->insert([
        'user_id' => $user->id,
        'importacao_xml_id' => $imp->id,
        'tipo_documento' => 'NFE',
        'numero_documento' => 1,
        'data_emissao' => now(),
        'valor_total' => 100,
        'tipo_nota' => \App\Models\XmlNota::TIPO_SAIDA,
        'emit_documento' => '11444777000161',
        'emit_razao_social' => 'Emit Ltda',
        'dest_documento' => '60701190000104', // já é o participante declarado acima
        'dest_razao_social' => 'Contraparte Nova Ltda',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    app(\App\Services\Xml\DefinirClienteXmlService::class)->execute($imp, 'emit');

    expect($participante->fresh()->papel)->toBe(PapelParticipante::PARTE_PROCESSUAL);
});

it('a contraparte nascida do 0150 do SPED (9ª porta) nasce contraparte_comercial', function () {
    // 9ª porta, achada na revisão final da branch: PersistenciaEngine::gravarParticipantes grava
    // via DB::table('participantes')->insertOrIgnore (bypassa o hook `saving` do Model), então
    // quem declara o papel é o próprio Handler0150::mapear(). Registro 0150 é a tabela de
    // contrapartes do SPED — semanticamente idêntico ao que XmlNotaImporter::participante() já
    // declara. Sem isto, a porta de MAIOR VOLUME do produto (um único SPED registra centenas de
    // 0150) herdava `investigado` (o DEFAULT da coluna) por omissão, não por análise.
    //
    // Testado direto no handler (mesmo padrão de tests/Feature/Efd/FiscalHandlersTest.php) em vez
    // de rodar o motor inteiro: mapear() é puro (sem I/O), e é exatamente o array que o engine
    // insere sem alteração — driblar a engine inteira (parser+driver+job) seria desproporcional
    // para provar uma chave de um array.
    $linha = '|0150|FOR000000007|getnet adquirencia e servicos para meios de pagamento s.a.|01058|10440482000154||131042249116|3550308||av pres juscelino kubitschek|2041|wtorre jk|vila nova conceicao|';
    $rec = iterator_to_array((new \App\Services\Efd\Sped\SpedParser)->stream($linha))[0];

    $row = (new \App\Services\Efd\Handlers\Handler0150)->mapear($rec, null);

    expect($row['papel'])->toBe(PapelParticipante::CONTRAPARTE_COMERCIAL);
});
