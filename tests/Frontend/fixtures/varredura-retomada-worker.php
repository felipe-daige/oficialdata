<?php

use App\Http\Controllers\Dashboard\ConsultaController;
use App\Jobs\ProcessarConsultaJob;
use App\Models\Account;
use App\Models\AccountMember;
use App\Models\Cliente;
use App\Models\ConsultaLote;
use App\Models\User;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\FecharLoteService;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\TjspEsajPrimeiroGrauFonte;
use App\Services\Consultas\Fontes\Advocacia\TjspEsajSegundoGrauFonte;
use App\Services\Consultas\Persistencia\PersistenciaCnpj;
use App\Services\Consultas\ProviderResolver;
use App\Services\Monitoramento\ResultadoBuscaProcessos;
use App\Services\SaldoService;
use App\Support\AccountContext;
use Illuminate\Cache\Events\KeyWritten;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

require '/var/www/html/vendor/autoload.php';
$app = require '/var/www/html/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (! $app->environment('testing') || DB::connection()->getDatabaseName() !== 'oficialdata_test') {
    throw new RuntimeException('Ensaio permitido somente em APP_ENV=testing e oficialdata_test.');
}
Http::preventStrayRequests();
Bus::fake();
Mail::fake();
Notification::fake();
$chaves = ['tjsp_esaj_primeiro_grau', 'tjsp_esaj_segundo_grau'];
config(['varredura_judicial.pessoas_lancamento' => ['PF', 'PJ'],
    'advocacia.fontes_publicas_liberadas' => $chaves,
    'advocacia.fontes_em_manutencao' => [], 'consultas.fontes_pausadas' => [],
    'consultas.janelas_portal.ativo' => false, 'advocacia.fontes_exigem_deposito' => []]);
app()->instance(FonteRegistry::class, new FonteRegistry([
    new TjspEsajPrimeiroGrauFonte, new TjspEsajSegundoGrauFonte,
]));

function cacheRetomada(string $diretorio): void
{
    $store = 'retomada_'.md5($diretorio);
    config(['cache.default' => $store, 'cache.stores.'.$store => [
        'driver' => 'file', 'path' => $diretorio.'/cache',
    ]]);
}

function contextoRetomada(User $user): void
{
    Auth::setUser($user);
    $conta = Account::where('owner_user_id', $user->id)->firstOrFail();
    app()->instance(AccountContext::class, new AccountContext($user, $user, $conta,
        new AccountMember(['user_id' => $user->id, 'papel' => 'owner'])));
}

function requisicaoRetomada(array $payload): Request
{
    $request = Request::create('/app/consulta/nova/fontes/executar', 'POST', $payload);
    $request->headers->set('Accept', 'application/json');
    $request->setUserResolver(fn () => Auth::user());

    return $request;
}

