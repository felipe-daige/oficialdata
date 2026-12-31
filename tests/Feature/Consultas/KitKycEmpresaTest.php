<?php

use App\Http\Controllers\Dashboard\ConsultaKycEmpresaController;
use App\Models\Cliente;
use App\Models\ConsultaLote;
use App\Models\MonitoramentoPlano;
use App\Models\Participante;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Api\CatalogoApisProprias;
use App\Services\Api\EspecificacaoKycEmpresa;
use App\Services\Api\Kyc\ResultadoKycEmpresa;
use App\Services\Consultas\Fontes\Advocacia\PdpjProcessosFonte;
use App\Services\Consultas\ReconsultaPelaTela;
use App\Services\Consultas\RetryConsultaService;
use App\Services\Consultas\ThrottleProvider;
use App\Services\PricingCatalogService;
use App\Services\SaldoService;
use App\Support\Cnpj;
use App\Support\Kyc\ComposicaoKycEmpresa;
use App\Support\Monitoramento\PlanoCatalog;
use Illuminate\Bus\PendingBatch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

use function Pest\Laravel\actingAs;

require_once __DIR__.'/../../Support/KycFontesFalsas.php';

uses(RefreshDatabase::class);

/** KYC de empresa na tela (Checagem de Empresa no Estúdio): lista de CNPJ, um KYC por CNPJ. */
const PARTES_KIT = ['dividas', 'cobrancas', 'trabalhista', 'processos'];

function contaKitKyc(bool $admin = true, float $saldo = 100.0): User
{
    $owner = User::factory()->create(['is_admin' => $admin]);
    app(AccountService::class)->ensureForOwner($owner);
    Cliente::create([
        'user_id' => $owner->id, 'tipo_pessoa' => 'PJ', 'documento' => '11222333000181',
        'nome' => 'Escritório', 'razao_social' => 'Escritório', 'is_empresa_propria' => true, 'ativo' => true,
    ]);
    if ($saldo > 0) {
        app(SaldoService::class)->add($owner, $saldo, type: 'purchase', description: 'Teste');
    }

    return $owner->refresh();
}

/** CNPJ válido (dígitos verificadores calculados) para a sequência dada. */
function cnpjKit(int $n): string
{
    $base = str_pad((string) (10000000 + $n), 8, '0', STR_PAD_LEFT).'0001';
    foreach ([[5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2], [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2]] as $pesos) {
        $resto = array_sum(array_map(fn ($d, $p) => (int) $d * $p, str_split($base), $pesos)) % 11;
        $base .= $resto < 2 ? '0' : (string) (11 - $resto);
    }

    return $base;
}

function listaKit(int $quantidade): string
{
    return implode("\n", array_map(cnpjKit(...), range(1, $quantidade)));
}

/** @param  int|string  $lista  quantos CNPJs da sequência, ou a lista colada */
function cotarKit(User $user, int|string $lista, array $partes = PARTES_KIT): Illuminate\Testing\TestResponse
{
    return actingAs($user)->postJson('/app/consultas/kyc-empresa/cotar', [
        'cnpjs' => is_int($lista) ? listaKit($lista) : $lista, 'partes' => $partes,
    ]);
}

/** @param  int|string  $lista  quantos CNPJs da sequência, ou a lista colada */
function executarKit(User $user, int|string $lista, float $total, array $partes = PARTES_KIT, ?string $tab = null): Illuminate\Testing\TestResponse
{
    return actingAs($user)->postJson('/app/consultas/kyc-empresa/executar', [
        'cnpjs' => is_int($lista) ? listaKit($lista) : $lista, 'partes' => $partes,
        'tab_id' => $tab ?? (string) Str::uuid(), 'total_confirmado' => $total,
    ]);
}

function devolvidoKit(User $user): float
{
    return round((float) SaldoTransacao::where('user_id', $user->id)->where('type', 'consulta_refund')->sum('amount'), 2);
}

function debitadoKit(User $user): float
{
    return round(abs((float) SaldoTransacao::where('user_id', $user->id)->where('type', 'consulta_lote')->sum('amount')), 2);
}

