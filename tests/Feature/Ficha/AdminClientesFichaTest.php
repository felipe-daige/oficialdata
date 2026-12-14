<?php

use App\Models\AccountInvitation;
use App\Models\AccountMember;
use App\Models\AccountSubscription;
use App\Models\AdminActionLog;
use App\Models\FichaPedido;
use App\Models\MercadoPagoPayment;
use App\Models\SaldoTransacao;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Notifications\Ficha\LinkEntrarFichaNotification;
use App\Notifications\Ficha\PedidoFichaAtencaoAdmin;
use App\Services\Accounts\AccountService;
use App\Services\Asaas\AsaasClient;
use App\Services\Ficha\CompradorFicha;
use App\Services\Ficha\Motor\MotorRelatorios;
use App\Services\Ficha\PedidoFichaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['app.ficha_compra' => true, 'app.papel' => 'ficha']);
    Http::preventStrayRequests();
    Notification::fake();
    $this->app->instance(MotorRelatorios::class, Mockery::mock(MotorRelatorios::class));
    $this->app->instance(AsaasClient::class, Mockery::mock(AsaasClient::class));
    $this->host = 'https://fichadoimovel.com.br';
    $this->lista = $this->host.'/app/admin/clientes';
    $this->admin = clienteFichaAdmin(['is_admin' => true, 'name' => 'Felipe']);
    $this->cliente = clienteFichaAdmin(['name' => 'Ana', 'sobrenome' => 'Souza', 'email' => 'ana@example.test',
        'cpf' => '52998224725', 'origem_utm' => ['utm_source' => 'google', 'utm_medium' => 'cpc', 'utm_campaign' => 'lancamento']]);
    $this->url = $this->lista.'/'.$this->cliente->id;
});

function clienteFichaAdmin(array $dados = []): User
{
    return User::factory()->create($dados + ['origem_cadastro' => CompradorFicha::ORIGEM, 'credits' => 0]);
}

function pedidoDeClienteFicha(User $dono, array $dados = []): FichaPedido
{
    return FichaPedido::create($dados + [
        'token' => Str::random(40), 'produto' => 'posso-comprar', 'user_id' => $dono->id,
        'status' => FichaPedido::PRONTO, 'pago_em' => now(), 'valor' => 129, 'emolumento' => 21.90,
        'dados' => ['imovel' => ['matricula' => '31402', 'municipio' => 'Campo Grande', 'uf' => 'MS']],
    ]);
}

it('restringe leitura e ações à instalação e a contas da Ficha', function () {
    foreach ([$this->lista, $this->url, $this->lista.'/9223372036854775808'] as $rota) {
        $this->get($rota)->assertRedirect($this->host.'/entrar');
        $this->actingAs($this->cliente)->get($rota)->assertNotFound();
        auth()->logout();
    }
    $this->post($this->url.'/nota', ['motivo' => 'teste'])->assertRedirect($this->host.'/entrar');
    $this->actingAs($this->cliente)->post($this->url.'/nota', ['motivo' => 'teste'])->assertNotFound();

    $fora = User::factory()->create(['origem_cadastro' => 'site', 'name' => 'Conta Externa', 'is_admin' => true]);
    $this->actingAs($fora)->get($this->lista)->assertNotFound();
    $this->actingAs($this->admin)->get($this->lista.'/'.$fora->id)->assertNotFound();
    $this->post($this->lista.'/'.$fora->id.'/nota', ['motivo' => 'teste'])->assertNotFound();
    $this->get($this->lista.'/9223372036854775808')->assertNotFound();

    foreach ([$this->lista, $this->url] as $rota) {
        $html = $this->get($rota)->assertOk()->assertHeader('Referrer-Policy', 'no-referrer')->getContent();
        expect($html)->not->toContain('—');
        preg_match_all('/<(?:a|form)\b[^>]*\b(?:href|action)="([^"]+)"/i', $html, $links);
        foreach ($links[1] as $link) {
            expect($link === '#conteudo' || str_starts_with($link, $this->host.'/app'))->toBeTrue($link);
        }
    }
    $this->get($this->lista)->assertDontSee('Conta Externa');
    config(['app.papel' => 'oficialdata']);
    $this->get($this->lista)->assertNotFound();
    $this->post($this->url.'/nota', ['motivo' => 'teste'])->assertNotFound();
    config(['app.papel' => 'ficha', 'app.ficha_compra' => false]);
    $this->get($this->lista)->assertNotFound();
    expect(AdminActionLog::count())->toBe(0);
});

