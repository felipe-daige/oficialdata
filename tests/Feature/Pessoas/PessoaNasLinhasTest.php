<?php

use App\Models\Cliente;
use App\Models\Participante;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

/** Participante da conta com CPF, e a pessoa que os gatilhos do cadastro criaram para ele. */
function participanteComPessoaTeste(int $conta, string $documento = '52998224725'): array
{
    $participante = Participante::create(['user_id' => $conta, 'cliente_id' => donoTeste($conta),
        'documento' => $documento, 'tipo_documento' => 'PF', 'razao_social' => 'MARINA COSTA']);

    return [$participante, DB::table('pessoas')->where(['user_id' => $conta, 'documento' => $documento])->value('id')];
}

function linhaComDatasTeste(string $tabela, array $dados): int
{
    return DB::table($tabela)->insertGetId($dados + ['created_at' => now(), 'updated_at' => now()]);
}

function loteDaLinhaTeste(int $conta): int
{
    return linhaComDatasTeste('consulta_lotes', ['user_id' => $conta, 'status' => 'concluido',
        'total_participantes' => 1, 'creditos_cobrados' => 0]);
}

function resultadoDaLinhaTeste(int $conta, int $participante): int
{
    return linhaComDatasTeste('consulta_resultados', ['consulta_lote_id' => loteDaLinhaTeste($conta),
        'participante_id' => $participante, 'resultado_dados' => '{}', 'status' => 'sucesso']);
}

function certidaoDaLinhaTeste(int $conta, int $participante): int
{
    return linhaComDatasTeste('certidoes', ['user_id' => $conta, 'participante_id' => $participante,
        'alvo_tipo' => 'participante', 'alvo_documento' => '52998224725', 'tipo' => 'cnd_federal', 'status' => 'NEGATIVA']);
}

function pessoaDaLinhaTeste(string $tabela, int $id): ?int
{
    return DB::table($tabela)->where('id', $id)->value('pessoa_id');
}

it('resultado de consulta do participante leva a pessoa dele', function () {
    $u = User::factory()->create();
    [$part, $pessoa] = participanteComPessoaTeste($u->id);
    $id = resultadoDaLinhaTeste($u->id, $part->id);

    expect($pessoa)->not->toBeNull()
        ->and(pessoaDaLinhaTeste('consulta_resultados', $id))->toBe($pessoa);
});

it('consolidação participante → cliente mantém o pessoa_id do resultado e da certidão', function () {
    $u = User::factory()->create();
    [$part, $pessoa] = participanteComPessoaTeste($u->id);
    $resultado = resultadoDaLinhaTeste($u->id, $part->id);
    $certidao = certidaoDaLinhaTeste($u->id, $part->id);

    $cliente = Cliente::create(['user_id' => $u->id, 'tipo_pessoa' => 'PF', 'documento' => '52998224725', 'nome' => 'Marina']);

    expect(Participante::whereKey($part->id)->exists())->toBeFalse()
        ->and(DB::table('consulta_resultados')->where('id', $resultado)->value('cliente_id'))->toBe($cliente->id)
        ->and(DB::table('certidoes')->where('id', $certidao)->value('cliente_id'))->toBe($cliente->id)
        ->and(pessoaDaLinhaTeste('consulta_resultados', $resultado))->toBe($pessoa)
        ->and(pessoaDaLinhaTeste('certidoes', $certidao))->toBe($pessoa);
});

it('pendência e pedido de relatório com alvo cliente levam a pessoa', function () {
    $u = User::factory()->create();
    $cliente = Cliente::create(['user_id' => $u->id, 'tipo_pessoa' => 'PF', 'documento' => '52998224725', 'nome' => 'Marina']);
    $pessoa = DB::table('pessoas')->where(['user_id' => $u->id, 'documento' => '52998224725'])->value('id');

    $pendencia = linhaComDatasTeste('consulta_pendencias', ['user_id' => $u->id, 'fonte' => 'cnd_federal',
        'alvo_tipo' => 'cliente', 'alvo_id' => $cliente->id]);
    $pedido = linhaComDatasTeste('relatorio_pedidos', ['user_id' => $u->id, 'documento' => '52998224725',
        'tipo_pessoa' => 'PF', 'finalidade' => 'Due diligence']);
    expect(pessoaDaLinhaTeste('relatorio_pedidos', $pedido))->toBeNull();
    // O alvo chega depois da abertura do pedido.
    DB::table('relatorio_pedidos')->where('id', $pedido)->update(['alvo_tipo' => 'cliente', 'alvo_id' => $cliente->id]);

    expect($pessoa)->not->toBeNull()
        ->and(pessoaDaLinhaTeste('consulta_pendencias', $pendencia))->toBe($pessoa)
        ->and(pessoaDaLinhaTeste('relatorio_pedidos', $pedido))->toBe($pessoa);
});

