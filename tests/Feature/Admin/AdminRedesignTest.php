<?php

use App\Models\AdminPendencia;
use App\Models\CertidaoEmailQuarentena;
use App\Models\ConsultaPendencia;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Admin\ConsoleContas;
use App\Services\Admin\ConsoleOperacao;
use App\Support\Admin\MenuAdmin;
use App\Support\NavegacaoComunicacao;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
});

it('ordena as sete abas e mantém a comunicação de acordo com o perfil', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $marketing = User::factory()->create(['perfil' => 'marketing']);
    $this->actingAs($admin);
    expect(array_column(MenuAdmin::itens('hoje'), 'chave'))->toBe(['hoje', 'clientes', 'consultas', 'dinheiro', 'fontes', 'ofertas', 'sistema']);
    expect(array_keys(NavegacaoComunicacao::itens($admin)))->toContain('novidades');
    expect(array_keys(NavegacaoComunicacao::itens($marketing)))->toBe(['whatsapp', 'clientes', 'funil', 'materiais']);
    App\Models\WhatsappAgente::create(['user_id' => $marketing->id, 'ativo' => false]);
    expect(array_keys(NavegacaoComunicacao::itens($marketing)))->toBe(['clientes', 'funil', 'materiais']);
    expect(NavegacaoComunicacao::itens($marketing)['clientes'][1])->toBe('/app/marketing');
    $this->get('/app/admin/pendencias-fontes')->assertRedirect(route('app.admin.index', ['fila' => 'pendencias-fontes', 'detalhes' => 1]));
    $this->get('/app/admin/provedores')->assertRedirect(route('app.admin.dinheiro', ['gaveta' => 'custos']));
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
    $this->actingAs($admin)->get('/app/admin/usuarios?q=Aurora')->assertRedirect(route('app.admin.clientes', ['q' => 'Aurora']));
    $this->get('/app/admin/clientes?q=Aurora')->assertRedirect(route('app.admin.cliente', $owner));
    $context = app(ConsoleContas::class)->conta($membership->account_id);
    expect($context['pessoas'])->toHaveCount(2)->and((float) $context['saldo'])->toBe(420.0);
    $pessoa = app(ConsoleContas::class)->pessoa($member->id);
    expect($pessoa['vinculo']->account_id)->toBe($membership->account_id)->and($pessoa)->not->toHaveKey('saldo');
    $this->get('/app/admin/contexto/conta/'.$membership->account_id)->assertRedirect(route('app.admin.cliente', $owner));
    $this->get('/app/admin/usuarios?aba=pessoas&pessoa='.$member->id)->assertRedirect(route('app.admin.cliente', $member));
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
    $this->actingAs($admin)->get('/app/admin/usuarios?aba=pessoas')->assertRedirect(route('app.admin.clientes'));
    $this->get(route('app.admin.clientes'))->assertOk()->assertSee('conta interna')->assertDontSee('888,00');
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
