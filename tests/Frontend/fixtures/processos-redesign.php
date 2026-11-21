<?php

require '/var/www/html/vendor/autoload.php';
$app = require '/var/www/html/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (config('database.connections.pgsql.database') !== 'oficialdata_test' || ! app()->environment('testing')) {
    throw new RuntimeException('Exige ambiente e banco isolados');
}
Illuminate\Support\Facades\Http::preventStrayRequests();
Illuminate\Support\Facades\URL::forceRootUrl('https://processos.test');
Illuminate\Support\Facades\URL::useAssetOrigin('https://processos.test');
Illuminate\Support\Facades\Bus::fake();
Illuminate\Support\Facades\DB::beginTransaction();
try {
    if (getenv('VARREDURA_JUDICIAL_VISUAL') === '1') {
        config()->set('varredura_judicial.habilitado', true);
    }
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'fixture');
    config()->set('advocacia.fontes_publicas_liberadas', ['tjsp_esaj_primeiro_grau', 'tjsp_segundo_grau', 'tjmg_eproc_primeiro_grau', 'tjmg_eproc_segundo_grau']);
    $kitPf = getenv('VARREDURA_JUDICIAL_VISUAL') === 'pf';
    if (in_array(getenv('VARREDURA_JUDICIAL_VISUAL'), ['full', 'pf'], true)) {
        config()->set('varredura_judicial', require base_path('config/varredura_judicial.php'));
        config()->set('varredura_judicial.habilitado', true);
        config()->set('advocacia.fontes_publicas_liberadas', array_keys(config('varredura_judicial.fontes')));
        if ($kitPf) {
            // Somente neste processo de teste: não altera configuração/cache produtivos.
            config()->set('varredura_judicial.pessoas_lancamento', ['PF', 'PJ']);
        }
    }
    $user = App\Models\User::factory()->create(['name' => 'Revisão processual', 'is_admin' => true]);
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
    if ($kitPf) {
        $cliente->update(['nome' => 'Pessoa sintética de revisão', 'razao_social' => null, 'documento' => '00000000191', 'tipo_pessoa' => 'PF']);
    }
    $keys = ['tjsp_segundo_grau', 'tjmg_eproc_primeiro_grau', 'tjmg_eproc_segundo_grau'];
    $lote = App\Models\ConsultaLote::create(['user_id' => $user->id, 'cliente_id' => $cliente->id, 'status' => 'processando', 'fontes_selecionadas' => $keys, 'total_participantes' => 1, 'tab_id' => 'fixture-processos', 'creditos_cobrados' => 0]);
    $num = '10007440420268260022';
    $dados = ['tjsp_segundo_grau' => ['status' => 'Positiva', 'total_registros' => 1, 'registros' => [['processo' => $num]], 'tem_mais_paginas' => false], '_fontes_meta' => ['tjsp_segundo_grau' => ['status' => 'sucesso', 'em' => now()->toIso8601String()]]];
    $row = App\Models\ConsultaResultado::create(['consulta_lote_id' => $lote->id, 'cliente_id' => $cliente->id, 'alvo_tipo' => 'cliente', 'alvo_documento' => $cliente->documento, 'status' => 'pendente', 'resultado_dados' => $dados]);
    $p = App\Models\Processo::create(['user_id' => $user->id, 'cliente_id' => $cliente->id, 'numero_cnj' => $num, 'numero_formatado' => App\Models\Processo::formatarNumero($num), 'tribunal' => 'TJSP', 'grau' => 2, 'classe' => 'Ação de cobrança', 'assunto' => 'Contrato de prestação de serviços', 'monitorado' => false, 'ultima_vez_visto_em' => now()]);
    $p->update(['polos' => ['reqte' => 'Aurora Comércio e Participações Ltda.', 'reqdo' => 'Delta Serviços Ltda.']]);
    App\Models\ProcessoMovimentacao::create(['processo_id' => $p->id, 'data' => now()->subDay(), 'texto' => 'Juntada de petição', 'hash' => sha1('refino-fixture'), 'tier' => 'RELEVANTE', 'detectada_em' => now()->subDay()]);
    $controller = app(App\Http\Controllers\Dashboard\ProcessosController::class);
    $render = function ($path, $method, ...$args) use ($app, $controller) {
        $req = Illuminate\Http\Request::create('https://processos.test'.$path);
        $req->setLaravelSession(app('session')->driver());
        if ($req->has('fragmento_spa')) {
            $req->headers->set('X-Requested-With', 'XMLHttpRequest');
        }
        $app->instance('request', $req);
        $r = $controller->$method($req, ...$args);

        return $r instanceof Illuminate\View\View ? $r->render() : $r->getContent();
    };
    $out = ['id' => $lote->id, 'cliente' => $cliente->id, 'pessoa' => $cliente->tipo_pessoa,
        'documento' => $cliente->documento, 'nome' => $cliente->nome];
    $p->update(['monitorado' => true]);
    $out['home'] = $render('/app/processos', 'index');
    $out['home_fragment'] = $render('/app/processos?fragmento_spa=1', 'index');
    $p->update(['monitorado' => false]);
    $out['busca'] = $render('/app/processos/busca/'.$lote->id, 'busca', $lote->id);
    $out['busca_fragment'] = $render('/app/processos/busca/'.$lote->id.'?fragmento_spa=1', 'busca', $lote->id);
    $out['fragmento'] = json_decode($render('/app/processos/busca/'.$lote->id.'?fragmento=processos', 'busca', $lote->id), true);
    $out['status'] = json_decode($render('/app/processos/busca/'.$lote->id.'/status', 'statusBusca', $lote->id), true);
    $lote->update(['status' => 'concluido', 'processado_em' => now()]);
    $out['final'] = $render('/app/processos/busca/'.$lote->id, 'busca', $lote->id);
    $vazios = ['_fontes_meta' => []];
    foreach ($keys as $key) {
        $vazios[$key] = ['status' => 'Negativa', 'nada_consta' => true, 'total_registros' => 0, 'registros' => []];
        $vazios['_fontes_meta'][$key] = ['status' => 'sucesso', 'em' => now()->toIso8601String()];
    }
    $row->update(['resultado_dados' => $vazios]);
    $out['vazio'] = $render('/app/processos/busca/'.$lote->id, 'busca', $lote->id);
    $lote->update(['status' => 'erro']);
    $row->update(['resultado_dados' => ['_fontes_meta' => array_fill_keys($keys, ['status' => 'fatal', 'em' => now()->toIso8601String()])]]);
    $out['erro'] = $render('/app/processos/busca/'.$lote->id, 'busca', $lote->id);
    $p->update(['monitorado' => true]);
    $out['cnj'] = $render('/app/processos/'.$p->id, 'show', $p->id);
    echo json_encode($out, JSON_THROW_ON_ERROR);
} finally {
    Illuminate\Support\Facades\DB::rollBack();
}