it('processo de outra conta grava com pessoa_id nulo', function () {
    $dona = User::factory()->create();
    $outra = User::factory()->create();
    [$part] = participanteComPessoaTeste($dona->id);

    $id = linhaComDatasTeste('processos', ['user_id' => $outra->id, 'participante_id' => $part->id,
        'numero_cnj' => '00000000020268130000']);

    expect(DB::table('processos')->where('id', $id)->value('participante_id'))->toBe($part->id)
        ->and(pessoaDaLinhaTeste('processos', $id))->toBeNull();
});

it('pessoa_id gravado direto fica quando não há cliente nem participante', function () {
    $u = User::factory()->create();
    $pessoa = DB::table('pessoas')->insertGetId(['user_id' => $u->id, 'documento' => '52998224725']);

    $id = linhaComDatasTeste('processos', ['user_id' => $u->id, 'pessoa_id' => $pessoa, 'numero_cnj' => '00000000020268130000']);
    DB::table('processos')->where('id', $id)->update(['cliente_id' => null, 'participante_id' => null]);

    expect(pessoaDaLinhaTeste('processos', $id))->toBe($pessoa);
});

it('mover processo de conta não falha e solta a pessoa da conta antiga', function () {
    $dona = User::factory()->create();
    $outra = User::factory()->create();
    [$part, $pessoa] = participanteComPessoaTeste($dona->id);
    $ligado = linhaComDatasTeste('processos', ['user_id' => $dona->id, 'participante_id' => $part->id,
        'numero_cnj' => '00000000020268130000']);
    // Linha ligada só pelo pessoa_id, sem cliente nem participante.
    $direto = linhaComDatasTeste('processos', ['user_id' => $dona->id, 'pessoa_id' => $pessoa,
        'numero_cnj' => '00000010220268130000']);
    expect(pessoaDaLinhaTeste('processos', $ligado))->toBe($pessoa);

    DB::table('processos')->whereIn('id', [$ligado, $direto])->update(['user_id' => $outra->id]);

    expect(DB::table('processos')->where('user_id', $outra->id)->count())->toBe(2)
        ->and(pessoaDaLinhaTeste('processos', $ligado))->toBeNull()
        ->and(pessoaDaLinhaTeste('processos', $direto))->toBeNull();
});

it('json com \u0000 na linha não impede a gravação', function () {
    $u = User::factory()->create();
    [$part, $pessoa] = participanteComPessoaTeste($u->id);
    $json = '{"a":"x\u0000y"}';

    $consulta = linhaComDatasTeste('monitoramento_consultas', ['user_id' => $u->id, 'participante_id' => $part->id,
        'tipo' => 'avulso', 'status' => 'sucesso', 'resultado' => $json]);
    $pedido = linhaComDatasTeste('certidao_pedidos', ['user_id' => $u->id, 'participante_id' => $part->id,
        'alvo_tipo' => 'participante', 'alvo_documento' => '52998224725', 'tipo' => 'cnd_federal',
        'alvo_contexto' => $json]);

    expect(pessoaDaLinhaTeste('monitoramento_consultas', $consulta))->toBe($pessoa)
        ->and(pessoaDaLinhaTeste('certidao_pedidos', $pedido))->toBe($pessoa);
});

