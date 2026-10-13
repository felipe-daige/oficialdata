<?php

require '/var/www/html/vendor/autoload.php';
$app = require '/var/www/html/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (config('database.connections.pgsql.database') !== 'oficialdata_test') {
    throw new RuntimeException('Exige banco isolado');
}
config()->set('services.gemini.key', '');
$pedido = (new App\Models\RelatorioPedido)->forceFill([
    'id' => 99002, 'user_id' => 999001, 'documento' => '52998224725', 'tipo_pessoa' => 'PF', 'tipo' => 'bens',
    'ufs' => [], 'nome_informado' => 'Maria Teste Silva', 'finalidade' => 'Execução judicial da empresa',
    'created_at' => now(), 'dados_identificacao' => ['nome' => 'Maria Teste Silva'],
    'composicao' => ['socio_anexo' => ['empresa_nome' => 'Empresa de demonstração', 'empresa_documento' => '00000000000191', 'pedido_origem_id' => 99001]],
]);
$dados = app(App\Services\Relatorios\MontarRelatorioBens::class)->dados($pedido);
echo App\Support\Reports\ParecerPdf::render('reports.relatorio.bens', $dados);
