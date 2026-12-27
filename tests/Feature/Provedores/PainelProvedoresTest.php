<?php

use App\Models\ProvedorCusto;
use App\Models\ProvedorSaldo;
use App\Models\User;
use App\Notifications\SaldoProvedorBaixoAdmin;
use App\Services\Accounts\AccountService;
use App\Services\Provedores\MargemFonteService;
use App\Services\Provedores\SaldoProvedorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

// O painel lê o faturamento da Sollos (pós-pago); sem token o teste não sai para a rede.
beforeEach(fn () => config()->set('consultas.providers.sollos.token', ''));

function admin(): User
{
    $u = User::factory()->create(['is_admin' => true]);
    app(AccountService::class)->ensureForOwner($u);

    return $u;
}

it('só admin abre o painel', function () {
    $comum = User::factory()->create(['is_admin' => false]);
    app(AccountService::class)->ensureForOwner($comum);

    $this->actingAs($comum)->get('/app/admin/provedores')->assertForbidden();
    $this->actingAs(admin())->get(route('app.admin.dinheiro', ['gaveta' => 'custos']))->assertOk();
});

it('mostra saldo estimado e o quanto ele é velho', function () {
    $a = admin();

    app(SaldoProvedorService::class)->registrarMarco('infosimples', 122.52, ProvedorSaldo::TIPO_CONFERENCIA);
    ProvedorCusto::create([
        'provedor' => 'infosimples', 'slug' => 'x/y', 'custo_reais' => 2.52, 'billable' => true, 'created_at' => now(),
    ]);

    $this->actingAs($a)->get(route('app.admin.dinheiro', ['gaveta' => 'custos']))
        ->assertOk()
        ->assertSee('120,00')      // 122,52 − 2,52
        ->assertSee('estimado');   // o número nunca se apresenta como leitura
});

it('registra um marco pela tela e avisa quando diverge', function () {
    $a = admin();

    app(SaldoProvedorService::class)->registrarMarco('infosimples', 100.00, ProvedorSaldo::TIPO_CONFERENCIA);
    ProvedorCusto::create([
        'provedor' => 'infosimples', 'slug' => 'x/y', 'custo_reais' => 10.00, 'billable' => true, 'created_at' => now(),
    ]);

    // Estimávamos 90; o painel do provedor mostra 82.
    $r = $this->actingAs($a)->post('/app/admin/provedores/saldo', [
        'provedor' => 'infosimples', 'saldo_reais' => 82.00, 'tipo' => 'conferencia',
    ]);

    $r->assertRedirect();
    expect(session('status'))->toContain('Divergência');

    expect((float) ProvedorSaldo::latest('id')->first()->divergencia_reais)->toBe(-8.0);
});

it('calcula margem por fonte com atribuição exata em lote de fonte única', function () {
    $de = now()->subDays(2);

    DB::table('consulta_lotes')->insert([
        'user_id' => admin()->id,
        'creditos_cobrados' => 27.04,
        'fontes_selecionadas' => json_encode(['pesquisa_previa_bens']),
        'total_participantes' => 1,   // NOT NULL sem default no schema
        'created_at' => now(), 'updated_at' => now(),
    ]);

    ProvedorCusto::create([
        'provedor' => 'ridigital', 'slug' => 'registradores/x', 'fonte_chave' => 'pesquisa_previa_bens',
        'custo_reais' => 16.90, 'billable' => true, 'created_at' => now(),
    ]);

    $linhas = app(MargemFonteService::class)->porFonte($de, now()->addDay());
    $linha = collect($linhas)->firstWhere('fonte', 'pesquisa_previa_bens');

    expect($linha['receita'])->toBe(27.04)
        ->and($linha['custo'])->toBe(16.9)
        ->and($linha['margem'])->toBe(10.14)
        ->and($linha['custo_medido'])->toBeTrue()
        ->and($linha['lotes_rateados'])->toBe(0);   // fonte única: nada rateado
});