beforeEach(function () {
    Storage::fake('local');
    config([
        'consultas.infosimples_ativo' => true,
        'consultas.providers.infosimples.token' => 'fixture',
        'consultas.retry.auto.max_tentativas' => 0,
        'consultas.retry.auto.por_fonte' => [],
        // Como em produção: a PGFN sai da base própria, custo zero. A fonte de mentira se diz InfoSimples,
        // e com o custo dela o piso subiria a parte de dívida ativa de 0,30 para 0,48.
        'advocacia.custo_provedor.pgfn_devedores' => 0,
    ]);
    registrarFontesKyc();
    app()->instance(ThrottleProvider::class, Mockery::mock(ThrottleProvider::class)->shouldIgnoreMissing());
    Http::fake(['*' => Http::response(['code' => 200, 'header' => ['billable' => true], 'data' => [[]]], 200)]);
});

it('o kit fica no catálogo inativo, com a composição do KYC', function () {
    $kit = PlanoCatalog::forCodigo('kyc_empresa');

    expect($kit['nome'])->toBe('KYC de empresa')
        ->and($kit['is_active'])->toBeFalse()
        ->and($kit['custo_creditos'])->toBe(2.90)
        ->and($kit['consultas_incluidas'])->toBe(ComposicaoKycEmpresa::fontes())
        ->and(array_column($kit['etapas'], 'label'))->toBe(
            ['Preparando consulta', 'Dados cadastrais', 'Dívidas e cobranças', 'Processos', 'Salvando resultados'],
        );
});

it('a tela antiga abre a gaveta da Checagem em Relatórios do Estúdio', function () {
    actingAs(contaKitKyc())->get('/app/consultas/kyc-empresa')
        ->assertRedirect(route('app.relatorios.historico', ['estudio' => 1]).'#checagem');
});

it('3 CNPJs: 8,70 debitados, um job por CNPJ na fila da tela, com o prazo de 300 s no lote', function () {
    Bus::fake();
    $user = contaKitKyc();

    cotarKit($user, 3)->assertOk()->assertJson(['quantidade' => 3, 'total' => 8.7, 'por_cnpj' => 2.9]);
    $r = executarKit($user, 3, 8.70)->assertOk();

    $lote = ConsultaLote::sole();
    expect(debitadoKit($user))->toBe(8.70)
        ->and($r->json('redirect_url'))->toBe(route('app.consulta.kyc.resultado', ['lote' => $lote->id]))
        ->and($lote->total_participantes)->toBe(3)
        ->and($lote->origem)->not->toBe(ConsultaLote::ORIGEM_API)
        ->and($lote->resultado_resumo['prazo_segundos'])->toBe(300)
        ->and($lote->resultado_resumo['kyc'])->toBe(['partes' => PARTES_KIT, 'pacotes' => 3])
        ->and($lote->sensivel_finalidade)->toBe(ComposicaoKycEmpresa::FINALIDADE)
        ->and(Participante::where('user_id', $user->id)->count())->toBe(3);
    Bus::assertBatched(fn (PendingBatch $batch) => $batch->queue() === null && $batch->jobs->count() === 3
        && $batch->jobs->every(fn ($job) => round(array_sum($job->precosVenda), 4) === 2.90
            && count($job->somenteFontes) === count(ComposicaoKycEmpresa::fontes())));
});

it('sem cobranças: 2,70 por CNPJ na cotação e no débito', function () {
    Bus::fake();
    $user = contaKitKyc();
    $partes = ['dividas', 'trabalhista', 'processos'];

    cotarKit($user, 2, $partes)->assertOk()->assertJson(['por_cnpj' => 2.7, 'total' => 5.4]);
    executarKit($user, 2, 5.40, $partes)->assertOk();

    expect(debitadoKit($user))->toBe(5.40)
        ->and(ConsultaLote::sole()->sensivel_finalidade)->toBeNull();
});

it('a faixa de volume avança dentro do lote: 99 no mês mais 3 CNPJs', function () {
    Bus::fake();
    $user = contaKitKyc();
    ConsultaLote::create([
        'user_id' => $user->id, 'status' => ConsultaLote::STATUS_CONCLUIDO, 'total_participantes' => 99,
        'creditos_cobrados' => 0, 'tab_id' => (string) Str::uuid(),
        'resultado_resumo' => ['kyc' => ['partes' => PARTES_KIT, 'pacotes' => 99]],
    ]);

    cotarKit($user, 3)->assertOk()->assertJson(['total' => 7.7, 'por_cnpj' => 2.9, 'menor_por_cnpj' => 2.4]);
    executarKit($user, 3, 7.70)->assertOk();

    expect(debitadoKit($user))->toBe(7.70);
});

