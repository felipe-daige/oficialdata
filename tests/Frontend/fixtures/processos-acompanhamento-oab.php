<?php

require '/var/www/html/vendor/autoload.php';
$app = require '/var/www/html/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (! str_starts_with((string) config('database.connections.pgsql.database'), 'oficialdata_test') || ! app()->environment('testing')) {
    throw new RuntimeException('Exige banco isolado');
}
Illuminate\Support\Facades\Http::preventStrayRequests();
Illuminate\Support\Facades\Bus::fake();
Illuminate\Support\Facades\URL::forceRootUrl('https://processos.test');
Illuminate\Support\Facades\URL::useAssetOrigin('https://processos.test');
Illuminate\Support\Facades\DB::beginTransaction();
try {
    config(['monitoramento_oab.publico' => true]);
    $user = App\Models\User::factory()->create(['name' => 'Advogada de exemplo', 'is_admin' => true]);
    (new Database\Seeders\SubscriptionPlanSeeder)->run();
    App\Models\AccountSubscription::create(['user_id' => $user->id, 'subscription_plan_id' => App\Models\SubscriptionPlan::where('codigo', 'essencial')->value('id'), 'status' => 'ativa', 'ciclo' => 'mensal']);
    $app['auth']->setUser($user);
    $account = App\Models\Account::firstOrCreate(['owner_user_id' => $user->id], ['nome' => 'Conta de revisão']);
    $ctx = new App\Support\AccountContext($user, $user, $account, new App\Models\AccountMember(['user_id' => $user->id, 'papel' => 'owner']));
    $app->instance(App\Support\AccountContext::class, $ctx);
    Illuminate\Support\Facades\View::share('accountContext', $ctx);
    Illuminate\Support\Facades\View::share('errors', new Illuminate\Support\ViewErrorBag);
    $oab = App\Models\OabMonitorada::create(['user_id' => $user->id, 'numero' => '123456', 'uf' => 'SP', 'titular_nome' => 'Advogada de exemplo', 'estados' => ['SP', 'MG'], 'backfill_concluido_em' => now()]);
    $progresso = app(App\Services\Djen\ProgressoOab::class);
    $progresso->carteiraInicio($oab, [['sigla' => 'TJSP-1', 'nome' => 'TJSP · 1º grau'], ['sigla' => 'TJSP-2', 'nome' => 'TJSP · 2º grau'], ['sigla' => 'TJMG', 'nome' => 'TJMG']]);
    $progresso->carteiraFonte($oab, 1, 'TJSP · 2º grau');
    $req = Illuminate\Http\Request::create('https://processos.test/app/oab');
    $req->setLaravelSession(app('session')->driver());
    $app->instance('request', $req);
    $r = app(App\Http\Controllers\Dashboard\OabController::class)->index($req);
    echo json_encode(['html' => $r instanceof Illuminate\View\View ? $r->render() : $r->getContent(), 'id' => $oab->id, 'status' => $progresso->estado($oab)], JSON_THROW_ON_ERROR);
} finally {
    Illuminate\Support\Facades\DB::rollBack();
}
