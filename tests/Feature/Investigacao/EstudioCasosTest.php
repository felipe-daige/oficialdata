<?php

use App\Models\BemEncontrado;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\Participante;
use App\Models\User;
use App\Support\Bem;
use App\Support\HoraBr;
use App\Support\NomeFonte;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

const CASOS_ESTUDIO = '/app/investigacao/estudio';
const LISTA_CASOS = CASOS_ESTUDIO.'/lista?modo=casos&page=';

beforeEach(function () {
    Http::preventStrayRequests();
    config(['mapas.ativo' => false, 'rfb.enriquecimento_max' => 0]);
    $this->freezeSecond();
    $this->admin = User::factory()->create(['is_admin' => true]);
    $this->actingAs($this->admin);
});

afterEach(fn () => Http::assertNothingSent());

function casoEstudio(int $u, string $doc, string $nome, int $dias = 0, array $layout = []): int
{
    DB::table('pessoas')->insertOrIgnore(['user_id' => $u, 'documento' => $doc, 'nome' => "Ficha $nome"]);
    $id = DB::table('investigacoes')->insertGetId([
        'user_id' => $u, 'alvo_documento' => $doc, 'alvo_tipo' => 'documento', 'nome' => $nome,
        'updated_at' => now()->subDays($dias),
    ]);
    if ($layout) {
        DB::table('investigacao_painel')->insert(['user_id' => $u, 'investigacao_id' => $id, 'layout' => json_encode($layout)]);
    }

    return $id;
}

function pessoasNoCaso(int $u, int $caso, int $quantas): void
{
    foreach (range(1, $quantas) as $n) {
        $pessoa = DB::table('pessoas')->insertGetId(['user_id' => $u, 'documento' => sprintf('9%05d%05d', $caso, $n), 'nome' => "Pessoa $n"]);
        DB::table('investigacao_pessoa')->insert(['user_id' => $u, 'investigacao_id' => $caso, 'pessoa_id' => $pessoa, 'raiz' => $n === 1]);
    }
}

function resultadoCasoEstudio(int $u, string $doc, array $dados, int $dias = 0, array $previstas = [], ?int $participante = null): ConsultaResultado
{
    $lote = ConsultaLote::create(['user_id' => $u, 'status' => $previstas ? 'processando' : 'concluido',
        'total_participantes' => 1, 'fontes_selecionadas' => $previstas ?: array_keys($dados)]);

    return ConsultaResultado::create([
        'consulta_lote_id' => $lote->id, 'alvo_documento' => $doc, 'participante_id' => $participante,
        'status' => $previstas ? 'pendente' : 'sucesso', 'consultado_em' => now()->subDays($dias), 'resultado_dados' => $dados,
    ]);
}

it('lê a finalidade do caso da ficha sem confundir casos do mesmo documento nem contas', function () {
    $u = $this->admin->id;
    $doc = '52998224725';
    $anterior = casoEstudio($u, $doc, 'Contrato', 3);
    $recente = casoEstudio($u, $doc, 'Cobrança');
    $outro = casoEstudio($u, '11144477735', 'Outro');
    $alheio = casoEstudio(User::factory()->create()->id, $doc, 'Alheio');
    foreach ([$anterior => 'Risco na assinatura do contrato', $recente => 'Cobrança de Dívida',
        $outro => 'Análise de Risco', $alheio => 'Finalidade de outra conta'] as $caso => $motivo) {
        DB::table('investigacoes')->where('id', $caso)->update(['finalidade_lgpd' => $motivo]);
    }
    $id = DB::table('pessoas')->where(['user_id' => $u, 'documento' => $doc])->value('id');
    $url = CASOS_ESTUDIO."/perfil/$id";
    $antes = DB::table('investigacoes')->orderBy('id')->get();
    $this->postJson($url)->assertOk()->assertJsonPath('caso', $recente)
        ->assertJsonPath('finalidade_lgpd', 'Cobrança de Dívida');
    $perfil = $this->postJson($url, ['caso' => $anterior])->assertOk()->assertJsonPath('caso', $anterior)
        ->assertJsonPath('finalidade_lgpd', 'Risco na assinatura do contrato');
    expect($perfil->headers->get('Cache-Control'))->toContain('no-store');
    foreach ([$outro, $alheio] as $caso) {
        $this->postJson($url, compact('caso'))->assertOk()->assertJsonPath('caso', null)
            ->assertJsonPath('finalidade_lgpd', null);
    }
    app(\App\Services\Investigacao\AcervoInvestigativo::class)
        ->registrar($u, $doc, null, 'caso', (string) $outro, 'Quadro', 'Descoberta', $outro);
    $this->postJson($url, ['caso' => $outro])->assertOk()->assertJsonPath('caso', $outro)
        ->assertJsonPath('finalidade_lgpd', 'Análise de Risco');
    $this->postJson($url, ['caso' => $outro, 'somente_locais' => true])->assertOk()->assertJsonMissingPath('finalidade_lgpd');
    $this->getJson(CASOS_ESTUDIO."/ficha/$id")->assertOk()->assertJsonMissingPath('finalidade_lgpd')
        ->assertJsonMissingPath('origens.0.finalidade_lgpd');
    expect(DB::table('investigacoes')->orderBy('id')->get())->toEqual($antes);
});

it('prioriza conclusão, consulta, novidade e sete dias de inatividade e conta todos os filtros dentro da busca', function () {
    $u = $this->admin->id;
    $doc = '52998224725';
    $outro = '11144477735';
    casoEstudio($u, $doc, 'Norte encerrado', 20, ['situacao' => 'concluido']);
    casoEstudio($u, $doc, 'Norte em consulta', 20);
    resultadoCasoEstudio($u, $doc, ['cadastro_pf' => ['situacao_cadastral' => 'Regular']], 10);
    resultadoCasoEstudio($u, $doc, ['_fontes_meta' => ['protestos' => ['status' => 'SUCESSO']],
        'protestos' => ['nada_consta' => true]], 0, ['protestos', 'cndt']);
    casoEstudio($u, $outro, 'Norte sem abrir', 20);
    casoEstudio($u, $outro, 'Sul aberto antes', 12, ['visto_em' => now()->subDays(11)->toISOString()]);
    casoEstudio($u, $outro, 'Sul visto', 7, ['visto_em' => now()->toISOString()]);
    casoEstudio($u, $outro, 'Sul atualizado', 6, ['visto_em' => now()->toISOString()]);
    resultadoCasoEstudio($u, $outro, ['protestos' => ['status' => 'Negativa']], 10);
    DB::table('pessoas')->where('user_id', $u)->update(['nome' => 'Nome comum']);
    $url = LISTA_CASOS.'1';
    $resp = $this->getJson($url)->assertOk()->assertJsonPath('contagens', [
        'todos' => 6, 'novidade' => 2, 'consultando' => 1, 'parado' => 1, 'concluido' => 1, 'arquivados' => 0,
    ])->assertJsonPath('casos.0.ultimo_achado', null)->assertJsonPath('casos.2.dias_parado', 7)
        ->assertJsonPath('casos.3.andamento.feitas', 1)->assertJsonPath('casos.3.andamento.total', 2)
        ->assertJsonPath('casos.3.andamento.faltam.0', App\Support\NomeFonte::de('cndt'))
        ->assertJsonPath('casos.5.andamento', null);
    expect(array_column($resp->json('casos'), 'situacao'))->toBe(['novidade', 'novidade', 'parado', 'consultando', 'andamento', 'concluido']);
    foreach (['todos' => 3, 'novidade' => 1, 'consultando' => 1, 'parado' => 0, 'concluido' => 1] as $filtro => $total) {
        $this->getJson($url.'&q=norte&situacao='.$filtro)->assertOk()->assertJsonPath('total', $total)
            ->assertJsonCount($total, 'casos')->assertJsonPath('contagens', [
                'todos' => 3, 'novidade' => 1, 'consultando' => 1, 'parado' => 0, 'concluido' => 1, 'arquivados' => 0,
            ]);
    }
});

