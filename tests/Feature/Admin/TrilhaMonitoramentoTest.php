<?php

use App\Models\OabMonitorada;
use App\Models\Participante;
use App\Models\Processo;
use App\Models\User;
use App\Models\VigilanciaParte;
use App\Services\Admin\AdminUsuariosService;
use App\Services\Admin\TrilhaMonitoramentoService;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Djen\DjenIndisponivel;
use App\Services\Djen\VarreduraOab;
use App\Services\Monitoramento\CobrancaMonitoramento;
use App\Services\Monitoramento\RegistroExecucaoMonitoramento as Execucao;
use App\Services\Monitoramento\VarreduraProcessos;
use App\Services\Monitoramento\VigilanciaPartes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

/**
 * A trilha admin (`/app/admin/consultas`) e a ficha do usuário só liam `consulta_lotes`. Varredura
 * de processo, vigilância de parte e OAB nunca nascem como lote, então nunca apareciam: a conta
 * u583 tinha 38 processos monitorados e a trilha mostrava 4 lotes (20/10/2026).
 */
const TM_PJE = '80230503220228050001'; // PJe TJBA

beforeEach(function () {
    config([
        'consultas.providers.tjba_pje.habilitado' => true,
        'consultas.providers.tjba_pje.busca_partes_habilitada' => false,
        'consultas.providers.tjba_projudi.habilitado' => true,
        'services.twocaptcha.key' => 'teste',
        'consultas.providers.eproc.portais.tjba.primeiro-grau' => ['habilitado' => true, 'url' => 'https://eproc1g.tjba.test', 'app' => 'eproc'],
        'consultas.providers.eproc.pausa_ms' => 0,
        'advocacia.fontes_publicas_liberadas' => ['tjba_eproc_primeiro_grau', 'tjba_pje_primeiro_grau', 'tjba_pje_segundo_grau', 'tjba_projudi_primeiro_grau'],
        'advocacia.fontes_em_manutencao' => [],
        'djen.pausa_ms' => 0,
    ]);
});

function tmProvider(array $porSlug): void
{
    app()->instance(ConsultaProvider::class, new class($porSlug) implements ConsultaProvider
    {
        public function __construct(private array $porSlug) {}

        public function nome(): string
        {
            return 'fake';
        }

        public function consultar(string $slug, array $params): RespostaProvider
        {
            return ($this->porSlug[$slug] ?? fn () => new RespostaProvider('retry', 200, [], 'sem resposta'))();
        }
    });
}

function tmMonitorado(?int $userId = null): Processo
{
    return Processo::create([
        'user_id' => $userId ?? User::factory()->create()->id, 'numero_cnj' => TM_PJE,
        'tribunal' => Processo::tribunalDoNumero(TM_PJE), 'monitorado' => true, 'monitorado_desde' => now(),
    ]);
}

function tmExecucoes(): \Illuminate\Support\Collection
{
    return DB::table('monitoramento_execucoes')->orderBy('id')->get();
}

// ------------------------------------------------------------------ escrita

test('varredura de processo com movimentação nova registra novidade com a contagem', function () {
    tmProvider(['pje-consulta-publica/tjba/primeiro-grau' => fn () => new RespostaProvider('sucesso', 200, ['data' => [['processos' => [[
        'processo' => Processo::formatarNumero(TM_PJE),
        'classe' => 'Mandado de Segurança Cível',
        'ultimas_movimentacoes' => [['data' => '15/10/2026', 'movimento' => 'Conclusos para decisão']],
    ]], 'pagina_atual' => 1, 'paginas' => 1]]])]);
    $processo = tmMonitorado();

    app(VarreduraProcessos::class)->executar(collect([$processo]));

    $e = tmExecucoes();
    expect($e)->toHaveCount(1)
        ->and($e[0]->tipo)->toBe(Execucao::TIPO_PROCESSO)
        ->and((int) $e[0]->alvo_id)->toBe($processo->id)
        ->and((int) $e[0]->user_id)->toBe($processo->user_id)
        ->and($e[0]->fonte_chave)->toBe('tjba_pje_primeiro_grau');
    // A primeira leitura é linha de base (`historica`): sem novidade, mas registrada.
    $movs = $processo->fresh()->movimentacoes()->where('historica', false)->count();
    expect($e[0]->desfecho)->toBe($movs > 0 ? Execucao::NOVIDADE : Execucao::SEM_NOVIDADE)
        ->and((int) $e[0]->novidades)->toBe($movs);
});

test('🔴 chamada ao tribunal feita na varredura leva a conta do dono do processo para o ledger', function () {
    tmProvider(['pje-consulta-publica/tjba/primeiro-grau' => function () {
        // O que a chamada real gravaria: lê o contexto de quem está varrendo.
        app(\App\Services\Provedores\RegistroCustoProvedor::class)->registrar('pje_consulta_publica', 'pje-consulta-publica/tjba/primeiro-grau', 'tjba_pje_primeiro_grau',
            new RespostaProvider('sucesso', 200, [], null, billable: true, price: 0.04));

        return new RespostaProvider('nao_encontrado', 200, ['data' => [['processos' => [], 'pagina_atual' => 1, 'paginas' => 1]]]);
    }]);
    $dono = User::factory()->create();
    $contaId = DB::table('accounts')->insertGetId(['owner_user_id' => $dono->id, 'nome' => 'Conta', 'created_at' => now(), 'updated_at' => now()]);

    app(VarreduraProcessos::class)->executar(collect([tmMonitorado($dono->id)]));

    $linha = DB::table('provedor_custos')->where('fonte_chave', 'tjba_pje_primeiro_grau')->first();
    expect($linha)->not->toBeNull()
        ->and((int) $linha->account_id)->toBe($contaId)
        ->and($linha->origem)->toBe('monitoramento');
});

