<?php

use App\Models\FichaPedido;
use App\Models\MercadoPagoPayment;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Notifications\Ficha\ResumoAdminFichaNotification;
use App\Services\Ficha\CompradorFicha;
use App\Services\Ficha\Motor\MotorRelatorios;
use App\Services\Relatorios\RelatorioPedidoService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    config([
        'app.papel' => 'ficha', 'app.ficha_compra' => true, 'app.ficha_motor.url' => 'https://motor.example/',
        'app.ficha_motor.token' => 'credencial-ficha-teste', 'cache.stores.file.driver' => 'array',
    ]);
    $this->travelTo(CarbonImmutable::parse('2026-12-14 15:00:00', 'UTC'));
    Http::preventStrayRequests();
    Notification::fake();
    $this->mock(MotorRelatorios::class);
    $this->host = 'https://fichadoimovel.com.br';
});

function contaNumerosFicha(array $campos = []): User
{
    return User::factory()->create($campos + [
        'origem_cadastro' => CompradorFicha::ORIGEM, 'credits' => 0, 'created_at' => now()->subMonth(),
    ]);
}

function pagamentoNumerosFicha(User $user, array $campos = []): MercadoPagoPayment
{
    return MercadoPagoPayment::create($campos + [
        'user_id' => $user->id, 'tipo' => 'avulso', 'gateway' => 'asaas', 'pacote' => 'custom', 'status' => 'approved',
        'valor' => 35, 'creditos' => 35, 'payment_method' => 'pix', 'idempotency_key' => Str::random(40), 'credited_at' => now(),
    ]);
}

function pedidoNumerosFicha(User $user, array $campos = []): FichaPedido
{
    return FichaPedido::create($campos + [
        'user_id' => $user->id, 'token' => Str::random(40), 'produto' => 'posso-comprar',
        'status' => FichaPedido::PRONTO, 'valor' => 90, 'emolumento' => 25, 'pago_em' => now(), 'dados' => [],
    ]);
}

it('protege as telas e mantém os links da casca dentro da área', function (string $tela) {
    Http::fake(['https://motor.example/v1/token' => Http::response([], 200)]);
    $url = $this->host.'/app/admin/'.$tela;
    $this->get($url)->assertRedirect($this->host.'/entrar');
    $this->actingAs(contaNumerosFicha())->get($url)->assertNotFound();
    $this->actingAs(contaNumerosFicha(['is_admin' => true, 'origem_cadastro' => null]))->get($url)->assertNotFound();

    $this->actingAs(contaNumerosFicha(['is_admin' => true]));
    config(['app.papel' => 'oficialdata']);
    $this->get($url)->assertNotFound();
    config(['app.papel' => 'ficha', 'app.ficha_compra' => false]);
    $this->get($url)->assertNotFound();
    config(['app.ficha_compra' => true]);

    $html = $this->get($url)->assertOk()->assertHeader('Referrer-Policy', 'no-referrer')
        ->assertSee($this->host.'/app/admin/dinheiro')->assertSee($this->host.'/app/admin/sistema')->getContent();
    preg_match_all('/<(?:a|form)\b[^>]*\b(?:href|action)="([^"]+)"/i', $html, $links);
    foreach ($links[1] as $link) {
        expect($link === '#conteudo' || str_starts_with($link, $this->host.'/app'))->toBeTrue($link);
    }
    expect($html)->not->toContain('—');
})->with(['dinheiro', 'dinheiro/margens', 'sistema']);

