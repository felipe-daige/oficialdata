<?php

use App\Models\AdminPendencia;
use App\Models\CertidaoEmailQuarentena;
use App\Models\ConsultaPendencia;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Admin\ConsoleContas;
use App\Services\Admin\ConsoleOperacao;
use App\Support\AdminNav;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
});

it('oferece onze grupos em ordem e mantém cada folha com gate próprio', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $marketing = User::factory()->create(['perfil' => 'marketing']);
    // Analytics executivo (26/11/2026) logo depois da Visão; Assistente (Clara) antes de Sistema.
    expect(array_keys(AdminNav::gruposPara($admin)))->toBe(['visao', 'analytics', 'usuarios', 'trilha-consultas', 'operacao', 'comercial', 'fontes', 'sessoes', 'mensageria', 'assistente', 'sistema']);
    expect(array_keys(AdminNav::gruposPara($marketing)))->toBe(['mensageria']);
    expect(array_keys(AdminNav::gruposPara($marketing)['mensageria']['filhos']))->toBe(['mensageria', 'marketing', 'funil', 'materiais']);
    App\Models\WhatsappAgente::create(['user_id' => $marketing->id, 'ativo' => false]);
    expect(array_keys(AdminNav::gruposPara($marketing)['mensageria']['filhos']))->toBe(['marketing', 'funil', 'materiais']);
    expect(AdminNav::gruposPara($marketing)['mensageria']['href'])->toBe('/app/marketing');
    expect(AdminNav::grupoDoCaminho('/app/admin/pendencias-fontes'))->toBe('operacao')
        ->and(AdminNav::grupoDoCaminho('/app/admin/provedores'))->toBe('fontes');
});

it('novos endpoints recusam usuário comum, marketing e visitante', function () {
    foreach (['/app/admin/operacao', '/app/admin/sistema', '/app/admin/busca?q=teste', '/app/admin/contexto/conta/1'] as $path) {
        $this->get($path)->assertRedirect('/login');
    }
    foreach (['cliente', 'marketing'] as $perfil) {
        $this->actingAs(User::factory()->create(['perfil' => $perfil]));
        foreach (['/app/admin/operacao', '/app/admin/sistema', '/app/admin/busca?q=teste', '/app/admin/contexto/conta/1'] as $path) {
            $this->get($path)->assertForbidden();
        }
    }
});

it('lista uma conta por titular e contexto distingue saldo e pessoa', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $owner = User::factory()->create(['name' => 'Aurora', 'credits' => 420]);
    $membership = app(AccountService::class)->ensureForOwner($owner);
    $member = User::factory()->create(['name' => 'Membro', 'credits' => 0]);
    $membership->account->members()->create(['user_id' => $member->id, 'papel' => 'operador']);
    $this->actingAs($admin)->get('/app/admin/usuarios?q=Aurora')->assertOk()->assertSee(\App\Support\Dinheiro::brl(420))->assertSee('Contas e pessoas');
    $context = app(ConsoleContas::class)->conta($membership->account_id);
    expect($context['pessoas'])->toHaveCount(2)->and((float) $context['saldo'])->toBe(420.0);
    $pessoa = app(ConsoleContas::class)->pessoa($member->id);
    expect($pessoa['vinculo']->account_id)->toBe($membership->account_id)->and($pessoa)->not->toHaveKey('saldo');
    $this->get('/app/admin/contexto/conta/'.$membership->account_id)->assertOk()->assertDontSee('<html', false)->assertSee('Ver trilha da conta');
    $this->get('/app/admin/usuarios?aba=pessoas&pessoa='.$member->id)->assertOk()->assertSee('Ver trilha da pessoa');
});

it('opera união global antes da paginação e IDs iguais não colidem', function () {
    $owner = User::factory()->create();
    $consulta = ConsultaPendencia::create(['user_id' => $owner->id, 'fonte' => 'cnd_federal', 'status' => 'aguardando', 'valor_retido' => 6]);
    $doc = CertidaoEmailQuarentena::create(['message_id' => 'm1', 'remetente' => 'sistema@cjf.jus.br', 'assunto' => 'Sintético', 'motivo' => 'sem_match', 'anexo_path' => 'fake.pdf', 'recebido_em' => now()]);
    AdminPendencia::create(['titulo' => 'Tarefa sintética', 'status' => 'em_revisao']);
    $service = app(ConsoleOperacao::class);
    expect($service->contagens())->toMatchArray(['consulta' => 1, 'documento' => 1, 'tarefa' => 1]);
    foreach (['consulta' => $consulta->id, 'documento' => $doc->id] as $type => $id) {
        $panel = $service->painel(['item' => $type.':'.$id]);
        expect($panel['selecionado']->tipo)->toBe($type)->and((int) $panel['selecionado']->id)->toBe($id);
    }
    expect($service->painel(['fila' => 'consulta'])['itens']->total())->toBe(1);
    Http::assertNothingSent();
});