it('agrupa equipe, mostra valores da conta e aplica busca e filtros', function () {
    (new Database\Seeders\SubscriptionPlanSeeder)->run();
    $this->cliente->forceFill(['credits' => 48.10, 'credito_campanha_restante' => 30, 'credito_campanha_expira_em' => now()->addMonth()])->save();
    $conta = app(AccountService::class)->ensureForOwner($this->cliente)->account;
    $bia = clienteFichaAdmin(['name' => 'Bia', 'sobrenome' => 'Lima', 'email' => 'bia@example.test',
        'origem_utm' => ['cadastro' => CompradorFicha::CADASTRO_GOOGLE]]);
    AccountMember::create(['account_id' => $conta->id, 'user_id' => $bia->id, 'papel' => AccountMember::PAPEL_OPERADOR, 'entrou_em' => now()]);
    $plano = SubscriptionPlan::where('codigo', 'ficha_imobiliaria')->firstOrFail();
    AccountSubscription::create(['user_id' => $this->cliente->id, 'subscription_plan_id' => $plano->id,
        'status' => AccountSubscription::STATUS_ATIVA, 'ciclo' => 'mensal', 'renova_em' => now()->addMonth()]);
    AccountInvitation::create(['account_id' => $conta->id, 'email' => 'equipe@example.test', 'papel' => AccountMember::PAPEL_OPERADOR,
        'token_hash' => Str::random(64), 'convidado_por' => $this->cliente->id, 'expira_em' => now()->addDay()]);
    $p = pedidoDeClienteFicha($this->cliente, ['autor_user_id' => $bia->id, 'devolvido' => 20]);
    pedidoDeClienteFicha($this->cliente, ['status' => FichaPedido::EXPIRADO, 'autor_user_id' => $bia->id, 'valor' => 250]);
    pedidoDeClienteFicha($this->cliente, ['status' => FichaPedido::ATENCAO, 'motivo_atencao' => FichaPedido::MOTIVO_PIX_TARDIO.' (Pix tardio)']);
    $semPedido = clienteFichaAdmin(['name' => 'Sem Compra', 'cnpj' => '12.345.678/0001-95']);
    $bia->forceFill(['bloqueado_em' => now()])->save();

    $this->actingAs($this->admin)->get($this->lista)->assertOk()
        ->assertSeeInOrder(['Ana Souza', 'Bia Lima', 'Equipe de Ana Souza'])
        ->assertSee('google / cpc / lancamento')->assertSee('Google (login)')
        ->assertSee('R$ 109,00')->assertSee('R$ 48,10')->assertSee('Imobiliária')->assertSee('Acesso bloqueado')
        ->assertViewHas('totaisAutores', fn ($totais) => (int) $totais->get($this->cliente->id.':'.$bia->id)->total === 2)
        ->assertViewHas('clientes', fn ($lista) => $lista->total() === 3);

    foreach (['BIA@example.test', 'Bia Lima', '529.982.247-25'] as $busca) {
        $this->get($this->lista.'?'.http_build_query(['busca' => $busca]))->assertOk()
            ->assertSeeInOrder(['Ana Souza', 'Bia Lima'])->assertDontSee('Sem Compra');
    }
    $this->get($this->lista.'?busca=12345678000195')->assertOk()->assertSee('Sem Compra')->assertDontSee('Ana Souza');
    $this->get($this->lista.'?busca=%25')->assertOk()->assertSee('Nenhum cliente encontrado.');
    foreach (['plano', 'saldo', 'bloqueados'] as $filtro) {
        $this->get($this->lista.'?filtro='.$filtro)->assertOk()->assertSeeInOrder(['Ana Souza', 'Bia Lima'])->assertDontSee('Sem Compra');
    }
    $this->get($this->lista.'?filtro=sem-pedido')->assertOk()->assertSee('Sem Compra')->assertDontSee('Ana Souza');

    $this->get($this->url)->assertOk()->assertSee('529.982.247-25')->assertSee('R$ 18,10')->assertSee('R$ 30,00')
        ->assertSee('R$ 349,00/mês')->assertSee('Próxima cobrança')->assertSee('1 convite aberto')
        ->assertSee('href="'.$this->host.'/app/admin/pedidos/'.$p->id.'"', false);
    $this->get($this->lista.'/'.$bia->id)->assertOk()->assertSee('Equipe de')->assertSee('R$ 48,10')->assertDontSee('Dar crédito');
    $this->postJson($this->lista.'/'.$bia->id.'/credito', ['valor' => '25.00', 'motivo' => 'Motivo válido'])
        ->assertUnprocessable()->assertJsonValidationErrors('acao');
    $this->get($this->lista.'/'.$semPedido->id)->assertOk()->assertSee('Sem assinatura.')->assertSee('Nenhum lançamento no extrato.');
});

