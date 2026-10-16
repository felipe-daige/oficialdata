<?php

require '/var/www/html/vendor/autoload.php';
$app = require '/var/www/html/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (config('database.connections.pgsql.database') !== 'oficialdata_test_prazos' || ! app()->environment('testing')) {
    throw new RuntimeException('Exige banco e ambiente isolados');
}
Illuminate\Support\Facades\Http::preventStrayRequests();
Illuminate\Support\Facades\Bus::fake();
Illuminate\Support\Carbon::setTestNow('2026-10-15 12:00:00');
Illuminate\Support\Facades\URL::forceRootUrl('https://prazos.test');
Illuminate\Support\Facades\URL::useAssetOrigin('https://prazos.test');
Illuminate\Support\Facades\DB::beginTransaction();
try {
    $user = App\Models\User::factory()->create(['name' => 'Revisão da agenda', 'is_admin' => true]);
    $user->setAttribute('cpf', '52998224725');
    (new Database\Seeders\SubscriptionPlanSeeder)->run();
    $subscription = App\Models\AccountSubscription::create(['user_id' => $user->id, 'subscription_plan_id' => App\Models\SubscriptionPlan::where('codigo', 'profissional')->value('id'), 'status' => 'ativa', 'ciclo' => 'mensal']);
    $app['auth']->setUser($user);
    $account = App\Models\Account::firstOrCreate(['owner_user_id' => $user->id], ['nome' => 'Conta de revisão']);
    $member = new App\Models\AccountMember(['user_id' => $user->id, 'papel' => 'owner']);
    $ctx = new App\Support\AccountContext($user, $user, $account, $member);
    $app->instance(App\Support\AccountContext::class, $ctx);
    Illuminate\Support\Facades\View::share('accountContext', $ctx);
    Illuminate\Support\Facades\View::share('errors', new Illuminate\Support\ViewErrorBag);
    $nomes = ['Marina Oliveira', 'Aurora Comércio e Participações Ltda.', 'Lucas Almeida'];
    foreach ($nomes as $j => $nome) {
        $cliente = App\Models\Cliente::create(['user_id' => $user->id, 'nome' => $nome, 'razao_social' => $nome, 'documento' => ['52998224725', '00000000000191', '11144477735'][$j], 'tipo_pessoa' => $j === 1 ? 'PJ' : 'PF', 'is_empresa_propria' => $j === 0]);
        $numero = ['00419136220068260224', '10036434720248260344', '10007440420268260022'][$j];
        $p = App\Models\Processo::create(['user_id' => $user->id, 'cliente_id' => $cliente->id, 'numero_cnj' => $numero, 'numero_formatado' => App\Models\Processo::formatarNumero($numero), 'tribunal' => '8.26', 'grau' => 1, 'classe' => ['Cumprimento de sentença', 'Ação de indenização', 'Procedimento comum'][$j], 'monitorado' => $j === 1, 'ultima_verificacao_em' => now()->subDays(2), 'extras' => ['audiencias' => [
            ['data' => ['15/10/2026', '19/10/2026', '16/10/2026'][$j], 'audiencia' => 'Conciliação', 'situacao' => 'Designada'],
        ]]]);
        foreach ([-2, $j, 4 + $j, 25 + $j, 85] as $k => $dias) {
            $texto = 'Data da Publicação: '.now()->addDays($dias)->format('d/m/Y').' — Conteúdo privado não deve aparecer na ilha';
            App\Models\ProcessoMovimentacao::create(['processo_id' => $p->id, 'data' => now()->subDays(3), 'texto' => $texto, 'hash' => sha1($p->id.'-'.$k), 'tier' => 'CRITICO', 'rotulo' => 'Publicação', 'prazo_inicio_em' => now()->addDays($dias)->toDateString(), 'detectada_em' => now()]);
        }
    }
    $render = function ($fragmento = false) use ($app) {
        $request = Illuminate\Http\Request::create('https://prazos.test/app/prazos');
        $request->setLaravelSession(app('session')->driver());
        if ($fragmento) {
            $request->headers->set('X-Requested-With', 'XMLHttpRequest');
        }
        $app->instance('request', $request);
        $r = app(App\Http\Controllers\Dashboard\PrazosController::class)->index($request);

        return $r instanceof Illuminate\View\View ? $r->render() : $r->getContent();
    };
    $out = ['page' => $render(), 'fragment' => $render(true)];
    $user->forceFill(['agenda_token' => str_repeat('x', 48), 'agenda_token_em' => now()])->save();
    $out['token'] = $render();
    $subscription->update(['status' => 'cancelada']);
    $user->unsetRelation('subscription');
    $out['blocked'] = $render();
    App\Models\ProcessoMovimentacao::whereIn('processo_id', App\Models\Processo::where('user_id', $user->id)->pluck('id'))->delete();
    App\Models\Processo::where('user_id', $user->id)->update(['extras' => '{}']);
    $out['empty'] = $render();
    echo json_encode($out, JSON_THROW_ON_ERROR);
} finally {
    Illuminate\Support\Facades\DB::rollBack();
}
