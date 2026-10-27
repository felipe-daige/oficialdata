<?php

require '/var/www/html/vendor/autoload.php';
$app = require '/var/www/html/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (! str_starts_with(config('database.connections.pgsql.database'), 'oficialdata_test') || ! app()->environment('testing')) {
    throw new RuntimeException('Exige ambiente e banco isolados');
}
Illuminate\Support\Facades\Http::preventStrayRequests();
Illuminate\Support\Facades\URL::forceRootUrl('https://processos.test');
Illuminate\Support\Facades\URL::useAssetOrigin('https://processos.test');
Illuminate\Support\Facades\Bus::fake();
Illuminate\Support\Facades\DB::beginTransaction();
try {
    config(['monitoramento_processos.vigilancia_parte.habilitada' => true, 'consultas.infosimples_ativo' => true,
        'consultas.providers.infosimples.token' => 'fixture', 'advocacia.fontes_publicas_liberadas' => ['tjsp_primeiro_grau', 'tjsp_segundo_grau']]);
    $user = App\Models\User::factory()->create(['name' => 'Revisão acervo', 'is_admin' => true]);
    $user->setAttribute('cpf', '52998224725');
    $app['auth']->setUser($user);
    $account = App\Models\Account::firstOrCreate(['owner_user_id' => $user->id], ['nome' => 'Conta de revisão']);
    $member = new App\Models\AccountMember(['user_id' => $user->id, 'papel' => 'owner']);
    $ctx = new App\Support\AccountContext($user, $user, $account, $member);
    $app->instance(App\Support\AccountContext::class, $ctx);
    Illuminate\Support\Facades\View::share('accountContext', $ctx);
    Illuminate\Support\Facades\View::share('errors', new Illuminate\Support\ViewErrorBag);
    $cliente = App\Models\Cliente::create(['user_id' => $user->id, 'nome' => 'Aurora Comércio e Participações Ltda.', 'razao_social' => 'Aurora Comércio e Participações Ltda.', 'documento' => '00000000000191', 'tipo_pessoa' => 'PJ', 'is_empresa_propria' => true]);
    $p = App\Models\Processo::create(['user_id' => $user->id, 'cliente_id' => $cliente->id, 'numero_cnj' => '10007440420268260022', 'numero_formatado' => '1000744-04.2026.8.26.0022', 'tribunal' => 'TJSP', 'grau' => 2, 'classe' => 'Ação de cobrança', 'assunto' => 'Contrato de prestação de serviços', 'monitorado' => false, 'ultima_vez_visto_em' => now()]);
    $p->update(['polos' => ['reqte' => 'Aurora Comércio e Participações Ltda.', 'reqdo' => 'Delta Serviços Ltda.']]);
    $pasta = App\Models\ProcessoPasta::paraNome($user->id, 'Carteira de outubro — processos da Aurora', $user->id);
    $pasta->processos()->attach($p->id);
    App\Models\ProcessoColagem::create(['user_id' => $user->id, 'pasta_id' => $pasta->id,
        'pasta_nome' => $pasta->nome, 'itens' => [], 'cobrado' => 0, 'confirmada_em' => now()]);
    $vazia = App\Models\ProcessoPasta::paraNome($user->id, 'Pasta vazia para organizar novos processos', $user->id);
    App\Models\Processo::create(['user_id' => $user->id, 'numero_cnj' => '50012345620208130024', 'numero_formatado' => '5001234-56.2020.8.13.0024', 'tribunal' => '8.13', 'classe' => 'Processo sem pasta', 'monitorado' => false]);
    // Monitorado sem pasta: no Sem pasta a seleção inclui monitorados (27/10/2026).
    App\Models\Processo::create(['user_id' => $user->id, 'numero_cnj' => '10098761220234036100', 'numero_formatado' => '1009876-12.2023.4.03.6100', 'tribunal' => '4.03', 'classe' => 'Mandado de segurança sem pasta', 'monitorado' => true]);
    App\Models\ProcessoMovimentacao::create(['processo_id' => $p->id, 'data' => now()->subDay(), 'texto' => 'Juntada de petição', 'hash' => sha1('acervo-fixture'), 'tier' => 'RELEVANTE', 'detectada_em' => now()->subDay(), 'historica' => true]);
    $controller = app(App\Http\Controllers\Dashboard\ProcessosController::class);
    $render = function ($path, $method) use ($app, $controller) {
        $req = Illuminate\Http\Request::create('https://processos.test'.$path);
        $req->setLaravelSession(app('session')->driver());
        if ($req->has('fragmento_spa')) {
            $req->headers->set('X-Requested-With', 'XMLHttpRequest');
        }
        $app->instance('request', $req);
        $r = $controller->$method($req);

        return $r instanceof Illuminate\View\View ? $r->render() : $r->getContent();
    };
    $vigilancia = app(App\Http\Controllers\Dashboard\VigilanciaController::class);
    // A conta da fixture tem pasta, então sem `modo` o acervo abre por pasta (27/10/2026): a visão
    // por cliente é pedida explícita.
    $out = ['cliente' => $cliente->id, 'acervo' => $render('/app/processos/acervo?modo=clientes', 'acervo'),
        'fragment' => $render('/app/processos/acervo?modo=clientes&fragmento_spa=1', 'acervo'),
        'vazio' => $render('/app/processos/acervo?modo=clientes&busca=sem-resultado-fixture', 'acervo'),
        'grupo' => $render('/app/processos/grupo?alvo=cliente:'.$cliente->id, 'grupo')];
    $out['opcoes'] = json_decode($vigilancia->opcoesAcervo(Illuminate\Http\Request::create('/app/vigilancia/opcoes-acervo'))->getContent(), true);
    $out['pastaId'] = $pasta->id;
    $out['vaziaId'] = $vazia->id;
    foreach (['pastas' => '?modo=pastas', 'pasta' => '?modo=pastas&pasta='.$pasta->id,
        'pastaVazia' => '?modo=pastas&pasta='.$vazia->id, 'semPasta' => '?modo=pastas&pasta=sem-pasta',
        'lista' => '?modo=lista'] as $chave => $query) {
        $out[$chave] = $render('/app/processos/acervo'.$query, 'acervo');
        $out[$chave.'Fragment'] = $render('/app/processos/acervo'.$query.'&fragmento_spa=1', 'acervo');
    }
    $out['previa'] = app(App\Services\Monitoramento\PreviaVigilancia::class)->emitir($user, ['alvos' => ['cliente:'.$cliente->id], 'destinos' => ['8.26|2'], 'frequencia_dias' => 7]);
    echo json_encode($out, JSON_THROW_ON_ERROR);
} finally {
    Illuminate\Support\Facades\DB::rollBack();
}