test('tribunal que não tem o número e tribunal mudo ficam distintos na trilha', function () {
    $vazio = fn () => new RespostaProvider('nao_encontrado', 200, ['data' => [['processos' => [], 'pagina_atual' => 1, 'paginas' => 1]]], 'Processo não localizado.');
    tmProvider(['pje-consulta-publica/tjba/primeiro-grau' => $vazio, 'pje-consulta-publica/tjba/segundo-grau' => $vazio,
        'tjba-projudi/primeiro-grau' => $vazio, 'eproc/tjba/primeiro-grau' => $vazio]);
    app(VarreduraProcessos::class)->executar(collect([tmMonitorado()]));

    tmProvider([]);
    app(VarreduraProcessos::class)->executar(collect([tmMonitorado()]));

    expect(tmExecucoes()->pluck('desfecho')->all())->toBe([Execucao::NAO_LOCALIZADO, Execucao::SEM_RESPOSTA]);
});

test('vigilância que não chegou a consultar registra por quê', function () {
    $user = User::factory()->create();
    $parte = Participante::create(['cliente_id' => donoTeste($user->id), 'user_id' => $user->id,
        'documento' => '02558157000162', 'razao_social' => 'Acme Comércio']);
    // Tribunal sem fonte: a vigilância adia sem consultar.
    $v = VigilanciaParte::create(['user_id' => $user->id, 'participante_id' => $parte->id,
        'tribunal' => '8.99', 'grau' => 1, 'status' => 'ativa', 'frequencia_dias' => 7]);

    app(VigilanciaPartes::class)->executar(collect([$v]));

    $e = tmExecucoes();
    expect($e)->toHaveCount(1)
        ->and($e[0]->tipo)->toBe(Execucao::TIPO_PARTE)
        ->and($e[0]->desfecho)->toBe(Execucao::NAO_EXECUTADA)
        ->and($e[0]->alvo_rotulo)->toBe('Acme Comércio')
        ->and(json_decode($e[0]->detalhes, true)['motivo'])->toBe('cobertura')
        // Não chamou a origem: nem tempo nem custo para medir.
        ->and($e[0]->duracao_ms)->toBeNull()
        ->and($e[0]->custo_provedor)->toBeNull();
});

// ------------------------------------------------------------------ tempo e custo da verificação

test('medir soma o que o ledger gravou dentro dela, inclusive aninhada', function () {
    $ledger = app(\App\Services\Provedores\RegistroCustoProvedor::class);
    $registrar = fn (float $preco) => $ledger->registrar('pje_consulta_publica', 'pje-consulta-publica/tjba/primeiro-grau', 'tjba_pje_primeiro_grau',
        new RespostaProvider('sucesso', 200, [], null, billable: true, price: $preco));

    [$retorno, $fora] = $ledger->medir(function () use ($ledger, $registrar) {
        $registrar(0.30);
        [, $dentro] = $ledger->medir(fn () => $registrar(0.04));
        expect($dentro)->toBe(0.04);

        return 'ok';
    });

    expect($retorno)->toBe('ok')->and($fora)->toBe(0.34);
    // Fora de qualquer medição o gasto continua indo ao ledger, sem somar em lugar nenhum.
    $registrar(1.0);
    expect((float) DB::table('provedor_custos')->sum('custo_reais'))->toBe(1.34);
});

test('medição esquecida no teto não faz a próxima perder o próprio custo', function () {
    $ledger = app(\App\Services\Provedores\RegistroCustoProvedor::class);
    // 49 medições esquecidas (exceção no meio da varredura) e uma legítima aberta por cima; a de
    // dentro passa do teto e descarta a mais velha — a legítima não pode perder o próprio id.
    foreach (range(1, 49) as $_) {
        $ledger->abrirMedicao();
    }
    $fora = $ledger->abrirMedicao();
    $dentro = $ledger->abrirMedicao();
    $ledger->registrar('pje_consulta_publica', 'pje-consulta-publica/tjba/primeiro-grau', 'tjba_pje_primeiro_grau',
        new RespostaProvider('sucesso', 200, [], null, billable: true, price: 0.10));

    expect($ledger->fecharMedicao($dentro))->toBe(0.1)
        ->and($ledger->fecharMedicao($fora))->toBe(0.1);
});

test('a verificação de processo grava o tempo e o custo da chamada ao tribunal', function () {
    tmProvider(['pje-consulta-publica/tjba/primeiro-grau' => function () {
        app(\App\Services\Provedores\RegistroCustoProvedor::class)->registrar('pje_consulta_publica', 'pje-consulta-publica/tjba/primeiro-grau', 'tjba_pje_primeiro_grau',
            new RespostaProvider('sucesso', 200, [], null, billable: true, price: 0.04));

        return new RespostaProvider('nao_encontrado', 200, ['data' => [['processos' => [], 'pagina_atual' => 1, 'paginas' => 1]]]);
    }]);

    app(VarreduraProcessos::class)->executar(collect([tmMonitorado()]));

    $e = tmExecucoes()->first();
    $ledger = (float) DB::table('provedor_custos')->sum('custo_reais');
    expect($ledger)->toBeGreaterThan(0)
        ->and((float) $e->custo_provedor)->toBe(round($ledger, 4))
        ->and($e->duracao_ms)->not->toBeNull();
});

