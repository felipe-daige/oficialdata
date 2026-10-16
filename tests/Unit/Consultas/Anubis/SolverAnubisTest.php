<?php

use App\Services\Consultas\Anubis\AnubisFalhou;
use App\Services\Consultas\Anubis\DesafioAnubis;
use App\Services\Consultas\Anubis\SolverAnubis;
use Illuminate\Support\Facades\Process;

if (! function_exists('anubisNonceValido')) {
    function anubisNonceValido(string $random, int $dificuldade): int
    {
        for ($n = 0; ; $n++) {
            if (str_starts_with(hash('sha256', $random.$n), str_repeat('0', $dificuldade))) {
                return $n;
            }
        }
    }
}

beforeEach(function () {
    // Binário "existente": o teste de fluxo não depende do build.
    $this->binario = tempnam(sys_get_temp_dir(), 'anubis');
    chmod($this->binario, 0755);
    config()->set('consultas.providers.pje_consulta_api.anubis.binario', $this->binario);
    config()->set('consultas.providers.pje_consulta_api.anubis.threads', 2);
    config()->set('consultas.providers.pje_consulta_api.anubis.dificuldade_maxima', 8);
});

afterEach(fn () => @unlink($this->binario));

it('resolve pelo binário e confere a prova em PHP', function () {
    $d = new DesafioAnubis('id', str_repeat('cd', 64), 2, 'fast');
    $nonce = anubisNonceValido($d->randomData, 2);
    $hash = hash('sha256', $d->randomData.$nonce);
    Process::fake(['*' => Process::result(output: json_encode(['nonce' => $nonce, 'hash' => $hash, 'segundos' => 1.5]))]);

    $s = (new SolverAnubis)->resolver($d);

    expect($s->nonce)->toBe($nonce)->and($s->hash)->toBe($hash)->and($s->segundos)->toBe(1.5);
    Process::assertRan(fn ($p) => $p->command === ['nice', '-n', '19', $this->binario, $d->randomData, '2', '2']);
});

it('recusa prova que não confere', function () {
    $d = new DesafioAnubis('id', 'semente', 2, 'fast');
    Process::fake(['*' => Process::result(output: '{"nonce":1,"hash":"'.str_repeat('0', 64).'","segundos":1}')]);

    (new SolverAnubis)->resolver($d);
})->throws(AnubisFalhou::class, 'não confere');

it('recusa algoritmo não suportado sem rodar nada', function () {
    Process::fake();

    expect(fn () => (new SolverAnubis)->resolver(new DesafioAnubis('id', 'x', 4, 'argon2id')))
        ->toThrow(AnubisFalhou::class, 'não suportado');
    Process::assertNothingRan();
});

it('recusa dificuldade acima do teto sem rodar nada', function () {
    Process::fake();

    expect(fn () => (new SolverAnubis)->resolver(new DesafioAnubis('id', 'x', 9, 'fast')))
        ->toThrow(AnubisFalhou::class, 'acima do teto');
    Process::assertNothingRan();
});

it('avisa quando o binário não existe', function () {
    config()->set('consultas.providers.pje_consulta_api.anubis.binario', '/nao/existe/anubis-pow');

    (new SolverAnubis)->resolver(new DesafioAnubis('id', 'x', 2, 'fast'));
})->throws(AnubisFalhou::class, 'build.sh');

it('falha quando o binário sai com erro', function () {
    Process::fake(['*' => Process::result(output: '', errorOutput: 'argumentos invalidos', exitCode: 2)]);

    (new SolverAnubis)->resolver(new DesafioAnubis('id', 'x', 2, 'fast'));
})->throws(AnubisFalhou::class, 'argumentos invalidos');

it('resolve de verdade com o binário compilado', function () {
    $real = base_path('app/Services/Consultas/Anubis/bin/anubis-pow');
    if (! is_executable($real)) {
        $this->markTestSkipped('binário não compilado — rodar build.sh no host');
    }
    config()->set('consultas.providers.pje_consulta_api.anubis.binario', $real);
    $d = new DesafioAnubis('id', str_repeat('ef', 64), 4, 'fast');

    $s = (new SolverAnubis)->resolver($d);

    expect($d->aceita($s->nonce, $s->hash))->toBeTrue();
});
