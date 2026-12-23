<?php

use App\Jobs\GerarDossieInvestigacaoJob;
use App\Models\AccountSubscription;
use App\Models\DossiePedido;
use App\Models\Investigacao;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Investigacao\DossiePedidoService;
use App\Services\Investigacao\LeituraAssistida;
use App\Services\SaldoService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * O pedido do Dossiê do Caso: quem pode, quanto custa, a revisão da leitura com IA e a entrega.
 * 1. não cobrar duas vezes; 2. não trabalhar sem cobrar; 3. não entregar o arquivo de outra conta;
 * 4. número que não está no dossiê não passa, nem da IA nem de quem revisa.
 */
beforeEach(function () {
    Http::preventStrayRequests();
    config(['services.gemini.key' => 'falsa', 'services.gemini.base_url' => 'https://gemini.teste/v1beta']);
});

function casoDoPedido(User $user): Investigacao
{
    return Investigacao::create(['user_id' => $user->id, 'nome' => 'Caso Teste', 'alvo_documento' => '01073199185', 'grafo' => ['nos' => []]]);
}

function saldoQueCobra(bool $passa = true, int $vezes = 1): void
{
    $saldo = Mockery::mock(SaldoService::class);
    $saldo->shouldReceive('deduct')->times($vezes)->andReturn($passa);
    app()->instance(SaldoService::class, $saldo);
}

it('mostra a tela com a leitura por IA desmarcada e o preço no botão', function () {
    $user = User::factory()->create(['is_admin' => true]);
    $caso = casoDoPedido($user);

    $this->actingAs($user)->get(route('app.investigacao.dossie.tela', ['id' => $caso->id]))
        ->assertOk()
        ->assertSee('Incluir Leitura com IA')
        ->assertSee("Gerar Dossiê (R\$\u{A0}30,00)")
        ->assertDontSee('checked', false);
});

it('cobra uma vez, manda para a fila e não abre um segundo pedido enquanto o primeiro está aberto', function () {
    Queue::fake();
    $user = User::factory()->create(['is_admin' => true]);
    $caso = casoDoPedido($user);
    saldoQueCobra();
    $rota = route('app.investigacao.dossie', ['id' => $caso->id]);

    $this->actingAs($user)->post($rota, ['leitura' => '1'])->assertRedirect(route('app.investigacao.dossie.tela', ['id' => $caso->id]));
    $this->actingAs($user)->post($rota)->assertRedirect();

    $pedido = DossiePedido::sole();
    expect((float) $pedido->custo_reais)->toBe(DossiePedidoService::PRECO)
        ->and($pedido->status)->toBe(DossiePedido::STATUS_FILA)
        ->and($pedido->opcoes)->toBe(['leitura' => true]);
    Queue::assertPushed(GerarDossieInvestigacaoJob::class, 1);
});

it('fecha o pedido sem trabalhar quando o saldo não cobre', function () {
    Queue::fake();
    $user = User::factory()->create(['is_admin' => true]);
    $caso = casoDoPedido($user);
    saldoQueCobra(passa: false);

    $this->actingAs($user)->post(route('app.investigacao.dossie', ['id' => $caso->id]))->assertSessionHas('error');

    expect(DossiePedido::sole()->status)->toBe(DossiePedido::STATUS_ERRO);
    Queue::assertNothingPushed();
});

// ⚠️ O código do plano de topo é `enterprise` e o RÓTULO é "Corporativo"; existe um `codigo = corporativo`
// cujo rótulo é "Escritório". Escolher pelo rótulo daria o dossiê de graça ao plano errado.
it('não cobra do plano de topo e cobra do plano cujo rótulo parece o de topo', function () {
    Queue::fake();
    $assinar = function (User $user, string $codigo, string $nome) {
        $plano = SubscriptionPlan::firstOrCreate(['codigo' => $codigo], ['nome' => $nome, 'preco_mensal_centavos' => 0, 'preco_anual_centavos' => 0]);
        AccountSubscription::create(['user_id' => $user->id, 'subscription_plan_id' => $plano->id, 'status' => AccountSubscription::STATUS_ATIVA,
            'ciclo' => 'mensal', 'iniciada_em' => now(), 'renova_em' => now()->addMonth()]);

        return $user->fresh();
    };
    $topo = $assinar(User::factory()->create(['is_admin' => true]), 'enterprise', 'Corporativo');
    $escritorio = $assinar(User::factory()->create(), 'corporativo', 'Escritório');
    saldoQueCobra(vezes: 0);

    $this->actingAs($topo)->post(route('app.investigacao.dossie', ['id' => casoDoPedido($topo)->id]))->assertRedirect();

    expect((float) DossiePedido::sole()->custo_reais)->toBe(0.0)
        ->and(app(DossiePedidoService::class)->precoPara($escritorio))->toBe(DossiePedidoService::PRECO);
});

