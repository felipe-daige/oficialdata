<?php

// Somente leitura local. HTTP bloqueado e cache em memória; nenhuma execução ou autosave.
require '/var/www/html/vendor/autoload.php';
$app = require '/var/www/html/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['cache.default' => 'array', 'rfb.enriquecimento_max' => 0, 'mapas.ativo' => false]);
Illuminate\Support\Facades\Http::preventStrayRequests();
Illuminate\Support\Facades\Bus::fake();
Illuminate\Support\Facades\DB::beginTransaction();
Illuminate\Support\Facades\DB::statement('SET TRANSACTION READ ONLY');
try {
    $i = App\Models\Investigacao::findOrFail((int) getenv('INV_CANVAS_ID'));
    Illuminate\Support\Facades\Auth::setUser(App\Models\User::findOrFail($i->user_id));
    Illuminate\Support\Facades\URL::forceRootUrl('https://canvas.oficialdata.test');
    Illuminate\Support\Facades\View::share('errors', new Illuminate\Support\ViewErrorBag);
    $request = Illuminate\Http\Request::create('https://canvas.oficialdata.test/app/investigacao/'.$i->id);
    $request->setLaravelSession(app('session')->driver('array'));
    $app->instance('request', $request);
    $controller = app(App\Http\Controllers\Dashboard\InvestigacaoController::class);
    $html = $controller->show($request, $i->id)->render();
    $grafo = $controller->grafo($request, $i->id)->getData(true);
    config(['busca_bens.dossie_publico' => true]); // Só neste processo de leitura; nunca gera PDF.
    $htmlDossie = $controller->show($request, $i->id)->render();
    echo json_encode(['id' => $i->id, 'html' => $html, 'htmlDossie' => $htmlDossie, 'grafo' => $grafo], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
} finally {
    Illuminate\Support\Facades\DB::rollBack();
}
