<?php

$app = require __DIR__.'/bootstrap.php';
app()->instance('request', Illuminate\Http\Request::create('/app/admin/usuarios', 'GET'));
$cases = [];
foreach (['contas' => fn () => app(App\Services\Admin\ConsoleContas::class)->lista([]), 'contexto' => fn () => app(App\Services\Admin\ConsoleContas::class)->conta(App\Models\Account::first()->id), 'operacao' => fn () => app(App\Services\Admin\ConsoleOperacao::class)->painel([])] as $name => $run) {
    DB::flushQueryLog();
    DB::enableQueryLog();
    $start = microtime(true);
    $run();
    $cases[$name] = ['queries' => count(DB::getQueryLog()), 'milliseconds' => round((microtime(true) - $start) * 1000, 2)];
    DB::disableQueryLog();
}
echo json_encode($cases, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL;
