<?php

use App\Models\AccountActivityLog;
use App\Support\TrilhaConta;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(SubscriptionPlanSeeder::class);
    // A trilha deduplica página por CACHE; sem limpar, o segundo teste que abre a mesma URL
    // com o mesmo id de usuário herdaria a janela do anterior e não gravaria nada.
    Cache::flush();
});

it('registra a página que o colaborador abriu, com o nome humano da tela', function () {
    [, $colaborador] = contaComColaborador();

    $this->actingAs($colaborador)->get('/app/dashboard')->assertOk();

    $log = AccountActivityLog::where('acao', TrilhaConta::PAGINA)
        ->where('actor_user_id', $colaborador->id)
        ->latest('id')
        ->first();

    expect($log)->not->toBeNull()
        ->and($log->detalhes['caminho'])->toBe('/app/dashboard')
        // O nome vem do catálogo do Ctrl+K (Breadcrumb), não de um mapa próprio.
        ->and($log->detalhes['titulo'])->toBe('Início');
});

it('não registra prefetch do SPA como visita', function () {
    [, $colaborador] = contaComColaborador();

    $this->actingAs($colaborador)
        ->withHeaders(['X-SPA-Prefetch' => '1', 'X-Requested-With' => 'XMLHttpRequest'])
        ->get('/app/dashboard');

    expect(AccountActivityLog::where('acao', TrilhaConta::PAGINA)->count())->toBe(0);
});

it('deduplica a mesma página dentro da janela curta', function () {
    [, $colaborador] = contaComColaborador();

    $this->actingAs($colaborador)->get('/app/dashboard');
    $this->actingAs($colaborador)->get('/app/dashboard');
    $this->actingAs($colaborador)->get('/app/dashboard');

    expect(AccountActivityLog::where('acao', TrilhaConta::PAGINA)
        ->where('actor_user_id', $colaborador->id)
        ->count())->toBe(1);
});

it('registra a tentativa barrada pelo gate de módulo', function () {
    // Sem o módulo `documentos`, /app/arquivos devolve 403 — e é justamente esse evento que o
    // gestor precisa enxergar para decidir liberar (ou não) o acesso.
    [, $colaborador] = contaComColaborador(['painel' => true]);

    $this->actingAs($colaborador)->get('/app/arquivos')->assertForbidden();

    $log = AccountActivityLog::where('acao', TrilhaConta::NEGADO)
        ->where('actor_user_id', $colaborador->id)
        ->first();

    expect($log)->not->toBeNull()
        ->and($log->detalhes['caminho'])->toBe('/app/arquivos')
        ->and($log->detalhes['status'])->toBe(403);
});

it('registra download pelo Content-Disposition, não pela extensão da URL', function () {
    [, $colaborador] = contaComColaborador();

    // Rota sintética: o que o middleware enxerga é a RESPOSTA, então basta uma que devolva
    // attachment para provar a classificação sem depender de um export real.
    Illuminate\Support\Facades\Route::middleware([
        'web', 'auth',
        App\Http\Middleware\ResolveAccountContext::class,
        App\Http\Middleware\RegistrarAtividadeConta::class,
    ])->get('/app/teste-download', fn () => response('conteudo', 200, [
        'Content-Type' => 'text/csv',
        'Content-Disposition' => 'attachment; filename="relatorio-fiscal.csv"',
    ]));

    $this->actingAs($colaborador)->get('/app/teste-download')->assertOk();

    $log = AccountActivityLog::where('acao', TrilhaConta::DOWNLOAD)->first();

    expect($log)->not->toBeNull()
        ->and($log->detalhes['arquivo'])->toBe('relatorio-fiscal.csv');
});

it('não registra polling e SSE como navegação', function () {
    [, $colaborador] = contaComColaborador();

    $this->actingAs($colaborador)->get('/app/saldo/balance');

    expect(AccountActivityLog::where('actor_user_id', $colaborador->id)->count())->toBe(0);
});

it('só quem gere a equipe abre a trilha da conta', function () {
    [$owner, $colaborador] = contaComColaborador();

    $this->actingAs($colaborador)->get('/app/perfil/equipe/atividade')->assertForbidden();
    $this->actingAs($owner)->get('/app/perfil/equipe/atividade')->assertOk();
});

it('filtra a trilha por pessoa e por grupo', function () {
    [$owner, $colaborador, $membro] = contaComColaborador();

    $this->actingAs($colaborador)->get('/app/dashboard');
    $this->actingAs($colaborador)->get('/app/arquivos')->assertForbidden();

    $this->actingAs($owner)
        ->get('/app/perfil/equipe/membro/'.$membro->id.'?grupo='.TrilhaConta::GRUPO_NAVEGACAO)
        ->assertOk()
        ->assertSee('Acesso negado');
});

