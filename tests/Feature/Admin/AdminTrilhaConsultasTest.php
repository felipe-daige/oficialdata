<?php

use App\Models\User;
use App\Services\Admin\TrilhaConsultasService;
use App\Services\Consultas\Dto\ResultadoFonte;
use App\Services\Consultas\Persistencia\PersistenciaCnpj;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

it('inclui lotes executados em conta compartilhada sem duplicar contagens ou depender do vínculo atual', function () {
    $executor = User::factory()->create(['email' => 'executor@compartilhada.test']);
    foreach ([-3.0, 3.0] as $valor) {
        \App\Models\SaldoTransacao::create([
            'user_id' => $this->clienteUserId, 'actor_user_id' => $executor->id,
            'source_type' => \App\Models\ConsultaLote::class, 'source_id' => $this->loteId,
            'amount' => $valor, 'balance_after' => 20, 'type' => $valor < 0 ? 'consulta_lote' : 'consulta_refund',
        ]);
    }
    [$outroLote] = montarLoteParticipante();
    $trilha = app(TrilhaConsultasService::class);
    $filtro = ['user' => $executor->id];
    expect($trilha->lotes($filtro)->total())->toBe(1)
        ->and($trilha->linhasDosLotes($filtro)->pluck('lote_id')->unique()->all())->toBe([$this->loteId])
        ->and((int) $trilha->resumo($filtro)->lotes)->toBe(1)
        ->and($trilha->usuariosDaTrilha()->firstWhere('id', $executor->id)->lotes)->toBe(1);
    $this->actingAs($this->admin)->get('/app/admin/consultas?gaveta=trilha&user='.$executor->id)
        ->assertOk()->assertSee('executor@compartilhada.test')->assertSee('membro, conta de');
    DB::table('consulta_lotes')->where('id', $this->loteId)->update(['status' => 'processando']);
    expect($trilha->emAndamento($filtro)->pluck('id')->all())->toContain($this->loteId)->not->toContain($outroLote);
});

it('exibe autoria somente quando o executor difere do titular', function () {
    $dono = User::findOrFail($this->clienteUserId);
    $dono->update(['name' => 'Mariana Titular']);
    $quem = function () {
        $html = $this->actingAs($this->admin)->get('/app/admin/consultas?gaveta=trilha&lote='.$this->loteId)->assertOk()->getContent();
        preg_match('/<td[^>]*data-col="quem"[^>]*>(.*?)<\/td>/s', $html, $bloco);
        expect($bloco)->not->toBeEmpty();

        return preg_replace('/\s+/', ' ', strip_tags($bloco[1]));
    };

    // API sem autoria individual registrada: o dono é quem pediu.
    DB::table('consulta_lotes')->where('id', $this->loteId)->update(['origem' => 'api']);
    expect($quem())->toContain('Mariana Titular')->toContain('dono da conta')->not->toContain('membro');

    $executor = User::factory()->create(['name' => 'Cecília Assento']);
    \App\Models\SaldoTransacao::create([
        'user_id' => $dono->id, 'actor_user_id' => $executor->id,
        'source_type' => \App\Models\ConsultaLote::class, 'source_id' => $this->loteId,
        'amount' => -3.0, 'balance_after' => 20, 'type' => 'consulta_lote',
    ]);
    expect($quem())->toContain('Cecília Assento')->toContain('membro, conta de Mariana Titular');

    // Quem executou foi o próprio dono: a conta não se repete.
    DB::table('credit_transactions')->where('actor_user_id', $executor->id)->update(['actor_user_id' => $dono->id]);
    expect($quem())->toContain('Mariana Titular')->toContain('dono da conta')->not->toContain('membro');
});

it('a linha do pedido traz quando, quem, resultado, tempo, custo, cobrado e margem', function () {
    $this->actingAs($this->admin)->get('/app/admin/consultas?gaveta=trilha')->assertOk()
        // Quem pediu antes do alvo (Felipe, 21/10/2026).
        ->assertSeeInOrder(['data-consulta-lote="'.$this->loteId.'"', 'data-col="quando"', 'data-col="quem"', 'data-col="pedido"',
            'data-col="resultado"', 'data-col="tempo"', 'data-col="custo"', 'data-col="cobrado"', 'data-col="margem"'], false)
        ->assertSee('<b>1</b> Entregue', false)
        ->assertDontSee('Horários e tempos');
});

it('fonte de duas etapas mostra um tempo e a legenda, não o bloco de etapas', function () {
    $t0 = now()->subHour()->startOfSecond();
    DB::table('consulta_lotes')->where('id', $this->loteId)->update(['status' => 'concluido', 'created_at' => $t0, 'processado_em' => $t0->copy()->addSeconds(38)]);
    (new PersistenciaCnpj)->gravar($this->loteId, 'participante', $this->participanteId, new ResultadoFonte(
        chave: 'registradores_certidao_direta', dados: ['registradores_certidao_direta' => ['status_consulta' => 'EMITIDA']],
        status: 'sucesso', custoCreditos: 34.37, billable: true, codigo: 200,
    ));
    \App\Models\CertidaoPedido::create([
        'user_id' => $this->clienteUserId, 'participante_id' => $this->participanteId,
        'alvo_tipo' => 'participante', 'alvo_documento' => '19131243000197',
        'consulta_lote_id' => $this->loteId, 'tipo' => 'registradores_certidao_direta',
        'slug_obter' => 'ri/certidao/conferir', 'estado' => \App\Models\CertidaoPedido::BAIXADA,
        'arquivo_path' => 'teste.pdf', 'solicitado_em' => $t0->copy()->addSeconds(38), 'concluido_em' => $t0->copy()->addSeconds(340),
    ]);

    $this->actingAs($this->admin)->get('/app/admin/consultas?gaveta=trilha&lote='.$this->loteId)->assertOk()
        ->assertSee('pedido 38,0 s · resultado não medido')
        ->assertSee('5 min 40 s')
        ->assertDontSee('Repasse:');
});

it('registra autoria de consultas sem débito e permite encontrá-las após sair da equipe', function () {
    $owner = User::findOrFail($this->clienteUserId);
    $conta = app(\App\Services\Accounts\AccountService::class)->ensureForOwner($owner)->account;
    $ator = User::factory()->create();
    $membro = \App\Models\AccountMember::create([
        'account_id' => $conta->id, 'user_id' => $ator->id, 'papel' => 'operador',
    ]);
    app()->instance(\App\Support\AccountContext::class, new \App\Support\AccountContext($ator, $owner, $conta, $membro));
    $lote = \App\Models\ConsultaLote::create([
        'user_id' => $owner->id, 'status' => 'pendente', 'fontes_selecionadas' => ['cadastro'],
        'total_participantes' => 1, 'creditos_cobrados' => 0, 'tab_id' => 'gratis-compartilhado',
    ]);
    app()->forgetInstance(\App\Support\AccountContext::class);
    $membro->delete();
    $this->assertDatabaseHas('account_activity_logs', [
        'actor_user_id' => $ator->id, 'subject_id' => $lote->id, 'acao' => 'consulta_criada',
    ]);
    expect(app(TrilhaConsultasService::class)->emAndamento(['user' => $ator->id])->pluck('id')->all())->toBe([$lote->id]);
});

/**
 * Trilha das consultas de TODOS os usuários (uma linha por fonte).
 *
 * Existe porque o operador não entra na conta do cliente: quando alguém liga dizendo "a consulta
 * não veio", a única evidência era o log de aplicação. Aqui a fonte e o código do provedor ficam
 * na mesma linha do usuário que pagou por ela.
 */
/**
 * Uma chamada faturada pelo fornecedor, no ledger, amarrada ao lote — o que `ProcessarConsultaJob`
 * passou a gravar em 08/09/2026 marcando o contexto no `RegistroCustoProvedor`.
 */
function lancarCustoProvedor(int $loteId, string $fonte, float $reais): void
{
    DB::table('provedor_custos')->insert([
        'provedor' => 'infosimples', 'slug' => 'x/'.$fonte, 'fonte_chave' => $fonte,
        'custo_reais' => $reais, 'billable' => true, 'code' => 200, 'status' => 'sucesso',
        'consulta_lote_id' => $loteId, 'origem' => 'consulta', 'created_at' => now(),
    ]);
}

/**
 * O débito do lote no ledger, com a fatia promocional já rateada. Sem ele a receita do lote não
 * é medida: `creditos_cobrados` diz quanto saiu do saldo, não se esse saldo era dinheiro.
 */
function debitarLoteNaTrilha(int $loteId, int $userId, float $valor, float $promocional = 0.0): void
{
    DB::table('credit_transactions')->insert([
        'user_id' => $userId, 'amount' => -$valor, 'balance_after' => 0, 'type' => 'consulta_lote',
        'source_type' => \App\Models\ConsultaLote::class, 'source_id' => $loteId,
        'valor_promocional' => -$promocional, 'saldo_promocional_apos' => 0,
        'created_at' => now(), 'updated_at' => now(),
    ]);
}

beforeEach(function () {
    $this->admin = User::factory()->create(['is_admin' => true]);
    [$this->loteId, $this->participanteId, $this->clienteUserId] = montarLoteParticipante();

    $p = new PersistenciaCnpj;
    $p->gravar($this->loteId, 'participante', $this->participanteId, new ResultadoFonte(
        chave: 'cnd_federal',
        dados: ['cnd_federal' => ['status' => 'REGULAR'], 'consultas_realizadas' => ['cnd_federal']],
        status: 'sucesso', custoCreditos: 0.40, billable: true, codigo: 200,
    ));
    // Falha: só existe em `_fontes_erro` — nunca entrou em `consultas_realizadas`.
    $p->marcarErroFonte($this->loteId, 'participante', $this->participanteId, 'cnd_estadual', 'integracao', 'erro_participante', 620);
});

