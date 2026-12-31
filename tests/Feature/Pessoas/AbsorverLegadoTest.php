<?php

use App\Models\Cliente;
use App\Models\Participante;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

/** Tabela de cada gatilho `<tabela>_ligar_pessoa`, como o SQL do legado os instalou. */
function tabelasLigarPessoaTeste(): array
{
    return DB::table('pg_trigger')
        ->join('pg_class', 'pg_class.oid', '=', 'pg_trigger.tgrelid')
        ->where('tgname', 'like', '%\_ligar\_pessoa')
        ->orderBy('relname')
        ->pluck('relname')
        ->all();
}

/**
 * Roda $f como no banco de antes do deploy: sem o espelho de clientes e participantes e sem os
 * 14 `<tabela>_ligar_pessoa`. Os gatilhos de `pessoas` ficam.
 */
function semGatilhosDePessoa(callable $f): mixed
{
    $gatilhos = ['clientes' => 'clientes_pessoa_sync', 'participantes' => 'participantes_pessoa_sync'];
    foreach (tabelasLigarPessoaTeste() as $tabela) {
        $gatilhos[$tabela] = "{$tabela}_ligar_pessoa";
    }
    expect($gatilhos)->toHaveCount(16);

    foreach ($gatilhos as $tabela => $gatilho) {
        DB::statement("ALTER TABLE {$tabela} DISABLE TRIGGER {$gatilho}");
    }
    try {
        return $f();
    } finally {
        foreach ($gatilhos as $tabela => $gatilho) {
            DB::statement("ALTER TABLE {$tabela} ENABLE TRIGGER {$gatilho}");
        }
    }
}

function linhaAbsorverTeste(string $tabela, array $dados): int
{
    return DB::table($tabela)->insertGetId($dados + ['created_at' => now(), 'updated_at' => now()]);
}

function resultadoAbsorverTeste(int $conta, array $alvo): int
{
    $lote = linhaAbsorverTeste('consulta_lotes', ['user_id' => $conta, 'status' => 'concluido',
        'total_participantes' => 1, 'creditos_cobrados' => 0]);

    return linhaAbsorverTeste('consulta_resultados', $alvo + ['consulta_lote_id' => $lote,
        'resultado_dados' => '{}', 'status' => 'sucesso']);
}

/** Um cliente, um participante dele, um resultado de cada e um bem do participante, sem pessoa. */
function legadoSemPessoaTeste(): array
{
    return semGatilhosDePessoa(function () {
        $u = User::factory()->create();
        $cliente = Cliente::create(['user_id' => $u->id, 'tipo_pessoa' => 'PF', 'documento' => '52998224725', 'nome' => 'Marina']);
        $participante = Participante::create(['user_id' => $u->id, 'cliente_id' => $cliente->id,
            'documento' => '11222333000181', 'razao_social' => 'ACME']);
        resultadoAbsorverTeste($u->id, ['cliente_id' => $cliente->id]);
        resultadoAbsorverTeste($u->id, ['participante_id' => $participante->id]);
        linhaAbsorverTeste('bens_encontrados', ['user_id' => $u->id, 'participante_id' => $participante->id,
            'alvo_tipo' => 'participante', 'alvo_documento' => '11222333000181', 'tipo' => 'veiculo',
            'confianca' => 'confirmada', 'fonte' => 'teste']);

        return [$u, $cliente, $participante];
    });
}

/** Saída do comando, que sempre termina com código 0. */
function absorverLegadoTeste(array $opcoes = []): string
{
    expect(Artisan::call('pessoas:absorver-legado', $opcoes))->toBe(0);

    return Artisan::output();
}

/** As pessoas e o pessoa_id de cada linha dependente. */
function retratoPessoasTeste(): array
{
    $retrato = ['pessoas' => DB::table('pessoas')->orderBy('id')->get()->all()];
    foreach (tabelasLigarPessoaTeste() as $tabela) {
        $retrato[$tabela] = DB::table($tabela)->orderBy('pessoa_id')->pluck('pessoa_id')->all();
    }

    return $retrato;
}

