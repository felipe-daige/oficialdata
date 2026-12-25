<?php

// Exclusivo do runner de teste. Nunca é carregado pela aplicação publicada.
require dirname(__DIR__, 3).'/vendor/autoload.php';
$app = require dirname(__DIR__, 3).'/bootstrap/app.php';
$app->loadEnvironmentFrom('.env.admin-e2e-inexistente');
$app->useStoragePath('/tmp/admin-redesign-storage');
foreach (['framework/sessions', 'framework/views', 'framework/cache/data', 'logs', 'app/private', 'app/public'] as $dir) {
    @mkdir($app->storagePath($dir), 0700, true);
}
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (! $app->environment('testing') || getenv('ADMIN_E2E') !== '1'
    || config('database.default') !== 'pgsql' || config('database.connections.pgsql.url') !== null
    || config('database.connections.pgsql.host') !== 'admin-db'
    || config('database.connections.pgsql.database') !== 'oficialdata_test_admin_e2e') {
    throw new RuntimeException('Ambiente E2E recusado: conexão não isolada.');
}
$resolved = Illuminate\Support\Facades\DB::selectOne('select current_database() as name')->name;
if ($resolved !== 'oficialdata_test_admin_e2e') {
    throw new RuntimeException('Banco resolvido recusado.');
}
config(['database.connections.rfb' => config('database.connections.pgsql'), 'mail.default' => 'array']);
config(['services.evolution.base_url' => 'http://e2e.invalid', 'services.evolution.instance' => 'admin-e2e', 'services.evolution.api_key' => 'synthetic']);
Illuminate\Support\Facades\Http::preventStrayRequests();
Illuminate\Support\Facades\Http::fake([
    'https://api.asaas.com/v3/invoices*' => Illuminate\Support\Facades\Http::response(['data' => [], 'hasMore' => false]),
    'http://e2e.invalid/message/sendText/*' => function ($request) {
        if (str_contains((string) $request['text'], '[FALHAR]')) {
            return Illuminate\Support\Facades\Http::response(['error' => 'Falha sintética de envio'], 500);
        }

        return Illuminate\Support\Facades\Http::response(['key' => ['id' => 'E2E-'.bin2hex(random_bytes(6)), 'remoteJid' => $request['number'].'@s.whatsapp.net']], 200);
    },
    'http://e2e.invalid/instance/connectionState/*' => Illuminate\Support\Facades\Http::response(['instance' => ['state' => 'open']], 200),
    'http://e2e.invalid/message/sendMedia/*' => fn ($request) => Illuminate\Support\Facades\Http::response(['key' => ['id' => 'E2E-MEDIA-'.bin2hex(random_bytes(6))], 'message' => ['documentMessage' => ['fileName' => $request['fileName'], 'mimetype' => $request['mimetype'] ?? 'application/pdf', 'fileLength' => strlen(base64_decode($request['media']))]]], 200),
]);
Illuminate\Support\Facades\Mail::fake();
Illuminate\Support\Facades\Notification::fake();

// Jobs ficam no banco isolado. Nenhum worker externo está conectado à rede interna.
return $app;
