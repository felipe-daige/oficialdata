<?php

require '/var/www/html/vendor/autoload.php';
$app = require '/var/www/html/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
// Banco de teste isolado: o `oficialdata_test` ou um próprio da sessão (`oficialdata_test_*`), nunca o de produção.
if (! str_starts_with((string) config('database.connections.pgsql.database'), 'oficialdata_test') || ! app()->environment('testing')) {
    throw new RuntimeException('Exige ambiente e banco isolados');
}
Illuminate\Support\Facades\Http::preventStrayRequests();
Illuminate\Support\Facades\URL::forceRootUrl('https://processos.test');
Illuminate\Support\Facades\URL::useAssetOrigin('https://processos.test');
Illuminate\Support\Facades\Bus::fake();
Illuminate\Support\Facades\DB::beginTransaction();
try {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'fixture');
    config()->set('advocacia.fontes_publicas_liberadas', ['tjsp_esaj_primeiro_grau', 'tjsp_segundo_grau', 'tjmg_eproc_primeiro_grau', 'tjmg_eproc_segundo_grau']);
    $user = App\Models\User::factory()->create(['name' => 'Revisão colar vários', 'is_admin' => true]);
    (new Database\Seeders\SubscriptionPlanSeeder)->run();
    App\Models\AccountSubscription::create(['user_id' => $user->id, 'subscription_plan_id' => App\Models\SubscriptionPlan::where('codigo', 'essencial')->value('id'), 'status' => 'ativa', 'ciclo' => 'mensal']);
    $user->setAttribute('cpf', '52998224725');
    $app['auth']->setUser($user);
    $account = App\Models\Account::firstOrCreate(['owner_user_id' => $user->id], ['nome' => 'Conta de revisão']);
    $member = new App\Models\AccountMember(['user_id' => $user->id, 'papel' => 'owner']);
    $ctx = new App\Support\AccountContext($user, $user, $account, $member);
    $app->instance(App\Support\AccountContext::class, $ctx);
    Illuminate\Support\Facades\View::share('accountContext', $ctx);
    Illuminate\Support\Facades\View::share('errors', new Illuminate\Support\ViewErrorBag);
    $cliente = App\Models\Cliente::create(['user_id' => $user->id, 'nome' => 'Aurora Comércio e Participações Ltda.', 'razao_social' => 'Aurora Comércio e Participações Ltda.', 'documento' => '00000000000191', 'tipo_pessoa' => 'PJ', 'is_empresa_propria' => true]);
    $p = App\Models\Processo::create(['user_id' => $user->id, 'cliente_id' => $cliente->id, 'numero_cnj' => '10007440420268260022', 'numero_formatado' => App\Models\Processo::formatarNumero('10007440420268260022'), 'tribunal' => 'TJSP', 'grau' => 2, 'classe' => 'Ação de cobrança', 'assunto' => 'Contrato de prestação de serviços', 'monitorado' => true, 'ultima_vez_visto_em' => now()]);
    $p2 = App\Models\Processo::create(['user_id' => $user->id, 'cliente_id' => $cliente->id, 'numero_cnj' => '50012345620268130024', 'numero_formatado' => App\Models\Processo::formatarNumero('50012345620268130024'), 'tribunal' => 'TJMG', 'grau' => 1, 'classe' => 'Procedimento comum', 'assunto' => 'Indenização', 'monitorado' => true, 'ultima_vez_visto_em' => now()]);
    $g1 = App\Models\ProcessoPasta::create(['user_id' => $user->id, 'nome' => 'Lista de 21/10/2026 09:15', 'criado_por' => $user->id]);
    $g2 = App\Models\ProcessoPasta::create(['user_id' => $user->id, 'nome' => 'Carteira Aurora', 'criado_por' => $user->id]);
    $g1->processos()->attach([$p->id, $p2->id]);
    $g2->processos()->attach([$p->id]);
    // Acompanhamento da mesma conta, onde "Colar outra lista" permite retomar o rascunho.
    $colagem = App\Models\ProcessoColagem::create(['user_id' => $user->id, 'pasta_id' => $g1->id, 'pasta_nome' => $g1->nome, 'itens' => [], 'cobrado' => 0, 'confirmada_em' => now()]);
    $controller = app(App\Http\Controllers\Dashboard\ProcessosController::class);
    $render = function ($path, $method) use ($app, $controller) {
        $req = Illuminate\Http\Request::create('https://processos.test'.$path);
        $req->setLaravelSession(app('session')->driver());
        $app->instance('request', $req);
        $r = $controller->$method($req);

        return $r instanceof Illuminate\View\View ? $r->render() : $r->getContent();
    };
    $out = ['g1' => $g1->id, 'g2' => $g2->id, 'p1' => $p->id, 'p2' => $p2->id];
    $out['home'] = $render('/app/processos', 'index');
    $out['acervo'] = $render('/app/processos/acervo', 'acervo');
    $out['pasta'] = $render('/app/processos/acervo?pasta='.$g1->id.'&modo=lista', 'acervo');
    $out['lista'] = '/app/processos/listas/'.$colagem->id;
    $req = Illuminate\Http\Request::create('https://processos.test'.$out['lista']);
    $req->setLaravelSession(app('session')->driver());
    $app->instance('request', $req);
    $out['colagem'] = app(App\Http\Controllers\Dashboard\ProcessoColagensController::class)->show($req, $colagem->id)->render();
    echo json_encode($out, JSON_THROW_ON_ERROR);
} finally {
    Illuminate\Support\Facades\DB::rollBack();
}