it('preenche pessoas e pessoa_id do que existia antes dos gatilhos', function () {
    [$u, $cliente, $participante] = legadoSemPessoaTeste();
    expect(DB::table('pessoas')->count())->toBe(0)
        ->and(DB::table('consulta_resultados')->whereNotNull('pessoa_id')->count())->toBe(0);

    $this->artisan('pessoas:absorver-legado')
        ->expectsOutputToContain('consulta_resultados: ligadas 2, sem par 0')
        ->expectsOutputToContain('bens_encontrados: ligadas 1, sem par 0')
        ->expectsOutputToContain('pessoas: criadas 2')
        ->assertExitCode(0);

    $doCliente = DB::table('pessoas')->where(['user_id' => $u->id, 'documento' => '52998224725'])->first();
    $doParticipante = DB::table('pessoas')->where(['user_id' => $u->id, 'documento' => '11222333000181'])->first();
    expect($doCliente->cliente_id)->toBe($cliente->id)
        ->and($doParticipante->participante_id)->toBe($participante->id)
        ->and(DB::table('consulta_resultados')->whereNull('pessoa_id')->count())->toBe(0)
        ->and(DB::table('bens_encontrados')->whereNull('pessoa_id')->count())->toBe(0)
        ->and(DB::table('consulta_resultados')->where('cliente_id', $cliente->id)->value('pessoa_id'))->toBe($doCliente->id)
        ->and(DB::table('consulta_resultados')->where('participante_id', $participante->id)->value('pessoa_id'))->toBe($doParticipante->id)
        ->and(DB::table('bens_encontrados')->value('pessoa_id'))->toBe($doParticipante->id);
});

it('informa os cadastros que não viraram pessoa, antes das tabelas', function () {
    semGatilhosDePessoa(function () {
        $u = User::factory()->create();
        $cliente = Cliente::create(['user_id' => $u->id, 'tipo_pessoa' => 'PF', 'documento' => '52998224725', 'nome' => 'Marina']);
        Cliente::create(['user_id' => $u->id, 'tipo_pessoa' => 'PF', 'documento' => '123', 'nome' => 'Sem formato']);
        Participante::create(['user_id' => $u->id, 'cliente_id' => $cliente->id, 'documento' => '11222333000181', 'razao_social' => 'ACME']);
        Participante::create(['user_id' => $u->id, 'cliente_id' => $cliente->id, 'documento' => '4567', 'razao_social' => 'SEM FORMATO']);
        // Mesmo documento do cliente: fica na pessoa dele, então virou pessoa.
        Participante::create(['user_id' => $u->id, 'cliente_id' => $cliente->id, 'documento' => '529.982.247-25', 'razao_social' => 'MARINA']);
    });

    $saida = absorverLegadoTeste();

    expect($saida)->toContain("clientes: sem pessoa 1\nparticipantes: sem pessoa 1\n")
        ->and(strpos($saida, 'participantes: sem pessoa'))->toBeLessThan(strpos($saida, 'consulta_resultados: ligadas'))
        ->and($saida)->toContain('pessoas: criadas 2');
});

it('--dry-run mostra as contagens e não grava nada', function () {
    legadoSemPessoaTeste();
    $antes = retratoPessoasTeste();

    $saida = absorverLegadoTeste(['--dry-run' => true]);

    expect($saida)->toContain('consulta_resultados: ligadas 2, sem par 0')
        ->toContain('bens_encontrados: ligadas 1, sem par 0')
        ->toContain('pessoas: criadas 2')
        ->and(retratoPessoasTeste())->toEqual($antes)
        ->and(DB::table('pessoas')->count())->toBe(0);
});

it('segunda rodada não muda nada', function () {
    [$u] = legadoSemPessoaTeste();
    // Linha sem par, que a segunda rodada visita de novo.
    linhaAbsorverTeste('consulta_pendencias', ['user_id' => $u->id, 'fonte' => 'cnd_federal',
        'alvo_tipo' => 'cliente', 'alvo_id' => 999999]);
    absorverLegadoTeste();
    $antes = retratoPessoasTeste();

    $saida = absorverLegadoTeste();

    preg_match_all('/^(\w+): ligadas (\d+), sem par (\d+)$/m', $saida, $m);
    $ligadas = array_combine($m[1], $m[2]);
    expect(array_keys($ligadas))->toEqualCanonicalizing(tabelasLigarPessoaTeste())
        ->and(array_unique(array_values($ligadas)))->toBe(['0'])
        ->and($saida)->toContain('consulta_pendencias: ligadas 0, sem par 1')
        ->toContain("clientes: sem pessoa 0\nparticipantes: sem pessoa 0\n")
        ->toContain('pessoas: criadas 0')
        ->and(retratoPessoasTeste())->toEqual($antes);
});

