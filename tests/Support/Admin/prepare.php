<?php

$app = require __DIR__.'/bootstrap.php';
echo json_encode(['environment' => $app->environment(), 'database' => Illuminate\Support\Facades\DB::selectOne('select current_database() as name')->name, 'host' => config('database.connections.pgsql.host')], JSON_UNESCAPED_SLASHES).PHP_EOL;
Illuminate\Support\Facades\Artisan::call('migrate', ['--force' => true]);
echo Illuminate\Support\Facades\Artisan::output();
Illuminate\Support\Facades\Artisan::call('migrate', ['--database' => 'rfb', '--path' => 'database/migrations-rfb', '--force' => true]);
foreach (array_keys(App\Services\BasesLocais\PainelBasesLocais::BASES) as $base) {
    Illuminate\Support\Facades\Cache::put('bases-locais:origem:'.$base, $base === 'pgfn' ? '2026_trimestre_03' : '2026-09', 3600);
}
require __DIR__.'/fixtures.php';
