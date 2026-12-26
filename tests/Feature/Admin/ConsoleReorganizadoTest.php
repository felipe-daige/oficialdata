<?php

use App\Models\AdminPendencia;
use App\Models\FontePreco;
use App\Models\IntegracaoStatus;
use App\Models\User;
use App\Services\Admin\ComercialParametroService;
use App\Services\Admin\FilaOperacionalService;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\actingAs;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

function adminConsole(): User
{
    return User::factory()->create(['is_admin' => true]);
}

function fonteMonitorada(string $chave, string $status = IntegracaoStatus::STATUS_OPERACIONAL): IntegracaoStatus
{
    return IntegracaoStatus::create([
        'chave' => $chave,
        'nome' => 'Fonte '.$chave,
        'grupo' => IntegracaoStatus::GRUPO_CONSULTAS,
        'familia' => 'federais',
        'ordem' => 1,
        'status' => $status,
        'origem' => IntegracaoStatus::ORIGEM_AUTO,
    ]);
}

// ── Navegação ────────────────────────────────────────────────────────────────────────────────

it('a navegação tem sete grupos e mostra a subaba só do grupo ativo', function () {
    $html = actingAs(adminConsole())->get(route('app.admin.fontes.index'))->assertOk()->getContent();

    foreach (['Central', 'Contas e pessoas', 'Fontes e provedores', 'Comercial', 'Operação', 'Comunicação', 'Sistema'] as $grupo) {
        expect($html)->toContain($grupo);
    }

    // Só o grupo ATIVO abre a segunda faixa. É isso que tira as 13 abas da cara do operador sem
    // esconder rota nenhuma. A asserção mira o `aria-label` da faixa: os rótulos das telas também
    // aparecem no PaletteRegistry (Ctrl+K), que está em toda página autenticada.
    expect($html)->toContain('aria-label="Telas de Fontes e provedores"')
        ->and($html)->not->toContain('aria-label="Telas de Operação"');
});

it('a subaba de Operação aparece dentro de Operação', function () {
    $html = actingAs(adminConsole())->get('/app/admin/pendencias')->assertOk()->getContent();

    expect($html)->toContain('aria-label="Telas de Operação"')
        ->toContain('/app/admin/movimentacao-rotulos')
        ->toContain('/app/admin/certidoes-quarentena')
        ->and($html)->not->toContain('aria-label="Telas de Fontes"');
});

// ── Fontes: as duas telas viraram uma ────────────────────────────────────────────────────────

it('/app/admin/integracoes redireciona para o console unificado', function () {
    actingAs(adminConsole())->get('/app/admin/integracoes')
        ->assertRedirect(route('app.admin.fontes.index'));
});

it('a linha da fonte traz os dois eixos: preço/publicação e saúde/procedência', function () {
    fonteMonitorada('cnd_federal', IntegracaoStatus::STATUS_FORA);

    $html = actingAs(adminConsole())->get('/app/admin/fontes/cnd_federal/edicao')->assertOk()->getContent();

    expect($html)->toContain('CND Federal')      // comercial
        ->toContain('Aparece no catálogo do usuário')
        ->toContain('Controle automático')       // operacional
        ->toContain('Limiares desta fonte');
});

it('um POST por fonte grava preço, publicação e status de uma vez', function () {
    $integracao = fonteMonitorada('cnd_federal');

    actingAs(adminConsole())->post('/app/admin/fontes/cnd_federal', [
        'preco' => '2.50',
        'ativo' => '1',
        'status' => IntegracaoStatus::STATUS_MANUTENCAO,
        'mensagem' => 'Origem em manutenção programada.',
        'previsao_disponibilidade_em' => '2026-09-15',
    ])->assertRedirect(route('app.admin.fontes.index'));

    $preco = FontePreco::firstWhere('chave', 'cnd_federal');

    expect((float) $preco->preco)->toBe(2.50)
        ->and($preco->ativo)->toBeTrue()
        ->and($integracao->refresh()->status)->toBe(IntegracaoStatus::STATUS_MANUTENCAO)
        ->and($integracao->previsao_disponibilidade_em->format('Y-m-d'))->toBe('2026-09-15')
        // Escrita do console é decisão HUMANA: é o que impede o breaker de reabrir sozinho.
        ->and($integracao->origem)->toBe(IntegracaoStatus::ORIGEM_MANUAL);
});