it('nenhuma parte paga, CNPJ inválido ou lista vazia: 422 sem lote, alvo ou débito', function (array $corpo, string $campo) {
    $user = contaKitKyc();

    foreach (['cotar', 'executar'] as $acao) {
        actingAs($user)->postJson("/app/consultas/kyc-empresa/{$acao}", $corpo + [
            'cnpjs' => cnpjKit(1), 'partes' => PARTES_KIT, 'tab_id' => (string) Str::uuid(), 'total_confirmado' => 2.90,
        ])->assertStatus(422)->assertJsonValidationErrors($campo);
    }

    expect(ConsultaLote::count())->toBe(0)
        ->and(Participante::count())->toBe(0)
        ->and(debitadoKit($user))->toBe(0.0);
})->with([
    'nenhuma parte' => [['partes' => []], 'partes'],
    'só cadastro' => [['partes' => ['cadastro']], 'partes.0'],
    'CNPJ errado' => [['cnpjs' => "19131243000197\n19131243000100"], 'cnpjs'],
    'CPF' => [['cnpjs' => '529.982.247-25'], 'cnpjs'],
    'vazia' => [['cnpjs' => '  '], 'cnpjs'],
]);

it('lista colada com máscara, nome ao lado e repetição vira um alvo por CNPJ', function () {
    $user = contaKitKyc();

    actingAs($user)->postJson('/app/consultas/kyc-empresa/cotar', [
        'cnpjs' => "19.131.243/0001-97 Agro Vale Ltda\r\n19131243000197\n".cnpjKit(1), 'partes' => PARTES_KIT,
    ])->assertOk()->assertJson(['quantidade' => 2, 'total' => 5.8]);
});

it('saldo insuficiente ou total diferente do mostrado: nada é criado', function () {
    $user = contaKitKyc(saldo: 1.0);
    executarKit($user, 2, 5.80)->assertStatus(402);

    $rico = contaKitKyc();
    executarKit($rico, 2, 1.00)->assertStatus(422)->assertJsonValidationErrors('cotacao');

    expect(ConsultaLote::count())->toBe(0)
        ->and(Participante::count())->toBe(0)
        ->and(debitadoKit($rico))->toBe(0.0);
});

it('o mesmo pedido enviado duas vezes cobra uma', function () {
    Bus::fake();
    $user = contaKitKyc();
    $tab = (string) Str::uuid();

    $um = executarKit($user, 2, 5.80, tab: $tab)->assertOk()->json('redirect_url');
    $dois = executarKit($user, 2, 5.80, tab: $tab)->assertOk()->json('redirect_url');

    expect($dois)->toBe($um)
        ->and(ConsultaLote::count())->toBe(1)
        ->and(debitadoKit($user))->toBe(5.80);
});

it('lote de 500 CNPJs é aceito na fila', function () {
    Bus::fake();
    $user = contaKitKyc(saldo: 2000.0);

    $total = cotarKit($user, 500)->assertOk()->json('total');
    executarKit($user, 500, $total)->assertOk();

    expect($total)->toEqual(1250.0)
        ->and(ConsultaLote::sole()->total_participantes)->toBe(500);
    Bus::assertBatched(fn (PendingBatch $batch) => $batch->jobs->count() === 500);
});