it('ordena antes de paginar, pelo resultado novo ou pela última atividade, em 25 casos', function () {
    $u = $this->admin->id;
    $ids = [];
    foreach (range(1, 25) as $n) {
        $doc = sprintf('%011d', $n);
        $ids[$n] = casoEstudio($u, $doc, 'Grupo '.$n, $n);
        if ($n >= 22) {
            resultadoCasoEstudio($u, $doc, ['cadastro_pf' => ['situacao_cadastral' => 'Regular']], 34 - $n);
        }
    }
    $ler = function ($ordem) {
        $paginas = [];
        foreach ([1 => 20, 2 => 5] as $pag => $quantidade) {
            $resposta = $this->getJson(LISTA_CASOS.$pag.$ordem)->assertOk()->assertJsonCount($quantidade, 'casos')
                ->assertJsonPath('paginas', 2)->assertJsonPath('contagens.todos', 25)
                ->assertJsonPath('contagens.novidade', 4)->assertJsonPath('contagens.parado', 15);
            array_push($paginas, ...array_column($resposta->json('casos'), 'id'));
        }

        return $paginas;
    };
    $acao = array_merge(range(25, 22), range(21, 7), range(1, 6));
    $recentes = array_merge(range(1, 8), [25, 9, 24, 10, 23, 11, 22, 12], range(13, 21));
    $porNumero = fn ($n) => $ids[$n];
    expect($ler(''))->toBe(array_map($porNumero, $acao))
        ->and($ler('&ordem=acao'))->toBe(array_map($porNumero, $acao))
        ->and($ler('&ordem=recentes'))->toBe(array_map($porNumero, $recentes));
    $this->getJson(LISTA_CASOS.'1&situacao=parado')->assertJsonCount(15, 'casos')->assertJsonPath('contagens.todos', 25);
});

it('registra visto_em em ambas as aberturas sem mudar a revisão nem permitir sua substituição pelo cliente', function (string $tela) {
    $doc = '52998224725';
    $id = casoEstudio($this->admin->id, $doc, 'Exemplo', 9);
    $url = CASOS_ESTUDIO.'/caso/'.$id;
    $abrir = fn () => $tela === 'resumo' ? $this->getJson(CASOS_ESTUDIO.'/resumo/'.$id.'?leitura=1') : $this->postJson($url);
    $leitura = fn () => marcasDoCaso($id)['visto'][$this->admin->id] ?? null;
    resultadoCasoEstudio($this->admin->id, $doc, ['cadastro_pf' => ['situacao_cadastral' => 'Regular']], 1);
    $this->getJson(LISTA_CASOS.'1')->assertJsonPath('casos.0.situacao', 'novidade');
    $this->assertDatabaseCount('investigacao_painel', 0);
    $abrir()->assertOk()->assertJsonPath('revisao', 0)->assertJsonMissingPath('layout.visto')
        ->assertJsonMissingPath('layout.visto_em');
    expect($leitura())->toBe(now()->toISOString());
    $this->getJson(LISTA_CASOS.'1')->assertJsonPath('casos.0.situacao', 'andamento');
    $this->travel(2)->minutes();
    resultadoCasoEstudio($this->admin->id, $doc, ['protestos' => ['nada_consta' => true]]);
    $this->getJson(LISTA_CASOS.'1')->assertJsonPath('casos.0.situacao', 'novidade');
    $abrir()->assertOk()->assertJsonPath('revisao', 0);
    $visto = now()->toISOString();
    $this->travel(1)->minute();
    $this->putJson($url, ['layout' => ['visto_em' => now()->toISOString()], 'revisao' => 0])->assertUnprocessable();
    $this->putJson($url, ['layout' => ['nota' => 'Nova nota'], 'revisao' => 0])->assertOk()->assertJsonPath('revisao', 1);
    expect($leitura())->toBe($visto);
    $this->getJson(LISTA_CASOS.'1')->assertJsonPath('casos.0.situacao', 'andamento')->assertJsonPath('casos.0.revisao', 1);
})->with(['resumo', 'quadro']);

it('não marca a leitura quando o resumo é pedido só pelo nome do caso', function () {
    $doc = '52998224725';
    $id = casoEstudio($this->admin->id, $doc, 'Exemplo', 9);
    resultadoCasoEstudio($this->admin->id, $doc, ['cadastro_pf' => ['situacao_cadastral' => 'Regular']], 1);
    $this->getJson(CASOS_ESTUDIO.'/resumo/'.$id)->assertOk()->assertJsonPath('nome', 'Exemplo');
    $this->assertDatabaseCount('investigacao_painel', 0);
    $this->getJson(LISTA_CASOS.'1')->assertJsonPath('casos.0.situacao', 'novidade');
});

it('conclui e reabre pela revisão da lista, protege o quadro e recusa a edição concorrente', function () {
    $layout = ['tarefa' => 'Conferir', 'nota' => 'Anotação', 'posicoes' => ['raiz' => ['x' => 3, 'y' => 8]], 'visto_em' => now()->toISOString()];
    $id = casoEstudio($this->admin->id, '52998224725', 'Revisão', 0, $layout);
    $url = CASOS_ESTUDIO.'/caso/'.$id;
    $revisao = $this->getJson(LISTA_CASOS.'1')->assertJsonMissingPath('casos.0.layout')->json('casos.0.revisao');
    $this->putJson($url, ['revisao' => $revisao, 'resumo' => true, 'layout' => ['situacao' => 'concluido']])
        ->assertOk()->assertJsonPath('revisao', 1);
    $abrir = ['resumo' => true, 'layout' => ['situacao' => 'andamento']];
    $this->putJson($url, $abrir + ['revisao' => $revisao])->assertConflict();
    $this->getJson(LISTA_CASOS.'1')->assertJsonPath('casos.0.situacao', 'concluido')->assertJsonPath('casos.0.revisao', 1);
    $this->putJson($url, $abrir + ['revisao' => 1])->assertOk()->assertJsonPath('revisao', 2);
    $this->getJson(LISTA_CASOS.'1')->assertJsonPath('casos.0.situacao', 'andamento');
    expect(json_decode(DB::table('investigacao_painel')->where('investigacao_id', $id)->value('layout'), true))
        ->toMatchArray($layout + ['situacao' => 'andamento']);
});

it('não mistura pessoa, lote, resultado, participante ou consulta fora do histórico com o mesmo documento', function () {
    $u = $this->admin->id;
    $outra = User::factory()->create()->id;
    $doc = '52998224725';
    casoEstudio($outra, $doc, 'Alheio');
    casoEstudio($u, $doc, 'Meu caso');
    $dados = ['investigativa_cpf' => ['enderecos' => ['Rua de outra conta, 200, Santos/SP']]];
    resultadoCasoEstudio($outra, $doc, $dados);
    resultadoCasoEstudio($outra, $doc, [], 0, ['protestos']);
    $p = Participante::create(['user_id' => $outra, 'cliente_id' => donoTeste($outra), 'documento' => $doc, 'razao_social' => 'Outro']);
    resultadoCasoEstudio($u, $doc, $dados, 0, [], $p->id);
    resultadoCasoEstudio($u, $doc, $dados)->lote->update(['fontes_selecionadas' => null]);
    $this->getJson(LISTA_CASOS.'1')->assertOk()->assertJsonCount(1, 'casos')->assertJsonPath('casos.0.nome_ficha', 'Ficha Meu caso')
        ->assertJsonPath('casos.0.situacao', 'andamento')->assertJsonPath('casos.0.andamento', null)
        ->assertJsonPath('casos.0.fontes', [])->assertJsonPath('casos.0.ultimo_achado', null);
    DB::table('pessoas')->where('user_id', $u)->delete();
    $this->getJson(LISTA_CASOS.'1')->assertOk()->assertJsonPath('casos.0.ficha_id', null)->assertJsonPath('casos.0.nome_ficha', null);
});

it('reconhece o participante do lote antes da primeira resposta', function () {
    $u = $this->admin->id;
    $doc = '52998224725';
    casoEstudio($u, $doc, 'Fila');
    $p = Participante::create(['user_id' => $u, 'cliente_id' => donoTeste($u), 'documento' => $doc, 'razao_social' => 'Teste']);
    $lote = ConsultaLote::create(['user_id' => $u, 'status' => 'pendente', 'total_participantes' => 1, 'fontes_selecionadas' => ['cadastro_quod']]);
    $lote->participantes()->attach($p->id);
    $this->getJson(LISTA_CASOS.'1')->assertOk()->assertJsonPath('casos.0.situacao', 'consultando')
        ->assertJsonPath('casos.0.andamento.feitas', 0)->assertJsonPath('casos.0.andamento.total', 1);
});

