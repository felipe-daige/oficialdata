<?php

$app = require __DIR__.'/bootstrap.php';
if (getenv('ADMIN_E2E_RESET') !== '1') {
    throw new RuntimeException('Reset requer ADMIN_E2E_RESET=1 e conexão E2E validada.');
}
Illuminate\Support\Facades\Artisan::call('migrate:fresh');
echo Illuminate\Support\Facades\Artisan::output();