test('o custo de uma consulta que cobre o grupo é rateado entre os processos', function () {
    $user = User::factory()->create();
    $grupo = collect([tmMonitorado($user->id), Processo::create(['user_id' => $user->id, 'numero_cnj' => '80230513220228050001',
        'tribunal' => '8.05', 'monitorado' => true, 'monitorado_desde' => now()])]);

    app(Execucao::class)->processos($grupo, 'tjba_pje_primeiro_grau', Execucao::SEM_NOVIDADE, now(), [], ['duracao_ms' => 1500, 'custo' => 0.48]);

    $e = tmExecucoes();
    expect($e->pluck('custo_provedor')->map(fn ($v) => (float) $v)->all())->toBe([0.24, 0.24])
        ->and($e->pluck('duracao_ms')->map(fn ($v) => (int) $v)->all())->toBe([1500, 1500])
        ->and(json_decode($e[0]->detalhes, true)['custo_grupo'])->toBe(0.48);
});

test('OAB grava o tempo da janela e custo zero', function () {
    $oab = OabMonitorada::create(['user_id' => User::factory()->create()->id, 'numero' => '117177', 'uf' => 'SP']);
    Http::fake(['comunicaapi.pje.jus.br/*' => Http::response(['count' => 0, 'items' => []])]);

    app(VarreduraOab::class)->janela($oab, '2026-09-28', '2026-09-29');

    $e = tmExecucoes()->first();
    expect($e->duracao_ms)->not->toBeNull()->and((float) $e->custo_provedor)->toBe(0.0);
});

test('tribunal fora do ar: a verificação não chamou a origem e fica sem tempo nem custo', function () {
    config(['consultas.providers.tjba_pje.habilitado' => false, 'advocacia.fontes_publicas_liberadas' => []]);
    tmProvider([]);

    app(VarreduraProcessos::class)->executar(collect([tmMonitorado()]));

    $e = tmExecucoes()->first();
    expect($e->desfecho)->toBe(Execucao::INDISPONIVEL)
        ->and($e->duracao_ms)->toBeNull()
        ->and($e->custo_provedor)->toBeNull();
});

test('desfecho da vigilância sai do que a varredura devolveu', function (array $r, string $esperado) {
    expect(Execucao::desfechoDaParte($r))->toBe($esperado);
})->with([
    'não consultou' => [['chamadas' => 0, 'processos' => 0, 'novos' => 0], Execucao::NAO_EXECUTADA],
    'processo novo' => [['chamadas' => 1, 'processos' => 3, 'novos' => 1], Execucao::NOVIDADE],
    'nada novo' => [['chamadas' => 1, 'processos' => 3, 'novos' => 0], Execucao::SEM_NOVIDADE],
    'nada voltou' => [['chamadas' => 2, 'processos' => 0, 'novos' => 0], Execucao::SEM_PROCESSOS],
]);

test('varredura de OAB registra novidades e a queda do DJEN', function () {
    $oab = OabMonitorada::create(['user_id' => User::factory()->create()->id, 'numero' => '117177', 'uf' => 'SP']);
    Http::fakeSequence('comunicaapi.pje.jus.br/*')
        ->push(['count' => 1, 'items' => [['id' => 1, 'data_disponibilizacao' => '2026-09-01', 'siglaTribunal' => 'TJSP',
            'tipoComunicacao' => 'Intimação', 'nomeOrgao' => 'Vara', 'texto' => 't', 'numero_processo' => '10007440420268260022',
            'numeroprocessocommascara' => '1000744-04.2026.8.26.0022', 'status' => 'P', 'destinatarioadvogados' => []]]])
        ->push('erro', 500);

    app(VarreduraOab::class)->janela($oab, '2026-09-28', '2026-09-29');
    expect(fn () => app(VarreduraOab::class)->janela($oab, '2026-09-29', '2026-09-30'))->toThrow(DjenIndisponivel::class);

    $e = tmExecucoes();
    expect($e->pluck('desfecho')->all())->toBe([Execucao::NOVIDADE, Execucao::SEM_RESPOSTA])
        ->and((int) $e[0]->novidades)->toBe(1)
        ->and($e[0]->alvo_rotulo)->toContain('OAB 117177/SP');
});

// ------------------------------------------------------------------ dinheiro

