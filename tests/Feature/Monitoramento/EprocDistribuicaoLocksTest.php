<?php

use App\Models\EprocDistribuicao;
use App\Services\Consultas\Eproc\ColetorDistribuicaoEproc;
use Illuminate\Support\Facades\DB;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/*
 * O dia inteiro da lista é gravado numa transação só. `updateOrCreate` abre um SAVEPOINT por linha nova,
 * e cada subtransação segura um lock até o commit: com ~9 mil linhas novas (22/10/2026) a tabela de locks
 * do Postgres (64 × 100) estourava com "out of shared memory". Os locks não podem crescer com as linhas.
 */
it('gravar linhas novas não acumula um lock de subtransação por linha', function () {
    $linhas = array_map(fn (int $i) => [
        'numero_cnj' => sprintf('%07d1120268260100', $i), 'classe' => 'Procedimento Comum', 'assunto' => 'Teste',
        'localidade' => 'São Paulo', 'orgao' => '1ª Vara', 'distribuido_em' => '2026-10-22 10:00:00',
        'partes' => [['polo' => 'ativo', 'papel' => 'AUTOR', 'nome' => 'PARTE DE TESTE '.$i]],
    ], range(1, 60));
    $locks = fn () => (int) DB::selectOne("select count(*) n from pg_locks where pid = pg_backend_pid() and locktype = 'transactionid'")->n;

    DB::transaction(function () use ($linhas, $locks, &$antes, &$depois) {
        $antes = $locks();
        (new ReflectionMethod(ColetorDistribuicaoEproc::class, 'gravar'))
            ->invoke(app(ColetorDistribuicaoEproc::class), $linhas, now()->setDate(2026, 10, 22), 1, '');
        $depois = $locks();
    });

    expect(EprocDistribuicao::count())->toBe(60)
        ->and($depois - $antes)->toBeLessThan(5);
});

it('recoleta atualiza a linha e troca as partes, sem duplicar nem perder o created_at', function () {
    $linha = fn (string $orgao, string $nome) => [['numero_cnj' => '00000011120268260100', 'classe' => 'A', 'assunto' => 'B',
        'localidade' => 'C', 'orgao' => $orgao, 'distribuido_em' => '2026-10-22 10:00:00',
        'partes' => [['polo' => 'ativo', 'papel' => 'AUTOR', 'nome' => $nome]]]];
    $gravar = fn (array $l) => (new ReflectionMethod(ColetorDistribuicaoEproc::class, 'gravar'))
        ->invoke(app(ColetorDistribuicaoEproc::class), $l, now()->setDate(2026, 10, 22), 1, '');

    $gravar($linha('1ª Vara', 'NOME ANTIGO'));
    $criado = EprocDistribuicao::sole()->created_at;
    $this->travel(1)->days();
    $gravar($linha('2ª Vara', 'NOME NOVO'));

    $d = EprocDistribuicao::sole();
    expect($d->orgao)->toBe('2ª Vara')->and($d->partes->pluck('nome')->all())->toBe(['NOME NOVO'])
        ->and($d->created_at->equalTo($criado))->toBeTrue();
});