it('linha dependente lê a pessoa sem regravar a ficha', function () {
    $u = User::factory()->create();
    [$part, $pessoa] = participanteComPessoaTeste($u->id);
    $versao = fn () => DB::selectOne('select ctid::text as c from pessoas where id = ?', [$pessoa])->c;
    $antes = $versao();

    DB::table('consulta_lote_participantes')->insert(['consulta_lote_id' => loteDaLinhaTeste($u->id), 'participante_id' => $part->id]);
    resultadoDaLinhaTeste($u->id, $part->id);
    certidaoDaLinhaTeste($u->id, $part->id);

    expect($versao())->toBe($antes)
        ->and(DB::table('consulta_lote_participantes')->where('participante_id', $part->id)->value('pessoa_id'))->toBe($pessoa);
});

it('cliente de outra conta não impede a pessoa do participante', function () {
    $u = User::factory()->create();
    $outra = User::factory()->create();
    $alheio = Cliente::create(['user_id' => $outra->id, 'tipo_pessoa' => 'PJ', 'documento' => '11222333000181', 'razao_social' => 'Alheio']);
    [$part, $pessoa] = participanteComPessoaTeste($u->id);

    $id = linhaComDatasTeste('processos', ['user_id' => $u->id, 'cliente_id' => $alheio->id,
        'participante_id' => $part->id, 'numero_cnj' => '00000000020268130000']);

    expect(pessoaDaLinhaTeste('processos', $id))->toBe($pessoa);
});

it('linha com cliente e participante de documentos diferentes fica na pessoa do participante', function () {
    $u = User::factory()->create();
    $cliente = Cliente::create(['user_id' => $u->id, 'tipo_pessoa' => 'PJ', 'documento' => '11222333000181', 'razao_social' => 'Contratante']);
    $part = Participante::create(['user_id' => $u->id, 'cliente_id' => $cliente->id,
        'documento' => '52998224725', 'tipo_documento' => 'PF', 'razao_social' => 'MARINA COSTA']);
    $pessoa = DB::table('pessoas')->where(['user_id' => $u->id, 'documento' => '52998224725'])->value('id');
    $ambos = ['user_id' => $u->id, 'cliente_id' => $cliente->id, 'participante_id' => $part->id];

    $alerta = linhaComDatasTeste('alertas', $ambos + ['tipo' => 'certidao', 'categoria' => 'certidao',
        'severidade' => 'alta', 'titulo' => 'Certidão', 'descricao' => 'Vencendo', 'hash' => 'h1']);
    $processo = linhaComDatasTeste('processos', $ambos + ['numero_cnj' => '00000000020268130000']);

    expect($pessoa)->not->toBeNull()
        ->and(pessoaDaLinhaTeste('alertas', $alerta))->toBe($pessoa)
        ->and(pessoaDaLinhaTeste('processos', $processo))->toBe($pessoa);
});

it('linha com cliente e participante do mesmo documento fica na pessoa única', function () {
    $u = User::factory()->create();
    $cliente = Cliente::create(['user_id' => $u->id, 'tipo_pessoa' => 'PF', 'documento' => '52998224725', 'nome' => 'Marina']);
    // Par anterior à identidade exclusiva: hoje o gatilho recusa criar o participante. A
    // transação do teste desfaz o desligamento.
    DB::statement('ALTER TABLE participantes DISABLE TRIGGER participantes_identidade_exclusiva_guard');
    $part = Participante::create(['user_id' => $u->id, 'cliente_id' => $cliente->id,
        'documento' => '52998224725', 'tipo_documento' => 'PF', 'razao_social' => 'MARINA COSTA']);

    $id = linhaComDatasTeste('processos', ['user_id' => $u->id, 'cliente_id' => $cliente->id,
        'participante_id' => $part->id, 'numero_cnj' => '00000000020268130000']);

    $pessoas = DB::table('pessoas')->where(['user_id' => $u->id, 'documento' => '52998224725'])->pluck('id');
    expect($pessoas)->toHaveCount(1)
        ->and(pessoaDaLinhaTeste('processos', $id))->toBe($pessoas[0]);
});