it('mantém o achado anterior durante a reconsulta sem contar a fonte ativa como encerrada', function () {
    $u = $this->admin->id;
    $doc = '52998224725';
    casoEstudio($u, $doc, 'Reconsulta');
    $tab = (string) Illuminate\Support\Str::uuid();
    $resultado = resultadoCasoEstudio($u, $doc, [
        '_rede_execucao' => [
            'tab_id' => $tab, 'ativas' => ['cadastro_pf'], 'ativa_em' => now()->toIso8601String(),
            'fontes' => [['chave' => 'cadastro_pf'], ['chave' => 'cnd_federal']],
        ],
        '_fontes_meta' => [
            'cadastro_pf' => ['status' => 'SUCESSO', 'em' => now()->subDays(2)->toIso8601String()],
            'cnd_federal_direta' => ['status' => 'SUCESSO', 'em' => now()->subMinute()->toIso8601String()],
        ],
        'cadastro_pf' => ['situacao_cadastral' => 'Regular'],
        'cnd_federal_direta' => ['status' => 'Negativa'],
    ], 0, ['cadastro_pf', 'cnd_federal', 'protestos']);
    $lote = ConsultaLote::findOrFail($resultado->consulta_lote_id);
    $lote->update(['tab_id' => $tab]);
    $this->getJson(LISTA_CASOS.'1')->assertOk()->assertJsonPath('casos.0.situacao', 'consultando')
        ->assertJsonPath('casos.0.andamento', ['feitas' => 1, 'total' => 2, 'faltam' => [App\Support\NomeFonte::de('cadastro_pf')]])
        ->assertJsonPath('casos.0.fontes.1.resumo', 'CPF regular');
    // A execução anterior deixa de valer quando muda a aba do lote.
    $lote->update(['tab_id' => (string) Illuminate\Support\Str::uuid()]);
    $this->getJson(LISTA_CASOS.'1')->assertOk()->assertJsonPath('casos.0.andamento', [
        'feitas' => 2, 'total' => 3, 'faltam' => [App\Support\NomeFonte::de('protestos')],
    ]);
});

it('conta as fontes de um lote por plano antes de haver resultado', function () {
    $u = $this->admin->id;
    $doc = '52998224725';
    casoEstudio($u, $doc, 'Fila por plano');
    $p = Participante::create(['user_id' => $u, 'cliente_id' => donoTeste($u), 'documento' => $doc, 'razao_social' => 'Teste']);
    $plano = DB::table('monitoramento_planos')->insertGetId(['codigo' => 'exemplo_casos', 'nome' => 'Exemplo',
        'descricao' => '', 'custo_creditos' => 0, 'consultas_incluidas' => json_encode(['cnd_federal', 'cndt'])]);
    $lote = ConsultaLote::create(['user_id' => $u, 'status' => 'pendente', 'total_participantes' => 1, 'plano_id' => $plano]);
    $lote->participantes()->attach($p->id);
    $this->getJson(LISTA_CASOS.'1')->assertOk()->assertJsonPath('casos.0.andamento.feitas', 0)
        ->assertJsonPath('casos.0.andamento.total', 2)->assertJsonCount(2, 'casos.0.andamento.faltam');
});

it('faz uma leitura de resultados em lote com o mesmo número de queries para cinco e vinte raízes', function () {
    $u = $this->admin->id;
    foreach (range(1, 20) as $i) {
        $doc = sprintf('%011d', $i);
        pessoasNoCaso($u, casoEstudio($u, $doc, $i <= 5 ? "Cinco $i" : "Grupo $i"), $i % 3 + 1);
        resultadoCasoEstudio($u, $doc, ['protestos' => ['registros' => [['cartorio' => "Cartório $i", 'valor_protestado' => 120]]]]);
    }
    $medir = function (string $q, int $linhas) {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $r = $this->getJson(LISTA_CASOS.'1'.$q)->assertOk()->assertJsonCount($linhas, 'casos');
        $consultas = collect(DB::getQueryLog())->pluck('query');
        DB::disableQueryLog();
        expect($consultas->filter(fn ($sql) => str_contains($sql, 'as previas_estudio')))->toHaveCount(1);
        foreach ($r->json('casos') as $caso) {
            expect($caso['ultimo_achado']['valor'])->toBe('Cartório '.(int) $caso['alvo_documento'].', R$ 120,00')
                ->and($caso['ultimo_achado']['chave'])->toBe('protestos')
                ->and($caso['pessoas'])->toBe((int) $caso['alvo_documento'] % 3 + 1);
        }

        return $consultas->count();
    };
    // A primeira passagem carrega as permissões e o plano da conta no middleware.
    $this->getJson(LISTA_CASOS.'1')->assertOk();
    expect($medir('&q=Cinco', 5))->toBe($medir('', 20));
});

it('conta as pessoas do caso só com as fichas da conta', function () {
    $u = $this->admin->id;
    $uma = casoEstudio($u, '52998224725', 'Uma pessoa');
    $tres = casoEstudio($u, '11144477735', 'Três pessoas');
    $nenhuma = casoEstudio($u, '39053344705', 'Sem pessoas no caso');
    pessoasNoCaso($u, $uma, 1);
    pessoasNoCaso($u, $tres, 3);
    // Outra conta com o mesmo documento e as próprias pessoas.
    $outra = User::factory()->create()->id;
    pessoasNoCaso($outra, casoEstudio($outra, '11144477735', 'Alheio'), 2);
    // A chave estrangeira impede outra conta no mesmo caso. Sem ela, dentro da transação do teste,
    // a contagem continua presa à conta.
    DB::statement('alter table investigacao_pessoa drop constraint investigacao_pessoa_user_id_investigacao_id_fkey');
    $intrusa = DB::table('pessoas')->insertGetId(['user_id' => $outra, 'documento' => '98765432100', 'nome' => 'Intrusa']);
    DB::table('investigacao_pessoa')->insert(['user_id' => $outra, 'investigacao_id' => $tres, 'pessoa_id' => $intrusa]);
    $casos = collect($this->getJson(LISTA_CASOS.'1')->assertOk()->assertJsonCount(3, 'casos')->json('casos'))->keyBy('id');
    expect($casos[$uma]['pessoas'])->toBe(1)
        ->and($casos[$tres]['pessoas'])->toBe(3)
        ->and($casos[$nenhuma]['pessoas'])->toBe(0);
});

it('mostra o primeiro dado útil da ficha e mantém a resposta concluída se a reconsulta falhar', function () {
    $u = $this->admin->id;
    $doc = '52998224725';
    casoEstudio($u, $doc, 'Diligência');
    resultadoCasoEstudio($u, $doc, ['cadastro_quod' => ['registros' => [
        ['tipo' => 'Endereço', 'contato' => 'Rua Antiga, 123, Centro, Santos/SP', 'visto_em' => '01/10/2020'],
        ['tipo' => 'Endereço', 'contato' => 'Rua das Acácias, 210, Campinas/SP', 'visto_em' => '10/12/2026'],
    ], 'comprovante' => 'https://example.org/privado.pdf']], 6);
    resultadoCasoEstudio($u, $doc, ['cadastro_quod' => ['status' => 'ERRO']], 5);
    $r = $this->getJson(LISTA_CASOS.'1')->assertOk()->assertJsonCount(1, 'casos.0.fontes')
        ->assertJsonPath('casos.0.ultimo_achado.rotulo', 'Endereço Mais Recente')
        ->assertJsonPath('casos.0.ultimo_achado.chave', 'cadastro_quod')
        ->assertJsonPath('casos.0.ultimo_achado.valor', 'Rua das Acácias, 210, Campinas/SP')
        ->assertJsonPath('casos.0.fontes.0.achou', true)->assertJsonPath('casos.0.fontes.0.chave', 'cadastro_quod')
        ->assertJsonPath('casos.0.fontes.0.data', now()->subDays(6)->toIso8601String());
    expect($r->getContent())->not->toContain('privado.pdf', 'Rua Antiga', 'resultado_dados');
    resultadoCasoEstudio($u, $doc, ['tjmg_eproc_primeiro_grau' => ['status' => 'Positiva', 'total_registros' => 2,
        'registros' => [['classe' => 'Execução Fiscal', 'valor_causa' => 84300], ['classe' => 'Outra classe']]]], 3);
    $this->getJson(LISTA_CASOS.'1')->assertOk()->assertJsonPath('casos.0.ultimo_achado.rotulo', 'Processo')
        ->assertJsonPath('casos.0.ultimo_achado.chave', 'tjmg_eproc_primeiro_grau')
        ->assertJsonPath('casos.0.ultimo_achado.valor', 'Execução Fiscal, TJMG 1º Grau, R$ 84.300,00');
    resultadoCasoEstudio($u, $doc, ['cnd_federal' => ['status' => 'Negativa', 'data_validade' => '18/06/2027']], 1);
    resultadoCasoEstudio($u, $doc, ['protestos' => ['total_registros' => 0]]);
    $this->getJson(LISTA_CASOS.'1')->assertOk()->assertJsonPath('casos.0.ultimo_achado.rotulo', 'Certidão')
        ->assertJsonPath('casos.0.ultimo_achado.chave', 'cnd_federal')
        ->assertJsonPath('casos.0.ultimo_achado.valor', 'CND Federal negativa, válida até 18/06/2027')
        ->assertJsonPath('casos.0.fontes.0.achou', false)->assertJsonCount(4, 'casos.0.fontes');
});