it('mostra a fonte, o código e o usuário dono da consulta', function () {
    $this->actingAs($this->admin)->get('/app/admin/consultas?gaveta=trilha')
        ->assertOk()
        ->assertSee('Trilha de Consultas')
        ->assertSee('CND Federal (Receita/PGFN)')
        ->assertSee('200')
        ->assertSee('CND Estadual')
        ->assertSee('620')
        ->assertSee(User::find($this->clienteUserId)->email);
});

it('nega a tela a quem não é operador', function () {
    $this->actingAs(User::factory()->create())->get('/app/admin/consultas/trilha')->assertForbidden();
});

it('lote fechado no protocolo aguarda emissão na trilha, no desfecho e no filtro', function (string $chave, string $estado) {
    DB::table('consulta_lotes')->where('id', $this->loteId)->update(['status' => 'concluido']);
    (new PersistenciaCnpj)->gravar($this->loteId, 'participante', $this->participanteId, new ResultadoFonte(
        chave: $chave, dados: [$chave => ['status_consulta' => 'EM_EMISSAO']],
        status: 'sucesso', custoCreditos: 34.37, billable: true, codigo: 200,
    ));
    $pedido = \App\Models\CertidaoPedido::create([
        'user_id' => $this->clienteUserId, 'participante_id' => $this->participanteId,
        'alvo_tipo' => 'participante', 'alvo_documento' => '19131243000197',
        'consulta_lote_id' => $this->loteId, 'tipo' => 'registradores_certidao',
        'slug_obter' => 'ri/certidao/conferir', 'estado' => $estado, 'solicitado_em' => now(),
    ]);
    $service = app(TrilhaConsultasService::class);
    $filtro = ['lote' => $this->loteId, 'fonte' => $chave];
    $cabecalho = $service->lotes($filtro)->items()[0];
    expect($cabecalho->status)->toBe('concluido')
        ->and($cabecalho->status_label)->toBe('Aguardando Emissão')
        ->and($cabecalho->desfechos)->toBe(['em_emissao' => 1])
        ->and($service->linhasDosLotes($filtro)->sole()->status)->toBe('em_emissao')
        ->and($service->lotes($filtro + ['status' => 'em_emissao'])->total())->toBe(1)
        ->and($service->lotes($filtro + ['status' => 'sucesso'])->total())->toBe(0);
    // Uma fonte síncrona no mesmo lote não apaga o pedido de documento ainda pendente.
    expect($service->lotes(['lote' => $this->loteId, 'fonte' => 'cnd_federal'])->items()[0]->status_label)
        ->toBe('Aguardando Emissão');
    $html = $this->actingAs($this->admin)->get('/app/admin/consultas?gaveta=trilha&lote='.$this->loteId.'&fonte='.$chave)->assertOk();
    $html->assertSee('trilha-status">Aguardando Emissão<', false);

    $pedido->update(['estado' => \App\Models\CertidaoPedido::BAIXADA, 'arquivo_path' => 'teste.pdf']);
    expect($service->lotes($filtro)->items()[0]->status_label)->toBe('concluido')
        ->and($service->linhasDosLotes($filtro)->sole()->status)->toBe('sucesso')
        ->and($service->lotes($filtro + ['status' => 'em_emissao'])->total())->toBe(0);
})->with([
    'própria protocolada' => ['registradores_certidao_direta', 'solicitada'],
    'própria em emissão' => ['registradores_certidao_direta', 'processando'],
    'PDF em persistência' => ['registradores_certidao_direta', 'disponivel'],
    'intenção em envio' => ['registradores_certidao_direta', 'cert_protocolando'],
    'chave comercial' => ['registradores_certidao', 'processando'],
]);

it('bloco legado em emissão não vira sucesso quando não há pedido persistido', function () {
    DB::table('consulta_lotes')->where('id', $this->loteId)->update(['status' => 'concluido']);
    (new PersistenciaCnpj)->gravar($this->loteId, 'participante', $this->participanteId, new ResultadoFonte(
        chave: 'registradores_certidao', dados: ['registradores_certidao' => ['status_consulta' => 'EM_EMISSAO']],
        status: 'sucesso', custoCreditos: 34.37, billable: true, codigo: 200,
    ));
    $service = app(TrilhaConsultasService::class);
    $filtro = ['lote' => $this->loteId, 'fonte' => 'registradores_certidao'];
    expect($service->lotes($filtro)->items()[0]->status_label)->toBe('Aguardando Emissão')
        ->and($service->linhasDosLotes($filtro)->sole()->status)->toBe('em_emissao');
});

it('expande a fonte que só existe em _fontes_erro', function () {
    $linhas = app(TrilhaConsultasService::class)->linhasDosLotes([]);

    expect($linhas->pluck('fonte_chave')->all())
        ->toContain('cnd_federal')
        ->toContain('cnd_estadual');
});

it('lê o código do sucesso em _fontes_meta e o da falha em _fontes_erro', function () {
    $linhas = app(TrilhaConsultasService::class)->linhasDosLotes([])->keyBy('fonte_chave');

    expect($linhas['cnd_federal']->codigo)->toBe(200)
        ->and($linhas['cnd_federal']->status)->toBe('sucesso')
        ->and($linhas['cnd_estadual']->codigo)->toBe(620)
        ->and($linhas['cnd_estadual']->status)->toBe('erro_participante');
});

it('deriva 200 para o histórico gravado antes do _fontes_meta', function () {
    // Resultado legado: fonte em `consultas_realizadas`, sem meta nenhum.
    DB::table('consulta_resultados')->where('consulta_lote_id', $this->loteId)->update([
        'resultado_dados' => json_encode([
            'consultas_realizadas' => ['cndt'],
            'cndt' => ['status' => 'REGULAR'],
        ]),
    ]);

    $linha = app(TrilhaConsultasService::class)->linhasDosLotes([])->firstWhere('fonte_chave', 'cndt');

    expect($linha->codigo)->toBe(200)
        ->and($linha->codigo_derivado)->toBeTrue()
        ->and($linha->status)->toBe('sucesso');
});

it('filtra por usuário', function () {
    [$outroLote, $outroParticipante] = montarLoteParticipante();
    (new PersistenciaCnpj)->gravar($outroLote, 'participante', $outroParticipante, new ResultadoFonte(
        chave: 'cndt', dados: ['cndt' => ['status' => 'REGULAR']], status: 'sucesso', codigo: 200,
    ));

    $linhas = app(TrilhaConsultasService::class)->linhasDosLotes(['user' => $this->clienteUserId]);

    expect($linhas->pluck('user_id')->unique()->all())->toBe([$this->clienteUserId])
        ->and($linhas->pluck('fonte_chave')->all())->not->toContain('cndt');
});

it('filtra por código do provedor', function () {
    $linhas = app(TrilhaConsultasService::class)->linhasDosLotes(['codigo' => 620]);

    expect($linhas->pluck('fonte_chave')->all())->toBe(['cnd_estadual']);
});

it('filtra por fonte', function () {
    $linhas = app(TrilhaConsultasService::class)->linhasDosLotes(['fonte' => 'cnd_federal']);

    expect($linhas->pluck('fonte_chave')->all())->toBe(['cnd_federal']);
});

it('leva o documento do alvo para a linha', function () {
    $linha = app(TrilhaConsultasService::class)->linhasDosLotes([])->first();

    expect($linha->alvo_documento)->toBe('19131243000197')
        ->and($linha->alvo_nome)->toBe('PART')
        ->and($linha->lote_id)->toBe($this->loteId);
});

it('leva do perfil do usuário para a trilha já filtrada nele', function () {
    $alvo = User::find($this->clienteUserId);

    $this->actingAs($this->admin)->get(route('app.admin.cliente', $alvo))
        ->assertOk()
        ->assertSee('/app/admin/consultas?user='.$alvo->id, false);
});

/**
 * Regressão (achada contra o dado de prod, lote 30/08): nem tudo que está no `resultado_dados` é
 * uma fonte consultada. A `CadastroFonte` grava os CAMPOS do cadastro no topo (`capital_social`,
 * `email`) e ainda lista em `consultas_realizadas` os ITENS que entregou (`cnaes`, `qsa`,
 * `situacao_cadastral`) — que não são fontes, são partes de UMA. Sem filtrar, a trilha cobrava do
 * operador a leitura de 7 linhas onde houve 1 consulta, e o filtro por fonte oferecia 45 opções
 * onde existem 10. A autoridade sobre o que é fonte é o `FonteRegistry`.
 */
it('não confunde campo nem item do cadastro com fonte consultada', function () {
    DB::table('consulta_resultados')->where('consulta_lote_id', $this->loteId)->update([
        'resultado_dados' => json_encode([
            'consultas_realizadas' => ['cadastro', 'situacao_cadastral', 'cnaes', 'qsa'],
            'razao_social' => 'EMPRESA X',
            'capital_social' => 1000,
            'email' => 'contato@x.com.br',
            'cnaes' => [['codigo' => '6201-5/01']],
        ]),
    ]);

    $chaves = app(TrilhaConsultasService::class)->linhasDosLotes([])->pluck('fonte_chave');

    expect($chaves->all())->toBe(['cadastro'])
        ->and($chaves)->not->toContain('cnaes')
        ->and($chaves)->not->toContain('qsa')
        ->and($chaves)->not->toContain('capital_social');
});

it('o filtro por fonte só oferece fontes de verdade', function () {
    DB::table('consulta_resultados')->where('consulta_lote_id', $this->loteId)->update([
        'resultado_dados' => json_encode(['consultas_realizadas' => ['cadastro', 'cnaes', 'qsa']]),
    ]);

    expect(app(TrilhaConsultasService::class)->fontesComConsulta()->keys()->all())->toBe(['cadastro']);
});

/**
 * A fonte que saiu do catálogo não some da trilha: o histórico dela ainda tem de ser auditável.
 * `_fontes_meta`/`_fontes_erro` guardam a chave que o DTO usou, então valem por si — o filtro do
 * registry existe só para separar item de fonte dentro de `consultas_realizadas`.
 */