it('re-apontar para cadastro com documento inválido solta a pessoa antiga', function () {
    $u = User::factory()->create();
    [$part, $pessoa] = participanteComPessoaTeste($u->id);
    $invalido = Participante::create(['user_id' => $u->id, 'cliente_id' => donoTeste($u->id),
        'documento' => '456', 'razao_social' => 'Sem documento']);
    $id = linhaComDatasTeste('processos', ['user_id' => $u->id, 'participante_id' => $part->id,
        'numero_cnj' => '00000000020268130000']);
    expect(pessoaDaLinhaTeste('processos', $id))->toBe($pessoa);

    DB::table('processos')->where('id', $id)->update(['participante_id' => $invalido->id]);

    expect(pessoaDaLinhaTeste('processos', $id))->toBeNull();
});

it('desligar o alvo de um cadastro que existe solta a pessoa', function () {
    $u = User::factory()->create();
    [$part] = participanteComPessoaTeste($u->id);
    $id = linhaComDatasTeste('processos', ['user_id' => $u->id, 'participante_id' => $part->id,
        'numero_cnj' => '00000000020268130000']);

    DB::table('processos')->where('id', $id)->update(['participante_id' => null]);

    expect(pessoaDaLinhaTeste('processos', $id))->toBeNull();
});

/** Alerta e processo com o cliente contratante e um participante dele, de documentos diferentes. */
function linhasComOsDoisTeste(int $conta): array
{
    $cliente = Cliente::create(['user_id' => $conta, 'tipo_pessoa' => 'PJ', 'documento' => '11222333000181', 'razao_social' => 'Contratante']);
    [$part, $pessoa] = participanteComPessoaTeste($conta);
    $ambos = ['user_id' => $conta, 'cliente_id' => $cliente->id, 'participante_id' => $part->id];
    $linhas = [
        'alertas' => linhaComDatasTeste('alertas', $ambos + ['tipo' => 'certidao', 'categoria' => 'certidao',
            'severidade' => 'alta', 'titulo' => 'Certidão', 'descricao' => 'Vencendo', 'hash' => 'h1']),
        'processos' => linhaComDatasTeste('processos', $ambos + ['numero_cnj' => '00000000020268130000']),
    ];
    $pessoaCliente = DB::table('pessoas')->where(['user_id' => $conta, 'documento' => '11222333000181'])->value('id');

    return [$cliente, $part, $pessoa, $pessoaCliente, $linhas];
}

it('apagar o participante de uma linha com cliente e participante mantém a linha na pessoa do participante', function () {
    $u = User::factory()->create();
    [$cliente, $part, $pessoa, , $linhas] = linhasComOsDoisTeste($u->id);

    $part->delete();

    foreach ($linhas as $tabela => $id) {
        expect(DB::table($tabela)->where('id', $id)->value('participante_id'))->toBeNull()
            ->and(DB::table($tabela)->where('id', $id)->value('cliente_id'))->toBe($cliente->id)
            ->and(pessoaDaLinhaTeste($tabela, $id))->toBe($pessoa);
    }
});

it('desligar um participante que existe de uma linha com cliente passa a linha à pessoa do cliente', function () {
    $u = User::factory()->create();
    [, , $pessoa, $pessoaCliente, $linhas] = linhasComOsDoisTeste($u->id);

    DB::table('processos')->where('id', $linhas['processos'])->update(['participante_id' => null]);

    expect($pessoaCliente)->not->toBeNull()->not->toBe($pessoa)
        ->and(pessoaDaLinhaTeste('processos', $linhas['processos']))->toBe($pessoaCliente);
});

it('regravar o mesmo cliente não muda a pessoa da linha', function () {
    $u = User::factory()->create();
    [$cliente, $part, $pessoa, , $linhas] = linhasComOsDoisTeste($u->id);
    $part->delete();

    foreach ($linhas as $tabela => $id) {
        DB::table($tabela)->where('id', $id)->update(['cliente_id' => DB::raw('cliente_id')]);

        expect(DB::table($tabela)->where('id', $id)->value('cliente_id'))->toBe($cliente->id)
            ->and(pessoaDaLinhaTeste($tabela, $id))->toBe($pessoa);
    }
});