it('prazo de fonte futura materializa só a linha administrativa sem liberar execução', function () {
    config()->set('advocacia.grupos.status_teste', [
        'label' => 'Fontes futuras',
        'fontes' => ['fonte_futura_admin'],
    ]);
    config()->set('advocacia.catalogo_fontes.fonte_futura_admin', ['tipos_pessoa' => ['PJ']]);
    config()->set('consultas.fonte_nome.fonte_futura_admin', 'Fonte futura admin');

    expect(app(\App\Services\Consultas\FonteRegistry::class)->get('fonte_futura_admin'))->toBeNull();

    actingAs(adminConsole())->post('/app/admin/fontes/fonte_futura_admin', [
        'ativo' => '1',
        'previsao_disponibilidade_em' => '2026-10-20',
    ])->assertRedirect(route('app.admin.fontes.index'));

    $linha = IntegracaoStatus::where('chave', 'fonte_futura_admin')->first();
    expect($linha)->not->toBeNull()
        ->and($linha->previsao_disponibilidade_em->format('Y-m-d'))->toBe('2026-10-20')
        ->and(app(\App\Services\Consultas\FonteRegistry::class)->get('fonte_futura_admin'))->toBeNull();
});

it('devolver ao automático é um segundo submit do mesmo form e não mexe no preço', function () {
    $integracao = fonteMonitorada('cnd_federal', IntegracaoStatus::STATUS_FORA);
    $integracao->update(['origem' => IntegracaoStatus::ORIGEM_MANUAL]);
    FontePreco::create(['chave' => 'cnd_federal', 'preco' => 3.00, 'ativo' => false]);

    actingAs(adminConsole())->post('/app/admin/fontes/cnd_federal', [
        'acao' => 'automatizar',
        // O form carrega os campos comerciais junto; a ação de saúde não pode consumi-los.
        'preco' => '9.99',
        'ativo' => '1',
    ])->assertRedirect(route('app.admin.fontes.index'));

    $preco = FontePreco::firstWhere('chave', 'cnd_federal');

    expect($integracao->refresh()->status)->toBe(IntegracaoStatus::STATUS_OPERACIONAL)
        ->and($integracao->origem)->toBe(IntegracaoStatus::ORIGEM_AUTO)
        ->and((float) $preco->preco)->toBe(3.00)
        ->and($preco->ativo)->toBeFalse();
});

it('chave que não é fonte nem integração devolve 404', function () {
    actingAs(adminConsole())->post('/app/admin/fontes/nao_existe', ['preco' => '1.00'])
        ->assertNotFound();
});

// ── Fila operacional ─────────────────────────────────────────────────────────────────────────

it('a fila zerada continua listada e nenhuma fica bloqueante', function () {
    $filas = app(FilaOperacionalService::class)->filas();

    expect($filas)->toHaveCount(6)
        ->and(collect($filas)->sum('quantidade'))->toBe(0)
        ->and(app(FilaOperacionalService::class)->bloqueantesAbertas())->toBe(0);
});

it('rótulo a classificar conta mas NÃO bloqueia (fail-open já notifica)', function () {
    \App\Models\MovimentacaoRotulo::create([
        'rotulo' => 'ato inedito qualquer',
        'tier' => \App\Models\ProcessoMovimentacao::TIER_RELEVANTE,
        'origem' => 'desconhecido',
        'visto_count' => 1,
    ]);

    $fila = collect(app(FilaOperacionalService::class)->filas())->firstWhere('chave', 'movimentacao-rotulos');

    expect($fila['quantidade'])->toBe(1)
        ->and($fila['bloqueante'])->toBeFalse()
        ->and(app(FilaOperacionalService::class)->bloqueantesAbertas())->toBe(0);
});

it('integração degradada conta sem bloquear; fora do ar bloqueia', function () {
    fonteMonitorada('cnd_federal', IntegracaoStatus::STATUS_DEGRADADO);

    $fila = fn () => collect(app(FilaOperacionalService::class)->filas())->firstWhere('chave', 'fontes');

    // `degradado` (instável) segue vendendo com aviso — contar como bloqueio seria alarme falso.
    expect($fila()['quantidade'])->toBe(1)->and($fila()['bloqueante'])->toBeFalse();

    IntegracaoStatus::where('chave', 'cnd_federal')->update(['status' => IntegracaoStatus::STATUS_FORA]);

    expect($fila()['bloqueante'])->toBeTrue();
});

it('a Visão Geral lista a fila inteira, inclusive as zeradas', function () {
    AdminPendencia::create([
        'titulo' => 'Renovar certificado',
        'prazo_em' => now()->subDay(),
        'criado_por' => adminConsole()->id,
    ]);

    $html = actingAs(adminConsole())->get('/app/admin/central')->assertOk()->getContent();

    expect($html)->toContain('Precisa de você agora')
        ->toContain('Consultas penduradas')
        ->toContain('Pendências vencidas')
        ->toContain('Rótulos processuais a classificar')
        ->toContain('Certidões por e-mail a revisar');
});

// ── Comercial: overrides órfãos ──────────────────────────────────────────────────────────────

