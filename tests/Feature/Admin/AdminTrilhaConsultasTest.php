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

it('quebra o desfecho das fontes no cabeçalho do lote', function () {
    $lote = collect(app(TrilhaConsultasService::class)->lotes([])->items())->first();

    expect($lote->desfechos)->toBe(['sucesso' => 1, 'erro_participante' => 1]);
});

it('soma o custo do provedor e o cobrado no cabeçalho do lote', function () {
    DB::table('consulta_lotes')->where('id', $this->loteId)->update(['creditos_cobrados' => 11]);

    $lote = collect(app(TrilhaConsultasService::class)->lotes([])->items())->first();

    expect($lote->custo)->toBe(0.40)
        ->and($lote->cobrado)->toBe(11.0)
        ->and($lote->margem)->toBe(10.6);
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
    $this->actingAs($this->admin)->get('/app/admin/consultas')
        ->assertOk()
        ->assertSee('#'.$this->loteId)
        ->assertSee('2 fontes')
        ->assertSee('CND Federal (Receita/PGFN)')
        ->assertSee('CND Estadual (SEFAZ)')
        ->assertSee('data-aberto="0"', false);
});

/**
 * Filtrar por código e receber lotes FECHADOS esconderia justamente a linha procurada: o operador
 * digita 620 e vê um cabeçalho que não diz onde o 620 está.
 */
it('abre o lote já expandido quando o filtro é de linha', function () {
    $this->actingAs($this->admin)->get('/app/admin/consultas?codigo=620')
        ->assertOk()
        ->assertSee('data-aberto="1"', false)
        ->assertDontSee('data-aberto="0"', false);
});

it('não escreve "1 fontes" no pedido de fonte única', function () {
    $this->actingAs($this->admin)->get('/app/admin/consultas?fonte=cnd_federal')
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
    $html = $this->actingAs($this->admin)->get('/app/admin/consultas')->assertOk()->getContent();

    expect($html)->toContain('trilha-lote-cab')
        ->and($html)->toMatch('/<tr class="[^"]*trilha-lote-cab[^"]*"[^>]*onclick=/')
        ->and($html)->not->toMatch('/<button[^>]*aria-expanded[^>]*onclick=/');
});

/**
 * Os links dentro do cabeçalho (usuário) levam para a trilha já filtrada. Se o clique neles
 * também expandisse, o operador abriria um lote que a navegação vai descartar no mesmo instante.
 */
it('deixa o link do usuário navegar sem expandir o lote', function () {
    $html = $this->actingAs($this->admin)->get('/app/admin/consultas')->assertOk()->getContent();

    expect($html)->toContain("closest('a')");
});

/**
 * O `tabela-cards` genérico rotula célula a célula: no 390px o cabeçalho fechado media 284px
 * (25 lotes = 8 telas de rolagem) e cada fonte virava um card de 219px — um lote de 17 fontes
 * ocupava 4,9 telas. O card da trilha tem grid próprio, como o `.admin-users-table`.
 */
it('marca as células do card com as classes do grid do celular', function () {
    $html = $this->actingAs($this->admin)->get('/app/admin/consultas')->assertOk()->getContent();

    foreach (['trilha-lotes', 'trilha-cel--pedido', 'trilha-cel--usuario', 'trilha-cel--alvo',
        'trilha-cel--fontes', 'trilha-cel--dinheiro', 'trilha-cel--data'] as $classe) {
        expect($html)->toContain($classe);
    }
});