test('a cobrança do processo é anotada com valor e motivo, e o ledger confere', function () {
    $user = User::factory()->create();
    app(\App\Services\SaldoService::class)->add($user, 50.0, 'manual_add', 'saldo de teste');
    $processo = tmMonitorado($user->id);

    expect(app(CobrancaMonitoramento::class)->cobrarProcesso($processo))->toBe(CobrancaMonitoramento::COBRADO);

    $anotada = Cache::get("monitoramento:cobranca:processo:{$processo->id}");
    $debitado = -1 * (float) DB::table('credit_transactions')->where('type', 'monitoramento_processo')->sum('amount');
    // Sem plano = Gratuito, que paga o processo por MENSALIDADE (2026-10-08): esta abre o mês.
    $mensal = app(\App\Services\Monitoramento\PrecoMonitoramento::class)->mensalidadeProcessoDe($user);
    expect($anotada)->not->toBeNull()
        ->and($debitado)->toBeGreaterThan(0)
        ->and($anotada['valor'])->toBe(round($debitado, 2))
        ->and($anotada['base'])->toBe($mensal !== null ? Execucao::COBRANCA_MENSALIDADE : Execucao::COBRANCA_VERIFICACAO);

    // A verificação seguinte, dentro do mês pago, é R$ 0 e diz por quê.
    if ($mensal !== null) {
        $processo->fresh()->update(['proxima_varredura_em' => now()->subMinute()]);
        app(CobrancaMonitoramento::class)->cobrarProcesso($processo->fresh());
        expect(Cache::get("monitoramento:cobranca:processo:{$processo->id}"))
            ->toBe(['valor' => 0.0, 'base' => Execucao::COBRANCA_MENSALIDADE_VIGENTE]);
    }
});

test('a linha guarda o cobrado anotado e o estorno feito na própria varredura', function () {
    $processo = tmMonitorado();
    Execucao::anotarCobranca(Execucao::TIPO_PROCESSO, $processo->id, 0.6, Execucao::COBRANCA_VERIFICACAO);
    tmProvider([]); // tribunal mudo: a varredura estorna

    app(VarreduraProcessos::class)->executar(collect([$processo]));

    $e = tmExecucoes()->first();
    $estorno = (float) DB::table('credit_transactions')->where('type', 'monitoramento_processo_refund')->sum('amount');
    expect($e->desfecho)->toBe(Execucao::SEM_RESPOSTA)
        ->and((float) $e->valor_cobrado)->toBe(0.6)
        ->and($e->cobranca)->toBe(Execucao::COBRANCA_VERIFICACAO)
        ->and((float) $e->valor_estornado)->toBe(round($estorno, 2))
        // A anotação é consumida: a próxima verificação não herda o débito desta.
        ->and(Cache::has("monitoramento:cobranca:processo:{$processo->id}"))->toBeFalse();
});

test('R$ 0 do mês já pago não apaga a mensalidade cobrada minutos antes', function () {
    Execucao::anotarCobranca(Execucao::TIPO_PARTE, 7, 7.0, Execucao::COBRANCA_MENSALIDADE);
    Execucao::anotarCobranca(Execucao::TIPO_PARTE, 7, 0.0, Execucao::COBRANCA_MENSALIDADE_VIGENTE, sobrescrever: false);

    expect(Cache::get('monitoramento:cobranca:parte:7'))->toBe(['valor' => 7.0, 'base' => Execucao::COBRANCA_MENSALIDADE]);
});

test('OAB sai como incluso no plano, a R$ 0', function () {
    $oab = OabMonitorada::create(['user_id' => User::factory()->create()->id, 'numero' => '117177', 'uf' => 'SP']);
    Http::fake(['comunicaapi.pje.jus.br/*' => Http::response(['count' => 0, 'items' => []])]);

    app(VarreduraOab::class)->janela($oab, '2026-09-28', '2026-09-29');

    $e = tmExecucoes()->first();
    expect((float) $e->valor_cobrado)->toBe(0.0)->and($e->cobranca)->toBe(Execucao::COBRANCA_COTA_PLANO);
});

test('falha ao registrar nunca derruba a varredura', function () {
    // Vigilância sem id: o insert viola NOT NULL e o registro engole o erro.
    app(Execucao::class)->parte(new VigilanciaParte(['tribunal' => '8.26']), ['chamadas' => 1], null);

    expect(tmExecucoes())->toHaveCount(0);
});

// ------------------------------------------------------------------ leitura

function tmRegistro(int $userId, string $tipo, string $desfecho, string $rotulo, int $novidades = 0, ?string $quando = null, array $dinheiro = [], int $alvoId = 1): void
{
    DB::table('monitoramento_execucoes')->insert($dinheiro + [
        'user_id' => $userId, 'tipo' => $tipo, 'alvo_id' => $alvoId, 'alvo_rotulo' => $rotulo,
        'fonte_chave' => $tipo === 'oab' ? 'djen' : 'tjba_pje_primeiro_grau', 'desfecho' => $desfecho,
        'novidades' => $novidades, 'detalhes' => json_encode(['monitorado' => true]), 'created_at' => $quando ?? now(),
    ]);
}

