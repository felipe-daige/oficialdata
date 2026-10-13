<?php

require '/var/www/html/vendor/autoload.php';
$app = require '/var/www/html/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (config('database.connections.pgsql.database') !== 'oficialdata_test') {
    throw new RuntimeException('Exige banco isolado');
}
// Peças reais do Blade para o módulo da trilha: contornos IBGE e molde do cartão de espera.
echo json_encode([
    'mapa' => view('autenticado.relatorios._mapa-ufs')->render(),
    'molde' => Illuminate\Support\Facades\Blade::render('<x-progresso-card-molde />'),
]);
