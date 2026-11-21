<?php

// Ensaio em processos separados. Nunca inicia fora do banco explicitamente dedicado a testes.
require '/var/www/html/vendor/autoload.php';
$app = require '/var/www/html/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (! $app->environment('testing') || Illuminate\Support\Facades\DB::connection()->getDatabaseName() !== 'oficialdata_test') {
    throw new RuntimeException('Este ensaio exige APP_ENV=testing e oficialdata_test.');
}
Illuminate\Support\Facades\Http::preventStrayRequests();
Illuminate\Support\Facades\Bus::fake();
Illuminate\Support\Facades\Mail::fake();
Illuminate\Support\Facades\Notification::fake();
config(['rpa.token' => 'token-invalido-do-teste', 'consultas.janelas_portal.ativo' => false,
    'consultas.fontes_pausadas' => [], 'advocacia.fontes_em_manutencao' => [],
    'advocacia.fontes_publicas_liberadas' => ['tjal_esaj_primeiro_grau'],
    'advocacia.fontes_exigem_deposito' => []]);

if (($argv[1] ?? '') === 'worker') {
    [$userId, $clienteId, $pedido, $diretorio, $numero] = array_slice($argv, 2);
    $user = App\Models\User::findOrFail($userId);
    Illuminate\Support\Facades\Auth::setUser($user);
    $conta = App\Models\Account::where('owner_user_id', $userId)->firstOrFail();
    $ctx = new App\Support\AccountContext($user, $user, $conta,
        new App\Models\AccountMember(['user_id' => $userId, 'papel' => 'owner']));
    $app->instance(App\Support\AccountContext::class, $ctx);
    Illuminate\Support\Facades\DB::select('select set_config(?, ?, false)', ['application_name', 'kit-concorrencia-'.$pedido]);
    touch($diretorio.'/pronto-'.$numero);
    $limite = microtime(true) + 15;
    while (! is_file($diretorio.'/iniciar')) {
        if (microtime(true) > $limite) {
            throw new RuntimeException('Barreira de início não foi liberada.');
        }
        usleep(20000);
    }
    $request = Illuminate\Http\Request::create('/app/consulta/nova/fontes/executar', 'POST', [
        'fontes' => ['tjal_esaj_primeiro_grau'], 'cliente_ids' => [(int) $clienteId],
        'pedido_busca' => $pedido, 'tab_id' => $pedido,
    ]);
    $request->headers->set('Accept', 'application/json');
    $request->setUserResolver(fn () => $user);
    if ($numero === 'crash') {
        Illuminate\Support\Facades\DB::listen(function ($query) {
            if (str_contains($query->sql, 'update "consulta_lotes"')
                && collect($query->bindings)->contains(fn ($b) => is_string($b) && str_contains($b, '"pedido_busca"'))) {
                // O banco já recebeu débito/lote/resposta; simular término antes do COMMIT.
                exit(77);
            }
        });
    }
    $resposta = app(App\Http\Controllers\Dashboard\ConsultaController::class)->executarFontes($request);
    echo json_encode(['status' => $resposta->getStatusCode(), 'corpo' => $resposta->getData(true),
        'replay' => $resposta->headers->get('Idempotent-Replayed')], JSON_THROW_ON_ERROR);
    exit;
}

