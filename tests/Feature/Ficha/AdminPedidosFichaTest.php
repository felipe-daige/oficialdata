<?php

use App\Models\AdminActionLog;
use App\Models\FichaPedido;
use App\Models\MercadoPagoPayment;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Notifications\Ficha\RelatorioFichaProntoNotification;
use App\Services\Asaas\AsaasClient;
use App\Services\Ficha\CompradorFicha;
use App\Services\Ficha\Motor\MotorRelatorios;
use App\Services\Relatorios\RelatorioPedidoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['app.ficha_compra' => true, 'app.papel' => 'ficha']);
    Http::preventStrayRequests();
    Notification::fake();
    $this->motor = Mockery::mock(MotorRelatorios::class);
    app()->instance(MotorRelatorios::class, $this->motor);
    app()->instance(AsaasClient::class, Mockery::mock(AsaasClient::class));
    $this->host = 'https://fichadoimovel.com.br';
    $this->url = $this->host.'/app/admin';
    $this->admin = User::factory()->create(['is_admin' => true, 'origem_cadastro' => CompradorFicha::ORIGEM]);
    $this->dono = User::factory()->create(['origem_cadastro' => CompradorFicha::ORIGEM, 'credits' => 0]);
});

function pedidoAdminFicha(User $dono, array $dados = []): FichaPedido
{
    return FichaPedido::create($dados + [
        'token' => Str::random(40), 'produto' => 'posso-comprar', 'user_id' => $dono->id,
        'status' => FichaPedido::ATENCAO, 'valor' => 100.0, 'emolumento' => 20.0,
        'dados' => ['imovel' => ['matricula' => '12.345', 'municipio' => 'Campo Grande', 'uf' => 'MS', 'cartorio' => '1º RI']],
    ]);
}

function pixAdminFicha(User $dono, bool $creditado = true): MercadoPagoPayment
{
    return MercadoPagoPayment::create([
        'user_id' => $dono->id, 'gateway' => 'asaas', 'tipo' => 'avulso', 'pacote' => 'custom',
        'status' => $creditado ? 'approved' : 'pending', 'valor' => 100, 'creditos' => 100,
        'idempotency_key' => Str::random(40), 'credited_at' => $creditado ? now() : null,
    ]);
}

it('fecha a área e as ações para quem não é admin da instalação da Ficha', function () {
    $pedido = pedidoAdminFicha($this->dono);
    $detalhe = $this->url.'/pedidos/'.$pedido->id;
    foreach ([$this->url, $this->url.'/pedidos', $detalhe, $detalhe.'/pdf', $this->url.'/pedidos/999999'] as $url) {
        $this->get($url)->assertRedirect($this->host.'/entrar');
        $this->actingAs($this->dono)->get($url)->assertNotFound();
        auth()->logout();
    }
    $this->post($detalhe.'/nota', ['motivo' => 'Teste'])->assertRedirect($this->host.'/entrar');
    $this->actingAs($this->dono)->post($detalhe.'/nota', ['motivo' => 'Teste'])->assertNotFound();

    $this->actingAs($this->admin);
    foreach ([$this->url, $this->url.'/pedidos', $detalhe] as $url) {
        $html = $this->get($url)->assertOk()->assertHeader('Referrer-Policy', 'no-referrer')->getContent();
        preg_match_all('/<(?:a|form)\b[^>]*\b(?:href|action)="([^"]+)"/i', $html, $links);
        foreach ($links[1] as $link) {
            expect($link === '#conteudo' || str_starts_with($link, $this->host.'/app'))->toBeTrue($link);
        }
    }

    $adminDeFora = User::factory()->create(['is_admin' => true]);
    $this->actingAs($adminDeFora)->get($detalhe)->assertNotFound();
    config(['app.papel' => 'oficialdata']);
    $this->actingAs($this->admin)->get($this->url)->assertNotFound();
    $this->post($detalhe.'/nota', ['motivo' => 'Teste'])->assertNotFound();
    config(['app.papel' => 'ficha', 'app.ficha_compra' => false]);
    $this->get($this->url)->assertNotFound();
    expect(AdminActionLog::count())->toBe(0);
});