it('PDPJ falho num CNPJ devolve a parte dos tribunais só daquele', function () {
    $falho = cnpjKit(2);
    Http::swap(new Illuminate\Http\Client\Factory);
    Http::fake(fn ($request) => Http::response(
        ($request['cnpj'] ?? null) === $falho && str_starts_with((string) ($request['fonte'] ?? ''), PdpjProcessosFonte::PREFIXO)
            ? ['code' => 600, 'header' => ['billable' => false]]
            : ['code' => 200, 'header' => ['billable' => true], 'data' => [[]]],
        200,
    ));
    $user = contaKitKyc();

    executarKit($user, 3, 8.70)->assertOk();

    $doBloco = round(array_sum(array_intersect_key(
        ComposicaoKycEmpresa::ratear(2.90, ComposicaoKycEmpresa::fontes()),
        array_flip(PdpjProcessosFonte::chaves()),
    )), 2);
    $devolvido = round((float) SaldoTransacao::where('user_id', $user->id)
        ->where('type', '!=', 'purchase')->where('amount', '>', 0)->sum('amount'), 2);

    expect(ConsultaLote::sole()->status)->toBe(ConsultaLote::STATUS_CONCLUIDO)
        ->and($devolvido)->toBe($doBloco)
        ->and(round(100.0 - (float) app(SaldoService::class)->getBalance($user->refresh()), 2))->toBe(round(8.70 - $doBloco, 2));
});

it('lote de KYC não oferece tentar de novo nem consultar novamente pelo preço por fonte', function () {
    Http::swap(new Illuminate\Http\Client\Factory);
    Http::fake(['*' => Http::response(['code' => 600, 'header' => ['billable' => false]], 200)]);
    $user = contaKitKyc();
    executarKit($user, 1, 2.90)->assertOk();
    $lote = ConsultaLote::sole();

    expect(app(RetryConsultaService::class)->pendentesRetry($lote)['alvos'])->toBe([])
        ->and(app(RetryConsultaService::class)->pendentesRetry($lote)['elegiveis'])->toBe([])
        ->and(app(ReconsultaPelaTela::class)->oferta($lote, $user->id))->toBeNull();
});

it('conta que não é admin não vê o kit nem consegue usar', function () {
    $cliente = contaKitKyc(admin: false);

    actingAs($cliente)->get('/app/consultas/kyc-empresa')->assertNotFound();
    cotarKit($cliente, 1)->assertNotFound();
    executarKit($cliente, 1, 2.90)->assertNotFound();
    config(['consulta_alvo.publico' => true]);
    actingAs($cliente)->get('/app/consultas')->assertOk()->assertDontSee('estudio=1#checagem');
    actingAs(contaKitKyc())->get('/app/consultas')->assertOk()->assertSee('estudio=1#checagem');

    expect(ConsultaLote::count())->toBe(0);
});

it('um tribunal fora do ar: a tela diz que é parcial, e o preço e o débito caem só por ele', function () {
    Bus::fake();
    $tribunal = PdpjProcessosFonte::chaves()[0];
    registrarFontesKyc(foraDoAr: [$tribunal]);
    $user = contaKitKyc();

    $rateio = ComposicaoKycEmpresa::ratear(2.90, ComposicaoKycEmpresa::fontes());
    $preco = round(array_sum(array_diff_key($rateio, [$tribunal => true])), 2);

    cotarKit($user, 1)->assertOk()->assertJson([
        'total' => $preco,
        'indisponiveis' => [],
        'parciais' => ['Processos: 1 de '.count(PdpjProcessosFonte::chaves()).' tribunais fora do ar'],
    ]);
    executarKit($user, 1, $preco)->assertOk();

    expect($preco)->toBeLessThan(2.90)
        ->and(debitadoKit($user))->toBe($preco);
});

it('parte com todas as fontes fora do ar: sai inteira e não é cobrada', function (array $foraDoAr, string $rotulo, string $parte) {
    Bus::fake();
    registrarFontesKyc(foraDoAr: $foraDoAr);
    $user = contaKitKyc();

    $rateio = ComposicaoKycEmpresa::ratear(2.90, ComposicaoKycEmpresa::fontes());
    $preco = round(array_sum(array_diff_key($rateio, array_flip($foraDoAr))), 2);

    cotarKit($user, 1)->assertOk()->assertJson(['total' => $preco, 'indisponiveis' => [$rotulo], 'parciais' => []]);
    executarKit($user, 1, $preco)->assertOk();

    expect(debitadoKit($user))->toBe($preco);
    Bus::assertBatched(fn (PendingBatch $batch) => collect($batch->jobs->first()->somenteFontes)
        ->doesntContain(fn (string $c) => ComposicaoKycEmpresa::blocoDe($c) === $parte));
})->with([
    'cobranças' => fn () => [['quod_restritivo_acoes'], 'Cobranças e negativações', 'cobrancas'],
    'os tribunais todos' => fn () => [PdpjProcessosFonte::chaves(), 'Processos', 'processos'],
]);