$pedido = (string) Illuminate\Support\Str::uuid();
$diretorio = sys_get_temp_dir().'/varredura-concorrencia-'.$pedido;
mkdir($diretorio, 0700);
$user = null;
$filhos = [];
try {
    $user = App\Models\User::factory()->create(['credits' => 100]);
    App\Models\Account::firstOrCreate(['owner_user_id' => $user->id], ['nome' => 'Ensaio isolado']);
    $cliente = App\Models\Cliente::create(['user_id' => $user->id, 'nome' => 'Empresa sintética',
        'documento' => '00000000000191', 'tipo_pessoa' => 'PJ']);
    $saldoAntes = app(App\Services\SaldoService::class)->getBalance($user);
    Illuminate\Support\Facades\DB::beginTransaction();
    App\Models\User::whereKey($user->id)->lockForUpdate()->firstOrFail();
    foreach ([1, 2] as $n) {
        $filho = new Symfony\Component\Process\Process([PHP_BINARY, __FILE__, 'worker',
            (string) $user->id, (string) $cliente->id, $pedido, $diretorio, (string) $n]);
        $filho->setTimeout(35)->start();
        $filhos[] = $filho;
    }
    $limite = microtime(true) + 15;
    while (! is_file($diretorio.'/pronto-1') || ! is_file($diretorio.'/pronto-2')) {
        if (microtime(true) > $limite) {
            throw new RuntimeException('Workers não chegaram à barreira.');
        }
        usleep(20000);
    }
    touch($diretorio.'/iniciar');
    $esperando = 0;
    $limite = microtime(true) + 5;
    do {
        $esperando = (int) Illuminate\Support\Facades\DB::selectOne("select count(*) as n from pg_stat_activity where application_name = ? and wait_event_type = 'Lock'", ['kit-concorrencia-'.$pedido])->n;
        if ($esperando === 2) {
            break;
        }
        usleep(20000);
    } while (microtime(true) < $limite);
    if ($esperando !== 2) {
        throw new RuntimeException('Não houve duas requisições simultaneamente esperando a trava.');
    }
    Illuminate\Support\Facades\DB::commit();
    $respostas = [];
    foreach ($filhos as $filho) {
        $filho->wait();
        if (! $filho->isSuccessful()) {
            throw new RuntimeException('Worker falhou: '.$filho->getErrorOutput().$filho->getOutput());
        }
        $respostas[] = json_decode($filho->getOutput(), true, flags: JSON_THROW_ON_ERROR);
    }
    $lotes = App\Models\ConsultaLote::where('user_id', $user->id)->where('tab_id', $pedido)->get();
    if (count($lotes) !== 1 || array_column($respostas, 'status') !== [200, 200]
        || count(array_unique(array_column(array_column($respostas, 'corpo'), 'consulta_lote_id'))) !== 1
        || count(array_filter($respostas, fn ($r) => $r['replay'] === 'true')) !== 1) {
        throw new RuntimeException('Pedidos concorrentes não convergiram para uma execução.');
    }
    $saldoDepois = app(App\Services\SaldoService::class)->getBalance($user->fresh());
    $custo = (float) $lotes->first()->creditos_cobrados;
    if ($custo <= 0 || round($saldoAntes - $saldoDepois, 2) !== $custo) {
        throw new RuntimeException('O saldo não corresponde a exatamente uma cobrança.');
    }
    $pedidoInterrompido = (string) Illuminate\Support\Str::uuid();
    $interrompido = new Symfony\Component\Process\Process([PHP_BINARY, __FILE__, 'worker',
        (string) $user->id, (string) $cliente->id, $pedidoInterrompido, $diretorio, 'crash']);
    $interrompido->setTimeout(35)->run();
    if ($interrompido->getExitCode() !== 77
        || App\Models\ConsultaLote::where('user_id', $user->id)->where('tab_id', $pedidoInterrompido)->exists()
        || app(App\Services\SaldoService::class)->getBalance($user->fresh()) !== $saldoDepois) {
        throw new RuntimeException('Interrupção antes de commit deixou lote ou cobrança: '.$interrompido->getOutput());
    }
    $retomado = new Symfony\Component\Process\Process([PHP_BINARY, __FILE__, 'worker',
        (string) $user->id, (string) $cliente->id, $pedidoInterrompido, $diretorio, 'retomada']);
    $retomado->setTimeout(35)->mustRun();
    $retorno = json_decode($retomado->getOutput(), true, flags: JSON_THROW_ON_ERROR);
    $custoRetomada = (float) ($retorno['corpo']['valor_cobrado_reais'] ?? 0);
    if ($retorno['status'] !== 200 || $custoRetomada <= 0
        || App\Models\ConsultaLote::where('user_id', $user->id)->where('tab_id', $pedidoInterrompido)->count() !== 1
        || round($saldoDepois - app(App\Services\SaldoService::class)->getBalance($user->fresh()), 2) !== $custoRetomada) {
        throw new RuntimeException('Retomada após interrupção não corresponde a uma execução.');
    }
    echo json_encode(['pedidos_simultaneos' => 2, 'esperas_observadas_no_postgres' => $esperando,
        'lotes_concorrentes' => 1, 'replays' => 1, 'cobrancas_concorrentes' => 1,
        'interrupcao_pre_commit' => 'rollback_confirmado', 'retomada' => 'uma_cobranca', 'http_externo' => 0], JSON_THROW_ON_ERROR).PHP_EOL;
} finally {
    while (Illuminate\Support\Facades\DB::transactionLevel() > 0) {
        Illuminate\Support\Facades\DB::rollBack();
    }
    foreach ($filhos as $filho) {
        if ($filho->isRunning()) {
            $filho->stop();
        }
    }
    if ($user) {
        // Somente o usuário sintético criado por este ensaio; FKs removem seus dados de teste.
        Illuminate\Support\Facades\DB::table('users')->where('id', $user->id)->delete();
    }
    Illuminate\Support\Facades\File::deleteDirectory($diretorio);
}