it('mostra os seis motivos da fila e resolver oculta até mudar a situação', function (string $regra, string $texto) {
    $this->freezeTime();
    $dados = match ($regra) {
        'atencao' => ['motivo_atencao' => Str::repeat('A', 160)],
        'parado' => ['status' => FichaPedido::EM_PRODUCAO, 'pago_em' => now()->subHours(14), 'protocolo_oficialdata' => 412],
        'sem_protocolo' => ['status' => FichaPedido::EM_PRODUCAO, 'pago_em' => now()->subMinutes(16)],
        'orcamento' => ['status' => FichaPedido::AGUARDANDO_ORCAMENTO],
        'fiador' => ['status' => FichaPedido::PRONTO, 'dados' => ['motor' => ['fiador_conferencia' => true]]],
        'pix_tardio' => ['status' => FichaPedido::EXPIRADO, 'pagamento_id' => pixAdminFicha($this->dono)->id],
    };
    $p = pedidoAdminFicha($this->dono, $dados);
    if ($regra === 'orcamento') {
        $p->forceFill(['created_at' => now()->subHours(49)])->save();
    }
    $url = $this->url.'/pedidos/'.$p->id;
    $this->actingAs($this->admin)->get($this->url)->assertOk()->assertSee($texto)
        ->assertViewHas('totalFila', 1)->assertDontSee(Str::repeat('A', 141));
    $this->post($url.'/resolver', ['motivo' => 'Ligamos para o cartório'])->assertRedirect($url);
    expect(data_get($p->fresh()->dados, 'admin'))->toMatchArray([
        'resolvido_por' => $this->admin->id, 'resolvido_status' => $p->status, 'nota' => 'Ligamos para o cartório',
    ]);
    // O acompanhamento pode já ter carregado o pedido quando o admin resolve.
    $p->alterarDados(fn (array $atual) => array_replace($atual, ['acompanhado_teste' => true]));
    $this->get($this->url)->assertOk()->assertSee('Nada esperando você.')->assertViewHas('totalFila', 0);
    expect(AdminActionLog::sole())->toMatchArray(['acao' => 'ficha_pedido_resolver', 'target_user_id' => $this->dono->id]);
    $p->update($regra === 'atencao'
        ? ['status' => FichaPedido::EM_PRODUCAO, 'pago_em' => now()->subMinutes(16)]
        : ['status' => FichaPedido::ATENCAO]);
    $this->get($this->url)->assertOk()->assertViewHas('totalFila', 1);
})->with([
    ['atencao', 'Exige atenção'],
    ['parado', 'Parado há 14 h'],
    ['sem_protocolo', 'Não entrou na OficialData'],
    ['orcamento', 'Cartório sem orçamento há 2 d'],
    ['fiador', 'Matrícula do fiador em conferência'],
    ['pix_tardio', 'Pagou depois de vencer: valor no saldo, sem pedido'],
]);

it('conta a janela de São Paulo e mantém Pix aberto e orçamento enviado fora do selo', function () {
    $this->travelTo(\Carbon\CarbonImmutable::parse('2026-12-14T02:00:00Z'));
    foreach ([$this->admin, $this->dono] as $contaAntiga) {
        $contaAntiga->forceFill(['created_at' => now()->subDay()])->save();
    }
    $pix = pixAdminFicha($this->dono);
    pedidoAdminFicha($this->dono, [
        'status' => FichaPedido::EM_PRODUCAO, 'pago_em' => now()->subHours(2),
        'pagamento_id' => $pix->id, 'protocolo_oficialdata' => 199,
    ]);
    pedidoAdminFicha($this->dono, ['status' => FichaPedido::PRONTO, 'pago_em' => now()->subHours(25)]);
    pedidoAdminFicha($this->dono, ['status' => FichaPedido::AGUARDANDO_PAGAMENTO, 'pagamento_id' => pixAdminFicha($this->dono, false)->id]);
    $orcado = pedidoAdminFicha($this->dono, ['status' => FichaPedido::ORCADO]);
    $orcado->forceFill(['updated_at' => now()->subHours(25)])->save();
    User::factory()->create(['origem_cadastro' => CompradorFicha::ORIGEM]);
    User::factory()->create(['origem_cadastro' => 'site']);

    $this->actingAs($this->admin)->get($this->url)->assertOk()->assertSee('domingo 13/12')
        ->assertSee('Orçamento enviado, sem aprovação')->assertSee('Pix aberto')
        ->assertViewHasAll(['vendidos' => 1, 'vendas' => 100.0, 'pixGerados' => 2, 'pixPagos' => 1, 'emProducao' => 1, 'contasNovas' => 1, 'totalFila' => 0]);
});

