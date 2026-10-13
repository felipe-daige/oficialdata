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
    $this->actingAs(admin())->get('/app/admin/provedores')->assertOk();
});

it('mostra saldo estimado e o quanto ele é velho', function () {
    $a = admin();

    app(SaldoProvedorService::class)->registrarMarco('infosimples', 122.52, ProvedorSaldo::TIPO_CONFERENCIA);
    ProvedorCusto::create([
        'provedor' => 'infosimples', 'slug' => 'x/y', 'custo_reais' => 2.52, 'billable' => true, 'created_at' => now(),
    ]);

    $this->actingAs($a)->get('/app/admin/provedores')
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
    $this->actingAs(admin())->get('/app/admin/provedores')
        ->assertOk()
        ->assertSee('CEAT por TRT — por onde sai agora')
        ->assertSee('TRT22')
        ->assertSee('Não emite');
});