it('usa uma linha da fonte antes do total e reconhece o quadro societário da empresa', function () {
    $u = $this->admin->id;
    $doc = '00000000E08G12';
    casoEstudio($u, $doc, 'Empresa');
    resultadoCasoEstudio($u, $doc, ['qsa' => [['nome' => 'Sócia Exemplo', 'qualificacao' => 'Administradora']]], 5);
    $this->getJson(LISTA_CASOS.'1')->assertOk()->assertJsonPath('casos.0.fontes.0.chave', 'cadastro')
        ->assertJsonPath('casos.0.ultimo_achado.valor', 'Sócia Exemplo, Administradora');
    resultadoCasoEstudio($u, $doc, ['pesquisa_previa_bens' => ['total_registros' => 4, 'imoveis' => [
        ['matricula' => '311', 'cartorio' => '1º RI', 'uf' => 'SP'],
    ]]], 3);
    $this->getJson(LISTA_CASOS.'1')->assertOk()->assertJsonPath('casos.0.ultimo_achado.valor', 'Matrícula 311, 1º RI, SP');
    resultadoCasoEstudio($u, $doc, ['tjmg_eproc_primeiro_grau' => ['status' => 'Positiva', 'total_processos' => 5]], 1);
    $this->getJson(LISTA_CASOS.'1')->assertOk()->assertJsonPath('casos.0.ultimo_achado.valor', '5 registros');
});

it('não anuncia uma negativa provisória de imóveis como consulta concluída', function () {
    $u = $this->admin->id;
    $doc = '52998224725';
    casoEstudio($u, $doc, 'Imóvel');
    resultadoCasoEstudio($u, $doc, ['pesquisa_previa_bens' => [
        'status' => 'Negativa', 'status_consulta' => 'NAO_ENCONTRADO',
        'total_registros' => 0, 'nada_consta' => false, 'provisorio' => true,
    ]]);
    $this->getJson(LISTA_CASOS.'1')->assertOk()->assertJsonPath('casos.0.fontes', [])
        ->assertJsonPath('casos.0.situacao', 'andamento')->assertJsonPath('casos.0.ultimo_achado', null);
});

it('mostra o valor da dívida mesmo sem detalhamento e distingue uma CDA do total', function () {
    $u = $this->admin->id;
    $doc = '52998224725';
    casoEstudio($u, $doc, 'Dívidas');
    resultadoCasoEstudio($u, $doc, ['pgfn_devedores' => [
        'status' => 'Positiva', 'nada_consta' => false, 'total_registros' => 0, 'registros' => [], 'total_divida' => 1475.90,
    ]], 1);
    $this->getJson(LISTA_CASOS.'1')->assertOk()->assertJsonPath('casos.0.fontes.0.achou', true)
        ->assertJsonPath('casos.0.ultimo_achado.valor', 'R$ 1.475,90');
    resultadoCasoEstudio($u, $doc, ['pge_sp_divida_ativa' => [
        'status' => 'Positiva', 'total_registros' => 2, 'valor_total' => 1800,
        'registros' => [['origem' => 'ICMS', 'normalizad_valor_atualizado' => 1200], ['origem' => 'IPVA', 'valor_atualizado' => 600]],
    ]]);
    $this->getJson(LISTA_CASOS.'1')->assertOk()->assertJsonPath('casos.0.ultimo_achado.valor', 'ICMS, R$ 1.200,00');
});

/** Um membro operador na conta do titular, para o Responsável aparecer. */
function membroCasoEstudio(User $dono, string $nome = 'Bruna', string $sobrenome = 'Costa'): User
{
    $membro = User::factory()->create(['name' => $nome, 'sobrenome' => $sobrenome]);
    App\Models\AccountMember::create(['user_id' => $membro->id, 'papel' => App\Models\AccountMember::PAPEL_OPERADOR,
        'account_id' => app(App\Services\Accounts\AccountService::class)->ensureForOwner($dono)->account_id]);

    return $membro;
}

function marcasDoCaso(int $caso): array
{
    return json_decode(DB::table('investigacao_painel')->where('investigacao_id', $caso)->value('layout') ?? '{}', true);
}

it('arquiva sem apagar nem parar a consulta, tira dos outros filtros e desarquiva', function () {
    $u = $this->admin->id;
    $novo = casoEstudio($u, '52998224725', 'Com novidade', 9);
    resultadoCasoEstudio($u, '52998224725', ['cadastro_pf' => ['situacao_cadastral' => 'Regular']], 1);
    $parado = casoEstudio($u, '11144477735', 'Parado', 20);
    $ativo = casoEstudio($u, '39053344705', 'Em andamento', 1, ['visto_em' => now()->toISOString()]);
    $lote = resultadoCasoEstudio($u, '39053344705', [], 0, ['protestos'])->lote;
    $antes = DB::table('investigacoes')->orderBy('id')->get();

    $this->patchJson(CASOS_ESTUDIO."/caso/$novo", ['arquivado' => true])->assertOk()
        ->assertJsonPath('arquivado', now()->toISOString())->assertJsonMissingPath('responsavel');
    $this->patchJson(CASOS_ESTUDIO."/caso/$parado", ['arquivado' => true])->assertOk();
    $this->patchJson(CASOS_ESTUDIO."/caso/$ativo", ['arquivado' => true])->assertOk();
    expect(marcasDoCaso($novo)['arquivado'])->toEqual(['por' => $u, 'em' => now()->toISOString()])
        ->and(DB::table('investigacao_painel')->where('investigacao_id', $novo)->value('revisao'))->toBe(0)
        ->and(DB::table('investigacoes')->orderBy('id')->get())->toEqual($antes)
        ->and($lote->fresh()->status)->toBe('processando');

    $contagens = ['todos' => 0, 'novidade' => 0, 'consultando' => 0, 'parado' => 0, 'concluido' => 0, 'arquivados' => 3];
    $this->getJson(LISTA_CASOS.'1')->assertOk()->assertJsonPath('contagens', $contagens)->assertJsonCount(0, 'casos');
    foreach (['novidade', 'parado', 'consultando'] as $filtro) {
        $this->getJson(LISTA_CASOS.'1&situacao='.$filtro)->assertOk()->assertJsonCount(0, 'casos');
    }
    $arquivados = $this->getJson(LISTA_CASOS.'1&situacao=arquivados')->assertOk()->assertJsonCount(3, 'casos')->json('casos');
    expect(array_unique(array_column($arquivados, 'situacao')))->toBe(['arquivado'])
        ->and(array_unique(array_column($arquivados, 'arquivado')))->toBe([true]);
    $this->getJson(CASOS_ESTUDIO.'/inicio')->assertOk()->assertJsonCount(0, 'casos')->assertJsonCount(0, 'voltar');
    // Continua abrindo pelo link, e o quadro não devolve a marca para o próximo salvamento.
    $this->getJson(CASOS_ESTUDIO."/resumo/$novo")->assertOk()->assertJsonPath('arquivado', now()->toISOString());
    $this->postJson(CASOS_ESTUDIO."/caso/$novo")->assertOk()->assertJsonMissingPath('layout.arquivado');

    $this->patchJson(CASOS_ESTUDIO."/caso/$novo", ['arquivado' => false])->assertOk()->assertJsonPath('arquivado', null);
    expect(marcasDoCaso($novo))->not->toHaveKey('arquivado');
    $this->getJson(LISTA_CASOS.'1')->assertOk()->assertJsonPath('contagens.todos', 1)->assertJsonPath('contagens.arquivados', 2)
        ->assertJsonPath('casos.0.id', $novo)->assertJsonPath('casos.0.situacao', 'andamento');
    $this->patchJson(CASOS_ESTUDIO."/caso/$novo", [])->assertUnprocessable();
});

