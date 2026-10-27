<?php

require '/var/www/html/vendor/autoload.php';
$app = require '/var/www/html/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (! app()->environment('testing') || config('database.connections.pgsql.database') !== 'oficialdata_test_calculos') {
    throw new RuntimeException('Exige banco isolado de cálculos');
}
Illuminate\Support\Facades\Http::preventStrayRequests();
Illuminate\Support\Facades\DB::beginTransaction();
try {
    $user = App\Models\User::factory()->create();
    $app['auth']->setUser($user);
    $p = App\Models\Processo::create(['user_id' => $user->id, 'numero_cnj' => '10018942920198260357', 'numero_formatado' => '1001894-29.2019.8.26.0357', 'tribunal' => '8.26', 'valor_acao' => 1000, 'distribuicao_em' => '2024-01-15']);
    $out = [];
    foreach (['atualizacao', 'sentenca', 'custo'] as $fluxo) {
        $url = $fluxo === 'custo' ? '/app/custo-processo/novo' : '/app/atualizacao-judicial/novo';
        $req = Illuminate\Http\Request::create('https://calculo.test'.$url.'?fluxo='.$fluxo.'&processo='.$p->id);
        $req->headers->set('X-Requested-With', 'XMLHttpRequest');
        $req->setUserResolver(fn () => $user);
        $req->setLaravelSession(app('session')->driver());
        $app->instance('request', $req);
        $view = $fluxo === 'custo'
            ? app(App\Http\Controllers\Dashboard\CustoProcessoController::class)->create($req)
            : app(App\Http\Controllers\Dashboard\AtualizacaoJudicialController::class)->create($req, app(App\Services\Monitoramento\PolosProcesso::class));
        $out[$fluxo] = $view->render();
    }
    $modelo = new App\Models\CalculoAtualizacao(['titulo' => 'Memória registrada', 'regime' => 'ipca_puro']);
    $out['memoria'] = view('autenticado.atualizacao-judicial.memoria-registrada', [
        'calculo' => $modelo,
        'estado' => ['titulo' => 'Memória registrada', 'regime' => 'ipca_puro', 'data_correcao' => '2024-02-01', 'lancamentos' => [['tipo' => 'debito', 'valor_cents' => 10000, 'data' => '2024-01-01']]],
        'memoria' => ['total_geral_cents' => 10000, 'regime_label' => 'IPCA', 'avisos' => []],
        'processoVinculado' => ['id' => $p->id, 'numero' => $p->numero_formatado],
    ])->render();
    echo json_encode($out, JSON_THROW_ON_ERROR);
} finally {
    Illuminate\Support\Facades\DB::rollBack();
}