it('devolve o valor debitado e audita cada devolução efetiva', function () {
    $p = pedidoAdminFicha($this->dono, ['pago_em' => now()]);
    SaldoTransacao::create(['user_id' => $this->dono->id, 'type' => RelatorioPedidoService::TIPO_LANCAMENTO,
        'source_type' => $p->getMorphClass(), 'source_id' => $p->id, 'amount' => -100, 'balance_after' => 0]);
    $url = $this->url.'/pedidos/'.$p->id;
    $dados = ['valor' => '60.00', 'motivo' => 'Cartório devolveu', 'devolvido_esperado' => '0'];
    $this->actingAs($this->admin)->get($url)->assertOk()->assertSee('Devolver ao saldo');
    $this->post($url.'/devolver', $dados)->assertRedirect($url);
    $this->postJson($url.'/devolver', $dados)->assertUnprocessable()->assertJsonValidationErrors('valor');
    $this->postJson($url.'/devolver', ['valor' => '40.01', 'motivo' => 'Excesso'])->assertUnprocessable()->assertJsonValidationErrors('valor');
    $this->postJson($url.'/devolver', ['valor' => '-1', 'motivo' => 'Incorreto'])->assertUnprocessable()->assertJsonValidationErrors('valor');
    $this->postJson($url.'/devolver', ['valor' => 40])->assertUnprocessable()->assertJsonValidationErrors('motivo');
    $this->post($url.'/devolver', ['valor' => '40.00', 'motivo' => 'Restante'])->assertRedirect($url);

    expect((float) $this->dono->fresh()->credits)->toBe(100.0)
        ->and($p->fresh()->devolvido)->toBe(100.0)
        ->and(SaldoTransacao::where('type', RelatorioPedidoService::TIPO_ESTORNO)->pluck('amount')->all())->toBe([60.0, 40.0]);
    $logs = AdminActionLog::orderBy('id')->get();
    expect($logs)->toHaveCount(2)
        ->and($logs[0]->admin_user_id)->toBe($this->admin->id)
        ->and($logs[0]->target_user_id)->toBe($this->dono->id)
        ->and($logs[0]->acao)->toBe('ficha_pedido_devolver')
        ->and($logs[0]->detalhe)->toMatchArray(['ficha_pedido_id' => $p->id, 'valor' => 60]);
    $this->get($url)->assertOk()->assertSee('Cartório devolveu')->assertSee('Crédito no saldo')->assertSee('Total devolvido');
});

it('não credita novamente um Pix sem débito de abertura', function () {
    $p = pedidoAdminFicha($this->dono, ['pago_em' => now(), 'pagamento_id' => pixAdminFicha($this->dono)->id]);
    $url = $this->url.'/pedidos/'.$p->id;

    $this->actingAs($this->admin)->get($url)->assertOk()->assertDontSee('Devolver ao saldo');
    $this->postJson($url.'/devolver', ['valor' => 100, 'motivo' => 'Pix tardio'])->assertUnprocessable();
    expect((float) $this->dono->fresh()->credits)->toBe(0.0)->and(AdminActionLog::count())->toBe(0);
});

