<?php

require '/var/www/html/vendor/autoload.php';
$app = require '/var/www/html/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (config('database.connections.pgsql.database') !== 'oficialdata_test') {
    throw new RuntimeException('Exige banco isolado');
}
$user = new App\Models\User(['name' => 'Teste SPA', 'is_admin' => true]);
$user->id = 999001;
$app['auth']->setUser($user);
Illuminate\Support\Facades\View::share('errors', new Illuminate\Support\ViewErrorBag);
$alvos = view('autenticado.consulta.alvos', ['limiteRelacao' => 50, 'grupos' => [], 'saldoReais' => 20, 'empresaPropriaRef' => 'cliente:1', 'entradasBloqueadas' => [], 'buscaNome' => ['disponivel' => true, 'preco' => 1]])->render();
$cobertura = array_fill_keys(App\Services\Relatorios\ComposicaoEssencial::UFS, ['PF' => [], 'PJ' => []]);
$dadosRelatorios = ['liberado' => true, 'completoLiberado' => true, 'bensLiberado' => true, 'inquilinoLiberado' => true, 'imovelLiberado' => true, 'inquilinoPrecos' => config('relatorios.inquilino.precos'), 'descoberta' => [], 'historico' => [], 'cobertura' => $cobertura, 'ufs' => array_keys($cobertura), 'precoBase' => 39, 'precoCompleto' => 69, 'precoUfExtra' => 9.9, 'finalidadeMin' => 10];
if (getenv('RELATORIOS_TESTAR_CARTORIOS') === '1') {
    $dadosRelatorios['bensPrecosUf'] = ['SP' => 22.62, 'DF' => 23];
}
$observacoesCobertura = (array) config('relatorios.observacoes_tj', []);
$dadosRelatorios['observacoesCobertura'] = $observacoesCobertura;
$relatorios = view('autenticado.relatorios.index', $dadosRelatorios)->render();
$relatoriosLayout = getenv('RELATORIOS_TESTAR_LAYOUT') === '1'
    ? view('autenticado.layouts.app', array_merge(['initialView' => 'autenticado.relatorios.index'], $dadosRelatorios))->render()
    : null;
$modelo = (new App\Models\RelatorioPedido)->forceFill([
    'id' => 99001, 'user_id' => $user->id, 'documento' => '00000000000191', 'tipo_pessoa' => 'PJ',
    'tipo' => 'essencial', 'ufs' => ['DF'], 'status' => 'fila', 'etapa' => 'identificacao',
    'nome_informado' => 'Empresa de demonstração', 'preco_cobrado' => 39, 'created_at' => now(),
]);
$pedido = app(App\Services\Relatorios\RelatorioPedidoService::class)->paraTela($modelo);
$modelo->status = 'pronto';
$modelo->semaforo = 'verde';
$modelo->arquivo_path = 'arquivos/999001/demonstracao.pdf';
$pronto = app(App\Services\Relatorios\RelatorioPedidoService::class)->paraTela($modelo);
if (getenv('RELATORIOS_TESTAR_SOCIOS') === '1') {
    $modelo->tipo = 'bens';
    $modelo->ufs = [];
    $empresaBens = app(App\Services\Relatorios\RelatorioPedidoService::class)->paraTela($modelo);
    $dadosRelatorios['historico'] = [$empresaBens];
    $dadosRelatorios['pedidoSelecionado'] = $empresaBens;
    $relatorios = view('autenticado.relatorios.index', $dadosRelatorios)->render();
    $relatoriosLayout = view('autenticado.layouts.app', array_merge(['initialView' => 'autenticado.relatorios.index'], $dadosRelatorios))->render();
}
$paginacao = new Illuminate\Pagination\LengthAwarePaginator([$pedido], 31, 20, 1, ['path' => '/app/relatorios/historico']);
$historico = view('autenticado.relatorios.historico', ['historico' => [$pedido, $pronto], 'paginacao' => $paginacao, 'filtros' => [], 'tipos' => App\Models\RelatorioPedido::TIPOS])->render();
$orcamento = ['success' => true, 'tipo_pessoa' => 'PJ', 'ufs' => ['DF'], 'identificacao' => ['nome' => 'Empresa de demonstração'], 'preco' => ['ufs' => 1], 'preco_label' => 'R$ 39,00'];
echo json_encode(compact('alvos', 'relatorios', 'relatoriosLayout', 'historico', 'pedido', 'pronto', 'orcamento', 'observacoesCobertura') + ['empresaBens' => $empresaBens ?? null]);
