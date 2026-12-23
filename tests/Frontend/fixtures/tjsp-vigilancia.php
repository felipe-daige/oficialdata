<?php

// HTML real das telas, somente no banco de teste, com rollback, transportes falsos e rede bloqueada.
require '/var/www/html/vendor/autoload.php';
$app = require '/var/www/html/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (config('database.connections.pgsql.database') !== 'oficialdata_test' || ! app()->environment('testing')) {
    throw new RuntimeException('Exige ambiente e banco isolados');
}
Illuminate\Support\Facades\Http::preventStrayRequests();
Illuminate\Support\Facades\Bus::fake();
Illuminate\Support\Facades\Mail::fake();
Illuminate\Support\Facades\Notification::fake();
Illuminate\Support\Facades\URL::forceRootUrl('https://processos.test');
Illuminate\Support\Facades\URL::useAssetOrigin('https://processos.test');
Illuminate\Support\Facades\DB::beginTransaction();
try {
    if (Illuminate\Support\Facades\Artisan::call('tjsp:estrutura-vigilancia', ['--aplicar' => true]) !== 0) {
        throw new RuntimeException('Falha ao preparar a descoberta TJSP no teste.');
    }
    // Permite revisar a versão exata preparada para o commit, sem trocar a view compartilhada.
    $viewRoot = getenv('TJSP_VIGILANCIA_VIEW_ROOT');
    if ($viewRoot && str_starts_with($viewRoot, '/tmp/tjsp-')) {
        $app['view']->getFinder()->prependLocation($viewRoot);
    }
    (new Database\Seeders\SubscriptionPlanSeeder)->run();
    $user = App\Models\User::factory()->create(['name' => 'Controle sintético TJSP', 'cpf' => '52998224725']);
    $app['auth']->setUser($user);
    $account = App\Models\Account::firstOrCreate(['owner_user_id' => $user->id], ['nome' => 'Revisão isolada']);
    $member = new App\Models\AccountMember(['user_id' => $user->id, 'papel' => 'owner']);
    $ctx = new App\Support\AccountContext($user, $user, $account, $member);
    $app->instance(App\Support\AccountContext::class, $ctx);
    Illuminate\Support\Facades\View::share('accountContext', $ctx);
    Illuminate\Support\Facades\View::share('errors', new Illuminate\Support\ViewErrorBag);
    $clientes = [];
    foreach (['52998224725', '11222333000181'] as $i => $doc) {
        $c = App\Models\Cliente::create(['user_id' => $user->id, 'tipo_pessoa' => $i ? 'PJ' : 'PF', 'documento' => $doc,
            'nome' => $i ? 'Empresa sintética com nome extenso para revisão da leitura' : 'Pessoa de controle sintético',
            'razao_social' => $i ? 'Empresa sintética com nome extenso para revisão da leitura' : null]);
        $clientes[] = $c;
        $v = App\Models\VigilanciaParte::create(['user_id' => $user->id, 'cliente_id' => $c->id, 'tribunal' => '8.26', 'grau' => $i ? 2 : 1,
            'status' => 'ativa', 'frequencia_dias' => 7, 'inicio_vigilancia_em' => now()->subDays(7),
            'tjsp_ultima_tentativa_em' => now(), 'tjsp_ultima_valida_em' => $i ? null : now()->subDay()]);
        App\Models\VigilanciaExecucao::create(['user_id' => $user->id, 'vigilancia_id' => $v->id, 'documento' => $doc,
            'status' => $i ? 'indisponivel' : 'parcial', 'iniciada_em' => now(), 'acervos' => ($i ? [
                'cposg' => ['status' => 'parcial', 'motivo' => 'documento_nao_indexado'],
                'cposgcr' => $i ? ['status' => 'erro'] : ['status' => 'concluida', 'leituras' => [1 => ['total' => 81]]],
            ] : [
                'cpopg' => ['status' => 'parcial', 'motivo' => 'teto1000_origem'],
                'cpopg_foro506' => ['status' => 'concluida', 'leituras' => [1 => ['total' => 430]]],
            ]) + [
                'indice_distribuicao' => ['status' => 'identidade_pendente'],
                'eproc_documental' => ['status' => 'indisponivel', 'motivo' => 'acesso_documental_nao_homologado'],
            ]]);
    }
    $processo = App\Models\Processo::create(['user_id' => $user->id, 'cliente_id' => $clientes[0]->id, 'numero_cnj' => '10011223320258260100',
        'numero_formatado' => '1001122-33.2025.8.26.0100', 'tribunal' => '8.26', 'grau' => 1, 'classe' => 'Procedimento comum',
        'fonte_chave' => 'tjsp_eproc_distribuicao', 'primeira_vez_em' => now(), 'extras' => ['descoberta_tjsp' => true]]);
    $links = [];
    foreach ($clientes as $c) {
        $links[] = App\Models\ProcessoDocumento::create(['user_id' => $user->id, 'processo_id' => $processo->id,
            'documento' => $c->documento, 'identidade' => 'pendente', 'evidencias' => [], 'primeira_deteccao_em' => now(), 'ultima_deteccao_em' => now()])->id;
    }
    $render = function (string $path, string $controller, string $metodo, array $args = []) use ($app) {
        $req = Illuminate\Http\Request::create('https://processos.test'.$path);
        $req->setLaravelSession(app('session')->driver());
        $app->instance('request', $req);
        $r = app($controller)->$metodo($req, ...$args);

        return $r instanceof Illuminate\View\View ? $r->render() : $r->getContent();
    };
    echo json_encode(['vigilancia' => $render('/app/vigilancia', App\Http\Controllers\Dashboard\VigilanciaController::class, 'index'),
        'processo' => $render('/app/processos/'.$processo->id, App\Http\Controllers\Dashboard\ProcessosController::class, 'show', [$processo->id]),
        'processo_id' => $processo->id, 'vinculos' => $links], JSON_THROW_ON_ERROR);
} finally {
    Illuminate\Support\Facades\DB::rollBack();
}