it('o kit nunca vira plano da escada: fora das listas e recusado nos aceites antigos', function () {
    $user = contaKitKyc();
    $kit = MonitoramentoPlano::updateOrCreate(['codigo' => 'kyc_empresa'], PlanoCatalog::forCodigo('kyc_empresa'));
    $cliente = Cliente::create(['user_id' => $user->id, 'documento' => '11444777000161', 'razao_social' => 'CLIENTE', 'ativo' => true]);
    $participante = Participante::create(['user_id' => $user->id, 'cliente_id' => $cliente->id, 'documento' => cnpjKit(1), 'razao_social' => 'ALVO']);

    expect(MonitoramentoPlano::ativos()->pluck('codigo'))->not->toContain('kyc_empresa')
        ->and(array_column(app(PricingCatalogService::class)->getProductCatalog(), 'slug'))->not->toContain('kyc_empresa');

    $alvos = ['participante_ids' => [$participante->id], 'plano_id' => $kit->id, 'tab_id' => (string) Str::uuid()];
    actingAs($user)->postJson('/app/consulta/nova/calcular-custo', $alvos)->assertStatus(400);
    actingAs($user)->postJson('/app/consulta/nova/executar', $alvos)->assertStatus(400);
    actingAs($user)->postJson('/app/monitoramento/assinatura', [
        'participante_id' => $participante->id, 'plano_id' => $kit->id, 'frequencia' => 'mensal',
    ])->assertNotFound();

    expect(ConsultaLote::count())->toBe(0)
        ->and(debitadoKit($user))->toBe(0.0);
});

it('a tela abre para quem a API abre: a mesma regra da spec', function () {
    $spec = app(CatalogoApisProprias::class)->porSlug(EspecificacaoKycEmpresa::SLUG);
    $cliente = contaKitKyc(admin: false);
    $admin = contaKitKyc();

    foreach ([$cliente, $admin] as $user) {
        expect(ConsultaKycEmpresaController::liberada($user))
            ->toBe(app(CatalogoApisProprias::class)->abertaPara($spec, $user->ownedAccount));
    }
    expect(ConsultaKycEmpresaController::liberada($admin))->toBeTrue()
        ->and(ConsultaKycEmpresaController::liberada($cliente))->toBeFalse();
});

it('matriz e filial na mesma lista: dois KYC inteiros, a CNDT nas duas e o débito igual à cotação', function () {
    Bus::fake();
    $user = contaKitKyc();
    $lista = Cnpj::daOrdem('10000001', 1)."\n".Cnpj::daOrdem('10000001', 2);

    $total = cotarKit($user, $lista)->assertOk()->assertJson(['quantidade' => 2, 'total' => 5.80, 'por_cnpj' => 2.90])->json('total');
    executarKit($user, $lista, $total)->assertOk();

    expect(debitadoKit($user))->toBe(5.80)
        ->and(ConsultaLote::sole()->resultado_resumo['kyc']['pacotes'])->toBe(2);
    Bus::assertBatched(fn (PendingBatch $batch) => $batch->jobs->count() === 2
        && $batch->jobs->every(fn ($job) => in_array('cndt', $job->somenteFontes, true)
            && round(array_sum($job->precosVenda), 4) === 2.90));
});

it('parte que responde INDETERMINADO sai não consultada e devolve a parte dela', function () {
    registrarFontesKyc(status: ['quod_restritivo_acoes' => 'INDETERMINADO']);
    $user = contaKitKyc();

    executarKit($user, 1, 2.90)->assertOk();

    $lote = ConsultaLote::sole();
    $resposta = ResultadoKycEmpresa::projetar((array) $lote->resultados()->sole()->resultado_dados, PARTES_KIT);
    $parte = ComposicaoKycEmpresa::ratear(2.90, ComposicaoKycEmpresa::fontes())['quod_restritivo_acoes'];
    expect($lote->status)->toBe(ConsultaLote::STATUS_CONCLUIDO)
        ->and($resposta['blocos']['cobrancas']['situacao'])->toBe('nao_consultado')
        ->and($resposta['veredito'])->toBe('incompleto')
        ->and(devolvidoKit($user))->toBe($parte)
        ->and((float) app(SaldoService::class)->getBalance($user->refresh()))->toBe(round(100 - 2.90 + $parte, 2));
});