it('salvar o caso pelo quadro ou pelo resumo não apaga arquivado, responsável nem visto_em', function () {
    $membro = membroCasoEstudio($this->admin);
    $id = casoEstudio($this->admin->id, '52998224725', 'Marcas', 2, ['nota' => 'Antes', 'visto_em' => now()->toISOString()]);
    $url = CASOS_ESTUDIO.'/caso/'.$id;
    $this->patchJson($url, ['arquivado' => true, 'responsavel' => $membro->id, 'valor_divida' => 100])->assertOk()
        ->assertJsonPath('responsavel', ['id' => $membro->id, 'nome' => 'Bruna Costa']);
    $quadro = $this->postJson($url)->assertOk()->assertJsonMissingPath('layout.arquivado')
        ->assertJsonMissingPath('layout.responsavel')->assertJsonMissingPath('layout.visto_em')
        ->assertJsonMissingPath('layout.visto')->assertJsonMissingPath('layout.valor_divida')->json();
    $marcas = array_intersect_key(marcasDoCaso($id), array_flip(['arquivado', 'responsavel', 'visto_em', 'visto', 'valor_divida']));
    expect($marcas)->toHaveKeys(['arquivado', 'responsavel', 'visto_em', 'visto', 'valor_divida']);

    $this->putJson($url, ['layout' => ['nota' => 'Depois'] + (array) $quadro['layout'], 'revisao' => 0])->assertOk();
    $this->putJson($url, ['resumo' => true, 'layout' => ['situacao' => 'concluido'], 'revisao' => 1])->assertOk();
    foreach (['arquivado' => true, 'responsavel' => ['id' => $membro->id]] as $chave => $valor) {
        $this->putJson($url, ['layout' => [$chave => $valor], 'revisao' => 2])->assertUnprocessable();
    }
    expect(marcasDoCaso($id))->toMatchArray($marcas + ['nota' => 'Depois', 'situacao' => 'concluido']);
});

it('mostra o Responsável só com outro membro, o titular por padrão, e conta Meus Casos', function () {
    $u = $this->admin->id;
    $this->admin->update(['name' => 'Felipe', 'sobrenome' => 'Souza']);
    $meu = casoEstudio($u, '52998224725', 'Meu', 1);
    $dela = casoEstudio($u, '11144477735', 'Dela', 2);
    $this->getJson(LISTA_CASOS.'1')->assertOk()->assertJsonMissingPath('casos.0.responsavel')
        ->assertJsonMissingPath('contagens.meus');
    $this->getJson(CASOS_ESTUDIO."/resumo/$meu")->assertOk()->assertJsonMissingPath('membros')->assertJsonMissingPath('responsavel');
    $this->patchJson(CASOS_ESTUDIO."/caso/$meu", ['responsavel' => $u])->assertUnprocessable();

    $membro = membroCasoEstudio($this->admin);
    $alheio = membroCasoEstudio(User::factory()->create(['is_admin' => true]), 'Outra', 'Conta');
    $this->getJson(LISTA_CASOS.'1')->assertOk()->assertJsonPath('contagens.meus', 2)
        ->assertJsonPath('casos.0.responsavel', ['id' => $u, 'nome' => 'Felipe Souza']);
    $this->getJson(CASOS_ESTUDIO."/resumo/$dela")->assertOk()->assertJsonPath('responsavel.id', $u)
        ->assertJsonPath('membros', [['id' => $u, 'nome' => 'Felipe Souza'], ['id' => $membro->id, 'nome' => 'Bruna Costa']]);
    $this->patchJson(CASOS_ESTUDIO."/caso/$dela", ['responsavel' => $alheio->id])->assertUnprocessable();
    $this->patchJson(CASOS_ESTUDIO."/caso/$dela", ['responsavel' => $membro->id])->assertOk()
        ->assertJsonPath('responsavel', ['id' => $membro->id, 'nome' => 'Bruna Costa']);
    expect(marcasDoCaso($dela)['responsavel'])->toEqual(['id' => $membro->id, 'por' => $u, 'em' => now()->toISOString()]);
    $this->getJson(LISTA_CASOS.'1&situacao=meus')->assertOk()->assertJsonPath('contagens.meus', 1)
        ->assertJsonCount(1, 'casos')->assertJsonPath('casos.0.id', $meu);
    $this->patchJson(CASOS_ESTUDIO."/caso/$meu", ['arquivado' => true])->assertOk();
    $this->getJson(LISTA_CASOS.'1&situacao=meus')->assertOk()->assertJsonPath('contagens.meus', 0)->assertJsonCount(0, 'casos');
    // Quem saiu da conta deixa o caso com o titular.
    App\Models\AccountMember::where('user_id', $membro->id)->delete();
    membroCasoEstudio($this->admin, 'Caio', 'Lima');
    $this->getJson(CASOS_ESTUDIO."/resumo/$dela")->assertOk()->assertJsonPath('responsavel.id', $u);
});

it('nunca lê nem altera caso de outra conta, nem pela busca nos achados', function () {
    $u = $this->admin->id;
    $outra = User::factory()->create(['is_admin' => true]);
    $alheio = casoEstudio($outra->id, '52998224725', 'Alheio', 0, ['nota' => 'Da outra conta']);
    resultadoCasoEstudio($outra->id, '52998224725', ['cadastro_quod' => ['registros' => [
        ['tipo' => 'Endereço', 'contato' => 'Rua das Acácias, 210, Campinas/SP', 'visto_em' => '10/12/2026'],
    ]]]);
    casoEstudio($u, '52998224725', 'Meu caso');
    $antes = DB::table('investigacao_painel')->get();
    $this->patchJson(CASOS_ESTUDIO."/caso/$alheio", ['arquivado' => true])->assertNotFound();
    expect(DB::table('investigacao_painel')->get())->toEqual($antes);
    $this->getJson(LISTA_CASOS.'1&q=acacias')->assertOk()->assertJsonCount(0, 'casos');
    $this->getJson(LISTA_CASOS.'1&situacao=arquivados')->assertOk()->assertJsonCount(0, 'casos');
    $this->actingAs($outra);
    DB::table('investigacao_painel')->where('investigacao_id', $alheio)->update(['layout' => json_encode(['arquivado' => ['em' => now()->toISOString()]])]);
    $this->actingAs($this->admin)->getJson(LISTA_CASOS.'1')->assertOk()->assertJsonPath('contagens.arquivados', 0)
        ->assertJsonCount(1, 'casos');
});

it('acha o caso pelo endereço, empresa, CNPJ, placa, processo e matrícula achados, numa leitura só', function () {
    $u = $this->admin->id;
    $marina = casoEstudio($u, '52998224725', 'Cobrança');
    resultadoCasoEstudio($u, '52998224725', [
        'cadastro_quod' => ['registros' => [['tipo' => 'Endereço', 'contato' => 'Rua das Acácias, 210, Campinas/SP', 'visto_em' => '10/12/2026']]],
        'participacao_societaria' => ['participacoes' => [['razao_social' => 'Horizonte Serviços LTDA', 'cnpj' => '19131243000197']]],
    ], 2);
    $pedro = casoEstudio($u, '11144477735', 'Localizar');
    resultadoCasoEstudio($u, '11144477735', [
        'historico_veicular' => ['placa' => 'BRA2E19', 'marca_modelo' => 'Fiat Uno'],
        'datajud' => ['processos' => [['numero_processo' => '1001234-56.2024.8.26.0100', 'classe' => 'Execução Fiscal']]],
        'pesquisa_previa_bens' => ['imoveis' => [['matricula' => '4521', 'cartorio' => '2º RI de Campinas', 'uf' => 'SP']]],
    ], 1);
    $mercado = casoEstudio($u, '11222333000181', 'Due Diligence');
    resultadoCasoEstudio($u, '11222333000181', ['cadastro' => ['razao_social' => 'Mercado Bom Preço LTDA',
        'endereco' => ['tipo_logradouro' => 'RUA', 'logradouro' => 'DAS PALMEIRAS', 'numero' => '55', 'municipio' => 'SOROCABA', 'uf' => 'SP']]]);
    $buscar = function (string $q, int $caso, ?string $achado) {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson(LISTA_CASOS.'1&q='.urlencode($q))->assertOk()->assertJsonCount(1, 'casos')
            ->assertJsonPath('casos.0.id', $caso)->assertJsonPath('casos.0.achado_busca.valor', $achado)
            ->assertJsonPath('contagens.todos', 1);
        expect(collect(DB::getQueryLog())->pluck('query')->filter(fn ($sql) => str_contains($sql, 'as previas_estudio')))->toHaveCount(1);
        DB::disableQueryLog();
    };
    $buscar('acacias', $marina, 'Rua das Acácias, 210, Campinas/SP');
    $buscar('Horizonte', $marina, 'Horizonte Serviços LTDA, 19.131.243/0001-97');
    $buscar('19.131.243/0001-97', $marina, 'Horizonte Serviços LTDA, 19.131.243/0001-97');
    $buscar('bra-2e19', $pedro, 'Placa BRA2E19, Fiat Uno');
    $buscar('1001234-56.2024', $pedro, 'Processo 1001234-56.2024.8.26.0100, Execução Fiscal');
    $buscar('4521', $pedro, 'Matrícula 4521, 2º RI de Campinas, SP');
    $buscar('Palmeiras', $mercado, 'RUA DAS PALMEIRAS, 55, SOROCABA/SP');
    // Quem casa pelo nome não ganha o Achado na Busca.
    $buscar('Cobrança', $marina, null);
    $this->getJson(LISTA_CASOS.'1&q=acacias')->assertJsonPath('casos.0.achado_busca.chave', 'cadastro_quod');
    $this->getJson(LISTA_CASOS.'1&q=Rua das Flores')->assertOk()->assertJsonCount(0, 'casos');
});