it('poda navegação antes de auditoria', function () {
    [$owner, $colaborador] = contaComColaborador();
    $accountId = $owner->accountMembership()->value('account_id');

    AccountActivityLog::create([
        'account_id' => $accountId, 'actor_user_id' => $colaborador->id,
        'acao' => TrilhaConta::PAGINA, 'created_at' => now()->subDays(200),
    ]);
    AccountActivityLog::create([
        'account_id' => $accountId, 'actor_user_id' => $colaborador->id,
        'acao' => 'membro_atualizado', 'created_at' => now()->subDays(200),
    ]);

    $this->artisan('trilha:podar', ['--dias' => 120, '--dias-auditoria' => 730])->assertSuccessful();

    expect(AccountActivityLog::where('acao', TrilhaConta::PAGINA)->count())->toBe(0)
        ->and(AccountActivityLog::where('acao', 'membro_atualizado')->count())->toBe(1);
});

it('exporta a trilha em CSV com os mesmos filtros da tela', function () {
    [$owner, $colaborador] = contaComColaborador();

    $this->actingAs($colaborador)->get('/app/dashboard');
    $this->actingAs($colaborador)->get('/app/arquivos')->assertForbidden();

    $resposta = $this->actingAs($owner)->get('/app/perfil/equipe/atividade/exportar/csv?janela=30');
    $resposta->assertOk()
        ->assertHeader('Content-Type', 'text/csv; charset=UTF-8');

    expect($resposta->headers->get('Content-Disposition'))->toContain('attachment')
        ->and($resposta->headers->get('Content-Disposition'))->toContain('.csv');

    $csv = $resposta->streamedContent();

    // BOM + ";" é o padrão canônico do CsvExport (Excel pt-BR).
    expect($csv)->toStartWith("\xEF\xBB\xBF")
        // `fputcsv` do PHP põe aspas em campo com espaço — o cabeçalho sai `"Data e hora";Pessoa`.
        ->and($csv)->toContain('"Data e hora";Pessoa')
        // O arquivo leva o dado TÉCNICO que a tela resume numa frase.
        ->and($csv)->toContain('/app/arquivos')
        ->and($csv)->toContain('403');
});

it('o export por pessoa não vaza o resto da equipe', function () {
    [$owner, $colaborador] = contaComColaborador();

    $this->actingAs($colaborador)->get('/app/dashboard');
    $this->actingAs($owner)->get('/app/perfil/equipe');

    $csv = $this->actingAs($owner)
        ->get('/app/perfil/equipe/atividade/exportar/csv?janela=30&membro='.$colaborador->id)
        ->streamedContent();

    expect($csv)->toContain($colaborador->email)
        ->and($csv)->not->toContain($owner->email);
});

it('exportar a trilha fica registrado na própria trilha', function () {
    [$owner] = contaComColaborador();

    $this->actingAs($owner)->get('/app/perfil/equipe/atividade/exportar/csv?janela=7');

    $log = AccountActivityLog::where('acao', TrilhaConta::DOWNLOAD)
        ->where('actor_user_id', $owner->id)
        ->first();

    expect($log)->not->toBeNull()
        ->and($log->detalhes['arquivo'])->toContain('.csv');
});

it('colaborador não exporta a trilha da conta', function () {
    [, $colaborador] = contaComColaborador();

    $this->actingAs($colaborador)
        ->get('/app/perfil/equipe/atividade/exportar/csv')
        ->assertForbidden();
});

it('exporta a trilha em XLSX quando o plano inclui excel', function () {
    [$owner, $colaborador] = contaComColaborador();
    $this->actingAs($colaborador)->get('/app/dashboard');

    $resposta = $this->actingAs($owner)->get('/app/perfil/equipe/atividade/exportar/xlsx?janela=30');

    $resposta->assertOk();
    expect($resposta->headers->get('Content-Disposition'))->toContain('.xlsx');
})->skip(fn () => ! App\Support\Reports\XlsxReport::disponivel(), 'XlsxReport indisponível neste ambiente.');

it('exporta a trilha em PDF com o recorte da tela no corpo do documento', function () {
    [$owner, $colaborador] = contaComColaborador();

    $this->actingAs($colaborador)->get('/app/dashboard');

    $resposta = $this->actingAs($owner)->get('/app/perfil/equipe/atividade/exportar/pdf?janela=30');

    $resposta->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');

    expect($resposta->headers->get('Content-Disposition'))->toContain('attachment')
        ->and($resposta->headers->get('Content-Disposition'))->toContain('.pdf');
});

