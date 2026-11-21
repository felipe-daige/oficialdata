<?php

require '/var/www/html/vendor/autoload.php';
$app = require '/var/www/html/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (! app()->environment('testing') || config('database.connections.pgsql.database') !== 'oficialdata_test') {
    throw new RuntimeException('Exige ambiente e banco isolados.');
}
Illuminate\Support\Facades\Http::preventStrayRequests();
Illuminate\Support\Facades\Bus::fake();
Illuminate\Support\Facades\URL::forceRootUrl('https://judicial.test');
Illuminate\Support\Facades\URL::useAssetOrigin('https://judicial.test');
Illuminate\Support\Facades\DB::beginTransaction();
try {
    (new Database\Seeders\SubscriptionPlanSeeder)->run();
    $saida = [];
    foreach ([true, false] as $admin) {
        $user = App\Models\User::factory()->create(['is_admin' => $admin, 'name' => 'Revisão de relatório', 'credits' => 100]);
        $conta = App\Models\Account::firstOrCreate(['owner_user_id' => $user->id], ['nome' => 'Conta de revisão']);
        $ctx = new App\Support\AccountContext($user, $user, $conta,
            new App\Models\AccountMember(['user_id' => $user->id, 'papel' => 'owner']));
        $app->instance(App\Support\AccountContext::class, $ctx);
        Illuminate\Support\Facades\Auth::setUser($user);
        Illuminate\Support\Facades\View::share('accountContext', $ctx);
        Illuminate\Support\Facades\View::share('errors', new Illuminate\Support\ViewErrorBag);
        $request = Illuminate\Http\Request::create('https://judicial.test/app/relatorios');
        $request->setLaravelSession(app('session')->driver());
        $request->setUserResolver(fn () => $user);
        $app->instance('request', $request);
        $resposta = app(App\Http\Controllers\Dashboard\RelatoriosController::class)->index($request, app(App\Services\Relatorios\DescobrirAlvoRelatorio::class));
        $saida[$admin ? 'admin' : 'cliente'] = $resposta instanceof Illuminate\View\View ? $resposta->render() : $resposta->getContent();
        $request->headers->set('X-Requested-With', 'XMLHttpRequest');
        $resposta = app(App\Http\Controllers\Dashboard\RelatoriosController::class)->index($request, app(App\Services\Relatorios\DescobrirAlvoRelatorio::class));
        $saida[$admin ? 'admin_fragmento' : 'cliente_fragmento'] = $resposta->getContent();
        if ($admin) {
            $request = Illuminate\Http\Request::create('https://judicial.test/app/relatorios/judicial');
            $request->setLaravelSession(app('session')->driver());
            $request->setUserResolver(fn () => $user);
            $app->instance('request', $request);
            $saida['judicial'] = app(App\Http\Controllers\Dashboard\RelatorioJudicialController::class)($request)->getContent();
            $request->headers->set('X-Requested-With', 'XMLHttpRequest');
            $saida['judicial_fragmento'] = app(App\Http\Controllers\Dashboard\RelatorioJudicialController::class)($request)->getContent();
        }
    }
    if (Illuminate\Support\Facades\Http::recorded()->isNotEmpty()) {
        throw new RuntimeException('HTTP externo inesperado.');
    }
    echo json_encode($saida, JSON_THROW_ON_ERROR);
} finally {
    Illuminate\Support\Facades\DB::rollBack();
}