if (($argv[1] ?? '') === 'worker') {
    [$diretorio, $fase] = array_slice($argv, 2);
    cacheRetomada($diretorio);
    $job = unserialize(file_get_contents($diretorio.'/job.serializado'));
    if (! $job instanceof ProcessarConsultaJob) {
        throw new RuntimeException('Job sintético ausente.');
    }
    contextoRetomada(User::findOrFail($job->userId));
    if ($fase === 'fechar') {
        $numero = $argv[4];
        DB::select('select set_config(?, ?, false)', ['application_name', 'kit-fechar-'.md5($diretorio)]);
        touch($diretorio.'/fechar-pronto-'.$numero);
        $limite = microtime(true) + 15;
        while (! is_file($diretorio.'/fechar-iniciar')) {
            if (microtime(true) > $limite) {
                throw new RuntimeException('Barreira do fechamento não liberada.');
            }
            usleep(20000);
        }
        app(FecharLoteService::class)->fechar($job->loteId);
        echo json_encode(['fechado' => true, 'http' => Http::recorded()->count()], JSON_THROW_ON_ERROR);
        exit;
    }
    $queueJob = Mockery::mock(Illuminate\Contracts\Queue\Job::class)->shouldIgnoreMissing();
    $queueJob->shouldReceive('attempts')->andReturn($fase === 'interromper' ? 1 : 2);
    $job->setJob($queueJob);
    $statusInicial = trim(file_get_contents($diretorio.'/status-inicial'));
    if ($statusInicial === 'nao_aplicavel') {
        // A cobertura pode deixar de atender o alvo entre a compra e a execução.
        app()->instance(FonteRegistry::class, new FonteRegistry([
            new class extends TjspEsajPrimeiroGrauFonte
            {
                public function aplicavelPara(array $alvo): bool
                {
                    return false;
                }

                public function motivoIndisponivel(array $alvo): string
                {
                    return 'Indisponibilidade sintética após contratação.';
                }
            },
            new TjspEsajSegundoGrauFonte,
        ]));
    }
    $provider = new class($diretorio, $statusInicial) implements ConsultaProvider
    {
        public function __construct(private string $diretorio, private string $statusInicial) {}

        public function nome(): string
        {
            return 'esaj';
        }

        public function consultar(string $slug, array $params): RespostaProvider
        {
            file_put_contents($this->diretorio.'/chamadas.ndjson', json_encode(['slug' => $slug]).PHP_EOL, FILE_APPEND | LOCK_EX);
            $status = str_ends_with($slug, 'primeiro-grau') ? $this->statusInicial : 'sucesso';
            $raw = $status === 'sucesso' ? ['data' => [[
                'processos' => [['processo' => '10007440420268260022', 'classe' => 'Cobrança sintética']],
                'pagina_atual' => 1, 'paginas' => 1,
            ]]] : ['data' => [], 'errors' => ['Resposta vazia sintética']];

            // Faturamento simulado: nenhuma consulta ou tarifa externa é realizada.
            return new RespostaProvider($status, $status === 'sucesso' ? 200 : 612, $raw,
                'Resposta sintética', billable: true, price: 0.24);
        }
    };
    $resolver = Mockery::mock(ProviderResolver::class);
    $resolver->shouldReceive('resolver')->with('esaj')->andReturn($provider);
    app()->instance(ProviderResolver::class, $resolver);
    if ($fase === 'interromper') {
        Event::listen(KeyWritten::class, function (KeyWritten $evento) use ($job, $diretorio) {
            if (str_starts_with($evento->key, 'consulta_dedup:'.$job->loteId.':')) {
                file_put_contents($diretorio.'/checkpoint.json', json_encode(['key' => $evento->key]));
                // Término real do processo após o cache durável, antes de gravar ResultadoFonte.
                exit(77);
            }
        });
    }
    app()->call([$job, 'handle']);
    if (Http::recorded()->isNotEmpty()) {
        throw new RuntimeException('HTTP externo inesperado.');
    }
    echo json_encode(['tentativa' => $job->attempts(), 'http' => 0], JSON_THROW_ON_ERROR);
    exit;
}

