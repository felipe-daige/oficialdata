<?php

// Preview sintético, isolado e revertido. Nenhuma consulta externa nem dado de produção.
require '/var/www/html/vendor/autoload.php';
$app = require '/var/www/html/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (! app()->environment('testing') || config('database.connections.pgsql.database') !== 'oficialdata_test_perfil_exec_20261018') {
    throw new RuntimeException('Exige banco exclusivo da revisão de perfil');
}
Illuminate\Support\Facades\Http::preventStrayRequests();
Illuminate\Support\Facades\Bus::fake();
Illuminate\Support\Facades\URL::forceRootUrl('https://perfil.test');
Illuminate\Support\Facades\URL::useAssetOrigin('https://perfil.test');
Illuminate\Support\Facades\DB::beginTransaction();
try {
    Illuminate\Support\Carbon::setTestNow('2026-10-18 13:30:00');
    (new Database\Seeders\MonitoramentoPlanoSeeder)->run();
    $user = App\Models\User::factory()->create(['name' => 'Revisão visual', 'is_admin' => true, 'cpf' => '52998224725']);
    $app['auth']->setUser($user);
    $account = App\Models\Account::firstOrCreate(['owner_user_id' => $user->id], ['nome' => 'Conta de revisão']);
    $member = new App\Models\AccountMember(['user_id' => $user->id, 'papel' => 'owner']);
    $ctx = new App\Support\AccountContext($user, $user, $account, $member);
    $app->instance(App\Support\AccountContext::class, $ctx);
    Illuminate\Support\Facades\View::share('accountContext', $ctx);
    Illuminate\Support\Facades\View::share('errors', new Illuminate\Support\ViewErrorBag);
    $cliente = App\Models\Cliente::create(['user_id' => $user->id, 'documento' => '11444777000161', 'tipo_pessoa' => 'PJ', 'razao_social' => 'Horizonte Comércio Ltda.', 'ativo' => true, 'municipio' => 'São Paulo', 'uf' => 'SP', 'regime_tributario' => 'Simples Nacional', 'endereco' => 'Rua das Acácias', 'numero' => '120', 'bairro' => 'Vila Olímpia', 'cep' => '04552000', 'data_inicio_atividade' => '2018-03-10']);
    $participante = App\Models\Participante::create(['user_id' => $user->id, 'cliente_id' => $cliente->id, 'documento' => '22333444000155', 'razao_social' => 'Horizonte Participações e Comércio Ltda.', 'municipio' => 'São Paulo', 'uf' => 'SP']);
    $outroParticipante = App\Models\Participante::create(['user_id' => $user->id, 'cliente_id' => $cliente->id, 'documento' => '33444555000166', 'razao_social' => 'Outro participante de revisão']);
    $pf = App\Models\Cliente::create(['user_id' => $user->id, 'documento' => '52998224725', 'tipo_pessoa' => 'PF', 'nome' => 'Mariana Costa', 'ativo' => true]);
    $pfParticipante = App\Models\Participante::create(['user_id' => $user->id, 'cliente_id' => $cliente->id, 'documento' => '52998224725', 'razao_social' => 'Mariana Costa']);
    $vazio = App\Models\Cliente::create(['user_id' => $user->id, 'documento' => '12345678000195', 'tipo_pessoa' => 'PJ', 'razao_social' => 'Cadastro ainda não consultado', 'ativo' => true]);
    foreach ([$cliente, $participante] as $alvo) {
        foreach ([2, 10, 18] as $dia) {
            $lote = App\Models\ConsultaLote::create(['user_id' => $user->id, 'status' => 'concluido', 'total_participantes' => 1, 'creditos_cobrados' => 0]);
            $dados = ['razao_social' => $alvo->razao_social, 'situacao_cadastral' => 'ATIVA', 'regime_tributario' => 'Simples Nacional',
                'cnd_federal' => ['status' => 'Negativa', 'comprovante' => 'https://perfil.test/evidencia/federal.pdf'],
                'cnd_estadual' => ['status' => $dia === 18 ? 'Positiva' : 'Negativa', 'comprovante' => 'https://perfil.test/evidencia/estadual.pdf'],
                'crf_fgts' => ['status' => 'Regular', 'data_validade' => '23/10/2026', 'comprovante' => 'https://perfil.test/evidencia/fgts.pdf'],
                'cndt' => ['status' => 'Negativa', 'comprovante' => 'https://perfil.test/evidencia/cndt.pdf'],
                'sintegra' => ['situacao' => 'Habilitado', 'uf' => 'SP']];
            App\Models\ConsultaResultado::create(['consulta_lote_id' => $lote->id, $alvo instanceof App\Models\Cliente ? 'cliente_id' : 'participante_id' => $alvo->id, 'status' => 'sucesso', 'consultado_em' => "2026-10-{$dia} 13:24:00", 'resultado_dados' => $dados]);
        }
        App\Models\Alerta::create(['user_id' => $user->id, 'cliente_id' => $alvo instanceof App\Models\Cliente ? $alvo->id : null, 'participante_id' => $alvo instanceof App\Models\Participante ? $alvo->id : null, 'tipo' => 'certidao', 'categoria' => 'fiscal', 'hash' => hash('sha256', get_class($alvo).$alvo->id.'estadual'), 'severidade' => 'alta', 'titulo' => 'CND Estadual com pendência', 'descricao' => 'Existe pendência no retorno da fonte.', 'prioridade' => 80, 'status' => 'ativo']);
        App\Models\Alerta::create(['user_id' => $user->id, 'cliente_id' => $alvo instanceof App\Models\Cliente ? $alvo->id : null, 'participante_id' => $alvo instanceof App\Models\Participante ? $alvo->id : null, 'tipo' => 'certidao', 'categoria' => 'fiscal', 'hash' => hash('sha256', get_class($alvo).$alvo->id.'fgts'), 'severidade' => 'media', 'titulo' => 'FGTS vence em 5 dias', 'descricao' => 'Validade em 23/10/2026.', 'prioridade' => 50, 'status' => 'ativo']);
    }
    $importacao = App\Models\EfdImportacao::create(['user_id' => $user->id, 'cliente_id' => $cliente->id, 'filename' => 'exemplo-visual.txt', 'tipo_efd' => 'EFD ICMS/IPI', 'status' => 'concluido']);
    foreach (range(1, 12) as $mes) {
        App\Models\EfdNota::create(['user_id' => $user->id, 'cliente_id' => $cliente->id, 'importacao_id' => $importacao->id, 'participante_id' => $participante->id, 'tipo_operacao' => 'entrada', 'origem_arquivo' => 'fiscal', 'data_emissao' => sprintf('2025-%02d-10', $mes), 'valor_total' => 18000 + $mes * 7000, 'cancelada' => false, 'numero' => $mes, 'modelo' => '55']);
        App\Models\EfdNota::create(['user_id' => $user->id, 'cliente_id' => $cliente->id, 'importacao_id' => $importacao->id, 'participante_id' => $participante->id, 'tipo_operacao' => 'saida', 'origem_arquivo' => 'fiscal', 'data_emissao' => sprintf('2025-%02d-11', $mes), 'valor_total' => 28000 + $mes * 8000, 'cancelada' => false, 'numero' => $mes + 12, 'modelo' => '55']);
    }
    $out = [];
    foreach (['cliente' => $cliente, 'participante' => $participante, 'outro' => $outroParticipante, 'pf' => $pf, 'participantepf' => $pfParticipante, 'vazio' => $vazio] as $nome => $alvo) {
        $tipo = $alvo instanceof App\Models\Cliente ? 'cliente' : 'participante';
        $out[$nome.'_base'] = '/app/'.$tipo.'/'.$alvo->id;
        foreach (['resumo', 'consultas', 'cadastro', 'historico', 'fiscal'] as $secao) {
            $url = $out[$nome.'_base'].($secao === 'resumo' ? '' : '?secao='.$secao);
            $req = Illuminate\Http\Request::create('https://perfil.test'.$url);
            $req->setLaravelSession(app('session')->driver());
            $app->instance('request', $req);
            $resposta = $tipo === 'cliente'
                ? app(App\Http\Controllers\Dashboard\DashboardController::class)->clienteDetalhes($req, $alvo->id)
                : app(App\Http\Controllers\Dashboard\ParticipanteController::class)->show($req, $alvo->id);
            $out[$nome.'_'.$secao] = $resposta->render();
            $req->headers->set('X-Requested-With', 'XMLHttpRequest');
            $respostaAjax = $tipo === 'cliente'
                ? app(App\Http\Controllers\Dashboard\DashboardController::class)->clienteDetalhes($req, $alvo->id)
                : app(App\Http\Controllers\Dashboard\ParticipanteController::class)->show($req, $alvo->id);
            $out[$nome.'_'.$secao.'_fragmento'] = $respostaAjax instanceof Illuminate\View\View ? $respostaAjax->render() : $respostaAjax->getContent();
        }
    }
    foreach (['clientes', 'participantes'] as $lista) {
        foreach ([false, true] as $ajax) {
            $req = Illuminate\Http\Request::create('https://perfil.test/app/'.$lista);
            $req->setLaravelSession(app('session')->driver());
            if ($ajax) $req->headers->set('X-Requested-With', 'XMLHttpRequest');
            $app->instance('request', $req);
            $resposta = $lista === 'clientes'
                ? app(App\Http\Controllers\Dashboard\DashboardController::class)->clientes($req)
                : app(App\Http\Controllers\Dashboard\ParticipanteController::class)->index($req);
            $out[$lista.($ajax ? '_fragmento' : '')] = $resposta instanceof Illuminate\View\View ? $resposta->render() : $resposta->getContent();
        }
    }
    echo json_encode($out, JSON_THROW_ON_ERROR);
} finally {
    Illuminate\Support\Facades\DB::rollBack();
}
