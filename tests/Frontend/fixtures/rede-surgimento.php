<?php

// Lote 994: três UFs da CND Estadual para um CLIENTE, antes de qualquer job criar resultado.
require '/var/www/html/vendor/autoload.php';
$app = require '/var/www/html/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (! str_starts_with((string) config('database.connections.pgsql.database'), 'oficialdata_test_')) {
    throw new RuntimeException('Exige banco isolado');
}
Illuminate\Support\Facades\DB::beginTransaction();
try {
    $user = App\Models\User::factory()->create(['name' => 'Revisão visual']);
    $app['auth']->setUser($user);
    $account = App\Models\Account::firstOrCreate(['owner_user_id' => $user->id], ['nome' => 'Conta de revisão']);
    $member = new App\Models\AccountMember(['user_id' => $user->id, 'papel' => 'owner']);
    $ctx = new App\Support\AccountContext($user, $user, $account, $member);
    $app->instance(App\Support\AccountContext::class, $ctx);
    Illuminate\Support\Facades\View::share('accountContext', $ctx);
    Illuminate\Support\Facades\View::share('errors', new Illuminate\Support\ViewErrorBag);
    $cliente = App\Models\Cliente::create(['user_id' => $user->id, 'nome' => 'Empresa Exemplo Ltda.', 'razao_social' => 'Empresa Exemplo Ltda.', 'documento' => '00000000000191', 'tipo_pessoa' => 'PJ']);
    $linhas = array_map(fn ($uf) => ['uf' => $uf, 'cota' => 1, 'total' => 0, 'executa' => true, 'exclusoes' => []], ['BA', 'MT', 'PB']);
    $lotes = [];
    foreach (['BA', 'MT', 'PB'] as $uf) {
        $lotes[] = App\Models\ConsultaLote::create(['user_id' => $user->id, 'status' => 'processando', 'fontes_selecionadas' => ['cnd_estadual'],
            'tab_id' => 'surgimento-'.$uf, 'total_participantes' => 1, 'creditos_cobrados' => 0,
            'resultado_resumo' => ['cnd_multiuf' => ['grupo' => 'surgimento', 'uf' => $uf, 'linhas' => $linhas, 'alvos' => ['cliente:'.$cliente->id]]]]);
    }
    $app->instance('request', Illuminate\Http\Request::create('https://rede.oficialdata.test/app/consulta/lote/'.$lotes[0]->id));
    $fixtures = ['id' => $lotes[0]->id, 'rede' => app(App\Services\Consultas\RedeOficialPresenter::class)->snapshot($lotes[0])];
    $fixtures['html'] = app(App\Http\Controllers\Dashboard\ConsultaController::class)->showLote($app['request'], $lotes[0]->id)->render();
    echo json_encode($fixtures, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} finally {
    Illuminate\Support\Facades\DB::rollBack();
}