it('entrega o pacote e o PDF de dentro dele só para o dono do pedido', function () {
    Storage::fake('local');
    $dono = User::factory()->create(['is_admin' => true]);
    $estranho = User::factory()->create(['is_admin' => true]);
    $caso = casoDoPedido($dono);
    Storage::disk('local')->makeDirectory("arquivos/{$dono->id}");
    $zip = new ZipArchive;
    $zip->open(Storage::disk('local')->path("arquivos/{$dono->id}/dossie.zip"), ZipArchive::CREATE);
    $zip->addFromString('dossie-od-1234-5678.pdf', '%PDF-1.4 teste');
    $zip->addFromString('originais/01-cnd.pdf', '%PDF-1.4 original');
    $zip->addFromString('manifesto.txt', 'x');
    $zip->close();
    $pedido = DossiePedido::create(['user_id' => $dono->id, 'investigacao_id' => $caso->id, 'status' => DossiePedido::STATUS_PRONTO,
        'arquivo_path' => "arquivos/{$dono->id}/dossie.zip", 'bytes' => 6, 'paginas' => 4, 'custo_reais' => 30, 'concluido_em' => now()]);
    $rota = fn (array $extra = []) => route('app.investigacao.dossie.baixar', ['id' => $caso->id, 'pedido' => $pedido->id] + $extra);

    $this->actingAs($dono)->get($rota())->assertOk()->assertDownload('dossie.zip');
    expect($this->actingAs($dono)->get($rota(['formato' => 'pdf']))->assertOk()->assertHeader('Content-Type', 'application/pdf')->getContent())
        ->toBe('%PDF-1.4 teste');
    $this->actingAs($estranho)->get($rota())->assertNotFound();
    $this->actingAs($dono)->get(route('app.investigacao.dossie.tela', ['id' => $caso->id]))->assertSee('Baixar PDF')->assertSee('Baixar ZIP');
});

it('fecha o pedido quando o job morre sem passar pelo catch', function () {
    $user = User::factory()->create(['is_admin' => true]);
    $pedido = DossiePedido::create(['user_id' => $user->id, 'investigacao_id' => casoDoPedido($user)->id, 'status' => DossiePedido::STATUS_PROCESSANDO, 'custo_reais' => 0]);

    (new GerarDossieInvestigacaoJob($pedido->id))->failed(new RuntimeException('Allowed memory size exhausted'));

    expect($pedido->fresh()->status)->toBe(DossiePedido::STATUS_ERRO)->and($pedido->fresh()->erro)->toContain('memory');
});

it('fecha para quem não é admin enquanto a janela do dossiê estiver fechada', function () {
    Queue::fake();
    $user = User::factory()->create(['is_admin' => false]);
    $caso = casoDoPedido($user);

    $this->actingAs($user)->post(route('app.investigacao.dossie', ['id' => $caso->id]))->assertForbidden();
    $this->actingAs($user)->get(route('app.investigacao.dossie.tela', ['id' => $caso->id]))->assertForbidden();
    Queue::assertNothingPushed();
});

it('sem leitura por IA o job grava o ZIP e o pedido fica pronto', function () {
    Storage::fake('local');
    $user = User::factory()->create(['is_admin' => true]);
    $caso = (require base_path('tests/Fixtures/pdf/dossie.php'))($user, 2, transferencia: false);
    $pedido = DossiePedido::create(['user_id' => $user->id, 'investigacao_id' => $caso->id, 'status' => DossiePedido::STATUS_FILA, 'opcoes' => ['leitura' => false], 'custo_reais' => 30]);

    app()->call([new GerarDossieInvestigacaoJob($pedido->id), 'handle']);

    $pedido->refresh();
    expect($pedido->status)->toBe(DossiePedido::STATUS_PRONTO)
        ->and($pedido->paginas)->toBe(6)
        ->and(Storage::disk('local')->exists($pedido->arquivo_path))->toBeTrue()
        ->and($pedido->arquivo_path)->toStartWith("arquivos/{$user->id}/");
    Http::assertNothingSent();
});