it('adiciona crédito com motivo, audita a transação e respeita os limites', function () {
    $this->actingAs($this->admin);
    $this->postJson($this->url.'/credito', ['valor' => '1000.01', 'motivo' => 'Acima do limite'])
        ->assertUnprocessable()->assertJsonValidationErrors('valor');
    $this->postJson($this->url.'/credito', ['valor' => '-1', 'motivo' => 'Abaixo do limite'])
        ->assertUnprocessable()->assertJsonValidationErrors('valor');
    $this->postJson($this->url.'/credito', ['valor' => '5'])->assertUnprocessable()->assertJsonValidationErrors('motivo');
    $this->post($this->url.'/credito', ['valor' => '25.90', 'motivo' => 'Acerto de atendimento'])
        ->assertRedirect($this->url)->assertSessionHas('status', 'Crédito adicionado ao saldo.');
    expect((float) $this->cliente->fresh()->credits)->toBe(25.9);
    $movimento = SaldoTransacao::where('user_id', $this->cliente->id)->sole();
    expect($movimento->amount)->toBe(25.9)->and($movimento->type)->toBe('manual_add')
        ->and($movimento->description)->toContain('Acerto de atendimento');
    $log = AdminActionLog::sole();
    expect($log->admin_user_id)->toBe($this->admin->id)->and($log->target_user_id)->toBe($this->cliente->id)
        ->and($log->acao)->toBe('creditar')->and($log->motivo)->toBe('Acerto de atendimento')
        ->and($log->detalhe)->toMatchArray(['valor' => 25.9, 'saldo_depois' => 25.9]);
    $this->get($this->url)->assertOk()->assertSee('Extrato da conta')->assertSee('Acerto de atendimento')->assertSee('R$ 25,90');
});

it('mostra os últimos 50 lançamentos da conta e mascara documentos no extrato', function () {
    $outro = clienteFichaAdmin();
    foreach (range(1, 52) as $numero) {
        SaldoTransacao::create(['user_id' => $this->cliente->id, 'amount' => 1, 'balance_after' => $numero, 'type' => 'manual_add',
            'description' => sprintf('movimento %03d', $numero).($numero === 52 ? ' CPF 123.456.789-00' : '')]);
    }
    SaldoTransacao::create(['user_id' => $outro->id, 'amount' => 1, 'balance_after' => 1,
        'type' => 'manual_add', 'description' => 'lançamento de outra conta']);

    $this->actingAs($this->admin)->get($this->url)->assertOk()
        ->assertViewHas('extrato', fn ($extrato) => $extrato->count() === 50)
        ->assertSeeInOrder(['movimento 052', 'movimento 051', 'movimento 003'])
        ->assertSee('***.456.789-**')->assertDontSee('123.456.789-00')
        ->assertDontSee('movimento 002')->assertDontSee('lançamento de outra conta');
});