it('só devolve a leitura quando pedida e marca o Novo com o visto anterior de quem lê', function () {
    $u = $this->admin->id;
    $doc = '52998224725';
    $id = casoEstudio($u, $doc, 'Exemplo', 9);
    resultadoCasoEstudio($u, $doc, ['protestos' => ['nada_consta' => true]], 3);
    $url = CASOS_ESTUDIO.'/resumo/'.$id;

    $this->getJson($url)->assertOk()->assertJsonMissingPath('leitura');
    $this->assertDatabaseCount('investigacao_painel', 0);
    $primeira = $this->getJson($url.'?leitura=1')->assertOk()->assertJsonPath('leitura.raiz.documento', $doc)
        ->assertJsonPath('leitura.valor_divida', null)->json('leitura');
    expect(array_column(array_merge($primeira['perguntas'], $primeira['mais_perguntas']), 'novo'))->not->toContain(true)
        ->and(marcasDoCaso($id)['visto'])->toBe([$u => now()->toISOString()]);

    $this->travel(2)->minutes();
    resultadoCasoEstudio($u, $doc, ['protestos' => ['nada_consta' => true]]);
    $novo = fn () => collect($this->getJson($url.'?leitura=1')->assertOk()->json('leitura'))->only(['perguntas', 'mais_perguntas'])
        ->flatten(1)->firstWhere('familia', 'dividas')['novo'];
    $this->travel(1)->minute();
    expect($novo())->toBeTrue();
    expect($novo())->toBeFalse();
});

it('marca como visto o instante anterior à leitura, para o resultado que chega durante ela', function () {
    $u = $this->admin->id;
    $doc = '52998224725';
    $id = casoEstudio($u, $doc, 'Exemplo', 9);
    resultadoCasoEstudio($u, $doc, ['protestos' => ['nada_consta' => true]], 3);
    $antes = now()->toISOString();
    $andou = false;
    // O relógio anda enquanto a leitura consulta os resultados.
    DB::listen(function ($query) use (&$andou) {
        if (! $andou && str_contains($query->sql, 'consulta_resultados')) {
            $andou = true;
            $this->travel(1)->minute();
        }
    });
    $this->getJson(CASOS_ESTUDIO."/resumo/$id?leitura=1")->assertOk();
    expect($andou)->toBeTrue()->and(marcasDoCaso($id)['visto'])->toBe([$u => $antes]);
});

it('guarda o visto de cada pessoa, sem um apagar o Resultado Novo do outro, e usa o visto antigo como reserva', function () {
    $u = $this->admin->id;
    $membro = membroCasoEstudio($this->admin);
    $doc = '52998224725';
    $agora = now()->toISOString();
    $id = casoEstudio($u, $doc, 'Exemplo', 9, ['visto' => [$membro->id => $agora]]);
    resultadoCasoEstudio($u, $doc, ['cadastro_pf' => ['situacao_cadastral' => 'Regular']], 1);
    $antigo = casoEstudio($u, '11144477735', 'Antigo', 9, ['visto_em' => $agora]);
    resultadoCasoEstudio($u, '11144477735', ['cadastro_pf' => ['situacao_cadastral' => 'Regular']], 1);
    $situacoes = fn () => collect($this->getJson(LISTA_CASOS.'1')->assertOk()->json('casos'))->pluck('situacao', 'id')->all();

    // O membro já viu; o titular não. O caso antigo só tem `visto_em`.
    expect($situacoes())->toEqual([$id => 'novidade', $antigo => 'andamento']);
    $this->travel(1)->minute();
    $this->getJson(CASOS_ESTUDIO.'/resumo/'.$id.'?leitura=1')->assertOk();
    expect(marcasDoCaso($id)['visto'])->toEqual([$membro->id => $agora, $u => now()->toISOString()])
        ->and($situacoes())->toEqual([$id => 'andamento', $antigo => 'andamento']);
});

it('devolve todos os fatos da linha sem marcar a leitura, e não quebra no caso sem CPF ou CNPJ', function () {
    $u = $this->admin->id;
    $doc = '52998224725';
    $id = casoEstudio($u, $doc, 'Exemplo', 9);
    $resultado = resultadoCasoEstudio($u, $doc, ['cadastro_quod' => ['registros' => [
        ['tipo' => 'Endereço', 'contato' => 'Rua das Acácias, 210, Campinas/SP', 'visto_em' => '10/12/2026'],
    ]], 'protestos' => ['registros' => [['data_protesto' => '2025-08-19', 'valor_protestado' => 7340]]]], 1);
    $resposta = $this->getJson(CASOS_ESTUDIO."/resumo/$id/linha")->assertOk()->assertJsonStructure(['eventos', 'total', 'provas']);
    // A gaveta abre a prova pelo lote do resultado, e sabe de quem ele é.
    expect($this->getJson(CASOS_ESTUDIO."/resumo/$id?leitura=1")->json("leitura.provas.{$resultado->id}"))
        ->toBe(['lote' => $resultado->consulta_lote_id, 'documento' => $doc]);
    expect($resposta->headers->get('Cache-Control'))->toContain('private', 'no-store')
        ->and($resposta->json('total'))->toBe(count($resposta->json('eventos')))
        ->toBe($this->getJson(CASOS_ESTUDIO."/resumo/$id?leitura=1")->json('leitura.linha.total'))
        ->and($resposta->json("provas.{$resultado->id}"))->toBe(['lote' => $resultado->consulta_lote_id, 'documento' => $doc]);
    DB::table('investigacao_painel')->delete();
    $this->getJson(CASOS_ESTUDIO."/resumo/$id/linha")->assertOk();
    $this->assertDatabaseCount('investigacao_painel', 0);

    $semDocumento = DB::table('investigacoes')->insertGetId(['user_id' => $u, 'nome' => 'Só Nome', 'alvo_tipo' => 'nome',
        'alvo_nome' => 'Maria Souza', 'alvo_nome_canonico' => 'MARIA SOUZA']);
    $this->getJson(CASOS_ESTUDIO."/resumo/$semDocumento?leitura=1")->assertOk()->assertJsonPath('leitura', null);
    $this->getJson(CASOS_ESTUDIO."/resumo/$semDocumento/linha")->assertOk()->assertExactJson(['eventos' => [], 'total' => 0]);
});

it('diz a fonte, a data e a prova do bem de outra pessoa do caso', function () {
    $u = $this->admin->id;
    [$doc, $outro] = ['52998224725', '11144477735'];
    $id = casoEstudio($u, $doc, 'Exemplo');
    $pessoa = DB::table('pessoas')->insertGetId(['user_id' => $u, 'documento' => $outro, 'nome' => 'João Souza']);
    DB::table('investigacao_pessoa')->insert(['user_id' => $u, 'investigacao_id' => $id, 'pessoa_id' => $pessoa, 'raiz' => false]);
    $resultado = resultadoCasoEstudio($u, $outro, ['historico_veicular' => ['veiculos' => [['placa' => 'FTR4E21']]]], 1);
    BemEncontrado::create(['user_id' => $u, 'alvo_tipo' => 'participante', 'alvo_documento' => $outro, 'tipo' => Bem::TIPO_VEICULO, 'identificador' => 'FTR4E21',
        'chave_bem' => 'FTR4E21', 'vinculo' => Bem::VINCULO_PROPRIETARIO, 'confianca' => Bem::CONFIANCA_INDICIO,
        'fonte' => 'historico_veicular', 'consultado_em' => now()]);

    $leitura = $this->getJson(CASOS_ESTUDIO."/resumo/$id?leitura=1")->assertOk()->json('leitura');
    expect($leitura['bens']['outros'][0])->toMatchArray(['prova' => "{$resultado->id}:historico_veicular",
        'fonte' => NomeFonte::de('historico_veicular'), 'data' => HoraBr::de($resultado->consultado_em, 'd/m/Y')])
        ->and($leitura['provas'][$resultado->id])->toBe(['lote' => $resultado->consulta_lote_id, 'documento' => $outro]);
});