it('mantém na trilha a fonte que saiu do catálogo', function () {
    DB::table('consulta_resultados')->where('consulta_lote_id', $this->loteId)->update([
        'resultado_dados' => json_encode([
            'consultas_realizadas' => ['fonte_descontinuada'],
            '_fontes_meta' => ['fonte_descontinuada' => ['codigo' => 200, 'status' => 'sucesso']],
        ]),
    ]);

    $chaves = app(TrilhaConsultasService::class)->linhasDosLotes([])->pluck('fonte_chave');

    expect($chaves->all())->toBe(['fonte_descontinuada']);
});

/**
 * O crédito sai no PEDIDO, a linha nasce no FIM de cada alvo. No intervalo a trilha dizia
 * "nenhuma consulta" para um lote já debitado — e o operador concluía que o cliente pagou por nada.
 */
it('mostra o lote que já cobrou e ainda não tem linha', function () {
    $emVoo = DB::table('consulta_lotes')->insertGetId([
        'user_id' => $this->clienteUserId, 'status' => 'processando',
        'total_participantes' => 15, 'creditos_cobrados' => 165, 'tab_id' => 'tab-voo',
        'fontes_selecionadas' => json_encode(['cnd_federal', 'cndt']),
        'created_at' => now(), 'updated_at' => now(),
    ]);

    $voo = app(TrilhaConsultasService::class)->emAndamento([])->firstWhere('id', $emVoo);

    expect($voo)->not->toBeNull()
        ->and($voo->total)->toBe(15)
        ->and($voo->concluidos)->toBe(0)
        ->and($voo->fontes)->toBe(2)
        ->and($voo->cobrado)->toBe(165.0);

    $this->actingAs($this->admin)->get('/app/admin/consultas?gaveta=trilha')
        ->assertOk()
        ->assertSee('Em andamento', false)
        ->assertSee(App\Support\Dinheiro::brl(165), false);
});

it('conta os alvos que já saíram do lote em voo', function () {
    $voo = app(TrilhaConsultasService::class)->emAndamento([])->firstWhere('id', $this->loteId);

    expect($voo->concluidos)->toBe(1)->and($voo->percentual)->toBe(100);
});

/**
 * 🔴 O custo vem do LEDGER (`provedor_custos`), nunca de `_fontes_meta.custo`. Aquele campo é
 * `Fonte::custoCreditos()` — preço de TABELA. Lê-lo como custo de provedor punha preço de venda na
 * coluna "custo provedor": no lote 570 dava R$ 2,00 de custo sobre R$ 0,24 faturados, e margem
 * negativa numa operação de margem zero.
 */
/**
 * 🔴 RE-EXECUÇÃO NÃO PODE SE PASSAR POR CONSULTA NORMAL. Medido no lote 622 (2026-09-10): depois do
 * backfill da CEAT, a linha aparecia como "10/09 23:55 · ceat_trt · sucesso · 200", indistinguível
 * de uma consulta que tivesse dado certo de primeira — quando na verdade a primeira tentativa
 * queimou R$ 0,24 num `607`, o cliente foi estornado e a certidão só saiu numa SEGUNDA chamada,
 * paga por nós. Quem lê a trilha para conferir dinheiro precisa ver as duas coisas: que houve
 * conserto e o que ele custou.
 *
 * O sinal vem de `_fontes_meta.<fonte>.backfill`, que o `consultas:backfill-fonte` já gravava e
 * ninguém lia.
 */
it('a linha diz quando a fonte foi RE-EXECUTADA, com a hora e o status que ela tinha antes', function () {
    $dados = \App\Models\ConsultaResultado::where('consulta_lote_id', $this->loteId)->first();
    $payload = $dados->resultado_dados;
    $payload['_fontes_meta']['cnd_federal']['backfill'] = [
        'em' => '2026-09-10T23:55:00+00:00',
        'motivo' => 'defeito de leitura corrigido; consulta original já paga',
        'status_anterior' => 'AUSENTE',
    ];
    $dados->update(['resultado_dados' => $payload]);

    $linha = app(TrilhaConsultasService::class)->linhasDosLotes([], [$this->loteId])
        ->firstWhere('fonte_chave', 'cnd_federal');

    expect($linha->reexecutada)->toBeTrue()
        ->and($linha->reexecucao_em?->toDateString())->toBe('2026-09-10')
        ->and($linha->reexecucao_status_anterior)->toBe('AUSENTE')
        ->and($linha->reexecucao_motivo)->toContain('consulta original já paga');

    // A fonte que rodou uma vez só não ganha selo nenhum — senão o selo deixa de significar algo.
    expect(app(TrilhaConsultasService::class)->linhasDosLotes([], [$this->loteId])
        ->firstWhere('fonte_chave', 'cnd_estadual')->reexecutada)->toBeFalse();
});

/**
 * O custo da re-execução SOMA ao da tentativa original na linha da fonte: as duas chamadas foram
 * pagas, e mostrar só uma esconde metade do prejuízo de um defeito nosso.
 */
it('a linha soma as duas chamadas quando houve re-execução da mesma fonte', function () {
    lancarCustoProvedor($this->loteId, 'cnd_federal', 0.24);
    DB::table('provedor_custos')->insert([
        'provedor' => 'infosimples', 'slug' => 'x/cnd_federal', 'fonte_chave' => 'cnd_federal',
        'custo_reais' => 0.24, 'billable' => true, 'code' => 200, 'status' => 'sucesso',
        'consulta_lote_id' => $this->loteId, 'origem' => 'backfill', 'created_at' => now(),
    ]);

    $linha = app(TrilhaConsultasService::class)->linhasDosLotes([], [$this->loteId])
        ->firstWhere('fonte_chave', 'cnd_federal');

    expect($linha->custo)->toBe(0.48)
        ->and($linha->custo_chamadas)->toBe(2);
});

/**
 * 🔴 "Deu 200" não é a história toda quando houve retry. O que o operador precisa ler na LISTA é o
 * código que a origem devolveu ANTES — no lote 622 o `607` que custou R$ 0,24 e não entregou
 * certidão. Sem ele, a linha mostra `200` e some com a única evidência de que a requisição saiu
 * errada daqui.
 *
 * Duas fontes, de propósito: o LEDGER tem uma linha por chamada com o `code` de cada uma (é
 * append-only e não some quando a fonte passa a entregar), e `_fontes_meta.<fonte>.backfill
 * .codigo_anterior` cobre o lote velho, sem vínculo no ledger. `_fontes_erro` não serve: ele é
 * APAGADO quando a fonte volta a entregar, que é exatamente o momento em que esta pergunta nasce.
 */
it('a linha mostra o código que falhou ANTES do retry, não só o 200 de agora', function () {
    lancarCustoProvedor($this->loteId, 'cnd_federal', 0.24);
    DB::table('provedor_custos')->insert([
        'provedor' => 'infosimples', 'slug' => 'x/cnd_federal', 'fonte_chave' => 'cnd_federal',
        'custo_reais' => 0.24, 'billable' => true, 'code' => 607, 'status' => 'fatal',
        'consulta_lote_id' => $this->loteId, 'origem' => 'consulta',
        // Anterior à do `lancarCustoProvedor`: a ordem da sequência é a do relógio, não a do id.
        'created_at' => now()->subMinutes(10),
    ]);

    $linha = app(TrilhaConsultasService::class)->linhasDosLotes([], [$this->loteId])
        ->firstWhere('fonte_chave', 'cnd_federal');

    // Da mais antiga para a mais nova: foi 607, virou 200.
    expect($linha->codigos_chamadas)->toBe([607, 200]);
});

it('sem ledger, o código anterior vem do meta do backfill', function () {
    $r = \App\Models\ConsultaResultado::where('consulta_lote_id', $this->loteId)->first();
    $payload = $r->resultado_dados;
    $payload['_fontes_meta']['cnd_federal']['backfill'] = [
        'em' => '2026-09-10T23:55:00+00:00',
        'motivo' => 'defeito de leitura corrigido; consulta original já paga',
        'status_anterior' => 'AUSENTE',
        'codigo_anterior' => 607,
    ];
    $r->update(['resultado_dados' => $payload]);

    $linha = app(TrilhaConsultasService::class)->linhasDosLotes([], [$this->loteId])
        ->firstWhere('fonte_chave', 'cnd_federal');

    expect($linha->reexecucao_codigo_anterior)->toBe(607)
        ->and($linha->codigos_chamadas)->toBeNull();
});

it('soma o custo do ledger do provedor, não o preço de tabela da fonte', function () {
    DB::table('consulta_lotes')->where('id', $this->loteId)->update(['creditos_cobrados' => 11]);
    debitarLoteNaTrilha($this->loteId, $this->clienteUserId, 11.0);
    lancarCustoProvedor($this->loteId, 'cnd_federal', 0.26);

    $resumo = app(TrilhaConsultasService::class)->resumo([]);

    expect($resumo->custo)->toBe(0.26)
        ->and($resumo->custo_medido)->toBeTrue()
        ->and($resumo->cobrado)->toBe(11.0)
        ->and($resumo->margem)->toBe(10.74)
        ->and($resumo->lotes)->toBe(1);
});

/**
 * Custo ZERO não é custo BARATO — quase sempre é custo ainda não medido. `consulta_lote_id` só
 * passou a ser gravado em 08/09/2026; publicar zero no histórico inverteria o defeito, trocando
 * margem falsamente negativa por margem falsamente cheia.
 */