it('bloqueia e desbloqueia somente quando permitido e grava nota', function () {
    $outroAdmin = clienteFichaAdmin(['is_admin' => true]);
    $this->actingAs($this->admin);
    foreach ([$outroAdmin, $this->admin] as $protegido) {
        $this->postJson($this->lista.'/'.$protegido->id.'/bloquear', ['motivo' => 'Não pode'])
            ->assertUnprocessable()->assertJsonValidationErrors('acao');
        expect($protegido->fresh()->bloqueado_em)->toBeNull();
    }
    $this->postJson($this->url.'/bloquear')->assertUnprocessable()->assertJsonValidationErrors('motivo');
    $this->post($this->url.'/bloquear', ['motivo' => 'Solicitação registrada'])->assertRedirect($this->url);
    expect($this->cliente->fresh()->bloqueado_em)->not->toBeNull();
    $this->get($this->url)->assertSee('Acesso bloqueado')->assertSee('Desbloquear')->assertDontSee('Mandar link de senha');
    $this->postJson($this->url.'/senha')->assertUnprocessable()->assertJsonValidationErrors('acao');
    $this->post($this->url.'/desbloquear', ['motivo' => 'Solicitação concluída'])->assertRedirect($this->url);
    $this->post($this->url.'/nota', ['motivo' => 'Contato revisado'])->assertRedirect($this->url);
    expect($this->cliente->fresh()->bloqueado_em)->toBeNull()
        ->and(AdminActionLog::where('target_user_id', $this->cliente->id)->orderBy('id')->pluck('acao')->all())
        ->toBe(['bloquear', 'desbloquear', 'ficha_cliente_nota']);
    $this->get($this->url)->assertSee('Contato revisado');
});

it('envia e registra o link de senha da Ficha com o limitador existente', function () {
    $this->actingAs($this->admin);
    for ($i = 0; $i < 3; $i++) {
        $this->post($this->url.'/senha')->assertRedirect($this->url)->assertSessionHas('status', 'Link de senha enviado.');
    }
    $this->post($this->url.'/senha')->assertSessionHas('status', 'Limite de links atingido. Tente novamente mais tarde.');
    Notification::assertSentToTimes($this->cliente, LinkEntrarFichaNotification::class, 3);
    Notification::assertSentTo($this->cliente, LinkEntrarFichaNotification::class,
        fn (LinkEntrarFichaNotification $n) => str_starts_with($n->url, $this->host.'/senha/') && str_contains($n->url, 'signature='));
    expect(AdminActionLog::where('acao', 'ficha_cliente_senha')->orderBy('id')->get()
        ->map(fn (AdminActionLog $log) => $log->detalhe['enviado'])->all())->toBe([true, true, true, false]);
});

it('tira das vendas de Hoje um pedido expirado e o Pix tardio que virou atenção', function () {
    pedidoDeClienteFicha($this->cliente);
    pedidoDeClienteFicha($this->cliente, ['status' => FichaPedido::EXPIRADO, 'valor' => 271]);
    $pix = MercadoPagoPayment::create(['user_id' => $this->cliente->id, 'gateway' => 'asaas', 'tipo' => 'avulso', 'pacote' => 'custom',
        'status' => MercadoPagoPayment::STATUS_APPROVED, 'valor' => 319, 'creditos' => 319, 'credited_at' => now(), 'idempotency_key' => Str::random(40)]);
    $tardio = pedidoDeClienteFicha($this->cliente, ['status' => FichaPedido::EXPIRADO, 'valor' => 319, 'pago_em' => null, 'pagamento_id' => $pix->id]);
    app(PedidoFichaService::class)->confirmarPagamento($pix);
    expect($tardio->fresh()->status)->toBe(FichaPedido::ATENCAO)->and($tardio->fresh()->pago_em)->not->toBeNull();

    $this->actingAs($this->admin)->get($this->host.'/app/admin')->assertOk()
        ->assertViewHasAll(['vendidos' => 1, 'vendas' => 129.0, 'pixPagos' => 1, 'totalFila' => 1]);
});

it('inclui no alerta um botão para o pedido no admin da Ficha', function () {
    $pedido = pedidoDeClienteFicha($this->cliente);
    $notificacao = new PedidoFichaAtencaoAdmin($pedido, 'Retorno de teste');
    $mail = $notificacao->toMail($this->admin);
    expect($mail->actionText)->toBe('Abrir pedido no admin')
        ->and($mail->actionUrl)->toBe($this->host.'/app/admin/pedidos/'.$pedido->id);
    expect((string) $mail->render())->toContain($mail->actionUrl)->not->toContain('—');

    config(['app.ficha_url' => '']);
    expect($notificacao->toMail($this->admin)->actionUrl)->toBe($this->host.'/app/admin/pedidos/'.$pedido->id);
});
