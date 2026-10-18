<?php

$app = require __DIR__.'/bootstrap.php';
$result = [];
DB::beginTransaction();
try {
    foreach ([20, 80] as $total) {
        while (App\Models\User::where('email', 'like', 'scale-%@admin-e2e.example')->count() < $total) {
            $n = App\Models\User::where('email', 'like', 'scale-%@admin-e2e.example')->count();
            $user = App\Models\User::create(['name' => 'Escala '.$n, 'sobrenome' => 'Sintética', 'telefone' => '11999990000', 'email' => 'scale-'.$n.'@admin-e2e.example', 'password' => bin2hex(random_bytes(12))]);
            app(App\Services\Accounts\AccountService::class)->ensureForOwner($user);
        }
        app()->instance('request', Illuminate\Http\Request::create('/app/admin/usuarios?q=Escala', 'GET'));
        DB::flushQueryLog();
        DB::enableQueryLog();
        $start = microtime(true);
        $page = app(App\Services\Admin\ConsoleContas::class)->lista(['q' => 'Escala']);
        $result[] = ['fixture_accounts' => $total, 'rendered' => $page->count(), 'queries' => count(DB::getQueryLog()), 'milliseconds' => round((microtime(true) - $start) * 1000, 2)];
        DB::disableQueryLog();
    }
} finally {
    DB::rollBack();
}
if ($result[0]['queries'] !== $result[1]['queries']) {
    throw new RuntimeException('Consultas crescem com o acervo');
}
echo json_encode($result, JSON_PRETTY_PRINT).PHP_EOL;