it('soma caixa, custos e devoluções pelas datas locais sem contar crédito de plano duas vezes', function () {
    $admin = contaNumerosFicha(['is_admin' => true]);
    $cliente = contaNumerosFicha(['credits' => 318.40, 'credito_campanha_restante' => 110]);
    $fora = contaNumerosFicha(['origem_cadastro' => null, 'credits' => 500]);
    $tardeSP = CarbonImmutable::parse('2026-12-14 01:30:00', 'UTC'); // 13/12 às 22h30 em São Paulo
    $meiaNoiteSP = CarbonImmutable::parse('2026-12-14 03:00:00', 'UTC');

    $pix = pagamentoNumerosFicha($cliente, ['credited_at' => $tardeSP, 'valor' => 35]);
    $pedido = pedidoNumerosFicha($cliente, ['pagamento_id' => $pix->id, 'pago_em' => $tardeSP]);
    pedidoNumerosFicha($cliente, ['pago_em' => $tardeSP, 'valor' => 70, 'emolumento' => 10]); // só crédito do plano
    $pixTardio = pagamentoNumerosFicha($cliente, ['credited_at' => $tardeSP, 'valor' => 40]);
    pedidoNumerosFicha($cliente, [
        'pagamento_id' => $pixTardio->id, 'status' => FichaPedido::EXPIRADO, 'emolumento' => 99, 'pago_em' => $tardeSP,
    ]);
    $pixHoje = pagamentoNumerosFicha($cliente, ['credited_at' => $meiaNoiteSP, 'valor' => 20]);
    pedidoNumerosFicha($cliente, [
        'pagamento_id' => $pixHoje->id, 'pago_em' => $meiaNoiteSP, 'produto' => 'posso-alugar', 'emolumento' => 15,
    ]);
    $pixPendente = pagamentoNumerosFicha($cliente, ['credited_at' => null, 'valor' => 700]);
    pedidoNumerosFicha($cliente, ['pagamento_id' => $pixPendente->id, 'pago_em' => null, 'status' => FichaPedido::AGUARDANDO_PAGAMENTO]);

    $plano = ['tipo' => 'subscription', 'pacote' => 'ficha_corretor', 'payment_method' => 'credit_card', 'valor' => 149];
    pagamentoNumerosFicha($cliente, ['credited_at' => $tardeSP] + $plano);
    pagamentoNumerosFicha($cliente, ['credited_at' => null, 'status' => 'approved', 'valor' => 1000] + $plano);
    pagamentoNumerosFicha($cliente, ['pacote' => 'essencial', 'valor' => 1000] + $plano);
    pagamentoNumerosFicha($fora, $plano);
    pagamentoNumerosFicha($cliente, ['credited_at' => $tardeSP, 'valor' => 1000]); // depósito avulso sem pedido
    $ultimoDiaNovembro = CarbonImmutable::parse('2026-12-01 02:59:59', 'UTC');
    pagamentoNumerosFicha($cliente, ['credited_at' => $ultimoDiaNovembro, 'valor' => 60] + $plano);
    pagamentoNumerosFicha($cliente, ['credited_at' => $ultimoDiaNovembro->addSecond(), 'valor' => 80] + $plano);

    $estorno = [
        'user_id' => $cliente->id, 'type' => RelatorioPedidoService::TIPO_ESTORNO, 'source_type' => $pedido->getMorphClass(),
        'source_id' => $pedido->id, 'balance_after' => 318.4, 'amount' => 19.25, 'created_at' => $tardeSP,
    ];
    SaldoTransacao::forceCreate($estorno);
    SaldoTransacao::forceCreate(['source_type' => App\Models\RelatorioPedido::class, 'amount' => 900] + $estorno);
    SaldoTransacao::forceCreate(['type' => 'manual_add', 'amount' => 900] + $estorno);
    SaldoTransacao::forceCreate(['created_at' => $meiaNoiteSP, 'amount' => 2] + $estorno);

    $url = $this->host.'/app/admin/dinheiro';
    $this->actingAs($admin)->get($url.'?periodo=7')->assertOk()
        ->assertSee('R$ 244,00')->assertSee('R$ 21,25')->assertSee('R$ 172,75')->assertSee('R$ 318,40')
        ->assertSee('Dinheiro R$ 208,40 · Crédito de plano R$ 110,00')
        ->assertViewHas('dias', fn ($dias) => $dias->keys()->all() === ['2026-12-13', '2026-12-14']
            && $dias['2026-12-13'] === ['pix' => 75.0, 'planos' => 149.0, 'cartorio' => 35.0, 'devolvido' => 19.25,
                'pedidos' => 2, 'recebido' => 224.0, 'nosso' => 169.75])
        ->assertViewHas('produtos', fn ($produtos) => $produtos['posso-comprar']['pedidos'] === 2
            && $produtos['posso-comprar']['pix'] === 75.0 && $produtos['posso-comprar']['nosso'] === 18.75);
    $this->get($url.'?periodo=hoje')->assertOk()->assertViewHas('totais', fn ($t) => $t['recebido'] === 20.0
        && $t['cartorio'] === 15.0 && $t['devolvido'] === 2.0 && $t['nosso'] === 3.0);
    $this->get($url.'?periodo=mes-passado')->assertOk()->assertViewHas('totais', fn ($t) => $t['recebido'] === 60.0);
    $this->get($url.'?periodo=mes')->assertOk()->assertViewHas('totais', fn ($t) => $t['recebido'] === 324.0);
    Http::assertNothingSent();
});