test('a trilha admin lista as verificações de processo, parte e OAB', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $cliente = User::factory()->create(['email' => 'escritorio@monitora.test']);
    tmRegistro($cliente->id, 'processo', 'novidade', '8023050-32.2022.8.05.0001', 2, null,
        ['valor_cobrado' => 0.6, 'valor_estornado' => 0, 'cobranca' => 'verificacao']);
    tmRegistro($cliente->id, 'parte', 'sem_novidade', 'Acme Comércio', 0, null,
        ['valor_cobrado' => 0, 'valor_estornado' => 0, 'cobranca' => 'cota_plano']);
    tmRegistro($cliente->id, 'oab', 'sem_resposta', 'OAB 117177/SP');
    tmRegistro($cliente->id, 'processo', 'sem_resposta', '0000001-00.2025.8.26.0100', 0, null,
        ['valor_cobrado' => 0.6, 'valor_estornado' => 0.6, 'cobranca' => 'verificacao']);

    // Os alvos destes registros não existem (alvo_id 1): a lista de monitoramentos não os tem, e as
    // verificações caem na linha "Verificações sem monitoramento" — nunca somem da tela.
    $this->actingAs($admin)->get('/app/admin/consultas?gaveta=trilha&aba=processos')->assertOk()
        ->assertSee('Verificações sem monitoramento')
        ->assertSee('8023050-32.2022.8.05.0001')->assertSee('2 movimentações novas')
        ->assertSee('Parte monitorada')->assertSee('sem novidade')
        ->assertSee('OAB monitorada')->assertSee('DJEN não respondeu')
        ->assertSee('escritorio@monitora.test')
        ->assertSee('por verificação')->assertSee('incluso no plano')->assertSee('valor não registrado')
        // `Dinheiro::brl` separa "R$" do número com NBSP.
        ->assertSee("estornado R$\u{A0}0,60")
        // Resumo do recorte: 4 verificações, R$ 1,20 cobrados, R$ 0,60 estornados.
        // Resumo do recorte, nos cartões: 4 verificações, R$ 1,20 cobrados − R$ 0,60 estornados.
        ->assertSeeInOrder(['data-cartao="Verificações"', '>4<', 'data-cartao="Cobrado líquido"',
            "Cobrado R$\u{A0}1,20 − estornado R$\u{A0}0,60", "R$\u{A0}0,60"], false);

    expect(app(TrilhaMonitoramentoService::class)->execucoes(['monitoramento_tipo' => 'parte'])->total())->toBe(1);
});

test('filtro de pessoa e busca valem para o monitoramento; filtro de lote o esconde', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $um = User::factory()->create();
    $outro = User::factory()->create();
    tmRegistro($um->id, 'processo', 'sem_novidade', '8023050-32.2022.8.05.0001');
    tmRegistro($outro->id, 'processo', 'sem_novidade', '0000001-00.2025.8.26.0100');
    $svc = app(TrilhaMonitoramentoService::class);

    expect($svc->execucoes(['user' => $um->id])->total())->toBe(1)
        // O operador cola o CNJ só com dígitos; o rótulo está formatado.
        ->and($svc->execucoes(['q' => '80230503220228050001'])->total())->toBe(1)
        ->and($svc->aplicavel(['status' => 'fatal']))->toBeFalse()
        ->and($svc->aplicavel([]))->toBeTrue();

    $this->actingAs($admin)->get('/app/admin/consultas?gaveta=trilha&status=fatal')->assertOk()
        ->assertDontSee('Verificações do monitoramento')->assertDontSee('Monitoramentos: processos, partes e OAB');
});

test('🔴 alvo que deixou de ser monitorado sai marcado na trilha, com filtro e contagem — o histórico fica', function () {
    // Felipe, 20/10/2026: parou de monitorar as duas OABs e a trilha seguia dizendo "OAB monitorada"
    // sem nada que contasse que o acompanhamento acabou. A OAB é APAGADA ao parar; o processo
    // desliga `monitorado`; a vigilância vira `cancelada`.
    $admin = User::factory()->create(['is_admin' => true]);
    $u = User::factory()->create();
    $oabAtiva = OabMonitorada::create(['user_id' => $u->id, 'numero' => '117177', 'uf' => 'SP']);
    $oabRemovida = OabMonitorada::create(['user_id' => $u->id, 'numero' => '11555', 'uf' => 'SP']);
    $ativo = tmMonitorado($u->id);
    $parado = Processo::create(['user_id' => $u->id, 'numero_cnj' => '00000010020258260100', 'tribunal' => '8.26',
        'monitorado' => true, 'monitorado_desde' => now()->subDays(3)]);
    $semSaldo = Processo::create(['user_id' => $u->id, 'numero_cnj' => '00000020020258260100', 'tribunal' => '8.26',
        'monitorado' => true, 'monitorado_desde' => now()->subDays(3), 'monitoramento_pausado_motivo' => 'saldo']);
    $vigiada = VigilanciaParte::create(['user_id' => $u->id, 'tribunal' => '8.26', 'grau' => 1, 'frequencia_dias' => 7]);
    $cancelada = VigilanciaParte::create(['user_id' => $u->id, 'tribunal' => '8.13', 'grau' => 1, 'frequencia_dias' => 7]);

    tmRegistro($u->id, 'oab', 'sem_novidade', 'OAB 117177/SP', alvoId: $oabAtiva->id);
    tmRegistro($u->id, 'oab', 'sem_novidade', 'OAB 11555/SP', alvoId: $oabRemovida->id);
    tmRegistro($u->id, 'oab', 'sem_novidade', 'OAB 11555/SP', alvoId: $oabRemovida->id);
    tmRegistro($u->id, 'processo', 'sem_novidade', '8023050-32.2022.8.05.0001', alvoId: $ativo->id);
    tmRegistro($u->id, 'processo', 'sem_novidade', '0000001-00.2025.8.26.0100', alvoId: $parado->id);
    tmRegistro($u->id, 'processo', 'sem_novidade', '0000002-00.2025.8.26.0100', alvoId: $semSaldo->id);
    tmRegistro($u->id, 'parte', 'sem_novidade', 'Acme Comércio', alvoId: $vigiada->id);
    tmRegistro($u->id, 'parte', 'sem_novidade', 'Beta Ltda', alvoId: $cancelada->id);

    $oabRemovida->delete();
    app(\App\Services\Monitoramento\MonitorarProcessoService::class)->desativar($parado);
    app(VigilanciaPartes::class)->cancelar($cancelada);

    $svc = app(TrilhaMonitoramentoService::class);
    $situacao = collect($svc->execucoes([])->items())->mapWithKeys(fn ($e) => [$e->alvo_rotulo => $e->situacao_alvo])->sortKeys();

    expect($situacao->all())->toBe(collect([
        'OAB 117177/SP' => 'ativo', 'OAB 11555/SP' => 'encerrado',
        '8023050-32.2022.8.05.0001' => 'ativo', '0000001-00.2025.8.26.0100' => 'encerrado',
        '0000002-00.2025.8.26.0100' => 'pausado',
        'Acme Comércio' => 'ativo', 'Beta Ltda' => 'encerrado',
    ])->sortKeys()->all())
        // O histórico não some: as verificações aconteceram (e podem ter cobrado).
        ->and($svc->execucoes([])->total())->toBe(8)
        // 2 da OAB removida + o processo desligado + a vigilância cancelada.
        ->and($svc->execucoes(['monitoramento_situacao' => 'encerrado'])->total())->toBe(4)
        ->and($svc->execucoes(['monitoramento_situacao' => 'ativo'])->total())->toBe(3)
        ->and($svc->execucoes(['monitoramento_situacao' => 'pausado'])->total())->toBe(1);

    // Placar por alvo, não por verificação. A OAB apagada direto (sem passar pela tela, como antes
    // de 20/10/2026) não deixou encerramento e não tem como entrar: 2 encerrados, não 3.
    $contagem = $svc->contagemMonitoramentos([]);
    expect([$contagem->ativos, $contagem->pausados, $contagem->encerrados])->toBe([3, 1, 2]);

    // A OAB apagada sem encerramento gravado não está na lista de monitoramentos: as verificações dela
    // caem em "sem monitoramento", com o selo de hoje. O processo desligado e o pausado são linhas.
    $this->actingAs($admin)->get('/app/admin/consultas?gaveta=trilha&aba=processos')->assertOk()
        ->assertSee('Verificações sem monitoramento')
        ->assertSee('monitoramento encerrado')
        ->assertSee('data-monitoramento-alvo="processo:'.$parado->id.'"', false)
        ->assertSee('data-monitoramento-alvo="processo:'.$semSaldo->id.'"', false)
        ->assertSee(now()->setTimezone('America/Sao_Paulo')->format('d/m/Y'));

    $this->actingAs($admin)->get('/app/admin/consultas?gaveta=trilha&aba=processos&monitoramento_situacao=encerrado')->assertOk()
        ->assertSee('OAB 11555/SP')->assertDontSee('OAB 117177/SP');
});