$relatorio = [];
foreach (['sucesso', 'nao_encontrado', 'nao_aplicavel'] as $statusInicial) {
    $diretorio = sys_get_temp_dir().'/varredura-retomada-'.Str::uuid();
    mkdir($diretorio, 0700);
    cacheRetomada($diretorio);
    $user = null;
    $filho = null;
    $fechamentos = [];
    try {
        $user = User::factory()->create(['credits' => 100]);
        Account::firstOrCreate(['owner_user_id' => $user->id], ['nome' => 'Retomada sintética']);
        contextoRetomada($user);
        $cliente = Cliente::create(['user_id' => $user->id, 'nome' => 'Pessoa sintética de revisão',
            'documento' => '00000000191', 'tipo_pessoa' => 'PF']);
        $saldoInicial = app(SaldoService::class)->getBalance($user);
        $pedido = (string) Str::uuid();
        $payload = ['fontes' => $chaves, 'cliente_ids' => [$cliente->id], 'quantidade' => 1,
            'dados_pf' => [['tipo' => 'cliente', 'id' => $cliente->id, 'documento' => $cliente->documento]],
            'pedido_busca' => $pedido, 'tab_id' => $pedido];
        $controller = app(ConsultaController::class);
        $cotacao = $controller->calcularCustoFontes(requisicaoRetomada($payload));
        if ($cotacao->getStatusCode() !== 200) {
            throw new RuntimeException('Cotação falhou: '.$cotacao->getContent());
        }
        $payload['total_confirmado'] = $cotacao->getData(true)['custo_total_reais'];
        $resposta = $controller->executarFontes(requisicaoRetomada($payload));
        if ($resposta->getStatusCode() !== 200) {
            throw new RuntimeException('Contratação falhou: '.$resposta->getContent());
        }
        $lote = ConsultaLote::findOrFail($resposta->getData(true)['consulta_lote_id']);
        $job = null;
        Bus::assertBatched(function ($batch) use (&$job, $lote) {
            $job = collect($batch->jobs)->first(fn ($item) => $item instanceof ProcessarConsultaJob && $item->loteId === $lote->id);

            return $job !== null;
        });
        file_put_contents($diretorio.'/job.serializado', serialize($job));
        file_put_contents($diretorio.'/status-inicial', $statusInicial);
        $filho = new Process([PHP_BINARY, __FILE__, 'worker', $diretorio, 'interromper']);
        $filho->setTimeout(30)->run();
        if ($filho->getExitCode() !== 77 || ! is_file($diretorio.'/checkpoint.json')) {
            throw new RuntimeException('Interrupção não comprovada: '.$filho->getOutput().$filho->getErrorOutput());
        }
        $checkpoint = json_decode(file_get_contents($diretorio.'/checkpoint.json'), true, flags: JSON_THROW_ON_ERROR);
        $cache = Cache::get($checkpoint['key']);
        $persistidas = app(PersistenciaCnpj::class)->chavesPersistidas($lote->id, 'cliente', $cliente->id);
        $indisponivel = $statusInicial === 'nao_aplicavel';
        if (($cache['status'] ?? '') !== ($indisponivel ? 'sucesso' : $statusInicial) || ($cache['billable'] ?? null) !== true
            || (float) ($cache['price'] ?? 0) !== 0.24 || in_array($chaves[0], $persistidas, true) !== $indisponivel) {
            throw new RuntimeException('Ponto de interrupção não preservou resposta faturada antes da persistência.');
        }
        $filho = new Process([PHP_BINARY, __FILE__, 'worker', $diretorio, 'retomar']);
        $filho->setTimeout(30)->mustRun();
        $retorno = json_decode($filho->getOutput(), true, flags: JSON_THROW_ON_ERROR);
        $chamadas = array_map(fn ($line) => json_decode($line, true, flags: JSON_THROW_ON_ERROR),
            file($diretorio.'/chamadas.ndjson', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES));
        $quantasChamadas = $indisponivel ? 1 : 2;
        if (count($chamadas) !== $quantasChamadas || count(array_unique(array_column($chamadas, 'slug'))) !== $quantasChamadas || $retorno['tentativa'] !== 2) {
            throw new RuntimeException('A retomada repetiu fonte ou não concluiu a segunda tentativa.');
        }
        // Dois fechamentos esperando a mesma trava: o cache deve permanecer intacto até ela.
        DB::beginTransaction();
        ConsultaLote::whereKey($lote->id)->lockForUpdate()->firstOrFail();
        foreach ([1, 2] as $numero) {
            $fechamento = new Process([PHP_BINARY, __FILE__, 'worker', $diretorio, 'fechar', (string) $numero]);
            $fechamento->setTimeout(35)->start();
            $fechamentos[] = $fechamento;
        }
        $limite = microtime(true) + 15;
        while (! is_file($diretorio.'/fechar-pronto-1') || ! is_file($diretorio.'/fechar-pronto-2')) {
            if (microtime(true) > $limite) {
                throw new RuntimeException('Fechamentos não chegaram à barreira.');
            }
            usleep(20000);
        }
        touch($diretorio.'/fechar-iniciar');
        $limite = microtime(true) + 5;
        do {
            $esperando = (int) DB::selectOne("select count(*) as n from pg_stat_activity where application_name = ? and wait_event_type = 'Lock'", ['kit-fechar-'.md5($diretorio)])->n;
            if ($esperando === 2) {
                break;
            }
            usleep(20000);
        } while (microtime(true) < $limite);
        $estornoEsperado = $indisponivel ? $job->precosVenda[$chaves[0]] : 0.0;
        if ($esperando !== 2 || (float) Cache::get("consulta_estorno:{$lote->id}:cliente:{$cliente->id}", -1) !== $estornoEsperado) {
            throw new RuntimeException('O fechamento consumiu estorno antes de obter a trava do lote.');
        }
        DB::commit();
        foreach ($fechamentos as $fechamento) {
            $fechamento->wait();
            if (! $fechamento->isSuccessful()) {
                throw new RuntimeException('Fechamento concorrente falhou: '.$fechamento->getOutput().$fechamento->getErrorOutput());
            }
            $retornoFechamento = json_decode($fechamento->getOutput(), true, flags: JSON_THROW_ON_ERROR);
            if ($retornoFechamento !== ['fechado' => true, 'http' => 0]) {
                throw new RuntimeException('Desfecho concorrente inválido.');
            }
        }
        $fechar = app(FecharLoteService::class);
        $snapshot = app(ResultadoBuscaProcessos::class)->snapshot($lote->fresh());
        $esperado = match ($statusInicial) {
            'sucesso' => ['concluida', 'concluida'],
            'nao_encontrado' => ['vazio', 'concluida'],
            'nao_aplicavel' => ['indisponivel', 'concluida'],
        };
        if (array_column($snapshot['fontes'], 'estado') !== $esperado || $snapshot['numeros'] !== ['10007440420268260022']) {
            throw new RuntimeException('A retomada perdeu entrega ou classificou vazio incorretamente: '.json_encode($snapshot));
        }
        $saldoFinal = app(SaldoService::class)->getBalance($user->fresh());
        $liquidoEsperado = round((float) $payload['total_confirmado'] - ($indisponivel ? $job->precosVenda[$chaves[0]] : 0), 2);
        $filho = new Process([PHP_BINARY, __FILE__, 'worker', $diretorio, 'retomada-tardia']);
        $filho->setTimeout(30)->mustRun();
        $fechar->fechar($lote->id, resumo: ['engine' => 'laravel']);
        $replay = $controller->executarFontes(requisicaoRetomada($payload));
        if ($replay->headers->get('Idempotent-Replayed') !== 'true'
            || ConsultaLote::where('user_id', $user->id)->where('tab_id', $pedido)->count() !== 1
            || app(SaldoService::class)->getBalance($user->fresh()) !== $saldoFinal
            || round($saldoInicial - $saldoFinal, 2) !== $liquidoEsperado) {
            throw new RuntimeException('Cobrança líquida após retomada: esperado '.$liquidoEsperado.', obtido '.round($saldoInicial - $saldoFinal, 2));
        }
        $relatorio[] = ['resposta_inicial' => $statusInicial, 'interrupcao' => 77,
            'resposta_cacheada_antes_persistencia' => true, 'chamadas_simuladas' => $quantasChamadas,
            'fontes_indisponiveis_nao_chamadas' => $indisponivel ? 1 : 0,
            'fechamentos_concorrentes' => 2, 'esperas_observadas_no_postgres' => $esperando,
            'cache_preservado_ate_obter_trava' => true,
            'tentativas_do_job' => 2, 'lotes' => 1, 'cobrancas' => 1, 'cnjs_unicos' => 1, 'http_externo' => 0];
    } finally {
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        foreach ($fechamentos as $fechamento) {
            if ($fechamento->isRunning()) {
                $fechamento->stop();
            }
        }
        if ($filho?->isRunning()) {
            $filho->stop();
        }
        if ($user) {
            DB::table('users')->where('id', $user->id)->delete();
        }
        File::deleteDirectory($diretorio);
    }
}
if (Http::recorded()->isNotEmpty()) {
    throw new RuntimeException('HTTP externo inesperado no processo principal.');
}
echo json_encode($relatorio, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE).PHP_EOL;
