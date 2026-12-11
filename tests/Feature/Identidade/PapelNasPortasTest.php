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

it('o backfill classifica investigado e parte processual', function () {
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

    // A "contraparte comercial" (participante com nota fiscal) saiu com a área fiscal em 10/12/2026.
    $semNada = $base('97551165000193');
    $comProcesso = $base('60701190000104');

    foreach ([$comProcesso] as $p) {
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
    expect($comProcesso->fresh()->papel)->toBe(PapelParticipante::PARTE_PROCESSUAL);
});

it('o backfill é idempotente e nunca sobrescreve papel já declarado', function () {
    [$user, $empresa] = usuarioComEmpresaPropriaParaPapel();

    $declarado = Participante::create([
        'user_id' => $user->id,
        'cliente_id' => $empresa->id,
        'documento' => '11444777000161',
        'tipo_documento' => 'PJ',
        'papel' => PapelParticipante::INVESTIGADO,
    ]);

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