test('consulta única de processo não tem situação de monitoramento', function () {
    $u = User::factory()->create();
    $p = Processo::create(['user_id' => $u->id, 'numero_cnj' => TM_PJE, 'tribunal' => '8.05', 'monitorado' => false]);
    DB::table('monitoramento_execucoes')->insert([
        'user_id' => $u->id, 'tipo' => 'processo', 'alvo_id' => $p->id, 'alvo_rotulo' => '8023050-32.2022.8.05.0001',
        'fonte_chave' => 'tjba_pje_primeiro_grau', 'desfecho' => 'sem_novidade', 'novidades' => 0,
        'detalhes' => json_encode(['monitorado' => false]), 'created_at' => now(),
    ]);

    $e = app(TrilhaMonitoramentoService::class)->execucoes([])->items()[0];
    expect($e->tipo_rotulo)->toBe('Consulta de processo')->and($e->situacao_alvo)->toBeNull();
});

// ------------------------------------------------------------------ monitoramentos (um por alvo)

test('remover OAB e cancelar vigilância guardam quando o monitoramento começou e acabou', function () {
    $u = User::factory()->create(['is_admin' => true]);
    $oab = OabMonitorada::create(['user_id' => $u->id, 'numero' => '11555', 'uf' => 'SP']);
    DB::table('oabs_monitoradas')->where('id', $oab->id)->update(['created_at' => '2026-09-30 07:48:19']);
    $v = VigilanciaParte::create(['user_id' => $u->id, 'tribunal' => '8.26', 'grau' => 1, 'frequencia_dias' => 7]);

    $this->actingAs($u)->deleteJson('/app/oab/'.$oab->id)->assertOk();
    app(VigilanciaPartes::class)->cancelar($v);
    // Cancelar o que já está cancelado não abre um segundo encerramento.
    app(VigilanciaPartes::class)->cancelar($v->fresh());

    $enc = DB::table('monitoramento_encerramentos')->orderBy('id')->get();
    expect($enc)->toHaveCount(2)
        ->and($enc[0]->tipo)->toBe('oab')
        ->and((int) $enc[0]->alvo_id)->toBe($oab->id)
        ->and($enc[0]->alvo_rotulo)->toBe('OAB 11555/SP')
        ->and($enc[0]->iniciado_em)->toBe('2026-09-30 07:48:19')
        ->and($enc[0]->encerrado_em)->not->toBeNull()
        ->and((int) $enc[0]->encerrado_por)->toBe($u->id)
        ->and($enc[1]->tipo)->toBe('parte')
        ->and((int) $enc[1]->alvo_id)->toBe($v->id);
});