it('grava e apaga o valor da dívida, recusa negativo e texto', function () {
    $u = $this->admin->id;
    $id = casoEstudio($u, '52998224725', 'Cobrança', 1, ['nota' => 'fica']);
    $url = CASOS_ESTUDIO.'/caso/'.$id;
    $gravado = ['centavos' => 5200000, 'por' => $u, 'em' => now()->toISOString()];

    $this->patchJson($url, ['valor_divida' => 5200000])->assertOk()->assertJsonPath('valor_divida.centavos', 5200000);
    expect(marcasDoCaso($id)['valor_divida'])->toEqual($gravado)
        ->and(marcasDoCaso($id)['nota'])->toBe('fica');
    expect($this->getJson(CASOS_ESTUDIO."/resumo/$id?leitura=1")->assertOk()->json('leitura.valor_divida'))->toEqual($gravado);
    // Outra marca não apaga o valor.
    $this->patchJson($url, ['arquivado' => true])->assertOk()->assertJsonPath('valor_divida.centavos', 5200000);
    foreach ([-1, 'muito', 100000000001, 10.5, '100', true, false] as $ruim) {
        $this->patchJson($url, ['valor_divida' => $ruim])->assertUnprocessable()->assertJsonValidationErrors('valor_divida');
    }
    $this->patchJson($url, [])->assertUnprocessable();
    $this->patchJson($url, ['valor_divida' => null])->assertOk()->assertJsonPath('valor_divida', null);
    expect(marcasDoCaso($id))->not->toHaveKey('valor_divida')->toHaveKey('arquivado');
});

it('põe no Rastro quem arquivou, desarquivou, trocou o responsável e mudou o valor da dívida', function () {
    $this->admin->forceFill(['name' => 'ANA', 'sobrenome' => 'SOUZA'])->save();
    $membro = membroCasoEstudio($this->admin);
    $id = casoEstudio($this->admin->id, '52998224725', 'Cobrança');
    $url = CASOS_ESTUDIO.'/caso/'.$id;
    $gestao = fn () => collect($this->getJson(CASOS_ESTUDIO."/resumo/$id?leitura=1")->assertOk()->json('leitura.rastro'))
        ->whereIn('tipo', ['arquivo', 'responsavel', 'valor'])->values();

    // Escolher quem já é o responsável, desarquivar o que não está arquivado e apagar valor inexistente não mudam nada.
    foreach ([['responsavel' => $this->admin->id], ['arquivado' => false], ['valor_divida' => null]] as $igual) {
        $this->patchJson($url, $igual)->assertOk();
    }
    expect($gestao())->toBeEmpty();

    foreach ([['arquivado' => true], ['arquivado' => true], ['arquivado' => false], ['responsavel' => $membro->id],
        ['responsavel' => $membro->id], ['valor_divida' => 5200000], ['valor_divida' => 5200000], ['valor_divida' => null]] as $mudanca) {
        $this->travel(1)->minutes();
        $this->patchJson($url, $mudanca)->assertOk();
    }
    $registros = $gestao();
    expect($registros->pluck('titulo')->all())->toBe(['Valor da Dívida Removido', 'Valor da Dívida Alterado',
        'Responsável Definido', 'Caso Desarquivado', 'Caso Arquivado'])
        ->and($registros->pluck('quem')->unique()->all())->toBe(['Ana Souza'])
        ->and($registros[1]['meta'])->toBe(App\Support\Dinheiro::brl(52000))
        ->and($registros[2]['detalhe'])->toBe('Bruna Costa');

    // Quem saiu da conta deixa de ter o nome exibido, e o registro continua.
    App\Models\AccountMember::where('user_id', $membro->id)->delete();
    expect($gestao()[2])->toMatchArray(['titulo' => 'Responsável Definido', 'detalhe' => null]);
});

it('não lê nem grava o caso de outra conta', function () {
    $outra = User::factory()->create();
    $id = casoEstudio($outra->id, '52998224725', 'Alheio');
    $this->getJson(CASOS_ESTUDIO."/resumo/$id?leitura=1")->assertNotFound();
    $this->getJson(CASOS_ESTUDIO."/resumo/$id/linha")->assertNotFound();
    $this->patchJson(CASOS_ESTUDIO."/caso/$id", ['valor_divida' => 100])->assertNotFound();
    $this->assertDatabaseCount('investigacao_painel', 0);
});

it('leva cada porta ao Resumo: casos da pessoa na lista e na ficha, e a Próxima Ação na lista', function () {
    $u = $this->admin->id;
    $doc = '52998224725';
    $antigo = casoEstudio($u, $doc, 'Cobrança', 3, ['tarefa' => 'Avaliar a doação']);
    $pessoa = DB::table('pessoas')->where(['user_id' => $u, 'documento' => $doc])->value('id');
    $outro = DB::table('investigacoes')->insertGetId(['user_id' => $u, 'nome' => 'Compra de Imóvel', 'updated_at' => now()]);
    DB::table('investigacao_pessoa')->insert([
        ['user_id' => $u, 'investigacao_id' => $antigo, 'pessoa_id' => $pessoa, 'raiz' => true],
        ['user_id' => $u, 'investigacao_id' => $outro, 'pessoa_id' => $pessoa, 'raiz' => false],
    ]);
    DB::table('pessoa_origens')->insert([
        'user_id' => $u, 'pessoa_id' => $pessoa, 'tipo' => 'manual', 'referencia' => 'cadastro',
        'papel' => 'Alvo', 'fonte' => 'Cadastro manual', 'evento' => hash('sha256', 'portas'), 'created_at' => now(),
    ]);
    $esperado = [['id' => $antigo, 'nome' => 'Cobrança'], ['id' => $outro, 'nome' => 'Compra de Imóvel']];
    $this->getJson(CASOS_ESTUDIO.'/lista?modo=lista')->assertOk()->assertJsonPath('pessoas.0.casos_lista', $esperado);
    $this->getJson(CASOS_ESTUDIO.'/ficha/'.$pessoa)->assertOk()->assertJsonPath('casos', $esperado);
    $lista = collect($this->getJson(CASOS_ESTUDIO.'/lista?modo=casos&page=1')->assertOk()->json('casos'))->keyBy('id');
    expect($lista[$antigo]['tarefa'])->toBe('Avaliar a doação');
});

it('atribui as consultas ao autor registrado da conta e mantém o histórico datado', function () {
    $dono = $this->admin->id;
    $doc = '52998224725';
    $casoId = casoEstudio($dono, $doc, 'Cobrança');
    DB::table('investigacoes')->where('id', $casoId)->update(['created_at' => now()->subDays(3)]);
    $this->getJson(CASOS_ESTUDIO."/resumo/$casoId")->assertOk();
    $conta = App\Models\Account::where('owner_user_id', $dono)->firstOrFail();
    $membro = User::factory()->create(['name' => 'ANA', 'sobrenome' => 'SOUZA']);
    $estranho = User::factory()->create(['name' => 'Nome Estranho']);
    $conta->members()->create(['user_id' => $membro->id, 'papel' => App\Models\AccountMember::PAPEL_ADMIN]);
    $autor = fn ($r, $u) => App\Models\AccountActivityLog::create([
        'account_id' => $conta->id, 'actor_user_id' => $u, 'acao' => App\Support\TrilhaConta::CONSULTA_CRIADA,
        'subject_type' => ConsultaLote::class, 'subject_id' => $r->consulta_lote_id,
    ]);
    $r = resultadoCasoEstudio($dono, $doc, ['pgfn_devedores' => ['total_registros' => 0]], 1);
    $autor($r, $membro->id);
    $s = resultadoCasoEstudio($dono, $doc, ['pesquisa_previa_bens' => ['total_registros' => 0]], 2);
    $autor($s, $estranho->id);

    DB::enableQueryLog();
    $rastro = collect($this->getJson(CASOS_ESTUDIO."/resumo/$casoId?leitura=1")->assertOk()->json('leitura.rastro'));
    $esperados = $rastro->where('tipo', 'consulta')->keyBy('prova');
    expect($esperados[$r->id.':pgfn_devedores']['quem'])->toBe('Ana Souza')
        ->and($esperados[$s->id.':pesquisa_previa_bens']['quem'])->toBeNull()
        ->and($rastro->firstWhere('tipo', 'caso_criado')['quem'])->toBeNull();
    $queries = collect(DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], "'ficha' as tipo"));
    expect($queries)->toHaveCount(1);
    if (getenv('EXPLAIN_RASTRO')) {
        $q = $queries->first();
        foreach (DB::select('EXPLAIN (ANALYZE, BUFFERS) '.$q['query'], $q['bindings']) as $linha) {
            fwrite(STDERR, $linha->{'QUERY PLAN'}.PHP_EOL);
        }
    }
});

