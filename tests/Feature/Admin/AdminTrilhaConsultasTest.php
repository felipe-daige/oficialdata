<?php

use App\Models\User;
use App\Services\Admin\TrilhaConsultasService;
use App\Services\Consultas\Dto\ResultadoFonte;
use App\Services\Consultas\Persistencia\PersistenciaCnpj;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

/**
 * Trilha das consultas de TODOS os usuários (uma linha por fonte).
 *
 * Existe porque o operador não entra na conta do cliente: quando alguém liga dizendo "a consulta
 * não veio", a única evidência era o log de aplicação. Aqui a fonte e o código do provedor ficam
 * na mesma linha do usuário que pagou por ela.
 */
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
    $this->actingAs($this->admin)->get('/app/admin/consultas')
        ->assertOk()
        ->assertSee('Trilha de consultas')
        ->assertSee('CND Federal (Receita/PGFN)')
        ->assertSee('200')
        ->assertSee('CND Estadual (SEFAZ)')
        ->assertSee('620')
        ->assertSee(User::find($this->clienteUserId)->email);
});

it('nega a tela a quem não é operador', function () {
    $this->actingAs(User::factory()->create())->get('/app/admin/consultas')->assertForbidden();
});

it('expande a fonte que só existe em _fontes_erro', function () {
    $linhas = app(TrilhaConsultasService::class)->linhas([]);

    expect(collect($linhas->items())->pluck('fonte_chave')->all())
        ->toContain('cnd_federal')
        ->toContain('cnd_estadual');
});

it('lê o código do sucesso em _fontes_meta e o da falha em _fontes_erro', function () {
    $linhas = collect(app(TrilhaConsultasService::class)->linhas([])->items())->keyBy('fonte_chave');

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

    $linha = collect(app(TrilhaConsultasService::class)->linhas([])->items())->firstWhere('fonte_chave', 'cndt');

    expect($linha->codigo)->toBe(200)
        ->and($linha->codigo_derivado)->toBeTrue()
        ->and($linha->status)->toBe('sucesso');
});

it('filtra por usuário', function () {
    [$outroLote, $outroParticipante] = montarLoteParticipante();
    (new PersistenciaCnpj)->gravar($outroLote, 'participante', $outroParticipante, new ResultadoFonte(
        chave: 'cndt', dados: ['cndt' => ['status' => 'REGULAR']], status: 'sucesso', codigo: 200,
    ));

    $linhas = app(TrilhaConsultasService::class)->linhas(['user' => $this->clienteUserId]);

    expect(collect($linhas->items())->pluck('user_id')->unique()->all())->toBe([$this->clienteUserId])
        ->and(collect($linhas->items())->pluck('fonte_chave')->all())->not->toContain('cndt');
});

it('filtra por código do provedor', function () {
    $linhas = app(TrilhaConsultasService::class)->linhas(['codigo' => 620]);

    expect(collect($linhas->items())->pluck('fonte_chave')->all())->toBe(['cnd_estadual']);
});

it('filtra por fonte', function () {
    $linhas = app(TrilhaConsultasService::class)->linhas(['fonte' => 'cnd_federal']);

    expect(collect($linhas->items())->pluck('fonte_chave')->all())->toBe(['cnd_federal']);
});

it('leva o documento do alvo para a linha', function () {
    $linha = collect(app(TrilhaConsultasService::class)->linhas([])->items())->first();

    expect($linha->alvo_documento)->toBe('19131243000197')
        ->and($linha->alvo_nome)->toBe('PART')
        ->and($linha->lote_id)->toBe($this->loteId);
});

it('leva do perfil do usuário para a trilha já filtrada nele', function () {
    $alvo = User::find($this->clienteUserId);

    $this->actingAs($this->admin)->get("/app/admin/usuarios/{$alvo->id}")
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

    $chaves = collect(app(TrilhaConsultasService::class)->linhas([])->items())->pluck('fonte_chave');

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

    $chaves = collect(app(TrilhaConsultasService::class)->linhas([])->items())->pluck('fonte_chave');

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

    $this->actingAs($this->admin)->get('/app/admin/consultas')
        ->assertOk()
        ->assertSee('Em andamento', false)
        ->assertSee(App\Support\Dinheiro::brl(165), false);
});

it('conta os alvos que já saíram do lote em voo', function () {
    $voo = app(TrilhaConsultasService::class)->emAndamento([])->firstWhere('id', $this->loteId);

    expect($voo->concluidos)->toBe(1)->and($voo->percentual)->toBe(100);
});

it('soma o custo das linhas e o cobrado do lote', function () {
    DB::table('consulta_lotes')->where('id', $this->loteId)->update(['creditos_cobrados' => 11]);

    $resumo = app(TrilhaConsultasService::class)->resumo([]);

    expect($resumo->custo)->toBe(0.40)
        ->and($resumo->cobrado)->toBe(11.0)
        ->and($resumo->margem)->toBe(10.6)
        ->and($resumo->lotes)->toBe(1);
});

/**
 * O cobrado é do LOTE, não da linha: filtrar por uma fonte encolhe o custo e mantém o débito
 * inteiro. Somar por linha multiplicaria o mesmo débito por quantas fontes o lote tem.
 */
it('não multiplica o cobrado quando o lote tem várias fontes', function () {
    DB::table('consulta_lotes')->where('id', $this->loteId)->update(['creditos_cobrados' => 11]);

    expect(app(TrilhaConsultasService::class)->resumo(['fonte' => 'cnd_federal'])->cobrado)->toBe(11.0);
});

it('filtra por lote', function () {
    $outro = DB::table('consulta_lotes')->insertGetId([
        'user_id' => $this->clienteUserId, 'status' => 'concluido',
        'total_participantes' => 1, 'creditos_cobrados' => 3, 'tab_id' => 'tab-outro',
        'created_at' => now(), 'updated_at' => now(),
    ]);

    expect(app(TrilhaConsultasService::class)->linhas(['lote' => $this->loteId])->total())->toBe(2)
        ->and(app(TrilhaConsultasService::class)->linhas(['lote' => $outro])->total())->toBe(0);
});