test('🔴 a trilha lista um monitoramento por alvo, com início e encerramento, e os ativos primeiro', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $u = User::factory()->create(['email' => 'escritorio@monitora.test']);
    $cnj = fn (string $n) => ['user_id' => $u->id, 'numero_cnj' => $n, 'tribunal' => '8.26'];

    // Os encerrados são os MAIS RECENTES: ordenar só por data os poria no topo.
    $ativo = Processo::create($cnj('00000010020258260100') + ['monitorado' => true, 'monitorado_desde' => '2026-09-01 12:00:00']);
    $semSaldo = Processo::create($cnj('00000020020258260100') + ['monitorado' => true, 'monitorado_desde' => '2026-09-05 12:00:00',
        'monitoramento_pausado_motivo' => 'saldo']);
    $parado = Processo::create($cnj('00000030020258260100') + ['monitorado' => true, 'monitorado_desde' => '2026-10-10 12:00:00']);
    app(\App\Services\Monitoramento\MonitorarProcessoService::class)->desativar($parado);
    // Nunca foi monitorado (consulta única, DJEN): não é monitoramento.
    Processo::create($cnj('00000040020258260100') + ['monitorado' => false]);
    $oab = OabMonitorada::create(['user_id' => $u->id, 'numero' => '117177', 'uf' => 'SP']);
    // OAB removida: a linha foi apagada, só o encerramento sobrou.
    DB::table('monitoramento_encerramentos')->insert(['user_id' => $u->id, 'tipo' => 'oab', 'alvo_id' => 999,
        'alvo_rotulo' => 'OAB 11555/SP', 'iniciado_em' => '2026-09-30 07:48:19', 'encerrado_em' => '2026-10-20 14:23:45']);
    $cliente = \App\Models\Cliente::create(['user_id' => $u->id, 'documento' => '02558157000162', 'razao_social' => 'Acme Comércio']);
    $vigiada = VigilanciaParte::create(['user_id' => $u->id, 'cliente_id' => $cliente->id, 'tribunal' => '8.26', 'grau' => 1, 'frequencia_dias' => 7]);
    $cancelada = VigilanciaParte::create(['user_id' => $u->id, 'tribunal' => '8.13', 'grau' => 1, 'frequencia_dias' => 7]);
    app(VigilanciaPartes::class)->cancelar($cancelada);
    tmRegistro($u->id, 'oab', 'sem_novidade', 'OAB 11555/SP', alvoId: 999);
    tmRegistro($u->id, 'oab', 'sem_novidade', 'OAB 11555/SP', alvoId: 999);
    tmRegistro($u->id, 'processo', 'novidade', '0000001-00.2025.8.26.0100', 1, alvoId: $ativo->id);

    $svc = app(TrilhaMonitoramentoService::class);
    $lista = collect($svc->monitoramentos([])->items());
    $de = fn (string $tipo, int $id) => $lista->first(fn ($m) => $m->tipo === $tipo && (int) $m->alvo_id === $id);

    expect($lista->pluck('situacao')->all())->toBe(['ativo', 'ativo', 'ativo', 'pausado', 'encerrado', 'encerrado', 'encerrado'])
        ->and($de('processo', $ativo->id)->inicio)->toBe('2026-09-01 12:00:00')
        ->and($de('processo', $ativo->id)->fim)->toBeNull()
        ->and((int) $de('processo', $ativo->id)->verificacoes)->toBe(1)
        ->and($de('processo', $parado->id)->fim)->not->toBeNull()
        ->and($de('oab', 999)->inicio)->toBe('2026-09-30 07:48:19')
        ->and($de('oab', 999)->fim)->toBe('2026-10-20 14:23:45')
        ->and((int) $de('oab', 999)->verificacoes)->toBe(2)
        ->and($de('oab', $oab->id)->rotulo)->toBe('OAB 117177/SP')
        ->and($de('parte', $vigiada->id)->rotulo)->toBe('Acme Comércio')
        ->and($de('parte', $vigiada->id)->fonte_nome)->toBe('TJSP · 1º grau')
        ->and($de('parte', $cancelada->id)->fim)->not->toBeNull()
        ->and($lista->where('tipo', 'processo')->count())->toBe(3)
        ->and($svc->monitoramentos(['monitoramento_situacao' => 'encerrado'])->total())->toBe(3)
        ->and($svc->monitoramentos(['monitoramento_tipo' => 'oab'])->total())->toBe(2)
        ->and($svc->monitoramentos(['user' => $admin->id])->total())->toBe(0)
        ->and($svc->monitoramentos(['q' => '11555'])->total())->toBe(1);

    $html = $this->actingAs($admin)->get('/app/admin/consultas?gaveta=trilha&aba=processos')->assertOk()
        ->assertSee('Monitoramentos')->assertSee('Início')->assertSee('Encerramento')->assertSee('em andamento')
        // 30/09 07:48 e 20/10 14:23 UTC, na hora de São Paulo.
        ->assertSee('30/09/2026 04:48')->assertSee('20/10/2026 11:23')
        ->getContent();
    expect(strpos($html, 'data-monitoramento-alvo="oab:'.$oab->id.'"'))
        ->toBeLessThan(strpos($html, 'data-monitoramento-alvo="oab:999"'));
});