it('linha sem pessoa ganha a pessoa ao regravar o alvo', function () {
    $u = User::factory()->create();
    [, , $pessoa, , $linhas] = linhasComOsDoisTeste($u->id);
    $linha = DB::table('processos')->where('id', $linhas['processos']);
    // Só o pessoa_id não dispara o gatilho: a linha fica sem pessoa, como o dado antigo.
    $linha->update(['pessoa_id' => null]);
    expect(pessoaDaLinhaTeste('processos', $linhas['processos']))->toBeNull();

    $linha->update(['cliente_id' => DB::raw('cliente_id')]);

    expect(pessoaDaLinhaTeste('processos', $linhas['processos']))->toBe($pessoa);
});

it('linha que muda para a conta do seu cadastro fica com a pessoa dessa conta', function () {
    $a = User::factory()->create();
    $b = User::factory()->create();
    $cliente = Cliente::create(['user_id' => $a->id, 'tipo_pessoa' => 'PF', 'documento' => '52998224725', 'nome' => 'Marina Costa']);
    $processo = linhaComDatasTeste('processos', ['user_id' => $a->id, 'cliente_id' => $cliente->id,
        'numero_cnj' => '00000010120268130000']);
    expect(pessoaDaLinhaTeste('processos', $processo))->not->toBeNull();

    $cliente->update(['user_id' => $b->id]);
    DB::table('processos')->where('id', $processo)->update(['user_id' => $b->id]);

    $pessoaB = DB::table('pessoas')->where(['user_id' => $b->id, 'documento' => '52998224725'])->value('id');
    expect($pessoaB)->not->toBeNull()
        ->and(pessoaDaLinhaTeste('processos', $processo))->toBe($pessoaB);
});

it('consolidação não solta o bem que ela não move', function () {
    $u = User::factory()->create();
    [$part, $pessoa] = participanteComPessoaTeste($u->id);
    $bem = linhaComDatasTeste('bens_encontrados', ['user_id' => $u->id, 'participante_id' => $part->id,
        'alvo_tipo' => 'participante', 'alvo_documento' => '52998224725', 'tipo' => 'veiculo',
        'confianca' => 'confirmada', 'fonte' => 'teste']);

    // A exclusão do participante limpa a FK antiga do bem (SET NULL); a ficha continua.
    Cliente::create(['user_id' => $u->id, 'tipo_pessoa' => 'PF', 'documento' => '52998224725', 'nome' => 'Marina']);

    expect(DB::table('bens_encontrados')->where('id', $bem)->value('participante_id'))->toBeNull()
        ->and(pessoaDaLinhaTeste('bens_encontrados', $bem))->toBe($pessoa);
});

it('apagar a pessoa apaga o bem e só desliga o resultado', function () {
    $u = User::factory()->create();
    [$part, $pessoa] = participanteComPessoaTeste($u->id);
    $resultado = resultadoDaLinhaTeste($u->id, $part->id);
    $certidao = certidaoDaLinhaTeste($u->id, $part->id);
    $bem = linhaComDatasTeste('bens_encontrados', ['user_id' => $u->id, 'participante_id' => $part->id,
        'alvo_tipo' => 'participante', 'alvo_documento' => '52998224725', 'tipo' => 'veiculo',
        'confianca' => 'confirmada', 'fonte' => 'teste']);
    expect(pessoaDaLinhaTeste('bens_encontrados', $bem))->toBe($pessoa);

    DB::table('pessoas')->where('id', $pessoa)->delete();

    expect(DB::table('bens_encontrados')->where('id', $bem)->exists())->toBeFalse()
        ->and(DB::table('consulta_resultados')->where('id', $resultado)->exists())->toBeTrue()
        ->and(pessoaDaLinhaTeste('consulta_resultados', $resultado))->toBeNull()
        // FK composta: só o pessoa_id é limpo, a conta fica.
        ->and(DB::table('certidoes')->where('id', $certidao)->value('user_id'))->toBe($u->id)
        ->and(pessoaDaLinhaTeste('certidoes', $certidao))->toBeNull();
});

