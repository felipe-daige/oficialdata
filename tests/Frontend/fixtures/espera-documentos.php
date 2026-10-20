<?php

require '/var/www/html/vendor/autoload.php';
$app = require '/var/www/html/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (config('database.connections.pgsql.database') !== 'oficialdata_test') {
    throw new RuntimeException('Exige banco isolado');
}
Illuminate\Support\Facades\Http::preventStrayRequests();
Illuminate\Support\Facades\DB::beginTransaction();
try {
    Carbon\CarbonImmutable::setTestNow(Carbon\CarbonImmutable::parse('2026-10-18 08:00', 'America/Sao_Paulo'));
    Illuminate\Support\Carbon::setTestNow(Carbon\CarbonImmutable::now());
    config()->set('consultas.registradores.expediente', ['timezone' => 'America/Sao_Paulo', 'inicio' => '09:00', 'fim' => '16:00', 'dias' => [1, 2, 3, 4, 5], 'feriados' => []]);
    $user = App\Models\User::factory()->create(['name' => 'Revisão visual', 'is_admin' => true]);
    $app['auth']->setUser($user);
    $account = App\Models\Account::firstOrCreate(['owner_user_id' => $user->id], ['nome' => 'Conta de revisão']);
    $member = new App\Models\AccountMember(['user_id' => $user->id, 'papel' => 'owner']);
    $ctx = new App\Support\AccountContext($user, $user, $account, $member);
    $app->instance(App\Support\AccountContext::class, $ctx);
    Illuminate\Support\Facades\View::share('accountContext', $ctx);
    Illuminate\Support\Facades\View::share('errors', new Illuminate\Support\ViewErrorBag);
    $cliente = App\Models\Cliente::create(['user_id' => $user->id, 'nome' => 'Empresa de revisão', 'razao_social' => 'Empresa de revisão', 'documento' => '19131243000197', 'tipo_pessoa' => 'PJ']);
    $lote = App\Models\ConsultaLote::create(['user_id' => $user->id, 'status' => 'concluido', 'fontes_selecionadas' => ['registradores_certidao'], 'total_participantes' => 1, 'creditos_cobrados' => 0]);
    $url = 'https://espera.oficialdata.test/app/consulta/lote/'.$lote->id;
    $app->instance('request', Illuminate\Http\Request::create($url));
    $row = App\Models\ConsultaResultado::create(['consulta_lote_id' => $lote->id, 'cliente_id' => $cliente->id, 'alvo_tipo' => 'cliente', 'alvo_documento' => '19131243000197', 'status' => 'sucesso', 'resultado_dados' => ['registradores_certidao_direta' => ['status_consulta' => 'EM_EMISSAO', 'identificadores' => ['numero_pedido' => 'P26100527194D'], 'previsao_entrega_em' => '2026-10-19T16:00:00Z']]]);
    $pedido = App\Models\CertidaoPedido::create(['user_id' => $user->id, 'consulta_lote_id' => $lote->id, 'cliente_id' => $cliente->id, 'alvo_tipo' => 'cliente', 'alvo_documento' => '19131243000197', 'tipo' => 'registradores_certidao', 'estado' => 'processando', 'entrega' => 'protocolo', 'correlacao' => ['numero_pedido' => 'P26100527194D', 'medicao_entrega' => ['ultima_conferencia_sem_pdf_em' => '2026-10-18T10:46:29Z']], 'alvo_contexto' => ['matricula' => '28651', 'municipio' => 'Lages', 'uf' => 'SC', 'prazo_minutos' => 240], 'solicitado_em' => '2026-10-18 05:48:03', 'proxima_verificacao_em' => '2026-10-18 10:46:59']);
    $controller = app(App\Http\Controllers\Dashboard\ConsultaController::class);
    $render = fn () => $controller->showLote($app['request'], $lote->id)->render();
    $poll = fn () => $controller->statusLote(Illuminate\Http\Request::create($url.'/status?espera_documentos=1'), $lote->id)->getData(true);
    $result = ['url' => $url, 'unico' => $render(), 'status' => $poll()];
    // Outra fonte no lote: a espera vira faixa compacta e a mesa fica aberta.
    // Como no lote 989, o motor grava a chave comercial ao lado da do caminho próprio.
    $row->update(['resultado_dados' => $row->resultado_dados + ['registradores_certidao' => $row->resultado_dados['registradores_certidao_direta'], 'cndt' => ['status_consulta' => 'SUCESSO', 'status' => 'NEGATIVA', 'mensagem' => 'Nada consta.'], '_fontes_meta' => ['registradores_certidao_direta' => [], 'cndt' => []]]]);
    $result['compacta'] = $render();
    $result['compactaStatus'] = $poll();
    $pedido->update(['tipo' => 'certidao_tjms_direta', 'alvo_contexto' => null]);
    $row->update(['resultado_dados' => ['certidao_tjms_direta' => ['status_consulta' => 'EM_EMISSAO']]]);
    $result['tjms'] = $render();
    $result['tjmsStatus'] = $poll();
    $pedido->update(['tipo' => 'certidao_florestal_mg', 'entrega' => 'email', 'proxima_verificacao_em' => now()->addDays(30)]);
    $row->update(['resultado_dados' => ['certidao_florestal_mg' => ['status_consulta' => 'EM_EMISSAO']]]);
    $result['email'] = $render();
    $result['emailStatus'] = $poll();
    $pedido->update(['tipo' => 'registradores_certidao', 'entrega' => 'protocolo', 'alvo_contexto' => ['matricula' => '28651', 'municipio' => 'Lages', 'uf' => 'SC', 'prazo_minutos' => 240]]);
    $row->update(['resultado_dados' => ['registradores_certidao_direta' => ['status_consulta' => 'EM_EMISSAO', 'previsao_entrega_em' => '2026-10-16T16:00:00Z']]]);
    $result['atrasado'] = $render();
    $result['atrasadoStatus'] = $poll();
    $pedido->update(['estado' => 'disponivel']);
    $result['finalizando'] = $render();
    $result['finalizandoStatus'] = $poll();
    $pedido->update(['estado' => 'baixada']);
    $result['entregue'] = $poll();
    echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} finally {
    Illuminate\Support\Facades\DB::rollBack();
}
