<?php

// Amplia somente a base sintética para exercer a fila paginada de 39 contatos.
require __DIR__.'/bootstrap.php';

$service = app(App\Services\Marketing\MarketingClientesService::class);
$filters = ['q' => '', 'dias' => 30, 'situacao' => 'todos', 'persona' => '', 'ordenar' => 'created_at'];
$missing = max(0, 39 - $service->lista($filters, 20, 1)->total());
for ($index = 1; $index <= $missing; $index++) {
    App\Models\User::firstOrCreate(['email' => 'fila-refino-'.$index.'@admin-e2e.example'], [
        'name' => 'Contato '.$index,
        'sobrenome' => 'Sintético',
        'empresa' => $index === 1 ? 'Empresa Sintética de Consultoria e Participações com Nome Extenso' : 'Empresa Sintética '.$index,
        'perfil' => 'cliente',
        'is_admin' => false,
        'password' => bin2hex(random_bytes(24)),
        'telefone' => '119'.str_pad((string) (8000000 + $index), 8, '0', STR_PAD_LEFT),
        'email_verified_at' => now(),
        'marketing_opt_in' => true,
        'terms_version' => config('legal.terms_version'),
        'privacy_version' => config('legal.privacy_version'),
    ]);
}
echo json_encode(['database' => config('database.connections.pgsql.database'), 'contacts' => $service->lista($filters, 20, 1)->total()]).PHP_EOL;
