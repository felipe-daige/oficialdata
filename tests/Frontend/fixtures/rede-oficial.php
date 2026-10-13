<?php

require '/var/www/html/vendor/autoload.php';
$app = require '/var/www/html/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (config('database.connections.pgsql.database') !== 'oficialdata_test') {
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
    $keys = ['cadastro', 'cnd_federal', 'crf_fgts', 'cnd_estadual', 'cnd_municipal', 'cndt'];
    $names = ['Dados cadastrais', 'CND Federal', 'Regularidade do FGTS', 'Débitos Estaduais', 'Débitos Municipais', 'Certidão Trabalhista'];
    $lote = App\Models\ConsultaLote::create(['user_id' => $user->id, 'status' => 'processando', 'fontes_selecionadas' => $keys, 'tab_id' => 'visual-rede', 'total_participantes' => 2, 'creditos_cobrados' => 0]);
    $app->instance('request', Illuminate\Http\Request::create('https://rede.oficialdata.test/app/consulta/lote/'.$lote->id));
    $registry = app(App\Services\Consultas\FonteRegistry::class);
    $sources = [];
    foreach ($keys as $i => $key) {
        $sources[] = ['chave' => $key, 'executada' => $key, 'nome' => $names[$i], 'atributos' => $registry->get($key)?->fornece() ?? [$key]];
    }
    $cliente = App\Models\Cliente::create(['user_id' => $user->id, 'nome' => 'Carteira de revisão', 'razao_social' => 'Carteira de revisão', 'documento' => '00000000000191', 'tipo_pessoa' => 'PJ']);
    $p1 = App\Models\Participante::create(['user_id' => $user->id, 'cliente_id' => $cliente->id, 'documento' => '00000000000191', 'razao_social' => 'Empresa Exemplo Ltda.', 'uf' => 'SP']);
    $p2 = App\Models\Participante::create(['user_id' => $user->id, 'cliente_id' => $cliente->id, 'documento' => '12345678901', 'razao_social' => 'Segundo alvo de teste', 'uf' => 'SP']);
    $lote->participantes()->attach([$p1->id, $p2->id]);
    $dados = ['_alvo_contexto' => ['nome' => 'Empresa Exemplo Ltda.', 'documento' => '00000000000191'], '_rede_execucao' => ['tab_id' => $lote->tab_id, 'iniciado_em' => now()->subSeconds(222)->toIso8601String(), 'fontes' => $sources, 'ativa' => 'cnd_estadual', 'ativa_em' => now()->subMinute()->toIso8601String()], '_fontes_meta' => [], 'situacao_cadastral' => 'ATIVA', 'razao_social' => 'Empresa Exemplo Ltda.', 'cnd_federal' => ['status' => 'irregular', 'status_consulta' => 'POSITIVA'], 'crf_fgts' => ['status' => 'regular']];
    foreach (array_slice($keys, 0, 3) as $key) {
        $dados['_fontes_meta'][$key] = ['status' => 'sucesso', 'em' => now()->subMinutes(2)->toIso8601String()];
    }
    $row = App\Models\ConsultaResultado::create(['consulta_lote_id' => $lote->id, 'alvo_tipo' => 'participante', 'participante_id' => $p1->id, 'alvo_documento' => '00000000000191', 'status' => 'pendente', 'resultado_dados' => $dados]);
    $dados2 = $dados;
    $dados2['_alvo_contexto'] = ['nome' => 'Segundo alvo de teste', 'documento' => '12345678901'];
    $dados2['_rede_execucao']['ativa'] = 'cndt';
    App\Models\ConsultaResultado::create(['consulta_lote_id' => $lote->id, 'alvo_tipo' => 'participante', 'participante_id' => $p2->id, 'alvo_documento' => '12345678901', 'status' => 'pendente', 'resultado_dados' => $dados2]);
    $presenter = app(App\Services\Consultas\RedeOficialPresenter::class);
    $fixtures = ['rede' => $presenter->snapshot($lote), 'id' => $lote->id, 'row' => $row->id];
    $controller = app(App\Http\Controllers\Dashboard\ConsultaController::class);
    $view = $controller->showLote($app['request'], $lote->id);
    $fixtures['html'] = $view->render();
    $ajax = Illuminate\Http\Request::create('https://rede.oficialdata.test/app/consulta/lote/'.$lote->id);
    $ajax->headers->set('X-Requested-With', 'XMLHttpRequest');
    $fixtures['fragment'] = $controller->showLote($ajax, $lote->id)->getContent();
    $fixtures['resposta'] = $controller->respostaRede(Illuminate\Http\Request::create('/?fonte=cnd_federal'), $lote->id, $row->id)->getData(true)['html'];
    $dados['_fontes_meta']['cnd_estadual'] = ['status' => 'retry', 'em' => now()->toIso8601String()];
    $dados['_fontes_erro']['cnd_estadual'] = ['status' => 'retry'];
    $dados['cnd_estadual'] = ['status_consulta' => 'INDISPONIVEL'];
    foreach (['cnd_municipal', 'cndt'] as $key) {
        $dados['_fontes_meta'][$key] = ['status' => 'sucesso', 'em' => now()->toIso8601String()];
        $dados[$key] = ['status' => 'regular'];
    }
    $dados['_fontes_meta']['cndt']['status'] = 'indeterminado';
    $dados['cndt'] = ['status_consulta' => 'INDETERMINADO'];
    $row->update(['resultado_dados' => $dados, 'status' => 'sucesso']);
    $lote->update(['status' => 'finalizado', 'processado_em' => now()]);
    $fixtures['partial'] = $presenter->snapshot($lote);
    // A página de conclusão usa a mesma view real; o lote é revertido pela transação.
    $fixtures['finalHtml'] = $controller->showLote($app['request'], $lote->id)->render();
    $fixtures['finalFragment'] = $controller->showLote($ajax, $lote->id)->getContent();
    echo json_encode($fixtures, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} finally {
    Illuminate\Support\Facades\DB::rollBack();
}