it('override cuja chave saiu do código aparece como órfão e pode ser removido', function () {
    DB::table('comercial_parametros')->insert([
        'chave' => 'ledger_unidade', 'valor' => 'reais', 'created_at' => now(), 'updated_at' => now(),
    ]);

    expect(app(ComercialParametroService::class)->orfaos())->toHaveKey('ledger_unidade');

    $html = actingAs(adminConsole())->get('/app/admin/comercial')->assertOk()->getContent();
    expect($html)->toContain('Overrides órfãos')->toContain('ledger_unidade');

    actingAs(adminConsole())->post('/app/admin/comercial/orfaos/ledger_unidade')->assertRedirect();

    expect(DB::table('comercial_parametros')->where('chave', 'ledger_unidade')->exists())->toBeFalse();
});

it('parâmetro ativo não pode ser removido pela rota de órfãos', function () {
    actingAs(adminConsole())->post('/app/admin/comercial/orfaos/minimum_deposit')->assertNotFound();
});

// ── Painel de edição sob demanda ─────────────────────────────────────────────────────────────

it('fonte saudável não traz o form no índice: ele vem de /edicao ao abrir a linha', function () {
    fonteMonitorada('cnd_federal');

    $html = actingAs(adminConsole())->get(route('app.admin.fontes.index'))->assertOk()->getContent();

    // A linha existe e aponta para o painel; o form de salvar dela não está no HTML.
    expect($html)->toContain('data-fonte="cnd_federal"')
        ->toContain('/app/admin/fontes/cnd_federal/edicao')
        ->and($html)->not->toContain('action="'.route('app.admin.fontes.salvar', 'cnd_federal').'"');

    $painel = actingAs(adminConsole())->get('/app/admin/fontes/cnd_federal/edicao')->assertOk()->getContent();

    expect($painel)->toContain('action="'.route('app.admin.fontes.salvar', 'cnd_federal').'"')
        ->toContain('Limiares desta fonte')
        ->and($painel)->not->toContain('<!DOCTYPE html>');
});

it('fonte com problema abre o mesmo formulário no contexto selecionado', function () {
    fonteMonitorada('cnd_federal', IntegracaoStatus::STATUS_FORA);

    $html = actingAs(adminConsole())->get('/app/admin/fontes/cnd_federal/edicao')->assertOk()->getContent();

    expect($html)->toContain('action="'.route('app.admin.fontes.salvar', 'cnd_federal').'"');
});

it('painel de edição: 404 para chave desconhecida e 403 para não-admin', function () {
    actingAs(adminConsole())->get('/app/admin/fontes/nao_existe/edicao')->assertNotFound();

    actingAs(User::factory()->create(['is_admin' => false]))
        ->get('/app/admin/fontes/cnd_federal/edicao')->assertForbidden();
});

// ── Pausa por env: overlay em memória, nunca editável ─────────────────────────────────────────

it('fonte pausada por env não expõe controle de saúde e explica de onde vem a pausa', function () {
    fonteMonitorada('cnd_federal');
    config()->set('consultas.fontes_pausadas', ['cnd_federal']);

    $html = actingAs(adminConsole())->get('/app/admin/fontes/cnd_federal/edicao')->assertOk()->getContent();

    expect($html)->toContain('CONSULTAS_FONTES_PAUSADAS')
        ->toContain('Disponibilidade: definida pelo ambiente')
        // Oferecer o botão prometia uma ação que o servidor recusa.
        ->and($html)->not->toContain('Devolver ao controle automático');
});

it('salvar em fonte pausada por env NÃO congela a pausa como decisão manual', function () {
    $integracao = fonteMonitorada('cnd_federal'); // no banco: operacional
    config()->set('consultas.fontes_pausadas', ['cnd_federal']);

    // O form da tela mostrava o status do OVERLAY; salvar gravava `fora` com origem manual — e
    // linha fechada à mão nunca é reaberta pelo automático, então a fonte morreria mesmo depois de
    // sair do `.env`. O preço, esse sim, tem de continuar salvando.
    actingAs(adminConsole())->post('/app/admin/fontes/cnd_federal', [
        'preco' => '4.00',
        'ativo' => '1',
        'status' => IntegracaoStatus::STATUS_FORA,
        'mensagem' => 'não deveria gravar',
    ])->assertRedirect(route('app.admin.fontes.index'));

    expect($integracao->refresh()->status)->toBe(IntegracaoStatus::STATUS_OPERACIONAL)
        ->and($integracao->origem)->toBe(IntegracaoStatus::ORIGEM_AUTO)
        ->and($integracao->mensagem)->toBeNull()
        ->and((float) FontePreco::firstWhere('chave', 'cnd_federal')->preco)->toBe(4.00);
});

it('devolver ao automático em fonte pausada por env é recusado com explicação', function () {
    $integracao = fonteMonitorada('cnd_federal', IntegracaoStatus::STATUS_FORA);
    config()->set('consultas.fontes_pausadas', ['cnd_federal']);

    actingAs(adminConsole())->post('/app/admin/fontes/cnd_federal', ['acao' => 'automatizar'])
        ->assertSessionHasErrors('status');

    expect($integracao->refresh()->status)->toBe(IntegracaoStatus::STATUS_FORA);
});
