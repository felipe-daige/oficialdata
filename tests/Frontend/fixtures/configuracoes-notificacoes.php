<?php

require '/var/www/html/vendor/autoload.php';
$app = require '/var/www/html/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (! app()->environment('testing') || config('database.connections.pgsql.database') !== 'oficialdata_test') {
    throw new RuntimeException('Somente banco e ambiente de teste');
}
Illuminate\Support\Facades\DB::beginTransaction();
try {
    $user = App\Models\User::factory()->create(['name' => 'Revisão das notificações', 'telefone' => '11987654321',
        'alertas_monitoramento' => true, 'alertas_operacionais' => true]);
    $account = app(App\Services\Accounts\AccountService::class)->ensureForOwner($user);
    $member = App\Models\AccountMember::where('user_id', $user->id)->firstOrFail();
    $context = new App\Support\AccountContext($user, $user, $member->account, $member);
    $app->instance(App\Support\AccountContext::class, $context);
    $app['auth']->setUser($user);
    Illuminate\Support\Facades\View::share('accountContext', $context);
    Illuminate\Support\Facades\View::share('errors', new Illuminate\Support\ViewErrorBag);
    $request = Illuminate\Http\Request::create('/app/perfil/configuracoes');
    $request->setLaravelSession($app['session']->driver());
    $app->instance('request', $request);
    echo app(App\Http\Controllers\Dashboard\DashboardController::class)->configuracoes($request)->render();
} finally {
    Illuminate\Support\Facades\DB::rollBack();
}
