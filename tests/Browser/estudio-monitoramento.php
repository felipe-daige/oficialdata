<?php

use App\Models\AccountSubscription;
use App\Models\Cliente;
use App\Models\FontePreco;
use App\Models\MonitoramentoAssinatura;
use App\Models\MonitoramentoConsulta;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Investigacao\CadastroPessoaEstudio;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

if (! $app->environment('testing') || ! preg_match('/^oficialdata_test_wt_[a-z0-9_]+$/D', DB::connection()->getDatabaseName())) {
    throw new RuntimeException('Exige o banco de teste da worktree.');
}

// Alimenta o Chromium pelo stdin/stdout, sem porta HTTP, execução de robô ou compra.
Http::preventStrayRequests();
Bus::fake();
Carbon::setTestNow('2026-12-22 12:00:00');
DB::beginTransaction();
try {
    app(SubscriptionPlanSeeder::class)->run();
    $admin = User::factory()->create(['is_admin' => true, 'cpf' => null, 'cnpj' => null]);
    FontePreco::updateOrCreate(['chave' => 'cadin_nacional'], ['preco' => 1.00, 'ativo' => true]);
    app(CadastroPessoaEstudio::class)->cadastrar($admin->id, '39053344705', 'Pessoa do Acervo');
    AccountSubscription::create([
        'user_id' => $admin->id, 'subscription_plan_id' => SubscriptionPlan::where('codigo', 'essencial')->firstOrFail()->id,
        'status' => 'ativa', 'ciclo' => 'mensal', 'ultimo_grant_em' => now()->subDay(), 'limite_consumo_automatico' => 100,
    ]);
    foreach ([
        ['Ana Lúcia Ribeiro', '52998224725', 'ativo', 7, ['protestos', 'cndt', 'cnd_federal']],
        ['Horizonte Logística LTDA', '11222333000181', 'ativo', 30, ['cadastro', 'protestos', 'cndt', 'crf_fgts']],
        ['Estrela Engenharia LTDA', '00000000E08G12', 'pausado', 15, ['cnd_estadual', 'cnd_federal']],
    ] as $i => [$nome, $documento, $status, $dias, $fontes]) {
        $cliente = Cliente::create([
            'user_id' => $admin->id, 'documento' => $documento, 'tipo_pessoa' => $i ? 'PJ' : 'PF',
            'razao_social' => $nome, 'nome' => $nome, 'ativo' => true,
        ]);
        $assinatura = MonitoramentoAssinatura::create([
            'user_id' => $admin->id, 'cliente_id' => $cliente->id, 'status' => $status,
            'fontes' => $fontes, 'frequencia_dias' => $dias,
            'proxima_execucao_em' => now()->addDays($dias)->setTime(10, 0),
        ]);
        foreach ([false, true] as $novo) {
            $dados = [
                'protestos' => $novo && ! $i ? [
                    'status' => 'Positiva', 'total_titulos' => 1,
                    'registros' => [['data_protesto' => '18/12/2026', 'valor_protestado' => 4380]],
                ] : ['status' => 'Negativa', 'registros' => []],
                'cndt' => ['status' => 'Negativa', 'data_validade' => $i === 1 && $novo ? '27/12/2026' : '21/03/2027'],
                'cnd_federal' => ['status' => 'Negativa', 'data_validade' => '14/02/2027'],
                'cnd_estadual' => ['status' => 'Negativa', 'data_validade' => '27/02/2027'],
                'crf_fgts' => ['status' => 'Regular', 'data_validade' => '25/01/2027'],
            ];
            $resultado = array_intersect_key($dados, array_flip($fontes));
            if ($i === 1) {
                $resultado['situacao_cadastral'] = 'Ativa';
            }
            $ciclo = MonitoramentoConsulta::create([
                'assinatura_id' => $assinatura->id, 'user_id' => $admin->id, 'cliente_id' => $cliente->id,
                'tipo' => 'assinatura', 'status' => 'sucesso', 'resultado' => $resultado,
                'executado_em' => now()->subDays($novo ? 0 : $dias)->setTime(10, 12 - $i),
            ]);
        }
        if ($i === 0) {
            $ultimoDaAna = $ciclo;
        }
    }

    echo "pronto\n";
    while (($linha = fgets(STDIN)) !== false) {
        [$metodo, $url, $campos] = json_decode($linha, true, flags: JSON_THROW_ON_ERROR);
        if ($metodo === 'reiniciar') {
            // Cada combinação de tamanho e tema começa com a mesma carteira.
            DB::rollBack(1);
            DB::beginTransaction();
            echo "{}\n";

            continue;
        }
        if ($metodo === 'sem-data') {
            $ciclo = $ultimoDaAna->replicate();
            $dados = $ciclo->resultado;
            $dados['protestos']['registros'][] = ['valor_protestado' => 860, 'data_vencimento' => '20/12/2026'];
            $dados['protestos']['total_titulos'] = 2;
            $ciclo->resultado = $dados;
            $ciclo->executado_em = now();
            $ciclo->save();
            echo "{}\n";

            continue;
        }
        if ($metodo === 'verificando') {
            $ciclo = $ultimoDaAna->replicate(['resultado']);
            $ciclo->status = 'processando';
            $ciclo->executado_em = null;
            $ciclo->save();
            echo "{}\n";

            continue;
        }
        if ($metodo === 'contar') {
            echo json_encode([
                'assinaturas' => MonitoramentoAssinatura::where('user_id', $admin->id)->count(),
                'empresa_propria' => $admin->empresaPropria() !== null,
                'ciclos' => MonitoramentoConsulta::where('user_id', $admin->id)->count(),
                'debitos' => DB::table('credit_transactions')->where('user_id', $admin->id)->where('type', 'monitoramento_assinatura')->count(),
            ], JSON_THROW_ON_ERROR)."\n";

            continue;
        }
        $permitido = match ($metodo) {
            'GET' => $url === '/app/monitoramento?estudio=1'
                || str_starts_with($url, '/app/investigacao/estudio/lista?modo=seletor&'),
            'POST' => in_array($url, ['/app/monitoramento/limite-consumo',
                '/app/investigacao/estudio/monitoramento/cotar', '/app/investigacao/estudio/monitoramento/assinatura'], true) ||
                preg_match('#^/app/monitoramento/assinatura/\d+/(pausar|reativar|visto/[a-f0-9]{64}\?signature=[a-f0-9]{64})$#D', $url),
            default => false,
        };
        if (! $permitido) {
            throw new RuntimeException("Requisição inesperada $metodo $url");
        }
        $html = $url === '/app/monitoramento?estudio=1';
        $request = Request::create($url, $metodo, $campos, server: ['HTTP_ACCEPT' => $html ? 'text/html' : 'application/json']);
        $app->instance('request', $request);
        auth()->setUser($admin);
        $response = $kernel->handle($request);
        echo json_encode(['status' => $response->getStatusCode(), 'body' => $response->getContent()], JSON_THROW_ON_ERROR)."\n";
        $kernel->terminate($request, $response);
    }
    Http::assertNothingSent();
    Bus::assertNothingDispatched();
} finally {
    DB::rollBack(0);
}
