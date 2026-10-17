<?php

require '/var/www/html/vendor/autoload.php';
$app = require '/var/www/html/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (config('database.connections.pgsql.database') !== 'oficialdata_test') {
    throw new RuntimeException('Exige banco isolado');
}
Illuminate\Support\Facades\Http::preventStrayRequests();
$user = new App\Models\User(['name' => 'Revisão', 'sobrenome' => 'Visual', 'cpf' => '52998224725', 'telefone' => '11987654321', 'is_admin' => true, 'dashboard_prefs' => ['tours' => ['consulta-alvos' => '2026-10-17', 'consulta-alvos:fontes' => '2026-10-17']]]);
$user->id = 999001;
$app['auth']->setUser($user);
Illuminate\Support\Facades\View::share('errors', new Illuminate\Support\ViewErrorBag);
$catalogo = app(App\Services\Advocacia\CatalogoFontesAvulsas::class);
$dadosAlvos = ['limiteRelacao' => 50, 'grupos' => [], 'empresaPropriaRef' => 'cliente:1', 'entradasBloqueadas' => ['telefone', 'placa'], 'buscaNome' => ['disponivel' => true, 'preco' => 1]];
$dadosFontes = [
    'gruposFontes' => $catalogo->grupos(), 'mostrarRoadmap' => false, 'totalRoadmap' => 0,
    'saldoReais' => 200, 'fluxoPorAlvo' => true, 'modoMonitoramento' => false,
    'totalParticipantes' => 0, 'participantesUfs' => [], 'participantesSituacoes' => [],
    'kits' => [['id' => 99001, 'slug' => 'kit-teste', 'nome' => 'Kit demonstrativo', 'descricao' => 'Seleção sintética para verificar as abas e a aplicação do kit.', 'fontes' => ['cadastro', 'cnd_federal'], 'preco_total' => 0, 'preco_bruto' => 1, 'desconto_percentual' => 0, 'sistema' => true]],
    'meusPlanos' => [['id' => 99002, 'nome' => 'Plano demonstrativo', 'fontes' => ['cadastro'], 'preco_total' => 0]],
    'prefill' => ['fontes' => [], 'alvo' => null, 'alvos' => [['tipo' => 'cliente', 'id' => 1, 'nome' => 'Agro Vale Comércio Ltda.', 'documento' => '00000000000191', 'tipoPessoa' => 'PJ', 'label' => 'Agro Vale Comércio Ltda.', 'uf' => 'DF'], ['tipo' => 'cliente', 'id' => 2, 'nome' => 'Aurora Serviços Ltda.', 'documento' => '11222333000181', 'tipoPessoa' => 'PJ', 'label' => 'Aurora Serviços Ltda.', 'uf' => 'SP']], 'imovel' => []],
];
$render = fn ($view, $data) => view($view, $data)->render();
$alvos = $render('autenticado.consulta.alvos', $dadosAlvos);
$fontes = $render('autenticado.consulta.fontes', $dadosFontes);
$monitoramento = $render('autenticado.consulta.fontes', array_replace($dadosFontes, ['fluxoPorAlvo' => false, 'modoMonitoramento' => true]));
$resumoPlano = $render('autenticado.partials.topbar-plano-conteudo', []);
$layout = $render('autenticado.layouts.app', ['initialView' => 'autenticado.consulta.alvos'] + $dadosAlvos);
echo json_encode(compact('alvos', 'fontes', 'monitoramento', 'layout', 'resumoPlano'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
