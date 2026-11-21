<?php

require '/var/www/html/vendor/autoload.php';
$app = require '/var/www/html/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (! app()->environment('testing') || config('database.connections.pgsql.database') !== 'oficialdata_test') {
    throw new RuntimeException('Somente banco e ambiente de teste');
}
Illuminate\Support\Facades\Http::preventStrayRequests();
Illuminate\Support\Facades\Bus::fake();
Illuminate\Support\Facades\Notification::fake();
Illuminate\Support\Facades\DB::beginTransaction();
try {
    $user = App\Models\User::factory()->create(['name' => 'Revisão dos avisos', 'alertas_monitoramento' => true]);
    $account = app(App\Services\Accounts\AccountService::class)->ensureForOwner($user);
    $member = App\Models\AccountMember::where('user_id', $user->id)->firstOrFail();
    $context = new App\Support\AccountContext($user, $user, $member->account, $member);
    $app->instance(App\Support\AccountContext::class, $context);
    $app['auth']->setUser($user);
    Illuminate\Support\Facades\View::share('accountContext', $context);
    Illuminate\Support\Facades\View::share('errors', new Illuminate\Support\ViewErrorBag);
    $processo = App\Models\Processo::create(['user_id' => $user->id, 'numero_cnj' => '00419136220068260224', 'primeira_vez_em' => now()->subMonth()]);
    App\Models\ProcessoMovimentacao::create(['processo_id' => $processo->id, 'data' => now()->subDay(), 'texto' => 'Decisão publicada: designada audiência de conciliação.', 'hash' => sha1('aviso-visual'), 'tier' => 'CRITICO', 'detectada_em' => now()]);
    $request = Illuminate\Http\Request::create('/app/processos/avisos?escopo=processo&escopo_id='.$processo->id);
    $request->setLaravelSession($app['session']->driver());
    $app->instance('request', $request);
    $html = app(App\Http\Controllers\Dashboard\AvisosProcessuaisController::class)->index($request,
        app(App\Services\Monitoramento\CategoriaAvisoProcessual::class),
        app(App\Services\Monitoramento\ResolverRegraAvisoProcessual::class),
        app(App\Services\Monitoramento\ConfiancaProcessual::class))->render();
    echo $html;
} finally {
    Illuminate\Support\Facades\DB::rollBack();
}