it('rodada que caiu no meio termina na seguinte', function () {
    legadoSemPessoaTeste();
    absorverLegadoTeste();
    $completo = retratoPessoasTeste();
    // Como se a primeira rodada tivesse parado antes dos bens e do resultado do participante.
    DB::table('bens_encontrados')->update(['pessoa_id' => null]);
    DB::table('consulta_resultados')->whereNotNull('participante_id')->update(['pessoa_id' => null]);

    $saida = absorverLegadoTeste();

    expect($saida)->toContain('consulta_resultados: ligadas 1, sem par 0')
        ->toContain('bens_encontrados: ligadas 1, sem par 0')
        ->toContain('pessoas: criadas 0')
        ->and(retratoPessoasTeste())->toEqual($completo);
});

it('resultado sem cadastro liga à pessoa do documento só se ela existe', function () {
    $u = User::factory()->create();
    $outra = User::factory()->create();
    $pessoa = DB::table('pessoas')->insertGetId(['user_id' => $u->id, 'documento' => '52998224725']);
    $formatado = resultadoAbsorverTeste($u->id, ['alvo_tipo' => 'participante', 'alvo_documento' => '529.982.247-25']);
    $semPessoa = resultadoAbsorverTeste($u->id, ['alvo_tipo' => 'participante', 'alvo_documento' => '11222333000181']);
    $deOutraConta = resultadoAbsorverTeste($outra->id, ['alvo_tipo' => 'participante', 'alvo_documento' => '52998224725']);

    $saida = absorverLegadoTeste();

    $pessoaDe = fn (int $id) => DB::table('consulta_resultados')->where('id', $id)->value('pessoa_id');
    expect($pessoaDe($formatado))->toBe($pessoa)
        ->and($pessoaDe($semPessoa))->toBeNull()
        ->and($pessoaDe($deOutraConta))->toBeNull()
        ->and(DB::table('pessoas')->count())->toBe(1)
        ->and($saida)->toContain('consulta_resultados: ligadas 1, sem par 0')
        ->toContain('pessoas: criadas 0');
});

it('pendência de cliente apagado conta como sem par', function () {
    [$u, $apagada, $viva] = semGatilhosDePessoa(function () {
        $u = User::factory()->create();
        // O dono do participante nasce antes: o cliente apagado não pode ser ele (RESTRICT).
        $participante = Participante::create(['user_id' => $u->id, 'cliente_id' => donoTeste($u->id),
            'documento' => '11222333000181', 'razao_social' => 'ACME']);
        $cliente = Cliente::create(['user_id' => $u->id, 'tipo_pessoa' => 'PF', 'documento' => '52998224725', 'nome' => 'Marina']);
        $apagada = linhaAbsorverTeste('consulta_pendencias', ['user_id' => $u->id, 'fonte' => 'cnd_federal',
            'alvo_tipo' => 'cliente', 'alvo_id' => $cliente->id]);
        $viva = linhaAbsorverTeste('consulta_pendencias', ['user_id' => $u->id, 'fonte' => 'cnd_federal',
            'alvo_tipo' => 'participante', 'alvo_id' => $participante->id]);
        // Alvo que não é cadastro: fica fora da conta.
        linhaAbsorverTeste('consulta_pendencias', ['user_id' => $u->id, 'fonte' => 'cnd_federal',
            'alvo_tipo' => 'documento', 'alvo_id' => $cliente->id]);
        DB::table('clientes')->where('id', $cliente->id)->delete();

        return [$u, $apagada, $viva];
    });

    $saida = absorverLegadoTeste();

    expect($saida)->toContain('consulta_pendencias: ligadas 1, sem par 1')
        ->and(DB::table('consulta_pendencias')->where('id', $apagada)->value('pessoa_id'))->toBeNull()
        ->and(DB::table('consulta_pendencias')->where('id', $viva)->value('pessoa_id'))
        ->toBe(DB::table('pessoas')->where(['user_id' => $u->id, 'documento' => '11222333000181'])->value('id'));
});

it('linha de outra conta fica sem par e não aponta para a pessoa alheia', function () {
    [$dona, $processo] = semGatilhosDePessoa(function () {
        $dona = User::factory()->create();
        $outra = User::factory()->create();
        $participante = Participante::create(['user_id' => $dona->id, 'cliente_id' => donoTeste($dona->id),
            'documento' => '52998224725', 'razao_social' => 'MARINA COSTA']);
        $processo = linhaAbsorverTeste('processos', ['user_id' => $outra->id, 'participante_id' => $participante->id,
            'numero_cnj' => '00000000020268130000']);

        return [$dona, $processo];
    });

    $saida = absorverLegadoTeste();

    expect($saida)->toContain('processos: ligadas 0, sem par 1')
        ->and(DB::table('processos')->where('id', $processo)->value('pessoa_id'))->toBeNull()
        ->and(DB::table('pessoas')->where(['user_id' => $dona->id, 'documento' => '52998224725'])->exists())->toBeTrue();
});