it('as 14 tabelas têm a chave, o índice e o gatilho', function () {
    $resultado = ['cliente_id, participante_id', 'cliente_participante'];
    $cliente = ['cliente_id', 'cliente'];
    $alvo = ['alvo_tipo, alvo_id', 'alvo'];
    $conta = 'FOREIGN KEY (user_id, pessoa_id) REFERENCES pessoas(user_id, id) ON DELETE ';
    $limpa = $conta.'SET NULL (pessoa_id)';
    $cascata = $conta.'CASCADE';
    $tabelas = [
        'consulta_resultados' => ['FOREIGN KEY (pessoa_id) REFERENCES pessoas(id) ON DELETE SET NULL', ...$resultado],
        'consulta_lote_participantes' => ['FOREIGN KEY (pessoa_id) REFERENCES pessoas(id) ON DELETE CASCADE', 'participante_id', 'participante'],
        'certidoes' => [$limpa, ...$resultado],
        'certidao_pedidos' => [$limpa, ...$resultado],
        'processos' => [$limpa, ...$resultado],
        'monitoramento_consultas' => [$limpa, ...$resultado],
        'alertas' => [$cascata, ...$resultado],
        'bens_encontrados' => [$cascata, ...$resultado],
        'monitoramento_assinaturas' => [$cascata, ...$resultado],
        'vigilancias_parte' => [$cascata, ...$resultado],
        'calculos_atualizacao' => [$limpa, ...$cliente],
        'calculos_custo_processo' => [$limpa, ...$cliente],
        'consulta_pendencias' => [$limpa, ...$alvo],
        'relatorio_pedidos' => [$limpa, ...$alvo],
    ];

    foreach ($tabelas as $tabela => [$chave, $colunas, $modo]) {
        $fk = DB::selectOne('select pg_get_constraintdef(oid) as def from pg_constraint where conname = ?', ["{$tabela}_pessoa_fk"]);
        $gatilho = DB::selectOne('select pg_get_triggerdef(oid) as def from pg_trigger where tgname = ?', ["{$tabela}_ligar_pessoa"]);
        // O catálogo lista as colunas do UPDATE OF na ordem em que o gatilho as declarou.
        // As 12 tabelas com conta também disparam quando ela muda, e a função lê a conta da linha.
        $comConta = str_contains($chave, 'user_id');
        $colunas .= $comConta ? ', user_id' : '';
        $argumentos = "'{$modo}', '".($comConta ? 'conta' : 'sem_conta')."'";
        expect($fk?->def)->toBe($chave)
            ->and($gatilho?->def)->toBe("CREATE TRIGGER {$tabela}_ligar_pessoa BEFORE INSERT OR UPDATE OF {$colunas}"
                ." ON public.{$tabela} FOR EACH ROW EXECUTE FUNCTION oficialdata_ligar_pessoa({$argumentos})")
            ->and(Schema::hasIndex($tabela, "{$tabela}_pessoa"))->toBeTrue();
    }
});

it('cálculo com cliente leva a pessoa do cliente só na conta dele', function () {
    $u = User::factory()->create();
    $outra = User::factory()->create();
    $cliente = Cliente::create(['user_id' => $u->id, 'tipo_pessoa' => 'PF', 'documento' => '52998224725', 'nome' => 'Marina']);
    $pessoa = DB::table('pessoas')->where(['user_id' => $u->id, 'documento' => '52998224725'])->value('id');

    $daConta = linhaComDatasTeste('calculos_atualizacao', ['user_id' => $u->id, 'cliente_id' => $cliente->id, 'titulo' => 'Cobrança']);
    $deOutra = linhaComDatasTeste('calculos_atualizacao', ['user_id' => $outra->id, 'cliente_id' => $cliente->id, 'titulo' => 'Cobrança']);

    expect($pessoa)->not->toBeNull()
        ->and(pessoaDaLinhaTeste('calculos_atualizacao', $daConta))->toBe($pessoa)
        ->and(pessoaDaLinhaTeste('calculos_atualizacao', $deOutra))->toBeNull();
});

it('desfazer a migration de pessoas leva o pessoa_id das linhas', function () {
    (require database_path('migrations/2026_08_28_000100_create_dossie_pedidos_table.php'))->down();

    expect(Schema::hasTable('pessoas'))->toBeFalse()
        ->and(Schema::hasColumn('processos', 'pessoa_id'))->toBeFalse()
        ->and(Schema::hasColumn('consulta_resultados', 'pessoa_id'))->toBeFalse();
});