it('não inventa custo zero para lote com chamada faturada e sem linha no ledger', function () {
    DB::table('consulta_lotes')->where('id', $this->loteId)->update(['creditos_cobrados' => 11]);

    $resumo = app(TrilhaConsultasService::class)->resumo([]);
    $lote = collect(app(TrilhaConsultasService::class)->lotes([])->items())->first();

    expect($resumo->custo_medido)->toBeFalse()
        ->and($resumo->lotes_sem_custo)->toBe(1)
        ->and($lote->custo_medido)->toBeFalse()
        ->and($lote->custo)->toBeNull()
        ->and($lote->margem)->toBeNull();
});

/**
 * Pedido só de fonte gratuita tem custo zero DE VERDADE — não pode cair no aviso de "não medido",
 * senão o aviso vira ruído e ninguém mais lê o caso em que ele importa.
 */
it('trata como medido o lote em que a origem não faturou nada', function () {
    [$lote, $participante] = montarLoteParticipante();
    (new PersistenciaCnpj)->gravar($lote, 'participante', $participante, new ResultadoFonte(
        chave: 'tjsp_esaj_primeiro_grau',
        dados: ['tjsp_esaj_primeiro_grau' => ['status' => 'Negativa']],
        status: 'nao_encontrado', custoCreditos: 0, billable: false, codigo: 200,
    ));

    $cabecalho = collect(app(TrilhaConsultasService::class)->lotes(['lote' => $lote])->items())->first();

    expect($cabecalho->custo_medido)->toBeTrue()->and($cabecalho->custo)->toBe(0.0);
});

/**
 * `creditos_cobrados` é o BRUTO da abertura do lote. A fonte que cobrou e não entregou é estornada
 * e o dinheiro volta — continuar contando isso como receita inflava a margem para cima. Mesma regra
 * que o `ExtratoConsumoService` já aplicava ao ler o ledger em vez desta coluna.
 */
it('desconta o estorno do cobrado', function () {
    DB::table('consulta_lotes')->where('id', $this->loteId)->update(['creditos_cobrados' => 11]);
    debitarLoteNaTrilha($this->loteId, $this->clienteUserId, 11.0);
    lancarCustoProvedor($this->loteId, 'cnd_federal', 0.26);
    DB::table('credit_transactions')->insert([
        'user_id' => $this->clienteUserId, 'amount' => 4, 'balance_after' => 0,
        'type' => 'consulta_refund', 'source_type' => \App\Models\ConsultaLote::class,
        'source_id' => $this->loteId, 'valor_promocional' => 0, 'saldo_promocional_apos' => 0, 'created_at' => now(), 'updated_at' => now(),
    ]);

    $resumo = app(TrilhaConsultasService::class)->resumo([]);
    $lote = collect(app(TrilhaConsultasService::class)->lotes([])->items())->first();

    expect($resumo->cobrado)->toBe(7.0)
        ->and($resumo->margem)->toBe(6.74)
        ->and($lote->cobrado)->toBe(7.0)
        ->and($lote->estornado)->toBe(4.0);
});

/**
 * O cobrado é do LOTE, não da linha: filtrar por uma fonte encolhe o custo e mantém o débito
 * inteiro. Somar por linha multiplicaria o mesmo débito por quantas fontes o lote tem.
 */
it('não multiplica o cobrado quando o lote tem várias fontes', function () {
    DB::table('consulta_lotes')->where('id', $this->loteId)->update(['creditos_cobrados' => 11]);

    expect(app(TrilhaConsultasService::class)->resumo(['fonte' => 'cnd_federal'])->cobrado)->toBe(11.0);
});

/**
 * Consulta paga com saldo de trial, de ajuste do admin ou do plano não gera lucro nenhum: o
 * dinheiro nunca entrou. Receita é só o que veio do Mercado Pago, e a margem desse lote é o custo
 * com sinal trocado — é quanto o bônus custou para a OficialData.
 */
it('não conta bônus como receita: lote pago com trial tem margem = −custo', function () {
    DB::table('consulta_lotes')->where('id', $this->loteId)->update(['creditos_cobrados' => 11]);
    debitarLoteNaTrilha($this->loteId, $this->clienteUserId, 11.0, promocional: 11.0);
    lancarCustoProvedor($this->loteId, 'cnd_federal', 0.26);

    $lote = collect(app(TrilhaConsultasService::class)->lotes([])->items())->first();
    $resumo = app(TrilhaConsultasService::class)->resumo([]);

    expect($lote->cobrado)->toBe(11.0)
        ->and($lote->bonus)->toBe(11.0)
        ->and($lote->receita)->toBe(0.0)
        ->and($lote->margem)->toBe(-0.26)
        ->and($resumo->receita)->toBe(0.0)
        ->and($resumo->bonus)->toBe(11.0)
        ->and($resumo->margem)->toBe(-0.26);

    $this->actingAs($this->admin)->get('/app/admin/consultas?gaveta=trilha')->assertOk()
        ->assertSee('bônus')->assertSee('receita');
});

it('separa a parte paga da parte bônus no mesmo lote, descontando o estorno', function () {
    DB::table('consulta_lotes')->where('id', $this->loteId)->update(['creditos_cobrados' => 10]);
    debitarLoteNaTrilha($this->loteId, $this->clienteUserId, 10.0, promocional: 4.0);
    // Estorno de metade, na mesma proporção: 2 de bônus voltam.
    DB::table('credit_transactions')->insert([
        'user_id' => $this->clienteUserId, 'amount' => 5, 'balance_after' => 0, 'type' => 'consulta_refund',
        'source_type' => \App\Models\ConsultaLote::class, 'source_id' => $this->loteId,
        'valor_promocional' => 2, 'saldo_promocional_apos' => 0, 'created_at' => now(), 'updated_at' => now(),
    ]);
    lancarCustoProvedor($this->loteId, 'cnd_federal', 0.26);

    $lote = collect(app(TrilhaConsultasService::class)->lotes([])->items())->first();

    expect($lote->cobrado)->toBe(5.0)
        ->and($lote->bonus)->toBe(2.0)
        ->and($lote->receita)->toBe(3.0)
        ->and($lote->margem)->toBe(2.74);
});

/**
 * O monitoramento de CNPJ debita contra a `MonitoramentoConsulta` (tipo `monitoramento_assinatura`),
 * não contra o lote — e o lote nasce depois, apontado por `monitoramento_consultas.consulta_lote_id`.
 * Sem seguir essa amarra, todo lote de monitoramento caía em "receita não medida" (19 de 20 em
 * prod, 2026-09-27).
 */