it('não chama de lucro a receita cujo custo nunca foi medido', function () {
    // 🔴 Venda anterior ao ledger: receita conhecida, custo ausente. Publicar "margem de 100%"
    // faria alguém fixar preço achando que a fonte é lucro puro.
    DB::table('consulta_lotes')->insert([
        'user_id' => admin()->id,
        'creditos_cobrados' => 43.00,
        'fontes_selecionadas' => json_encode(['registradores_matricula']),
        'total_participantes' => 1,
        'created_at' => now(), 'updated_at' => now(),
    ]);

    $linha = collect(app(MargemFonteService::class)->porFonte(now()->subDay(), now()->addDay()))
        ->firstWhere('fonte', 'registradores_matricula');

    expect($linha['receita'])->toBe(43.0)
        ->and($linha['custo_medido'])->toBeFalse()
        ->and($linha['margem'])->toBeNull()
        ->and($linha['margem_pct'])->toBeNull();
});

it('põe a fonte sem custo medido no fim da lista, atrás do prejuízo real', function () {
    DB::table('consulta_lotes')->insert([
        'user_id' => admin()->id,
        'creditos_cobrados' => 43.00,
        'fontes_selecionadas' => json_encode(['registradores_matricula']),
        'total_participantes' => 1,
        'created_at' => now(), 'updated_at' => now(),
    ]);

    ProvedorCusto::create([
        'provedor' => 'infosimples', 'slug' => 'x/y', 'fonte_chave' => 'processos_tj',
        'custo_reais' => 5.00, 'billable' => true, 'created_at' => now(),
    ]);

    $linhas = app(MargemFonteService::class)->porFonte(now()->subDay(), now()->addDay());

    // O prejuízo medido lidera; a ausência de informação vai para o fim.
    expect($linhas[0]['fonte'])->toBe('processos_tj')
        ->and(end($linhas)['fonte'])->toBe('registradores_matricula');
});

it('mostra a fonte que custou e não rendeu — o achado que mais importa', function () {
    // Varredura de monitoramento gasta sem lote de venda: some num INNER JOIN, aparece aqui.
    ProvedorCusto::create([
        'provedor' => 'infosimples', 'slug' => 'tribunal/x', 'fonte_chave' => 'processos_tj',
        'custo_reais' => 5.00, 'billable' => true, 'created_at' => now(),
    ]);

    $linhas = app(MargemFonteService::class)->porFonte(now()->subDay(), now()->addDay());
    $linha = collect($linhas)->firstWhere('fonte', 'processos_tj');

    expect($linha['custo'])->toBe(5.0)
        ->and($linha['receita'])->toBe(0.0)
        ->and($linha['margem'])->toBe(-5.0)
        // Pior margem primeiro: prejuízo é o que a tela existe para achar.
        ->and($linhas[0]['fonte'])->toBe('processos_tj');
});

it('avisa os admins quando o saldo cruza o limiar, uma vez a cada 12h', function () {
    Notification::fake();
    config()->set('provedores.limiar_alerta.infosimples', 30);
    admin();

    app(SaldoProvedorService::class)->registrarMarco('infosimples', 25.00, ProvedorSaldo::TIPO_CONFERENCIA);

    $this->artisan('provedores:verificar-saldo')->assertSuccessful();
    Notification::assertSentTimes(SaldoProvedorBaixoAdmin::class, 1);

    // Segunda rodada dentro da janela não repete — alerta que toca sempre deixa de ser lido.
    $this->artisan('provedores:verificar-saldo')->assertSuccessful();
    Notification::assertSentTimes(SaldoProvedorBaixoAdmin::class, 1);
});

it('não avisa quando o saldo é desconhecido', function () {
    Notification::fake();
    admin();

    $this->artisan('provedores:verificar-saldo')->assertSuccessful();

    Notification::assertNothingSent();
});

it('volta a avisar depois que o saldo se recupera e cai de novo', function () {
    Notification::fake();
    config()->set('provedores.limiar_alerta.infosimples', 30);
    admin();

    app(SaldoProvedorService::class)->registrarMarco('infosimples', 25.00, ProvedorSaldo::TIPO_CONFERENCIA);
    $this->artisan('provedores:verificar-saldo');

    // Recarreguei: a trava tem de ser liberada, senão a próxima queda ficaria muda.
    app(SaldoProvedorService::class)->registrarMarco('infosimples', 200.00, ProvedorSaldo::TIPO_RECARGA);
    $this->artisan('provedores:verificar-saldo');

    app(SaldoProvedorService::class)->registrarMarco('infosimples', 10.00, ProvedorSaldo::TIPO_CONFERENCIA);
    $this->artisan('provedores:verificar-saldo');

    Notification::assertSentTimes(SaldoProvedorBaixoAdmin::class, 2);
});