it('valida reenvio, audita conferência com exceção e reenvia a notificação de pronto', function () {
    $p = pedidoAdminFicha($this->dono, ['protocolo_oficialdata' => 817, 'pago_em' => now()]);
    $url = $this->url.'/pedidos/'.$p->id;
    $this->actingAs($this->admin)->postJson($url.'/reenviar')->assertUnprocessable()->assertJsonValidationErrors('acao');
    $this->motor->shouldReceive('situacao')->once()->andThrow(new RuntimeException('API indisponível'));
    $this->post($url.'/conferir')->assertRedirect($url);
    $this->get($url)->assertOk()->assertSee('A conferência não foi concluída.');
    $p->update(['status' => FichaPedido::EM_PRODUCAO, 'protocolo_oficialdata' => null]);
    $this->motor->shouldReceive('enviar')->once()->andReturnUsing(fn (FichaPedido $pedido) => $pedido->update(['protocolo_oficialdata' => 817]));
    $this->post($url.'/reenviar')->assertRedirect($url)->assertSessionHas('status', 'Pedido enviado à OficialData.');

    $p->update(['status' => FichaPedido::PRONTO]);
    $this->post($url.'/aviso')->assertRedirect($url);
    Notification::assertSentTo($this->dono, RelatorioFichaProntoNotification::class);
    $this->post($url.'/nota', ['motivo' => 'Conferido com a equipe'])->assertRedirect($url);
    $this->get($url)->assertOk()->assertSee('Conferido com a equipe');
    expect(AdminActionLog::orderBy('id')->pluck('acao')->all())->toBe([
        'ficha_pedido_conferir', 'ficha_pedido_reenviar', 'ficha_pedido_aviso', 'ficha_pedido_nota',
    ]);
});

it('busca por e-mails exatos, token e protocolo e filtra datas em São Paulo', function () {
    $this->travelTo(\Carbon\CarbonImmutable::parse('2026-12-14T02:00:00Z'));
    $autor = User::factory()->create(['email' => 'autor@example.com']);
    $p = pedidoAdminFicha($this->dono, ['autor_user_id' => $autor->id, 'protocolo_oficialdata' => 198177]);
    $antigo = pedidoAdminFicha($this->dono, ['autor_user_id' => $autor->id, 'status' => FichaPedido::PRONTO]);
    $antigo->forceFill(['created_at' => now()->subDay()])->save();
    $url = $this->url.'/pedidos';

    $this->actingAs($this->admin);
    foreach ([$this->dono->email, 'AUTOR@example.com', $p->token, '198177', 'REL-198177'] as $busca) {
        $this->get($url.'?'.http_build_query(['busca' => $busca, 'periodo' => 'hoje']))->assertOk()
            ->assertViewHas('pedidos', fn ($pagina) => $pagina->total() === 1 && $pagina->first()->is($p));
    }
    $this->get($url.'?busca=autor%40example.com&produto=posso-comprar&periodo=hoje&situacao=pronto')
        ->assertOk()->assertViewHas('contagens', fn ($contagens) => $contagens->get('atencao') === 1)
        ->assertViewHas('pedidos', fn ($pagina) => $pagina->total() === 0);
    $this->get($url.'?busca=autor%40example')->assertOk()->assertSee('Nenhum pedido encontrado');
});

it('mascara CPF e CNPJ de terceiros no HTML e protege o PDF pelo admin e pelo prazo', function () {
    Storage::fake('local');
    Storage::disk('local')->put('fichas/arquivo.pdf', '%PDF-teste');
    $p = pedidoAdminFicha($this->dono, ['status' => FichaPedido::PRONTO, 'arquivo_path' => 'fichas/arquivo.pdf',
        'pdf_expira_em' => now()->addHour(), 'motivo_atencao' => 'Conferir 123.456.789-00 e 12.345.678/0001-00',
        'dados' => ['vendedores' => [
            ['nome' => 'Maria', 'documento' => '12345678900'],
            ['nome' => 'Empresa', 'documento' => '12345678000100'],
        ]]]);
    $url = $this->url.'/pedidos/'.$p->id;
    $this->actingAs($this->admin)->get($url)->assertOk()
        ->assertSee('***.456.789-**')->assertSee('**.***.678/****-**')
        ->assertDontSee('123.456.789-00')->assertDontSee('12345678900')->assertDontSee('12.345.678/0001-00')
        ->assertSee('Baixar PDF');
    $this->get($url.'/pdf')->assertDownload('ficha-do-imovel-'.$p->id.'.pdf');
    $this->actingAs($this->dono)->get($url.'/pdf')->assertNotFound();
    $this->travel(2)->hours();
    $this->actingAs($this->admin)->get($url.'/pdf')->assertNotFound();
    $this->get($url)->assertSee('PDF apagado pela retenção');
});