it('tribunal fora do ar no aceite e tudo falhando: o estorno devolve o cobrado, ao centavo', function () {
    Http::swap(new Illuminate\Http\Client\Factory);
    Http::fake(['*' => Http::response(['code' => 600, 'header' => ['billable' => false]], 200)]);
    registrarFontesKyc(foraDoAr: [PdpjProcessosFonte::chaves()[1]]);
    $user = contaKitKyc();

    // 2,90 menos um tribunal = 2,8733, cobrado 2,87 por CNPJ. Com as partes cruas, os três estornos
    // somariam 8,6199 e devolveriam 8,62.
    $total = cotarKit($user, 3)->assertOk()->assertJson(['total' => 8.61, 'por_cnpj' => 2.87])->json('total');
    executarKit($user, 3, $total)->assertOk();

    expect(debitadoKit($user))->toBe(8.61)
        ->and(devolvidoKit($user))->toBe(8.61)
        ->and((float) app(SaldoService::class)->getBalance($user->refresh()))->toBe(100.0);
});

it('o lote da Checagem no Estúdio: contagem, empresas, valores e o laudo do Resultado', function () {
    registrarFontesKyc(status: ['quod_restritivo_acoes' => 'INDETERMINADO']);
    $user = contaKitKyc();
    executarKit($user, 2, 5.80)->assertOk();
    $lote = ConsultaLote::sole();
    $parte = ComposicaoKycEmpresa::ratear(2.90, ComposicaoKycEmpresa::fontes())['quod_restritivo_acoes'];

    $html = actingAs($user)->get(route('app.consulta.kyc.resultado', ['lote' => $lote->id]))->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertViewHas('contagem', ['com' => 0, 'sem' => 0, 'incompleta' => 2, 'checando' => 0])
        ->assertSeeInOrder(['Relatórios', 'Checagem de 2 Empresas', 'Cobrado', \App\Support\Dinheiro::brl(5.8), 'Devolvido',
            \App\Support\Dinheiro::brl(2 * $parte), 'Baixar os Laudos', 'Incompleta, Valor Devolvido'])
        ->assertSee(route('app.consulta.lote.baixar', ['id' => $lote->id]), false)
        ->assertSee('Cobranças sem Resposta, Valor Devolvido')
        ->assertSee('Fonte sem Resposta, Valor Devolvido')
        ->assertSee('data-painel="Relatórios"', false)
        ->getContent();

    expect(Str::after($html, '</title>'))->not->toContain('—')->not->toContain(' · ')->not->toContain('•');
});

it('a Checagem em curso conta as empresas como Checando e não oferece o laudo', function () {
    Bus::fake();
    $user = contaKitKyc();
    executarKit($user, 3, 8.70)->assertOk();
    $lote = ConsultaLote::sole();

    actingAs($user)->get(route('app.consulta.kyc.resultado', ['lote' => $lote->id]))->assertOk()
        ->assertViewHas('contagem', ['com' => 0, 'sem' => 0, 'incompleta' => 0, 'checando' => 3])
        ->assertSee('data-checando="3"', false)
        ->assertSee('Laudo ao Terminar')
        ->assertDontSee('data-laudo', false);
});

it('o lote da Checagem só abre para quem pediu, e nunca o de outro tipo', function () {
    Bus::fake();
    $user = contaKitKyc();
    executarKit($user, 1, 2.90)->assertOk();
    $kyc = ConsultaLote::sole();
    $comum = ConsultaLote::create(['user_id' => $user->id, 'status' => ConsultaLote::STATUS_CONCLUIDO,
        'total_participantes' => 1, 'creditos_cobrados' => 1, 'tab_id' => (string) Str::uuid()]);

    actingAs($user)->get(route('app.consulta.kyc.resultado', ['lote' => $comum->id]))->assertNotFound();
    actingAs(contaKitKyc())->get(route('app.consulta.kyc.resultado', ['lote' => $kyc->id]))->assertNotFound();
    actingAs(contaKitKyc(admin: false))->get(route('app.consulta.kyc.resultado', ['lote' => $kyc->id]))->assertNotFound();
});