test('a ficha do usuário resume o monitoramento por dia, sem afogar a timeline', function () {
    $u = User::factory()->create();
    foreach (range(1, 38) as $i) {
        tmRegistro($u->id, 'processo', $i <= 2 ? 'novidade' : 'sem_novidade', "processo {$i}", $i <= 2 ? 1 : 0, '2026-10-19 15:00:00',
            ['valor_cobrado' => $i <= 3 ? 0.6 : 0, 'valor_estornado' => 0, 'cobranca' => $i <= 3 ? 'verificacao' : 'franquia']);
    }
    tmRegistro($u->id, 'processo', 'sem_resposta', 'processo x', 0, '2026-10-20 12:00:00');

    $tl = app(AdminUsuariosService::class)->timeline($u->id)->where('tipo', 'monitoramento')->values();

    expect($tl)->toHaveCount(2)
        ->and($tl[0]['titulo'])->toBe('Monitoramento de processos · 1 verificação')
        ->and($tl[0]['detalhe'])->toContain('1 sem resposta')
        ->and($tl[1]['titulo'])->toBe('Monitoramento de processos · 38 verificações')
        ->and($tl[1]['detalhe'])->toBe('2 com novidade · R$ 1,80 cobrados');
});

// ------------------------------------------------------------------ aba de processos: uma lista

function tmProcessoComVerificacoes(int $userId, int $quantas): Processo
{
    $p = Processo::create(['user_id' => $userId, 'numero_cnj' => '00000090020258260100', 'tribunal' => '8.26',
        'numero_formatado' => '0000009-00.2025.8.26.0100', 'monitorado' => true, 'monitorado_desde' => now()->subDays(20)]);
    foreach (range(1, $quantas) as $i) {
        tmRegistro($userId, 'processo', $i === $quantas ? 'novidade' : 'sem_novidade', '0000009-00.2025.8.26.0100', $i === $quantas ? 1 : 0,
            now()->subDays($quantas - $i)->toDateTimeString(),
            ['valor_cobrado' => 0.6, 'valor_estornado' => 0, 'cobranca' => 'verificacao', 'duracao_ms' => 5000, 'custo_provedor' => 0.04], $p->id);
    }

    return $p;
}

test('a aba de processos tem uma lista só', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $p = tmProcessoComVerificacoes(User::factory()->create()->id, 2);

    $this->actingAs($admin)->get('/app/admin/consultas?gaveta=trilha&aba=processos')->assertOk()
        ->assertDontSee('Verificações do monitoramento')
        ->assertSee('data-monitoramento-alvo="processo:'.$p->id.'"', false)
        ->assertDontSee('Verificações sem monitoramento');
});

test('o expandir traz as verificações do alvo com tempo e custo', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $p = tmProcessoComVerificacoes(User::factory()->create()->id, 12);
    $svc = app(TrilhaMonitoramentoService::class);

    $doAlvo = $svc->verificacoesDosAlvos(['processo:'.$p->id], [])['processo:'.$p->id];
    expect($doAlvo)->toHaveCount(10)
        ->and($doAlvo->first()->desfecho)->toBe('novidade')
        ->and($doAlvo->first()->tempo_texto)->toBe('5,0 s')
        ->and($doAlvo->first()->custo_provedor)->toBe(0.04);

    $mon = collect($svc->monitoramentos([])->items())->firstWhere('alvo_id', $p->id);
    expect($mon->ultimo_desfecho)->toBe('novidade')
        ->and((float) $mon->cobrado)->toBe(7.2)
        ->and((int) $mon->verificacoes)->toBe(12);

    $this->actingAs($admin)->get('/app/admin/consultas?gaveta=trilha&aba=processos')->assertOk()
        ->assertSee('Ver todas as 12 verificações deste alvo');
});

test('ver todas abre só aquele alvo, inteiro e aberto', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $p = tmProcessoComVerificacoes(User::factory()->create()->id, 12);
    $outro = Processo::create(['user_id' => $p->user_id, 'numero_cnj' => '00000080020258260100', 'tribunal' => '8.26',
        'monitorado' => true, 'monitorado_desde' => now()]);

    $html = $this->actingAs($admin)->get('/app/admin/consultas?gaveta=trilha&aba=processos&alvo=processo:'.$p->id)->assertOk()->getContent();

    expect(substr_count($html, 'data-verificacao='))->toBe(12)
        ->and($html)->toContain('data-monitoramento-alvo="processo:'.$p->id.'" data-aberto="1"')
        ->not->toContain('data-monitoramento-alvo="processo:'.$outro->id.'"');
});

test('trocar de aba não leva a página da outra lista', function () {
    $admin = User::factory()->create(['is_admin' => true]);

    $html = $this->actingAs($admin)->get('/app/admin/consultas?gaveta=trilha&aba=processos&pagina_monitorados=2&user='.$admin->id)->assertOk()->getContent();

    expect($html)->toContain('aba=certidoes&amp;user='.$admin->id)
        ->not->toContain('pagina_monitorados=2&amp;aba=')
        ->not->toMatch('/aba=fora[^"]*pagina_monitorados/');
});

test('processo que o tribunal respondeu sem abrir não aparece como "tribunal não respondeu"', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $cliente = User::factory()->create();
    tmRegistro($cliente->id, 'processo', 'sem_resposta', '5001619-10.2026.8.13.0460', 0, null,
        ['detalhes' => json_encode(['monitorado' => true, 'tribunal_respondeu' => true])]);

    $this->actingAs($admin)->get('/app/admin/consultas?gaveta=trilha&aba=processos')->assertOk()
        ->assertSee('tribunal respondeu, processo não aberto')
        ->assertDontSee('tribunal não respondeu');
});
