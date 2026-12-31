<?php

use App\Models\User;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

// Atende somente os cliques de cadastro e Desfazer do Playwright, sem abrir uma porta HTTP.
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
if (! $app->environment('testing') || ! preg_match('/^oficialdata_test_wt_[a-z0-9_]+$/D', DB::connection()->getDatabaseName())) {
    throw new RuntimeException('Exige o banco de teste da worktree.');
}

Http::preventStrayRequests();
DB::beginTransaction();
try {
    $admin = User::factory()->create(['is_admin' => true]);
    DB::table('investigacoes')->insert([
        'id' => 48, 'nome' => 'Cobrança Atlas', 'user_id' => $admin->id,
        'alvo_tipo' => 'documento', 'alvo_documento' => '52998224725', 'finalidade_lgpd' => 'Cobrança de Dívida',
    ]);

    echo "pronto\n";
    while (($linha = fgets(STDIN)) !== false) {
        [$metodo, $caminho, $dados] = json_decode($linha, true, flags: JSON_THROW_ON_ERROR);
        $permitido = match ($metodo) {
            'GET' => $caminho === '/alvos/guardados?caso_id=48',
            'POST' => $caminho === '/caso/48' || ($caminho === '/alvos' && $dados['valor'] === '31800455666')
                || ($caminho === '/alvos/guardados' && $dados['tipo'] === 'placa' && $dados['caso_id'] === 48),
            'PUT' => $caminho === '/caso/48',
            'DELETE' => preg_match('#^/alvos/(?:guardados/)?[0-9]+$#D', $caminho),
            default => false,
        };
        if (! $permitido) {
            throw new RuntimeException("Requisição inesperada $metodo $caminho");
        }
        $request = Request::create('/app/investigacao/estudio'.$caminho, $metodo, server: [
            'HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json',
        ], content: json_encode($dados, JSON_THROW_ON_ERROR));
        $app->instance('request', $request);
        auth()->setUser($admin);
        $resposta = $kernel->handle($request);
        echo json_encode(['status' => $resposta->getStatusCode(), 'body' => $resposta->getContent()], JSON_THROW_ON_ERROR)."\n";
        $kernel->terminate($request, $resposta);
    }
} finally {
    DB::rollBack();
}