it('mede a receita do lote de monitoramento pelo débito da MonitoramentoConsulta', function () {
    DB::table('consulta_lotes')->where('id', $this->loteId)->update(['creditos_cobrados' => 4.4]);
    $mc = DB::table('monitoramento_consultas')->insertGetId([
        'user_id' => $this->clienteUserId, 'tipo' => 'assinatura', 'status' => 'sucesso',
        'consulta_lote_id' => $this->loteId, 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('credit_transactions')->insert([
        'user_id' => $this->clienteUserId, 'amount' => -4.4, 'balance_after' => 0, 'type' => 'monitoramento_assinatura',
        'source_type' => \App\Models\MonitoramentoConsulta::class, 'source_id' => $mc,
        'valor_promocional' => -4.4, 'saldo_promocional_apos' => 0, 'created_at' => now(), 'updated_at' => now(),
    ]);
    lancarCustoProvedor($this->loteId, 'cnd_federal', 0.26);

    $lote = collect(app(TrilhaConsultasService::class)->lotes([])->items())->first();
    $resumo = app(TrilhaConsultasService::class)->resumo([]);

    expect($lote->bonus)->toBe(4.4)
        ->and($lote->receita)->toBe(0.0)
        ->and($lote->margem)->toBe(-0.26)
        ->and($resumo->receita_medida)->toBeTrue();
});

it('não inventa receita para lote cobrado sem débito no ledger', function () {
    DB::table('consulta_lotes')->where('id', $this->loteId)->update(['creditos_cobrados' => 11]);
    lancarCustoProvedor($this->loteId, 'cnd_federal', 0.26);

    $lote = collect(app(TrilhaConsultasService::class)->lotes([])->items())->first();
    $resumo = app(TrilhaConsultasService::class)->resumo([]);

    expect($lote->receita)->toBeNull()
        ->and($lote->margem)->toBeNull()
        ->and($resumo->receita_medida)->toBeFalse()
        ->and($resumo->lotes_sem_receita)->toBe(1);
});

/**
 * Conta interna não entra no dinheiro — regra do `/app/admin` (`AuditoriaReceitaService`): operador
 * (`is_admin`) e e-mail no domínio próprio. Em prod (18/10/2026) 463 dos 603 lotes eram nossos e
 * custavam R$ 203,92 de provedor sem receita: a margem da faixa caía para R$ 43.
 */
it('tira lote de conta interna do custo, do cobrado e da margem, separando o uso interno', function (string $tipo) {
    DB::table('consulta_lotes')->where('id', $this->loteId)->update(['creditos_cobrados' => 11]);
    debitarLoteNaTrilha($this->loteId, $this->clienteUserId, 11.0);
    lancarCustoProvedor($this->loteId, 'cnd_federal', 0.26);

    [$interno, $participante, $internoUserId] = montarLoteParticipante();
    match ($tipo) {
        'admin' => DB::table('users')->where('id', $internoUserId)->update(['is_admin' => true]),
        'dominio' => DB::table('users')->where('id', $internoUserId)
            ->update(['email' => 'demo.trilha@'.\App\Support\Marca::dominio()]),
        'smoke' => DB::table('consulta_lotes')->where('id', $interno)->update(['origem' => 'smoke']),
    };
    (new PersistenciaCnpj)->gravar($interno, 'participante', $participante, new ResultadoFonte(
        chave: 'cnd_federal', dados: ['cnd_federal' => ['status' => 'REGULAR']],
        status: 'sucesso', custoCreditos: 0.40, billable: true, codigo: 200,
    ));
    DB::table('consulta_lotes')->where('id', $interno)->update(['creditos_cobrados' => 5]);
    debitarLoteNaTrilha($interno, $internoUserId, 5.0, promocional: 5.0);
    lancarCustoProvedor($interno, 'cnd_federal', 1.50);

    $resumo = app(TrilhaConsultasService::class)->resumo([]);
    $linhaInterna = collect(app(TrilhaConsultasService::class)->lotes([])->items())->firstWhere('id', $interno);

    expect($resumo->custo)->toBe(0.26)
        ->and($resumo->cobrado)->toBe(11.0)
        ->and($resumo->bonus)->toBe(0.0)
        ->and($resumo->receita)->toBe(11.0)
        ->and($resumo->margem)->toBe(10.74)
        ->and($resumo->lotes)->toBe(2)
        ->and($resumo->lotes_internos)->toBe(1)
        ->and($resumo->custo_interno)->toBe(1.5)
        ->and($linhaInterna->interna)->toBeTrue()
        ->and($linhaInterna->margem)->toBeNull();

    $this->actingAs($this->admin)->get('/app/admin/consultas?gaveta=trilha')->assertOk()
        ->assertSee('data-cartao="Uso interno"', false);
})->with(['admin', 'dominio', 'smoke']);

it('filtra por lote', function () {
    $outro = DB::table('consulta_lotes')->insertGetId([
        'user_id' => $this->clienteUserId, 'status' => 'concluido',
        'total_participantes' => 1, 'creditos_cobrados' => 3, 'tab_id' => 'tab-outro',
        'created_at' => now(), 'updated_at' => now(),
    ]);

    expect(app(TrilhaConsultasService::class)->linhasDosLotes(['lote' => $this->loteId])->count())->toBe(2)
        ->and(app(TrilhaConsultasService::class)->linhasDosLotes(['lote' => $outro])->count())->toBe(0);
});

/**
 * O agrupamento por lote. A trilha nasceu jogando cada fonte como linha solta: um pedido de 10
 * fontes ocupava 10 das 50 linhas da página, e cinco pedidos enchiam a tela sem que o operador
 * conseguisse ver de quantos PEDIDOS estava falando. Agora a página conta lote; a fonte vive
 * dentro dele.
 */
it('agrupa a trilha por lote, uma linha por pedido', function () {
    $lotes = app(TrilhaConsultasService::class)->lotes([]);
    $lote = collect($lotes->items())->first();

    expect($lotes->total())->toBe(1)
        ->and($lote->id)->toBe($this->loteId)
        ->and($lote->fontes)->toBe(2)
        ->and($lote->alvos)->toBe(1)
        ->and($lote->alvo_documento)->toBe('19131243000197')
        ->and($lote->alvo_nome)->toBe('PART')
        ->and($lote->user_id)->toBe($this->clienteUserId);
});

it('mostra o estorno por resposta da origem como sem emissão, não como falha permanente', function () {
    // Lote #951: a CAIXA respondeu que o CPF não é empregador. O job grava `fatal` só para
    // estornar; a trilha dizia "falha permanente" numa consulta que funcionou.
    $p = new PersistenciaCnpj;
    $p->marcarErroFonte($this->loteId, 'participante', $this->participanteId, 'crf_fgts', 'integracao', 'fatal', 620, origemRespondeu: true);
    // Uma falha de verdade no mesmo lote continua falha permanente.
    $p->marcarErroFonte($this->loteId, 'participante', $this->participanteId, 'cndt', 'integracao', 'fatal', 0);

    $linhas = app(TrilhaConsultasService::class)->linhasDosLotes([])->keyBy('fonte_chave');
    $lote = collect(app(TrilhaConsultasService::class)->lotes([])->items())->first();

    // A marcação seguinte reconstrói o mapa inteiro: a marca da CRF tem de sobreviver a ela.
    expect($linhas['crf_fgts']->status)->toBe('sem_emissao')
        ->and($linhas['crf_fgts']->codigo)->toBe(620)
        ->and($linhas['cndt']->status)->toBe('fatal')
        ->and($lote->desfechos)->toHaveKey('sem_emissao', 1)
        ->and($lote->desfechos)->toHaveKey('fatal', 1);

    $html = $this->actingAs($this->admin)->get('/app/admin/consultas?gaveta=trilha&status=sem_emissao')->assertOk()->getContent();
    preg_match_all('/data-label="Resultado">\s*<span[^>]*><svg.*?<\/svg><span>(.*?)<\/span>/s', $html, $selos);

    expect($selos[1])->toBe(['Sem Emissão, Estornado']);
});

it('cada fonte mostra a PRÓPRIA mensagem quando o alvo tem duas falhas', function () {
    // Lote #949: CND Federal (608) e CRF FGTS falharam no mesmo CPF. `error_message` é uma coluna
    // só por alvo e guardava a do CRF — a linha da CND Federal exibia "A CAIXA não encontrou
    // inscrição de empregador".
    $p = new PersistenciaCnpj;
    $p->marcarErroFonte($this->loteId, 'participante', $this->participanteId, 'cnd_federal', 'integracao', 'erro_participante', 608, mensagem: 'Dados insuficientes na Receita.');
    $p->marcarErroFonte($this->loteId, 'participante', $this->participanteId, 'crf_fgts', 'integracao', 'fatal', 620, origemRespondeu: true, mensagem: 'A CAIXA não encontrou inscrição de empregador.');
    DB::table('consulta_resultados')->where('consulta_lote_id', $this->loteId)
        ->update(['error_message' => 'A CAIXA não encontrou inscrição de empregador.']);

    $linhas = app(TrilhaConsultasService::class)->linhasDosLotes([])->keyBy('fonte_chave');

    expect($linhas['cnd_federal']->error_message)->toBe('Dados insuficientes na Receita.')
        ->and($linhas['crf_fgts']->error_message)->toBe('A CAIXA não encontrou inscrição de empregador.')
        // Registro antigo, sem mensagem própria, num alvo com várias falhas: a coluna do alvo
        // pode ser de outra fonte — melhor nada do que a mensagem errada.
        ->and($linhas['cnd_estadual']->error_message)->toBeNull();
});

it('quebra o desfecho das fontes no cabeçalho do lote', function () {
    $lote = collect(app(TrilhaConsultasService::class)->lotes([])->items())->first();

    expect($lote->desfechos)->toBe(['sucesso' => 1, 'erro_participante' => 1]);
});

it('soma o custo do provedor e o cobrado no cabeçalho do lote', function () {
    DB::table('consulta_lotes')->where('id', $this->loteId)->update(['creditos_cobrados' => 11]);
    debitarLoteNaTrilha($this->loteId, $this->clienteUserId, 11.0);
    lancarCustoProvedor($this->loteId, 'cnd_federal', 0.26);

    $lote = collect(app(TrilhaConsultasService::class)->lotes([])->items())->first();

    expect($lote->custo)->toBe(0.26)
        ->and($lote->cobrado)->toBe(11.0)
        ->and($lote->margem)->toBe(10.74);
});

/**
 * O custo por LINHA só existe quando dá para atribuir: o ledger tem a chave (lote, fonte) e não
 * guarda o alvo. Lote de um alvo é exato.
 */
it('leva o custo do provedor para a linha da fonte quando o lote tem um alvo só', function () {
    lancarCustoProvedor($this->loteId, 'cnd_federal', 0.26);

    $linhas = app(TrilhaConsultasService::class)->linhasDosLotes(['lote' => $this->loteId])->keyBy('fonte_chave');

    expect($linhas['cnd_federal']->custo)->toBe(0.26)
        ->and($linhas['cnd_estadual']->custo)->toBeNull();
});

/**
 * A página conta PEDIDO. Paginar por fonte fazia um único lote de 60 fontes ocupar duas páginas
 * inteiras e o pedido seguinte sumir da primeira.
 */
it('pagina por lote, não por fonte', function () {
    [$outroLote, $outroParticipante] = montarLoteParticipante();
    (new PersistenciaCnpj)->gravar($outroLote, 'participante', $outroParticipante, new ResultadoFonte(
        chave: 'cndt', dados: ['cndt' => ['status' => 'REGULAR']], status: 'sucesso', codigo: 200,
    ));

    $pagina = app(TrilhaConsultasService::class)->lotes([], porPagina: 1);

    expect($pagina->total())->toBe(2)->and(count($pagina->items()))->toBe(1);
});

it('conta os alvos quando o lote tem mais de um', function () {
    $clienteId = DB::table('consulta_lotes')->where('id', $this->loteId)->value('cliente_id');
    $segundo = DB::table('participantes')->insertGetId([
        'user_id' => $this->clienteUserId, 'cliente_id' => $clienteId,
        'documento' => '11222333000181', 'razao_social' => 'OUTRO',
        'created_at' => now(), 'updated_at' => now(),
    ]);
    (new PersistenciaCnpj)->gravar($this->loteId, 'participante', $segundo, new ResultadoFonte(
        chave: 'cndt', dados: ['cndt' => ['status' => 'REGULAR']], status: 'sucesso', codigo: 200,
    ));

    $lote = collect(app(TrilhaConsultasService::class)->lotes([])->items())->first();

    expect($lote->alvos)->toBe(2)
        ->and($lote->fontes)->toBe(3)
        ->and($lote->alvo_documento)->toBeNull();
});

/**
 * O filtro continua sendo de LINHA. Ele decide quais lotes aparecem e o que abre dentro deles —
 * um cabeçalho que dissesse "10 fontes" sob o filtro de uma só mentiria sobre o que a expansão
 * vai mostrar.
 */
it('o filtro por fonte encolhe o cabeçalho e derruba o lote sem aquela fonte', function () {
    [$outroLote, $outroParticipante] = montarLoteParticipante();
    (new PersistenciaCnpj)->gravar($outroLote, 'participante', $outroParticipante, new ResultadoFonte(
        chave: 'cndt', dados: ['cndt' => ['status' => 'REGULAR']], status: 'sucesso', codigo: 200,
    ));

    $lotes = collect(app(TrilhaConsultasService::class)->lotes(['fonte' => 'cnd_federal'])->items());

    expect($lotes->pluck('id')->all())->toBe([$this->loteId])
        ->and($lotes->first()->fontes)->toBe(1);
});

it('traz as linhas só dos lotes pedidos', function () {
    [$outroLote, $outroParticipante] = montarLoteParticipante();
    (new PersistenciaCnpj)->gravar($outroLote, 'participante', $outroParticipante, new ResultadoFonte(
        chave: 'cndt', dados: ['cndt' => ['status' => 'REGULAR']], status: 'sucesso', codigo: 200,
    ));

    $linhas = app(TrilhaConsultasService::class)->linhasDosLotes([], [$outroLote]);

    expect($linhas->pluck('lote_id')->unique()->all())->toBe([$outroLote])
        ->and($linhas->pluck('fonte_chave')->all())->toBe(['cndt']);
});

it('mostra o pedido fechado com as fontes dentro', function () {
    $this->actingAs($this->admin)->get('/app/admin/consultas?gaveta=trilha')
        ->assertOk()
        ->assertSee('#'.$this->loteId)
        ->assertSee('2 fontes')
        ->assertSee('CND Federal (Receita/PGFN)')
        ->assertSee('CND Estadual')
        ->assertSee('data-aberto="0"', false);
});

it('mantém um grupo fechado por consulta ao filtrar por código', function () {
    $html = $this->actingAs($this->admin)->get('/app/admin/consultas?gaveta=trilha&codigo=620')
        ->assertOk()
        ->assertSee('data-aberto="0"', false)->getContent();

    expect($html)->not->toMatch('/<tbody[^>]*data-aberto="1"/');
});

it('abre os detalhes somente no acesso direto ao lote', function () {
    $this->actingAs($this->admin)->get('/app/admin/consultas?gaveta=trilha&lote='.$this->loteId)
        ->assertOk()
        ->assertSee('data-aberto="1"', false)
        ->assertSee('aria-controls="trilha-fontes-'.$this->loteId.'"', false);
});

it('não escreve "1 fontes" no pedido de fonte única', function () {
    $this->actingAs($this->admin)->get('/app/admin/consultas?gaveta=trilha&fonte=cnd_federal')
        ->assertOk()
        ->assertSee('1 fonte')
        ->assertDontSee('1 fontes');
});

/**
 * No celular a linha do lote é um CARD, e card se abre tocando em qualquer lugar — mirar num
 * chevron de 44px com o polegar é o que faz uma tela "ter mobile" no papel e não no uso.
 *
 * O handler mora no <tr>, não no botão: se morasse nos dois, o clique no chevron borbulharia e
 * a expansão abriria e fecharia no mesmo toque.
 */
it('abre o lote clicando em qualquer lugar da linha, não só no chevron', function () {
    $html = $this->actingAs($this->admin)->get('/app/admin/consultas?gaveta=trilha')->assertOk()->getContent();

    expect($html)->toContain('trilha-lote-cab')
        ->and($html)->toMatch('/<tr class="[^"]*trilha-lote-cab[^"]*"[^>]*onclick=/')
        ->and($html)->not->toMatch('/<button[^>]*aria-expanded[^>]*onclick=/');
});

/**
 * Os links dentro do cabeçalho (usuário) levam para a trilha já filtrada. Se o clique neles
 * também expandisse, o operador abriria um lote que a navegação vai descartar no mesmo instante.
 */
it('deixa o link do usuário navegar sem expandir o lote', function () {
    $html = $this->actingAs($this->admin)->get('/app/admin/consultas?gaveta=trilha')->assertOk()->getContent();

    expect($html)->toContain("closest('a')");
});

/**
 * O `tabela-cards` genérico rotula célula a célula: no 390px o cabeçalho fechado media 284px
 * (25 lotes = 8 telas de rolagem). Desde o redesenho (21/10/2026) a linha do pedido vira um cartão
 * com grid próprio (`admin-console.css`), e cada célula leva a classe da sua área.
 */
it('marca as células do card com as classes do grid do celular', function () {
    $html = $this->actingAs($this->admin)->get('/app/admin/consultas?gaveta=trilha')->assertOk()->getContent();

    foreach (['trilha-pedidos', 'trilha-pcel--seta', 'trilha-pcel--quando', 'trilha-pcel--pedido', 'trilha-pcel--quem',
        'trilha-pcel--resultado', 'trilha-pcel--tempo', 'trilha-pcel--custo', 'trilha-pcel--cobrado', 'trilha-pcel--margem'] as $classe) {
        expect($html)->toContain($classe);
    }
});

/**
 * 🔴 REGRESSÃO DO LOTE 570 (07/09/2026). `error_message` é UMA coluna do RESULTADO, escrita pela
 * última fonte que não entregou bloco. O guard antigo era `status !== 'sucesso'`, e `nao_encontrado`
 * não é `sucesso`: as 15 fontes que responderam "nada consta" — com bloco, comprovante e a página
 * do tribunal arquivada — exibiram o "Um erro inesperado ocorreu e será analisado" do 600 do TJSP
 * 2º grau, a única fonte que falhou. A dona da consulta concluiu que não podia confiar em nenhuma
 * das 17 linhas, e estava certa em duvidar da TELA.
 */
it('não repete o erro de uma fonte nas linhas que responderam nada consta', function () {
    [$lote, $participante] = montarLoteParticipante();
    $p = new PersistenciaCnpj;

    $p->gravar($lote, 'participante', $participante, new ResultadoFonte(
        chave: 'tjac_esaj_primeiro_grau',
        dados: ['tjac_esaj_primeiro_grau' => ['status' => 'Negativa', 'nada_consta' => true]],
        status: 'nao_encontrado', custoCreditos: 0, billable: false, codigo: 200,
    ));
    $p->marcarErroFonte($lote, 'participante', $participante, 'tjsp_segundo_grau', 'integracao', 'retry', 600);
    DB::table('consulta_resultados')->where('consulta_lote_id', $lote)
        ->update(['error_message' => 'Um erro inesperado ocorreu e será analisado.']);

    $linhas = app(TrilhaConsultasService::class)->linhasDosLotes(['lote' => $lote])->keyBy('fonte_chave');

    expect($linhas['tjac_esaj_primeiro_grau']->status)->toBe('nao_encontrado')
        ->and($linhas['tjac_esaj_primeiro_grau']->error_message)->toBeNull()
        ->and($linhas['tjsp_segundo_grau']->error_message)->toBe('Um erro inesperado ocorreu e será analisado.');
});

/**
 * A hora é da FONTE (`_fontes_meta.em`), não da linha. `consultado_em` é do resultado inteiro e
 * anda a cada retentativa: no lote 570 uma reconsulta três dias depois carimbou a mesma hora nas 17
 * fontes, e a trilha mostrava 17 chamadas simultâneas onde houve duas sessões.
 */
it('mostra a hora da fonte, não a da última mexida na linha', function () {
    [$lote, $participante] = montarLoteParticipante();
    (new PersistenciaCnpj)->gravar($lote, 'participante', $participante, new ResultadoFonte(
        chave: 'cnd_federal', dados: ['cnd_federal' => ['status' => 'REGULAR']],
        status: 'sucesso', custoCreditos: 0.40, billable: true, codigo: 200,
    ));

    // A fonte rodou quando gravou; a LINHA é tocada depois, pela retentativa de outra fonte.
    $em = DB::table('consulta_resultados')->where('consulta_lote_id', $lote)
        ->value(DB::raw("resultado_dados->'_fontes_meta'->'cnd_federal'->>'em'"));
    DB::table('consulta_resultados')->where('consulta_lote_id', $lote)
        ->update(['consultado_em' => now()->addDays(3)]);

    $linha = app(TrilhaConsultasService::class)->linhasDosLotes(['lote' => $lote])->firstWhere('fonte_chave', 'cnd_federal');

    expect($linha->consultado_em->equalTo(\Illuminate\Support\Carbon::parse($em)))->toBeTrue();
});

it('exibe conclusão, fonte e reexecução em Brasília inclusive ao mudar de dia', function (string $em) {
    DB::table('consulta_lotes')->where('id', $this->loteId)->update([
        'status' => 'concluido', 'created_at' => '2026-10-20 02:25:00', 'processado_em' => '2026-10-20 02:35:00',
    ]);
    $resultado = \App\Models\ConsultaResultado::where('consulta_lote_id', $this->loteId)->firstOrFail();
    $payload = $resultado->resultado_dados;
    $payload['_fontes_meta']['cnd_federal']['em'] = $em;
    $payload['_fontes_meta']['cnd_federal']['backfill'] = [
        'em' => '2026-10-20T02:31:00+00:00', 'status_anterior' => 'AUSENTE', 'motivo' => 'Reteste sintético',
    ];
    $resultado->update(['consultado_em' => '2026-10-20 02:35:00', 'resultado_dados' => $payload]);

    $response = $this->actingAs($this->admin)->get('/app/admin/consultas?gaveta=trilha&lote='.$this->loteId)
        ->assertOk()->assertSee('Horários de Brasília.')
        ->assertSee('19/10/2026 23:35')->assertSee('19/10/2026 23:30')->assertSee('re-executada em 19/10/2026 23:31')
        ->assertDontSee('20/10/2026 02:35')->assertDontSee('20/10/2026 02:30')->assertDontSee('20/10/2026 02:31');

    // Formatar não pode mutar os objetos do serviço nem os timestamps persistidos.
    expect($response->viewData('dados')['lotes']->items()[0]->ultima->format('Y-m-d H:i:s P'))->toBe('2026-10-20 02:35:00 +00:00');
    $this->assertDatabaseHas('consulta_resultados', ['id' => $resultado->id, 'consultado_em' => '2026-10-20 02:35:00']);
})->with(['UTC explícito' => '2026-10-20T02:30:00+00:00', 'offset local explícito' => '2026-10-19T23:30:00-03:00']);

it('exibe o início do pedido em andamento no mesmo fuso dos resultados', function () {
    DB::table('consulta_lotes')->where('id', $this->loteId)->update([
        'status' => 'processando', 'created_at' => '2026-10-20 02:25:00', 'processado_em' => null,
    ]);

    $response = $this->actingAs($this->admin)->get('/app/admin/consultas?gaveta=trilha&lote='.$this->loteId)
        ->assertOk()->assertSee('19/10 23:25')->assertDontSee('20/10 02:25');

    expect($response->viewData('dados')['emAndamento']->firstWhere('id', $this->loteId)->criado_em->format('Y-m-d H:i:s P'))
        ->toBe('2026-10-20 02:25:00 +00:00');
});

it('separa pedido, espera pelo documento e repasse na consulta assíncrona já entregue', function () {
    DB::table('consulta_lotes')->where('id', $this->loteId)->update([
        'origem' => 'api', 'status' => 'concluido',
        'created_at' => '2026-10-20 18:33:56', 'processado_em' => '2026-10-20 18:34:09',
    ]);
    \App\Models\ConsultaResultado::where('consulta_lote_id', $this->loteId)->update([
        'resultado_dados' => ['consultas_realizadas' => ['registradores_certidao'],
            'registradores_certidao' => ['status_consulta' => 'SUCESSO'],
            '_fontes_meta' => ['registradores_certidao' => ['codigo' => 200, 'status' => 'sucesso']]],
    ]);
    $pedido = \App\Models\CertidaoPedido::create([
        'user_id' => $this->clienteUserId, 'participante_id' => $this->participanteId,
        'alvo_tipo' => 'participante', 'alvo_documento' => '19131243000197',
        'consulta_lote_id' => $this->loteId, 'tipo' => 'registradores_certidao', 'estado' => 'baixada',
        'solicitado_em' => '2026-10-20 18:33:58', 'concluido_em' => '2026-10-20 19:27:12',
        'correlacao' => ['certidao_protocolo_confirmado_em' => '2026-10-20T18:34:09+00:00',
            'medicao_entrega' => ['pdf_validado_em' => '2026-10-20T19:27:10+00:00']],
    ]);

    $service = app(TrilhaConsultasService::class);
    $tempos = $service->temposAssincronos([$this->loteId])->get($this->loteId)->first();
    expect(array_column($tempos->etapas, 'ms'))->toBe([13000, 3181000, 2000])
        ->and(array_column($tempos->etapas, 'em_andamento'))->toBe([false, false, false]);
    expect($service->temposAssincronos([$this->loteId], 'registradores_certidao_direta')->get($this->loteId))->toHaveCount(1);
    $this->actingAs($this->admin)->get('/app/admin/consultas?gaveta=trilha&lote='.$this->loteId)
        // Um número (do início à entrega), a legenda das etapas e a sequência inteira no title.
        ->assertOk()->assertSee('53 min 16 s')
        ->assertSee('pedido 13,0 s · resultado 53 min 1 s · entrega 2,0 s')
        ->assertSee('Início 20/10 15:33:56 → pedido 15:34:09 → resultado 16:27:10 → entregue 16:27:12')
        ->assertDontSee('Repasse:')->assertDontSee('data-trilha-decorrido-ms=', false);

    // Histórico sem medição do recebimento não vira dois marcos iguais nem duração zero inventada.
    $pedido->update(['correlacao' => []]);
    $historico = $service->temposAssincronos([$this->loteId])->get($this->loteId)->first();
    expect(array_column($historico->etapas, 'ms'))->toBe([13000, null, null]);
    $this->actingAs($this->admin)->get('/app/admin/consultas?gaveta=trilha&lote='.$this->loteId)
        ->assertOk()->assertSee('pedido 13,0 s · resultado não medido');

    $pedido->update(['estado' => 'disponivel', 'concluido_em' => null]);
    $paraArquivar = $service->temposAssincronos([$this->loteId])->get($this->loteId)->first();
    expect($paraArquivar->etapas[1]->em_andamento)->toBeFalse()
        ->and($paraArquivar->etapas[1]->espera)->toBe('recebido, tempo não medido');

    $this->travelTo(\Illuminate\Support\Carbon::parse('2026-10-20 19:04:09', 'UTC'));
    $pedido->update(['estado' => 'processando', 'concluido_em' => null]);
    $pendente = $service->temposAssincronos([$this->loteId])->get($this->loteId)->first();
    expect($pendente->etapas[1]->ms)->toBe(1800000)->and($pendente->etapas[1]->em_andamento)->toBeTrue()
        ->and($pendente->etapas[2]->ms)->toBeNull();
    $this->actingAs($this->admin)->get('/app/admin/consultas?gaveta=trilha&lote='.$this->loteId)
        // Correndo: o número é do início até agora (30 min 13 s) e anda na tela.
        ->assertOk()->assertSee('pedido 13,0 s · resultado em andamento')->assertSee('data-trilha-decorrido-ms="1813000"', false);

    $resultado = \App\Models\ConsultaResultado::where('consulta_lote_id', $this->loteId)->firstOrFail();
    $payload = $resultado->resultado_dados;
    $payload['consultas_realizadas'][] = 'cnd_federal';
    $payload['_fontes_meta']['cnd_federal'] = ['codigo' => 200, 'status' => 'sucesso'];
    $payload['cnd_federal'] = ['status' => 'REGULAR'];
    $resultado->update(['resultado_dados' => $payload]);
    $this->actingAs($this->admin)->get('/app/admin/consultas?gaveta=trilha&lote='.$this->loteId.'&fonte=cnd_federal')
        ->assertOk()->assertSee('13,0 s')->assertDontSee('inclui a espera da origem')->assertDontSee('data-tempo-etapa=', false);
});

it('consulta que entrega na mesma execução mostra só processamento, inclusive certidão e API', function (string $fonte) {
    DB::table('consulta_lotes')->where('id', $this->loteId)->update([
        'origem' => 'api', 'status' => 'concluido',
        'created_at' => '2026-10-20 12:00:00', 'processado_em' => '2026-10-20 12:00:08',
    ]);
    \App\Models\ConsultaResultado::where('consulta_lote_id', $this->loteId)->update([
        'resultado_dados' => ['consultas_realizadas' => [$fonte],
            $fonte => ['status' => 'REGULAR'], '_fontes_meta' => [$fonte => ['codigo' => 200, 'status' => 'sucesso']]],
    ]);
    expect(app(TrilhaConsultasService::class)->temposAssincronos([$this->loteId]))->toBeEmpty();
    $this->actingAs($this->admin)->get('/app/admin/consultas?gaveta=trilha&lote='.$this->loteId)
        ->assertOk()->assertSee('8,0 s')->assertDontSee('inclui a espera da origem')
        ->assertDontSee('data-tempo-etapa=', false)->assertDontSee('data-trilha-decorrido-ms=', false);
})->with(['cnd_federal', 'cnd_estadual', 'certidao_trf_direta', 'tjsp_primeiro_grau', 'cadastro']);

it('orçamento e recusa antes do ato não recebem três tempos de emissão', function (string $estado, array $correlacao) {
    \App\Models\CertidaoPedido::create([
        'user_id' => $this->clienteUserId, 'participante_id' => $this->participanteId,
        'alvo_tipo' => 'participante', 'alvo_documento' => '19131243000197',
        'consulta_lote_id' => $this->loteId, 'tipo' => 'registradores_matricula',
        'estado' => $estado, 'correlacao' => $correlacao,
    ]);
    expect(app(TrilhaConsultasService::class)->temposAssincronos([$this->loteId]))->toBeEmpty();
    $this->actingAs($this->admin)->get('/app/admin/consultas?gaveta=trilha&lote='.$this->loteId)
        ->assertOk()->assertDontSee('data-tempo-etapa=', false);
})->with([
    'cotação' => ['orcamento', []], 'aguarda aceite' => ['aguarda_aprovacao', []],
    'cotação cancelada' => ['cancelado', []], 'recusa matrícula' => ['falhou', ['vm_fase' => 'recusado_sem_ato']],
    'recusa inteiro teor' => ['falhou', ['certidao_fase' => 'recusado_sem_ato']],
]);

it('pedido assistido só começa a contar a espera da origem quando há protocolo externo', function (string $fonte, array $correlacao) {
    $this->travelTo(\Illuminate\Support\Carbon::parse('2026-10-20 12:10:00', 'UTC'));
    DB::table('consulta_lotes')->where('id', $this->loteId)->update([
        'created_at' => '2026-10-20 12:00:00', 'processado_em' => '2026-10-20 12:00:01',
    ]);
    $pedido = \App\Models\CertidaoPedido::create([
        'user_id' => $this->clienteUserId, 'participante_id' => $this->participanteId,
        'alvo_tipo' => 'participante', 'alvo_documento' => '19131243000197',
        'consulta_lote_id' => $this->loteId, 'tipo' => $fonte, 'estado' => 'solicitada',
        'solicitado_em' => '2026-10-20 12:00:01', 'correlacao' => $correlacao,
    ]);
    $svc = app(TrilhaConsultasService::class);
    $antes = $svc->temposAssincronos([$this->loteId])->get($this->loteId)->first();
    expect(array_column($antes->etapas, 'ms'))->toBe([600000, null, null])
        ->and($antes->etapas[1]->em_andamento)->toBeFalse();
    $pedido->update(['correlacao' => ['aprovado_em' => '2026-10-20T12:00:00Z', 'protocolado_em' => '2026-10-20T12:05:00Z']]);
    $depois = $svc->temposAssincronos([$this->loteId])->get($this->loteId)->first();
    expect(array_column($depois->etapas, 'ms'))->toBe([300000, 300000, null]);
})->with([
    'com aceite de orçamento' => ['certidao_tjgo_licitacao', ['aprovado_em' => '2026-10-20T12:00:00Z']],
    'atendimento assistido sem orçamento' => ['obito_registro', []],
]);

it('Pesquisa Prévia mede protocolo, resposta e entrega diferida sem confundir outro alvo do lote', function () {
    DB::table('consulta_lotes')->where('id', $this->loteId)->update([
        'status' => 'concluido', 'created_at' => '2026-10-20 12:00:00', 'processado_em' => '2026-10-20 12:00:02',
    ]);
    \App\Models\ConsultaResultado::where('consulta_lote_id', $this->loteId)->update([
        'resultado_dados' => ['consultas_realizadas' => ['pesquisa_previa_bens', 'cnd_federal'],
            '_fontes_meta' => ['pesquisa_previa_bens' => ['codigo' => 200, 'status' => 'sucesso'], 'cnd_federal' => ['codigo' => 200]],
            'pesquisa_previa_bens' => ['status_consulta' => 'SUCESSO', 'entregue_em' => '2026-10-20T12:03:05Z']],
    ]);
    $pedido = \App\Models\PesquisaPreviaPedido::create([
        'user_id' => $this->clienteUserId, 'documento' => '19131243000197', 'uf' => 'SP',
        'referencia_tipo' => 'participante', 'referencia_id' => $this->participanteId,
        'consulta_lote_id' => $this->loteId, 'idempotency_key' => 'trilha-pesquisa-sintetica',
        'estado' => 'respondido', 'protocolo' => 'PROTO-SINTETICO',
        'pago_em' => '2026-10-20 12:00:10', 'respondido_em' => '2026-10-20 12:03:00',
    ]);
    $svc = app(TrilhaConsultasService::class);
    $tempo = $svc->temposAssincronos([$this->loteId])->get($this->loteId)->first();
    expect(array_column($tempo->etapas, 'ms'))->toBe([10000, 170000, 5000])
        ->and($svc->temposAssincronos([$this->loteId], 'cnd_federal'))->toBeEmpty();
    $this->actingAs($this->admin)->get('/app/admin/consultas?gaveta=trilha&lote='.$this->loteId.'&fonte=cnd_federal')
        ->assertOk()->assertDontSee('data-tempo-etapa=', false)->assertDontSee('inclui a espera da origem');
    // Sem recorte de fonte, a linha da pesquisa liga ao pedido dela pelo documento.
    $this->actingAs($this->admin)->get('/app/admin/consultas?gaveta=trilha&lote='.$this->loteId)
        ->assertOk()->assertSee('pedido 10,0 s · resultado 2 min 50 s · entrega 5,0 s');
    $pedido->update(['referencia_id' => $this->participanteId + 10000]);
    $semRepasse = $svc->temposAssincronos([$this->loteId])->get($this->loteId)->first();
    expect($semRepasse->etapas[2]->ms)->toBeNull();
    // O vínculo explícito com o pedido continua válido mesmo após a perda do cadastro do alvo.
    $resultado = \App\Models\ConsultaResultado::where('consulta_lote_id', $this->loteId)->firstOrFail();
    $dados = $resultado->resultado_dados;
    $dados['pesquisa_previa_bens']['pedido_id'] = $pedido->id;
    $resultado->update(['resultado_dados' => $dados]);
    expect($svc->temposAssincronos([$this->loteId])->get($this->loteId)->first()->etapas[2]->ms)->toBe(5000);
});

it('mostra quanto o pedido levou e quanto cada fonte demorou na origem', function () {
    \App\Models\ConsultaLote::whereKey($this->loteId)->update([
        'status' => 'concluido', 'created_at' => now()->subMinutes(10), 'processado_em' => now()->subMinutes(10)->addSeconds(399),
    ]);
    \App\Models\FonteChamada::create([
        'provedor' => 'infosimples', 'slug' => 'receita-federal/pgfn', 'fonte_chave' => 'cnd_federal',
        'status' => 'sucesso', 'code' => 200, 'duracao_ms' => 125000, 'consulta_lote_id' => $this->loteId,
        'created_at' => now(),
    ]);

    $lote = app(TrilhaConsultasService::class)->lotes([])->getCollection()->firstWhere('id', $this->loteId);
    $linha = app(TrilhaConsultasService::class)->linhasDosLotes([])->firstWhere('fonte_chave', 'cnd_federal');

    expect($lote->duracao_ms)->toBe(399000)
        ->and($linha->tempo_ms)->toBe(125000);

    $this->actingAs($this->admin)->get('/app/admin/consultas?gaveta=trilha')
        ->assertOk()
        ->assertSee('6 min 39 s')
        ->assertSee('2 min 5 s');
});

it('🔴 200 com só parte dos TRFs emitidos é PARCIAL, e a linha diz quais', function () {
    // Lote 782 (2026-09-28): a Certidão Unificada voltou 200 com o PDF de TRF1, TRF3 e TRF5. O
    // código é da CHAMADA; lido sozinho, dizia que a certidão da Justiça Federal tinha saído.
    $regioes = fn (array $faltam) => array_map(fn ($s) => [
        'sigla' => $s, 'resultado' => in_array($s, $faltam, true) ? 'nao_emitida' : 'nada_consta',
    ], ['TRF1', 'TRF2', 'TRF3', 'TRF4', 'TRF5']);

    $p = new PersistenciaCnpj;
    $p->gravar($this->loteId, 'participante', $this->participanteId, new ResultadoFonte(
        chave: 'certidao_trf_direta',
        dados: ['certidao_trf_direta' => ['status' => 'INDETERMINADO', 'regioes' => $regioes(['TRF2', 'TRF4'])]],
        status: 'sucesso', custoCreditos: 1.0, billable: false, codigo: 200,
    ));
    $p->gravar($this->loteId, 'participante', $this->participanteId, new ResultadoFonte(
        chave: 'certidao_trf_criminal_direta',
        dados: ['certidao_trf_criminal_direta' => ['status' => 'Negativa', 'regioes' => $regioes([])]],
        status: 'sucesso', custoCreditos: 1.0, billable: false, codigo: 200,
    ));

    $linhas = app(TrilhaConsultasService::class)->linhasDosLotes([], [$this->loteId])->keyBy('fonte_chave');

    expect($linhas['certidao_trf_direta']->codigo)->toBe(200)
        ->and($linhas['certidao_trf_direta']->status)->toBe('parcial')
        ->and(array_column($linhas['certidao_trf_direta']->partes, 'entregou', 'sigla'))
        ->toBe(['TRF1' => true, 'TRF2' => false, 'TRF3' => true, 'TRF4' => false, 'TRF5' => true])
        ->and($linhas['certidao_trf_criminal_direta']->status)->toBe('sucesso')
        // Fonte sem partes não ganha coluna nova.
        ->and($linhas['cnd_federal']->partes)->toBe([]);

    $this->actingAs($this->admin)->get('/app/admin/consultas?gaveta=trilha&lote='.$this->loteId)
        ->assertOk()
        ->assertSee('3 de 5 emitidas')
        ->assertSee('5 de 5 emitidas')
        ->assertSee('TRF4 ✗', false);
});

/**
 * Ao lado do custo do provedor, o que o CLIENTE pagou por aquela fonte. Vem de
 * `_fontes_meta.<fonte>.preco`, que a persistência grava a partir do `precosVenda` do job — e a
 * primeira gravação vence, porque retry não muda o que o pedido original cobrou.
 */
it('mostra o preço cobrado do cliente por fonte, e a primeira gravação vence', function () {
    $p = new PersistenciaCnpj;
    $p->comPrecosVenda(['cndt' => 1.5]);
    $resultado = new ResultadoFonte(
        chave: 'cndt',
        dados: ['cndt' => ['status' => 'NEGATIVA'], 'consultas_realizadas' => ['cndt']],
        status: 'sucesso', custoCreditos: 0.40, billable: true, codigo: 200,
    );
    $p->gravar($this->loteId, 'participante', $this->participanteId, $resultado);

    // Retry com preço de retry (50% off) não reescreve o preço do pedido.
    $retry = new PersistenciaCnpj;
    $retry->comPrecosVenda(['cndt' => 0.75]);
    $retry->gravar($this->loteId, 'participante', $this->participanteId, $resultado);

    $linhas = app(TrilhaConsultasService::class)->linhasDosLotes([], [$this->loteId])->keyBy('fonte_chave');

    expect($linhas['cndt']->cobrado)->toBe(1.5)
        // Gravada sem `precosVenda` (lote de plano / histórico): não inventa preço.
        ->and($linhas['cnd_federal']->cobrado)->toBeNull();

    $this->actingAs($this->admin)->get('/app/admin/consultas?gaveta=trilha&lote='.$this->loteId)
        ->assertOk()
        ->assertSee('Cobrado')
        ->assertSee(\App\Support\Dinheiro::brl(1.5));
});

it('cadastral que o cliente não escolheu sai marcado como automático', function (?array $escolhidas, bool $automatica) {
    DB::table('consulta_lotes')->where('id', $this->loteId)->update([
        'fontes_selecionadas' => $escolhidas === null ? null : json_encode($escolhidas),
    ]);
    DB::table('consulta_resultados')->where('consulta_lote_id', $this->loteId)->update([
        'resultado_dados' => json_encode(['_fontes_meta' => ['cadastro' => ['codigo' => 200, 'status' => 'sucesso']]]),
    ]);

    $linha = app(TrilhaConsultasService::class)->linhasDosLotes([$this->loteId])->firstWhere('fonte_chave', 'cadastro')
        ?? app(TrilhaConsultasService::class)->linhasDosLotes([])->firstWhere('fonte_chave', 'cadastro');

    expect($linha->automatica)->toBe($automatica);
})->with([
    'só a prévia escolhida' => [['pesquisa_previa_bens'], true],
    'cadastro escolhido' => [['cadastro', 'cndt'], false],
    'lote de plano' => [null, false],
]);