it('consulta somente a introspecção gratuita e mantém o cache de cada verificação por 60 segundos', function () {
    $arquivo = tempnam(sys_get_temp_dir(), 'batimento-ficha');
    try {
        config([
            'consultas.saude.batimento_scheduler_arquivo' => $arquivo,
            'services.asaas.recebimento_ambiente' => 'producao', 'services.asaas.api_key' => 'chave-asaas-teste',
            'app.ficha_kit_escritura' => 'todos', 'app.ficha_vigia' => 'admin', 'app.ficha_posso_alugar' => 'fechado',
            'app.ficha_indexar' => true, 'app.ficha_google_client_id' => 'cliente-google-teste',
        ]);
        $this->artisan('saude:batimento-scheduler')->assertSuccessful();
        $respostas = Http::sequence()->push([], 200)
            ->pushResponse(Http::failedConnection());
        Http::fake(['https://motor.example/v1/token' => $respostas]);
        DB::table('jobs')->insert([
            ['queue' => 'default', 'payload' => '{}', 'attempts' => 0, 'available_at' => now()->timestamp, 'created_at' => now()->timestamp, 'reserved_at' => null],
            ['queue' => 'default', 'payload' => '{}', 'attempts' => 1, 'available_at' => now()->timestamp, 'created_at' => now()->timestamp, 'reserved_at' => now()->timestamp],
        ]);
        $falha = fn ($data, $erro) => ['uuid' => Str::uuid()->toString(), 'connection' => 'database', 'queue' => 'default', 'payload' => '{}', 'exception' => $erro, 'failed_at' => $data];
        DB::table('failed_jobs')->insert([
            $falha(now()->subDay()->subSecond(), 'Erro antigo'),
            $falha(now()->subMinute(), "Falha no envio para https://example.test/?token=oculto\n#0 trecho da pilha"),
        ]);

        $url = $this->host.'/app/admin/sistema';
        $this->actingAs(contaNumerosFicha(['is_admin' => true]))->get($url)->assertOk()
            ->assertSee('Disponível')->assertSee('14/12/2026 às 12:00:00')->assertSee('1 job pendente · 1 falha')
            ->assertSee('Falha no envio para [URL]')->assertDontSee('Erro antigo')->assertDontSee('trecho da pilha')
            ->assertDontSee('credencial-ficha-teste')->assertDontSee('chave-asaas-teste')->assertDontSee('cliente-google-teste')
            ->assertSeeInOrder(['Portões', 'Compra', 'Ligada', 'Kit da escritura', 'Todos', 'Vigia', 'Só admin',
                'Posso alugar?', 'Fechado', 'Endereço mais recente', 'Só admin', 'Indexação', 'Ligada', 'Google', 'Ligado']);
        Http::assertSent(fn ($req) => $req->method() === 'GET' && $req->url() === 'https://motor.example/v1/token'
            && $req->hasHeader('Authorization', 'Bearer credencial-ficha-teste'));

        DB::table('jobs')->delete();
        file_put_contents($arquivo, '0');
        config(['app.ficha_indexar' => false, 'services.asaas.api_key' => '']);
        $this->travel(59)->seconds();
        $this->get($url)->assertOk()->assertSee('Disponível')->assertSee('Configurado')->assertSee('1 job pendente');
        Http::assertSentCount(1);

        $this->travel(1)->seconds();
        $this->get($url)->assertOk()->assertSee('Indisponível')->assertSee('background-color: #FFE0E0', false)
            ->assertSee('A API não respondeu em até 3 segundos')->assertSee('Sem batimento')->assertSee('Sem configuração')
            ->assertSee('0 jobs pendentes')->assertSeeInOrder(['Indexação', 'Desligada']);
        $this->get($url)->assertOk()->assertSee('Indisponível');
        expect($respostas->isEmpty())->toBeTrue();
    } finally {
        unlink($arquivo);
    }
});