it('registra criação de caso e anotação e conserva as ações do caso por mais de 120 dias', function () {
    $caso = $this->postJson(CASOS_ESTUDIO.'/novo', [
        'documento' => '52998224725', 'nome' => 'Caso com trilha', 'finalidade' => 'Cobrança de Dívida',
    ])->assertOk()->json();
    $this->putJson(CASOS_ESTUDIO.'/caso/'.$caso['id'], [
        'revisao' => $caso['revisao'], 'resumo' => true, 'layout' => ['nota' => 'Anotação do caso'],
    ])->assertOk();

    $logs = App\Models\AccountActivityLog::where('subject_type', App\Models\Investigacao::class)->where('subject_id', $caso['id']);
    expect($logs->pluck('acao')->all())->toContain('caso_criado', 'caso_pessoa_entrou', 'caso_anotacao_criada');
    $logs->update(['created_at' => now()->subDays(121)]);
    $this->artisan('trilha:podar', ['--dias' => 120, '--dias-auditoria' => 730])->assertSuccessful();
    expect($logs->count())->toBe(3);
});

it('mostra o horário local do vínculo antigo e ordena com os fatos gravados em UTC', function () {
    DB::statement("set local time zone 'America/Sao_Paulo'");
    $u = $this->admin->id;
    $doc = '52998224725';
    $caso = casoEstudio($u, $doc, 'Com Horário');
    $pessoa = DB::table('pessoas')->where(['user_id' => $u, 'documento' => $doc])->value('id');
    DB::table('investigacoes')->where('id', $caso)->update(['created_at' => '2026-12-20 15:00:00']);
    DB::table('investigacao_pessoa')->insert([
        'user_id' => $u, 'investigacao_id' => $caso, 'pessoa_id' => $pessoa, 'raiz' => true,
        'created_at' => '2026-12-20 12:30:00',
    ]);

    $rastro = $this->getJson(CASOS_ESTUDIO."/resumo/$caso?leitura=1")->assertOk()->json('leitura.rastro');
    expect(array_column($rastro, 'tipo'))->toBe(['pessoa_entrou', 'caso_criado'])
        ->and($rastro[0])->toMatchArray(['quando' => '20/12/2026 12:30', 'quem' => null]);
});

it('grava a inclusão da rede sem autor em lote e passa a ler o nome atual da ficha', function () {
    $u = $this->admin->id;
    $doc = '52998224725';
    $caso = casoEstudio($u, $doc, 'Com Rede');
    $pessoa = DB::table('pessoas')->where(['user_id' => $u, 'documento' => $doc])->value('id');
    DB::enableQueryLog();
    $this->postJson(CASOS_ESTUDIO."/resumo/$caso/ligacoes")->assertOk();
    $inserts = collect(DB::getQueryLog())->filter(fn ($q) => str_starts_with($q['query'], 'insert into "account_activity_logs"')
        && in_array(App\Support\TrilhaConta::CASO_PESSOA_ENTROU, $q['bindings'], true));
    expect($inserts)->toHaveCount(1);

    $registro = App\Models\AccountActivityLog::where('subject_id', $caso)->where('acao', App\Support\TrilhaConta::CASO_PESSOA_ENTROU)->firstOrFail();
    expect($registro->actor_user_id)->toBeNull()
        ->and($registro->detalhes)->toMatchArray(['pessoa_id' => $pessoa, 'papel' => 'Alvo', 'automatico' => true])
        ->and(array_keys($registro->detalhes))->toEqualCanonicalizing(['pessoa_id', 'papel', 'automatico']);
    $entrada = fn () => collect($this->getJson(CASOS_ESTUDIO."/resumo/$caso?leitura=1")->assertOk()->json('leitura.rastro'))->firstWhere('tipo', 'pessoa_entrou');
    DB::table('pessoas')->where('id', $pessoa)->update(['nome' => 'Nome Atual']);
    expect($entrada())->toMatchArray(['titulo' => 'Nome Atual Entrou no Caso pela Rede', 'quem' => null]);

    $registro->update(['detalhes' => $registro->detalhes + ['nome' => 'Nome Antigo', 'documento' => $doc]]);
    DB::table('pessoas')->where('id', $pessoa)->delete();
    expect($entrada())->toMatchArray(['titulo' => 'Pessoa Removida do Caso', 'quem' => null]);
});

it('preserva a transação do caso quando a trilha falha no PostgreSQL', function () {
    $caso = casoEstudio($this->admin->id, '52998224725', 'Com Savepoint');
    $this->getJson(CASOS_ESTUDIO."/resumo/$caso")->assertOk();
    $contexto = app(App\Support\AccountContext::class);
    $ator = clone $contexto->actor();
    $ator->id = 99999999;
    $this->app->instance(App\Support\AccountContext::class, new App\Support\AccountContext(
        $ator, $contexto->owner(), $contexto->account(), $contexto->membership(),
    ));

    DB::transaction(function () use ($caso) {
        App\Support\TrilhaConta::registrarCaso($this->admin->id, $caso, App\Support\TrilhaConta::CASO_ANOTACAO_CRIADA);
        DB::table('investigacoes')->where('id', $caso)->update(['nome' => 'Operação Preservada']);
    });
    expect(DB::table('investigacoes')->where('id', $caso)->value('nome'))->toBe('Operação Preservada')
        ->and(App\Models\AccountActivityLog::where('acao', App\Support\TrilhaConta::CASO_ANOTACAO_CRIADA)->exists())->toBeFalse();
});

it('mostra a conclusão da leitura da matrícula só no caso vinculado ao resultado', function () {
    $u = $this->admin->id;
    $doc = '52998224725';
    $caso = casoEstudio($u, $doc, 'Com Matrícula');
    $outroCaso = casoEstudio($u, $doc, 'Outra Investigação');
    $pessoa = DB::table('pessoas')->where(['user_id' => $u, 'documento' => $doc])->value('id');
    $conta = app(App\Services\Accounts\AccountService::class)->ensureForOwner($this->admin)->account_id;
    $resultado = resultadoCasoEstudio($u, $doc, ['registradores_matricula' => ['matricula' => '42']]);
    $leitura = App\Models\MatriculaLeitura::create([
        'user_id' => $u, 'account_id' => $conta, 'consulta_resultado_id' => $resultado->id,
        'arquivo_path' => 'exemplo.pdf', 'arquivo_sha256' => str_repeat('a', 64), 'status' => 'concluida',
        'leitura' => ['imovel' => ['matricula' => '42'], 'lida_em' => '2026-12-19T01:30:00.000Z'],
    ]);
    DB::table('matricula_leituras')->where('id', $leitura->id)->update(['updated_at' => '2026-12-21 15:00:00']);
    DB::table('pessoa_origens')->insert(app(App\Services\Investigacao\AcervoInvestigativo::class)->origem(
        $u, $pessoa, 'resultado', (string) $resultado->id, 'registradores_matricula', 'Matrícula Lida', $caso, null,
    ));

    $matriculas = fn ($id) => collect($this->getJson(CASOS_ESTUDIO."/resumo/$id?leitura=1")->assertOk()->json('leitura.rastro'))->where('tipo', 'matricula_lida');
    expect($matriculas($caso)->sole())->toMatchArray(['meta' => 'Matrícula 42', 'quando' => '18/12/2026 22:30'])
        ->and($matriculas($outroCaso))->toBeEmpty();
});