it('mostra por onde a CEAT de cada TRT sai (caminho próprio × revenda)', function () {
    $this->actingAs(admin())->get(route('app.admin.dinheiro', ['gaveta' => 'custos']))
        ->assertOk()
        ->assertSee('Caminhos da CEAT por tribunal')
        ->assertSee('TRT22')
        ->assertSee('Não emite');
});

it('permite registrar um custo manual no ledger e abate do saldo estimado', function () {
    $a = admin();

    app(SaldoProvedorService::class)->registrarMarco('infosimples', 100.00, ProvedorSaldo::TIPO_CONFERENCIA);

    $r = $this->actingAs($a)->post('/app/admin/provedores/custo', [
        'provedor' => 'infosimples',
        'custo_reais' => 25.50,
        'descricao' => 'Consumo avulso no portal',
        // O dia do formulário é o de São Paulo (a validação também): em UTC, das 21h à meia-noite,
        // "hoje" já seria amanhã e a data cairia no futuro.
        'data' => now('America/Sao_Paulo')->toDateString(),
    ]);

    $r->assertRedirect();
    expect(session('status'))->toContain('Custo manual de R$ 25,50 registrado para InfoSimples.');

    $custo = ProvedorCusto::latest('id')->first();
    expect($custo)->not->toBeNull()
        ->and($custo->provedor)->toBe('infosimples')
        ->and((float) $custo->custo_reais)->toBe(25.50)
        ->and($custo->origem)->toBe('manual')
        ->and($custo->account_id)->toBeNull()
        ->and($custo->slug)->toBe('manual: Consumo avulso no portal');

    $this->assertDatabaseHas('admin_action_logs', [
        'admin_user_id' => $a->id, 'acao' => 'provedor_custo_manual',
    ]);

    // Abate da estimativa do provedor (100.00 - 25.50 = 74.50)
    $situacao = app(SaldoProvedorService::class)->situacao('infosimples');
    expect((float) $situacao['saldo'])->toBe(74.50);
});

it('valida campos obrigatórios no registro de custo manual', function () {
    $a = admin();

    $this->actingAs($a)->post('/app/admin/provedores/custo', [
        'provedor' => '',
        'custo_reais' => -5,
        'descricao' => '',
        'data' => now()->addDay()->toDateString(), // data no futuro
    ])->assertSessionHasErrors(['provedor', 'custo_reais', 'descricao', 'data']);
});

it('exibe tabela de quanto já foi gasto por provedor e extrato recente', function () {
    $a = admin();

    ProvedorCusto::create([
        'provedor' => 'ridigital',
        'slug' => 'emolumento/certidao',
        'custo_reais' => 34.37,
        'billable' => true,
        'created_at' => now(),
    ]);

    ProvedorCusto::create([
        'provedor' => 'iproyal_residencial',
        'slug' => 'manual: Compra 5 GB',
        'custo_reais' => 45.00,
        'billable' => true,
        'origem' => 'manual',
        'created_at' => now(),
    ]);

    $this->actingAs($a)->get(route('app.admin.dinheiro', ['gaveta' => 'custos']))
        ->assertOk()
        ->assertSee('Gastos por provedor')
        ->assertSee('RI Digital (ONR)')
        ->assertSee('34,37')
        ->assertSee('IPRoyal residencial (Proxy BR)')
        ->assertSee('45,00')
        ->assertSee('Últimos custos')
        ->assertSee('Compra 5 GB');
});

it('restringe lançamentos ao admin e valida provedor, precisão e descrição', function () {
    $dados = ['provedor' => 'infosimples', 'custo_reais' => 10, 'descricao' => 'Taxa', 'data' => now('America/Sao_Paulo')->toDateString()];
    $comum = User::factory()->create(['is_admin' => false]);
    app(AccountService::class)->ensureForOwner($comum);
    $this->actingAs($comum)->post('/app/admin/provedores/custo', $dados)->assertForbidden();
    $this->actingAs(admin())->post('/app/admin/provedores/custo', array_replace($dados, [
        'provedor' => 'inexistente', 'custo_reais' => 1.001, 'descricao' => str_repeat('x', 113),
    ]))->assertSessionHasErrors(['provedor', 'custo_reais', 'descricao']);
    expect(ProvedorCusto::count())->toBe(0);
});