it('não envia resumo quando ontem não houve venda nem cadastro e a fila está vazia', function () {
    $admin = contaNumerosFicha(['is_admin' => true]);
    $pix = pagamentoNumerosFicha($admin, ['credited_at' => null]);
    $pix->forceFill(['created_at' => now()->subDay()])->save();
    pedidoNumerosFicha($admin, ['pagamento_id' => $pix->id, 'pago_em' => null, 'status' => FichaPedido::AGUARDANDO_PAGAMENTO]);

    $this->artisan('ficha:resumo-admin')->assertSuccessful();
    Notification::assertNothingSent();
    Http::assertNothingSent();
});

it('envia ontem em São Paulo e a fila atual só aos administradores da Ficha', function () {
    $admin = contaNumerosFicha(['is_admin' => true]);
    $adminDois = contaNumerosFicha(['is_admin' => true]);
    $adminFora = contaNumerosFicha(['is_admin' => true, 'origem_cadastro' => null]);
    $cliente = contaNumerosFicha(['created_at' => '2026-12-14 01:00:00']);
    contaNumerosFicha(['created_at' => '2026-12-14 03:00:00']);
    $pix = pagamentoNumerosFicha($cliente, ['credited_at' => '2026-12-14 01:30:00']);
    $pix->forceFill(['created_at' => '2026-12-12 18:00:00'])->save();
    pedidoNumerosFicha($cliente, ['pagamento_id' => $pix->id, 'pago_em' => '2026-12-14 01:40:00']);
    pedidoNumerosFicha($cliente, ['pago_em' => '2026-12-14 03:00:00']);
    $pixAberto = pagamentoNumerosFicha($cliente, ['credited_at' => null]);
    $pixAberto->forceFill(['created_at' => '2026-12-14 02:00:00'])->save();
    pedidoNumerosFicha($cliente, ['pagamento_id' => $pixAberto->id, 'pago_em' => null, 'status' => FichaPedido::AGUARDANDO_PAGAMENTO]);
    pedidoNumerosFicha($cliente, ['status' => FichaPedido::ATENCAO, 'pago_em' => null]);

    $this->artisan('ficha:resumo-admin')->assertSuccessful();
    Notification::assertSentTo($admin, ResumoAdminFichaNotification::class, function ($nota, $canais) use ($admin) {
        $mail = $nota->toMail($admin);
        $html = (string) $mail->render();

        return $canais === ['mail'] && $nota->data === '13/12/2026' && $nota->vendas === 1 && $nota->valor === 90.0
            && $nota->pixGerados === 1 && $nota->pixPagos === 1 && $nota->contas === 1 && $nota->fila === 1
            && $mail->view === 'ficha.email' && ! str_contains($html, '—') && str_contains($html, 'R$ 90,00')
            && str_contains($html, 'href="'.$this->host.'/app/admin"');
    });
    Notification::assertSentTo($adminDois, ResumoAdminFichaNotification::class);
    Notification::assertNotSentTo([$adminFora, $cliente], ResumoAdminFichaNotification::class);
    Http::assertNothingSent();
});

it('envia a fila atual mesmo sem venda e sem cadastro no dia anterior', function () {
    $admin = contaNumerosFicha(['is_admin' => true]);
    pedidoNumerosFicha($admin, ['status' => FichaPedido::ATENCAO, 'pago_em' => null]);

    $this->artisan('ficha:resumo-admin')->assertSuccessful();
    Notification::assertSentTo($admin, ResumoAdminFichaNotification::class,
        fn ($nota) => $nota->vendas === 0 && $nota->contas === 0 && $nota->fila === 1);
});

it('separa a oferta simulada das mensalidades creditadas da Ficha', function () {
    (new Database\Seeders\SubscriptionPlanSeeder)->run();
    $campos = ['tipo' => 'subscription', 'pacote' => 'ficha_corretor', 'valor' => 149];
    pagamentoNumerosFicha(contaNumerosFicha(), $campos);
    pagamentoNumerosFicha(contaNumerosFicha(), ['credited_at' => null] + $campos);
    pagamentoNumerosFicha(contaNumerosFicha(['origem_cadastro' => null]), $campos);

    $this->actingAs(contaNumerosFicha(['is_admin' => true]))
        ->get($this->host.'/app/admin/dinheiro/margens')->assertOk()
        ->assertSee('Testar bônus trimestral')->assertSee('Margens dos planos')->assertSee('R$ 149,00 recebidos')
        ->assertSeeInOrder(['Essencial', 'Corretor', 'Imobiliária', 'Empresarial'])
        ->assertSee('data-trimestre="[189,199,1]"', false)->assertSee('value="199"', false)->assertDontSee('R$ 298,00');
});