it('o PDF por pessoa sai com o recorte no nome do arquivo', function () {
    // O conteúdo do PDF não é inspecionável sem parser; o que dá para provar aqui é que o
    // recorte chegou ao builder — e ele carimba pessoa e janela no nome do arquivo, que é o
    // mesmo nome que o CSV e o XLSX usam (fonte única em `AccountTeamController::exportar`).
    [$owner, $colaborador] = contaComColaborador();

    $this->actingAs($colaborador)->get('/app/dashboard');

    $resposta = $this->actingAs($owner)
        ->get('/app/perfil/equipe/atividade/exportar/pdf?janela=7&membro='.$colaborador->id);

    $resposta->assertOk();
    expect($resposta->headers->get('Content-Disposition'))
        ->toContain('-7d-')
        ->toContain(Illuminate\Support\Str::slug(trim($colaborador->name.' '.$colaborador->sobrenome)));
});

it('o PDF da trilha é universal: não é gateado por formato de plano', function () {
    // O PDF segue a regra global do app (`:export` sem formato): universal, com marca d'água
    // nos tiers de ENTRADA (Gratuito e Essencial). Ele é a PEÇA DE ENTREGA da auditoria —
    // travá-lo por plano deixaria quem responde pela conta sem como anexar o registro a um
    // processo ou a uma resposta a titular.
    // 🔴 O tier de teste é o GRATUITO desde 2026-09-14: na cascata (D2) o Essencial herdou o
    // `excel` do Pro, então ele deixou de servir para provar que o PDF passa onde o tabular não
    // passa. O Gratuito continua com `export => []` e é onde a regra realmente aparece.
    [$owner] = contaComColaborador(['painel' => true], 'free');

    $this->actingAs($owner)->get('/app/perfil/equipe/atividade/exportar/pdf')->assertOk();
    $this->actingAs($owner)->get('/app/perfil/equipe/atividade/exportar/xlsx')->assertForbidden();
});

it('colaborador não exporta a trilha em PDF', function () {
    [, $colaborador] = contaComColaborador();

    $this->actingAs($colaborador)
        ->get('/app/perfil/equipe/atividade/exportar/pdf')
        ->assertForbidden();
});

it('os formatos tabulares são capability de plano e o PDF é universal', function () {
    // Convenção de TODO export do app: `csv` e `excel` são capability; o PDF é `:export` sem
    // formato — universal, com marca d'água nos tiers de entrada. É o que garante que nenhum
    // plano fique sem levar a própria trilha embora.
    // Desde a cascata de 2026-09-14 (D2) o Essencial tem `csv` E `excel` — herdou o pacote do
    // Pro. Os dois formatos passam nele.
    [$essencial] = contaComColaborador(['painel' => true], 'essencial');

    $this->actingAs($essencial)->get('/app/perfil/equipe/atividade/exportar/csv')->assertOk();
    $this->actingAs($essencial)->get('/app/perfil/equipe/atividade/exportar/xlsx')->assertOk();

    // Gratuito não tem formato tabular nenhum (`export => []`), e mesmo assim leva o PDF.
    [$free] = contaComColaborador(['painel' => true], 'free');
    $this->actingAs($free)->get('/app/perfil/equipe/atividade/exportar/csv')->assertForbidden();
    $this->actingAs($free)->get('/app/perfil/equipe/atividade/exportar/xlsx')->assertForbidden();
    $this->actingAs($free)->get('/app/perfil/equipe/atividade/exportar/pdf')->assertOk();
});

it('id de fora da conta no filtro não vira nome no arquivo exportado', function () {
    // As linhas já eram escopadas por conta (o arquivo saía vazio), mas o `membro` da query
    // string era resolvido em `users` solto: o nome do estranho ia para o filename e para o
    // cabeçalho do relatório, virando um oráculo de "que nome tem o usuário 731?".
    [$owner] = contaComColaborador();
    [, $estranho] = contaComColaborador();

    $resposta = $this->actingAs($owner)
        ->get('/app/perfil/equipe/atividade/exportar/csv?janela=30&membro='.$estranho->id);

    $resposta->assertOk();

    expect($resposta->headers->get('Content-Disposition'))
        ->not->toContain(Illuminate\Support\Str::slug($estranho->name))
        ->and($resposta->streamedContent())->not->toContain($estranho->email);
});

it('id de fora da conta no filtro da tela cai para toda a equipe', function () {
    [$owner, $colaborador] = contaComColaborador();
    [, $estranho] = contaComColaborador();

    $this->actingAs($colaborador)->get('/app/dashboard');

    // Não é 404: 404 confirmaria quais ids existem, que é metade da mesma resposta.
    $this->actingAs($owner)
        ->get('/app/perfil/equipe/atividade?membro='.$estranho->id)
        ->assertOk()
        ->assertSee('Toda a equipe');
});