it('omite caixas antigos de assentos e identifica saldo interno sem valor fictício', function () {
    $admin = User::factory()->create(['is_admin' => true, 'credits' => 9999]);
    $adminAccount = app(AccountService::class)->ensureForOwner($admin)->account;
    $owner = User::factory()->create(['name' => 'Responsável atual']);
    $account = app(AccountService::class)->ensureForOwner($owner)->account;
    $member = User::factory()->create(['name' => 'Assento legado único', 'credits' => 888]);
    $membership = app(AccountService::class)->ensureForOwner($member);
    $membership->update(['account_id' => $account->id, 'papel' => 'operador']);
    $legada = \App\Models\Account::where('owner_user_id', $member->id)->value('id');
    $console = app(ConsoleContas::class);
    // A busca também casa quem está na equipe: o nome do membro traz a conta da equipe, e só ela.
    // A conta pessoal legada dele (o caixa antigo do assento) continua fora da lista.
    $achadas = $console->lista(['q' => 'Assento legado único']);
    expect($legada)->not->toBeNull()
        ->and($achadas->total())->toBe(1)
        ->and($achadas->pluck('id')->all())->toBe([$account->id])
        ->and($achadas->pluck('id')->all())->not->toContain($legada)
        ->and($console->resumo()['contas'])->toBe(2)
        ->and($console->conta($adminAccount->id)['saldo'])->toBeNull();
    $this->actingAs($admin)->get('/app/admin/usuarios?aba=pessoas')
        ->assertOk()->assertSee('Compartilhado com a conta')->assertSee('Conta interna');
});

it('mostra na lista de pessoas o caixa do responsável em vez do saldo legado do membro', function () {
    $admin = User::factory()->create(['is_admin' => true, 'credits' => 9999]);
    $owner = User::factory()->create(['credits' => 123.45]);
    $account = app(AccountService::class)->ensureForOwner($owner)->account;
    $member = User::factory()->create(['credits' => 888]);
    $account->members()->create(['user_id' => $member->id, 'papel' => 'operador']);
    $internal = User::factory()->create(['credits' => 777]);
    $adminAccount = app(AccountService::class)->ensureForOwner($admin)->account;
    $adminAccount->members()->create(['user_id' => $internal->id, 'papel' => 'operador']);

    $html = $this->actingAs($admin)->get('/app/admin/usuarios?aba=pessoas')->assertOk()->getContent();
    $dom = new DOMDocument;
    @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);
    $xpath = new DOMXPath($dom);
    foreach ([$owner, $member, $internal] as $person) {
        $cell = $xpath->query('//tr[td/a[@data-ac-select="pessoa" and @data-id="'.$person->id.'"]]/td[@data-label="Saldo"]')->item(0);
        expect($cell)->not->toBeNull();
        expect(trim($cell->textContent))->toContain($person->id === $internal->id ? 'Conta interna' : '123,45')
            ->not->toContain('888,00')->not->toContain('777,00')->not->toContain('9.999,00');
    }
});

it('mostra na lista de pessoas o telefone e se a pessoa ou o responsável está bloqueado', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $owner = User::factory()->create(['telefone' => '67981625058', 'bloqueado_em' => '2026-10-20 15:00:00']);
    $account = app(AccountService::class)->ensureForOwner($owner)->account;
    $member = User::factory()->create(['telefone' => '']);
    $account->members()->create(['user_id' => $member->id, 'papel' => 'operador']);
    $livre = User::factory()->create(['telefone' => '(11) 3333-4444']);

    $html = $this->actingAs($admin)->get('/app/admin/usuarios?aba=pessoas')->assertOk()->getContent();
    $dom = new DOMDocument;
    @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);
    $xpath = new DOMXPath($dom);
    $celula = fn (User $u) => trim($xpath->query('//td[a[@data-ac-select="pessoa" and @data-id="'.$u->id.'"]]')->item(0)?->textContent ?? '');

    expect($celula($owner))->toContain('(67) 98162-5058')->toContain('Bloqueada desde 20/10/2026')
        ->and($celula($member))->toContain('Sem telefone')->toContain('Ativa')->toContain('Responsável da conta bloqueado')
        ->and($celula($livre))->toContain('(11) 3333-4444')->toContain('Ativa')->not->toContain('bloquead');
    expect($xpath->query('//select[@name="status"]/option[@value="ativa"]')->length)->toBe(1);
});

it('busca JSON tem resultados limitados, links precisos e não chama a origem', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $owner = User::factory()->create(['name' => 'Aurora']);
    app(AccountService::class)->ensureForOwner($owner);
    $response = $this->actingAs($admin)->getJson('/app/admin/busca?q=Aurora')->assertOk();
    expect(collect($response->json('resultados'))->pluck('grupo')->all())->toContain('Contas', 'Pessoas');
    $this->getJson('/app/admin/busca?q='.str_repeat('a', 121))->assertUnprocessable();
    Http::assertNothingSent();
});
