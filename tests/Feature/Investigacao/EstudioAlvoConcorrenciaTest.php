<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;

uses(RefreshDatabase::class);

it('serializa dois envios simultâneos e só permite desfazer ao criador', function (string $caminho) {
    // Uma conexão fora da transação do RefreshDatabase torna só este usuário visível aos dois PHPs.
    $banco = DB::scalar('select current_database()');
    expect($banco)->toMatch('/^oficialdata_test(?:_\w+)?$/');
    config(['database.connections.disputa' => config('database.connections.pgsql')]);
    $controle = DB::connection('disputa');
    $admin = User::factory()->connection('disputa')->create(['is_admin' => true]);
    $chave = "estudio:$admin->id:pessoa:52998224725";
    $enviar = <<<'PHP'
        require 'vendor/autoload.php';
        $app = require 'bootstrap/app.php';
        $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        if (! $app->environment('testing') || DB::scalar('select current_database()') !== $argv[1]) {
            throw new RuntimeException('Banco fora do ambiente de teste.');
        }
        Http::preventStrayRequests();
        Auth::setUser(App\Models\User::findOrFail($argv[2]));
        $dados = $argv[3] === 'lote' ? ['texto' => '52998224725'] : ['valor' => '52998224725'];
        $url = '/app/investigacao/estudio/alvos'.($argv[3] === 'lote' ? '/lote' : '');
        $request = Illuminate\Http\Request::create($url, 'POST', $dados, [], [], ['HTTP_ACCEPT' => 'application/json']);
        $kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
        fwrite(STDERR, "pronto\n");
        if (fgets(STDIN) !== "enviar\n") {
            throw new RuntimeException('Largada da disputa não recebida.');
        }
        $resposta = $kernel->handle($request);
        Http::assertNothingSent();
        if (! $resposta->isSuccessful()) {
            throw new RuntimeException('Falha no cadastro HTTP '.$resposta->getStatusCode());
        }
        echo $resposta->getContent();
        PHP;
    $processos = [];
    $largadas = [];
    try {
        // Segurar a mesma trava até o PostgreSQL confirmar que AMBOS já chegaram a ela.
        $controle->select('select pg_advisory_lock(hashtext(?))', [$chave]);
        try {
            foreach ([1, 2] as $_) {
                $processo = new Process([PHP_BINARY, '-r', $enviar, $banco, (string) $admin->id, $caminho], base_path(), [
                    'APP_ENV' => 'testing', 'DB_CONNECTION' => 'pgsql', 'DB_DATABASE' => $banco,
                    'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array', 'QUEUE_CONNECTION' => 'sync', 'MAIL_MAILER' => 'array',
                ]);
                $entrada = new InputStream;
                $processo->setInput($entrada);
                $processo->start();
                $processos[] = $processo;
                $largadas[] = $entrada;
            }

            // Cada PHP conclui o bootstrap antes de autorizar o início dos dois pedidos.
            foreach ($processos as $processo) {
                while (! str_contains($processo->getErrorOutput(), "pronto\n")) {
                    $processo->checkTimeout();
                    if (! $processo->isRunning()) {
                        throw new RuntimeException('O PHP terminou antes da largada. '.$processo->getErrorOutput());
                    }
                    usleep(25000);
                }
            }
            foreach ($largadas as $entrada) {
                $entrada->write("enviar\n");
                $entrada->close();
            }

            do {
                $esperando = $controle->scalar("select count(*) from pg_locks minha
                    join pg_locks outra using (locktype, database, classid, objid, objsubid)
                    where minha.pid = pg_backend_pid() and minha.locktype = 'advisory'
                    and minha.granted and not outra.granted");
                if ($esperando === 2) {
                    break;
                }
                foreach ($processos as $processo) {
                    $processo->checkTimeout();
                    if (! $processo->isRunning()) {
                        throw new RuntimeException('O pedido terminou antes de disputar a trava. '.$processo->getErrorOutput());
                    }
                }
                usleep(25000);
            } while (true);
        } finally {
            $controle->select('select pg_advisory_unlock(hashtext(?))', [$chave]);
        }

        $fichas = [];
        foreach ($processos as $processo) {
            $codigo = $processo->wait();
            expect($codigo)->toBe(0, $processo->getErrorOutput());
            $resposta = json_decode($processo->getOutput(), true, flags: JSON_THROW_ON_ERROR);
            $fichas[] = $caminho === 'lote' ? ($resposta['novos'][0] ?? $resposta['existentes'][0]) : $resposta;
        }

        expect($esperando)->toBe(2)
            ->and($fichas[0]['id'])->toBe($fichas[1]['id'])
            ->and(array_filter(array_column($fichas, 'criada')))->toHaveCount(1)
            ->and(array_column($fichas, 'desfazer'))->toHaveCount(1)
            ->and($controle->table('pessoas')->where('user_id', $admin->id)->count())->toBe(1)
            ->and($controle->table('pessoa_origens')->where('user_id', $admin->id)->count())->toBe(1);
        foreach ($fichas as $ficha) {
            expect(isset($ficha['desfazer']))->toBe($ficha['criada']);
        }
    } finally {
        foreach ($processos as $processo) {
            $processo->stop();
        }
        $admin->delete();
        DB::purge('disputa');
    }
})->with(['avulso', 'lote']);