it('com leitura por IA para na revisão, recusa número estranho de quem revisa e depois segue para a fila', function () {
    Storage::fake('local');
    Queue::fake();
    $user = User::factory()->create(['is_admin' => true, 'name' => 'Ana', 'sobrenome' => 'Revisora']);
    $caso = (require base_path('tests/Fixtures/pdf/dossie.php'))($user, 0);
    $pedido = DossiePedido::create(['user_id' => $user->id, 'investigacao_id' => $caso->id, 'status' => DossiePedido::STATUS_FILA, 'opcoes' => ['leitura' => true], 'custo_reais' => 30]);
    Http::fake(['gemini.teste/*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => json_encode([
        'sintese' => [['texto' => 'Há dívida ativa da União já ajuizada.', 'refs' => ['secao:capa']]],
        'hipoteses' => [], 'passos' => [['passo' => 'Pedir o inteiro teor', 'motivo' => 'Confirmar a doação.']],
    ])]]]]]])]);

    app()->call([new GerarDossieInvestigacaoJob($pedido->id), 'handle']);

    $pedido->refresh();
    expect($pedido->status)->toBe(DossiePedido::STATUS_REVISAO)
        ->and($pedido->opcoes['ia']['sintese'][0]['texto'])->toBe('Há dívida ativa da União já ajuizada.')
        ->and($pedido->opcoes['fatos'])->not->toBeEmpty();
    $this->actingAs($user)->get(route('app.investigacao.dossie.tela', ['id' => $caso->id]))->assertSee('Revise a Leitura com IA')->assertSee('Gerar sem Revisar');

    $revisar = route('app.investigacao.dossie.revisar', ['id' => $caso->id, 'pedido' => $pedido->id]);
    $this->actingAs($user)->post($revisar, ['acao' => 'revisei', 'sintese' => [['texto' => 'Ela deve R$ 77.777,00 à União.']]])
        ->assertSessionHasErrors('revisao');
    expect($pedido->fresh()->status)->toBe(DossiePedido::STATUS_REVISAO);
    Queue::assertNothingPushed();

    $this->actingAs($user)->post($revisar, ['acao' => 'revisei', 'sintese' => [['texto' => 'Ela tem dívida ativa inscrita desde 02/09/2024.']]])
        ->assertSessionHasNoErrors();
    $pedido->refresh();
    expect($pedido->status)->toBe(DossiePedido::STATUS_FILA)
        ->and($pedido->opcoes['ia']['revisada']['por'])->toBe('Ana Revisora')
        ->and($pedido->opcoes['ia']['conferidos'])->toBe(1);
    Queue::assertPushed(GerarDossieInvestigacaoJob::class, 1);
});

it('a IA que falha não derruba o pedido: o dossiê sai sem a folha da leitura', function () {
    Storage::fake('local');
    $user = User::factory()->create(['is_admin' => true]);
    $caso = (require base_path('tests/Fixtures/pdf/dossie.php'))($user, 0, transferencia: false);
    $pedido = DossiePedido::create(['user_id' => $user->id, 'investigacao_id' => $caso->id, 'status' => DossiePedido::STATUS_FILA, 'opcoes' => ['leitura' => true], 'custo_reais' => 30]);
    Http::fake(['gemini.teste/*' => Http::response('indisponível', 503)]);

    app()->call([new GerarDossieInvestigacaoJob($pedido->id), 'handle']);

    $pedido->refresh();
    expect($pedido->status)->toBe(DossiePedido::STATUS_PRONTO)
        ->and($pedido->paginas)->toBe(4)
        ->and($pedido->opcoes)->toHaveKey('ia', null);
});

it('confere números por formato: valor, data, identificador e placa', function () {
    $fatos = [['ref' => 'secao:capa', 'texto' => 'Dívida de R$ 48.217,33 inscrita em 14/03/2025, processo 1002345-67.2026.8.26.0114, placa FTR4E21, 3 imóveis.']];

    expect(LeituraAssistida::estranhos('Deve 48217,33 desde 2025 no processo 1002345-67.2026.8.26.0114 (3 imóveis, FTR4E21).', $fatos))->toBe([])
        ->and(LeituraAssistida::estranhos('Deve R$ 48.217,34, placa FTR4E22, processo de 2024, em 15/03/2025.', $fatos))
        ->toBe(['48.217,34', 'FTR4E22', '2024', '15/03/2025'])
        ->and(LeituraAssistida::limpar('Doou o imóvel — logo depois (Pág. 9).'))->toBe('Doou o imóvel, logo depois.');
});
