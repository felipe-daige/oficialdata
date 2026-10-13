<?php

// Exporta apenas o acervo local para validação: transação READ ONLY, cache em memória e HTTP bloqueado.
// O snapshot com dados pessoais deve ficar em /tmp ou assets-privados, nunca em fixtures versionadas.
require '/var/www/html/vendor/autoload.php';
$app = require '/var/www/html/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['cache.default' => 'array']);
Illuminate\Support\Facades\Http::preventStrayRequests();
Illuminate\Support\Facades\DB::beginTransaction();
Illuminate\Support\Facades\DB::statement('SET TRANSACTION READ ONLY');
$id = (int) getenv('INV_FICHA_ID');
if ($id < 1) {
    throw new RuntimeException('Informe INV_FICHA_ID para a leitura local.');
}
$i = App\Models\Investigacao::findOrFail($id);
Illuminate\Support\Facades\Auth::setUser(App\Models\User::findOrFail($i->user_id));
$request = Illuminate\Http\Request::create('https://oficialdata.com.br/app/investigacao/'.$id, 'GET', [], [], [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
$request->setLaravelSession(app('session')->driver('array'));
$app->instance('request', $request);
Illuminate\Support\Facades\URL::forceRootUrl('https://oficialdata.com.br');
$controller = app(App\Http\Controllers\Dashboard\InvestigacaoController::class);
$html = $controller->show($request, $id)->getContent();
$grafo = app(App\Services\Investigacao\GrafoService::class)->derivarLocal($i->user_id, $i->alvo_documento, 0);
$root = collect($grafo['nos'])->firstWhere('id', 'pf_'.$i->alvo_documento);
$grafo['success'] = true;
$grafo['nome'] = $i->nome;
$grafo['viewport'] = ['x' => 0, 'y' => 0, 'zoom' => 1];
$informacoes = app(App\Services\Investigacao\DossieDoNo::class)->paraDocumento($i->user_id, $i->alvo_documento);
$fullRequest = Illuminate\Http\Request::create('https://oficialdata.com.br/app/investigacao/'.$id, 'GET');
$fullRequest->setLaravelSession(app('session')->driver('array'));
$app->instance('request', $fullRequest);
Illuminate\Support\Facades\View::share('errors', new Illuminate\Support\ViewErrorBag);
$fullHtml = $controller->show($fullRequest, $id)->render();
echo json_encode(['html' => $html, 'fullHtml' => $fullHtml, 'informacoes' => $informacoes, 'grafo' => $grafo], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
Illuminate\Support\Facades\DB::rollBack();