it('filtra despesas e extrato sem duplicar recarga ou acerto nem somar dólares', function () {
    $a = admin();
    foreach ([['infosimples', 15, now()], ['outro', 90, now()->subDays(60)]] as [$provedor, $valor, $data]) {
        ProvedorCusto::create(['provedor' => $provedor, 'slug' => 'Consumo', 'custo_reais' => $valor, 'created_at' => $data]);
    }
    foreach ([['skynet', 'mensalidade', 40], ['iproyal_isp', 'mensalidade', 2.80], ['infosimples', 'recarga', 100], ['sollos', 'acerto_pos_pago', 50]] as [$provedor, $tipo, $valor]) {
        ProvedorSaldo::create(['provedor' => $provedor, 'tipo' => $tipo, 'saldo_reais' => $valor, 'referencia_em' => now()]);
    }
    $resposta = $this->actingAs($a)->get(route('app.admin.dinheiro', ['gaveta' => 'custos', 'dias' => 7]))->assertOk();
    $grupos = $resposta->viewData('caixa')['gastosPorProvedor'];
    expect(array_sum(array_column($grupos, 'total')))->toBe(55.0)
        ->and(array_column($grupos, 'provedor'))->toBe(['skynet', 'infosimples'])
        ->and($resposta->viewData('caixa')['ultimosCustos'])->toHaveCount(2);
});

it('aceita descrição no limite e preserva data local de gasto anterior ao marco', function () {
    $a = admin();
    app(SaldoProvedorService::class)->registrarMarco('infosimples', 100, ProvedorSaldo::TIPO_CONFERENCIA);
    $dia = now('America/Sao_Paulo')->subDays(2)->toDateString();
    $this->actingAs($a)->post('/app/admin/provedores/custo', [
        'provedor' => 'infosimples', 'custo_reais' => 10, 'descricao' => str_repeat('á', 112), 'data' => $dia,
    ])->assertSessionHasNoErrors()->assertRedirect();
    $custo = ProvedorCusto::latest('id')->firstOrFail();
    expect(mb_strlen($custo->slug))->toBe(120)
        ->and($custo->created_at->timezone('America/Sao_Paulo')->toDateString())->toBe($dia)
        ->and(app(SaldoProvedorService::class)->situacao('infosimples')['saldo'])->toBe(100.0);
});

it('concilia o dia UTC uma vez e inclui os vencimentos na data contratada', function () {
    $this->travelTo(\Illuminate\Support\Carbon::parse('2026-11-27 12:00:00', 'UTC'));
    config()->set('consultas.providers.sollos.token', 'teste');
    \Illuminate\Support\Facades\Http::fake(['*' => \Illuminate\Support\Facades\Http::response(['total' => 10])]);
    $this->artisan('provedores:sincronizar-fatura-diaria')->assertSuccessful();
    $this->artisan('provedores:sincronizar-fatura-diaria')->assertSuccessful();
    expect(DB::table('sollos_faturamento_diario')->count())->toBe(1);
    ProvedorCusto::create(['provedor' => 'sollos', 'slug' => 'teste', 'custo_reais' => 3, 'created_at' => '2026-11-26 23:00:00']);
    $controller = app(\App\Http\Controllers\Dashboard\AdminProvedoresController::class);
    $despesas = fn () => (new ReflectionMethod($controller, 'despesas'))->invoke($controller);
    expect((float) $despesas()->sum('custo_reais'))->toBe(10.0);
    $this->travelTo(\Illuminate\Support\Carbon::parse('2027-07-15 00:00:00', 'America/Sao_Paulo'));
    expect($despesas()->where('provedor', 'hostinger')->count())->toBe(8)
        ->and((float) $despesas()->where('provedor', 'dominio')->sum('custo_reais'))->toBe(64.99);
});
