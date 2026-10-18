<?php

require '/var/www/html/vendor/autoload.php';
$app = require '/var/www/html/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (config('database.connections.pgsql.database') !== 'oficialdata_test') {
    throw new RuntimeException('Exige banco isolado');
}
Illuminate\Support\Facades\Http::preventStrayRequests();
$user = new App\Models\User(['name' => 'Demonstração', 'is_admin' => true]);
$user->id = 999001;
$app['auth']->setUser($user);
Illuminate\Support\Facades\View::share('errors', new Illuminate\Support\ViewErrorBag);
$catalogo = app(App\Services\Advocacia\CatalogoFontesAvulsas::class);
$fontes = view('autenticado.consulta.fontes', [
    'gruposFontes' => $catalogo->grupos(), 'kits' => [], 'meusPlanos' => [], 'mostrarRoadmap' => false,
    'totalRoadmap' => 0, 'saldoReais' => 20, 'fluxoPorAlvo' => true, 'modoMonitoramento' => false,
    'totalParticipantes' => 0, 'participantesUfs' => [], 'participantesSituacoes' => [],
    'prefill' => ['fontes' => [], 'alvo' => null, 'alvos' => [['tipo' => 'cliente', 'id' => 1, 'nome' => 'Empresa de demonstração', 'documento' => '00000000000191', 'tipoPessoa' => 'PJ', 'label' => 'Empresa de demonstração']], 'imovel' => []],
])->render();
$alvos = view('autenticado.consulta.alvos', ['limiteRelacao' => 50, 'grupos' => [], 'saldoReais' => 20, 'empresaPropriaRef' => 'cliente:1', 'entradasBloqueadas' => [], 'buscaNome' => ['disponivel' => false, 'preco' => 1]])->render();
$paineis = [];
foreach (['municipal', 'trf', 'ceat', 'onr', 'previa', 'obito'] as $painel) {
    $paineis[$painel] = app(App\Http\Controllers\Dashboard\ConsultaCoberturaController::class)($painel)->getContent();
}
echo json_encode(compact('fontes', 'alvos', 'paineis'));
