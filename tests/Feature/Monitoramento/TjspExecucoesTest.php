<?php

use App\Models\Alerta;
use App\Models\Cliente;
use App\Models\Processo;
use App\Models\ProcessoDocumento;
use App\Models\User;
use App\Models\VigilanciaDescoberta;
use App\Models\VigilanciaExecucao;
use App\Models\VigilanciaParte;
use App\Services\AlertaCentralService;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Esaj\EnumerarRelacaoTjsp;
use App\Services\Consultas\Fontes\Advocacia\TjspEsajPrimeiroGrauFonte;
use App\Services\Consultas\Providers\EsajProvider;
use App\Services\Consultas\Providers\IndiceDistribuicaoProvider;
use App\Services\Monitoramento\DescobertasTjsp;
use App\Services\Monitoramento\VigilanciaTjsp;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;

uses(DatabaseTransactions::class);

beforeEach(function () {
    expect(DB::selectOne('select current_database() as db')->db)->toStartWith('oficialdata_test');
    $this->artisan('tjsp:estrutura-vigilancia', ['--aplicar' => true])->assertSuccessful();
    Http::preventStrayRequests();
    Bus::fake();
    Mail::fake();
    Notification::fake();
    config()->set('egresso.sobrepor', 'tjsp_esaj_primeiro_grau=direto;tjsp_esaj_segundo_grau=direto');
    config()->set('consultas.providers.esaj.portais.tjsp', ['url' => 'https://esaj.test', 'colegio_recursal' => 'cposgcr']);
    config()->set('advocacia.fontes_publicas_liberadas', ['tjsp_esaj_primeiro_grau', 'tjsp_esaj_segundo_grau', 'tjsp_eproc_distribuicao']);
    config()->set('consultas.providers.eproc_distribuicao.habilitado', true);
    config()->set('monitoramento_processos.vigilancia_parte.tjsp.enviar_alertas', false);
    $this->user = User::factory()->create();
});

function vigilanciaTjspTeste(User $user, string $documento = '29979036000140', int $grau = 1, int $paginas = 1): VigilanciaParte
{
    $cliente = Cliente::create(['user_id' => $user->id, 'tipo_pessoa' => 'PJ', 'documento' => $documento, 'razao_social' => 'Parte de controle '.$documento]);

    return VigilanciaParte::create([
        'user_id' => $user->id, 'cliente_id' => $cliente->id, 'tribunal' => '8.26', 'grau' => $grau,
        'status' => 'ativa', 'cobrado_ate' => now()->addMonth(), 'frequencia_dias' => 1,
        'paginas_por_varredura' => $paginas, 'inicio_vigilancia_em' => now()->subDays(5),
    ]);
}

function cicloTjspTeste(VigilanciaParte $v): VigilanciaExecucao
{
    return VigilanciaExecucao::create([
        'user_id' => $v->user_id, 'vigilancia_id' => $v->id, 'documento' => $v->documento(),
        'iniciada_em' => now(), 'status' => 'pendente', 'acervos' => [],
    ]);
}

function respostaTjspTeste(int $pagina, array $registros = [], int $total = 1): RespostaProvider
{
    return new RespostaProvider($registros === [] ? 'nao_encontrado' : 'sucesso', 200, ['data' => [[
        'processos' => $registros, 'pagina_atual' => $pagina, 'paginas' => max(1, (int) ceil($total / 25)), 'total_encontrado' => $total,
    ]]], billable: false, price: 0.0);
}

function registroTjspTeste(string $numero = '00419136220068260224'): array
{
    return ['processo' => $numero, 'classe' => 'Procedimento comum', 'distribuicao' => now('America/Sao_Paulo')->format('d/m/Y H:i:s')];
}

function motorTjspTeste(EsajProvider $provider, IndiceDistribuicaoProvider $indice): VigilanciaTjsp
{
    return new VigilanciaTjsp(new EnumerarRelacaoTjsp($provider), $indice, app(DescobertasTjsp::class));
}

it('abre somente foro comprovado ao atingir corte, divide orçamento e deduplica sobreposição', function (int $orcamento) {
    config()->set('monitoramento_processos.vigilancia_parte.tjsp.enviar_alertas', true);
    $v = vigilanciaTjspTeste($this->user, paginas: $orcamento);
    assinarPlanoTeste($this->user, 'profissional');
    $conta = app(\App\Services\Accounts\AccountService::class)->ensureForOwner($this->user)->account;
    $v->update(['inclusa_plano' => true, 'frequencia_dias' => 7]);
    $custo = Mockery::mock(\App\Services\Monitoramento\VigilanciaPartes::class)->makePartial();
    $custo->shouldReceive('custoCombinacao')->andReturn(0.08);
    app()->instance(\App\Services\Monitoramento\VigilanciaPartes::class, $custo);
    $provider = Mockery::mock(EsajProvider::class);
    $pedidas = [];
    $provider->shouldReceive('consultar')->times(5)->andReturnUsing(function ($s, $p) use (&$pedidas) {
        expect($p['sem_custo'])->toBeTrue()->and($p['somente_relacao'])->toBeTrue()->and($p['acervo'])->toBe('cpopg');
        $foro = $p['foro_relacao'] ?? null;
        $pedidas[] = [$foro, $p['pagina']];
        $registros = [registroTjspTeste()];
        if ($foro === null) {
            return respostaTjspTeste(1, $registros, 1000);
        }
        $registros[] = registroTjspTeste('10015131220268260604');

        return respostaTjspTeste($p['pagina'], $p['pagina'] === 1 ? $registros : [], 2);
    });
    $indice = Mockery::mock(IndiceDistribuicaoProvider::class);
    $indice->shouldReceive('consultar')->once()->andReturn(respostaTjspTeste(1, [], 0));
    $motor = motorTjspTeste($provider, $indice);
    for ($tentativa = 0; $tentativa < 5; $tentativa++) {
        $antes = count($pedidas);
        $r = $motor->executar($v);
        expect(count($pedidas) - $antes)->toBeLessThanOrEqual($orcamento);
        $e = VigilanciaExecucao::where('vigilancia_id', $v->id)->sole();
        expect($e->status)->toBe('parcial')->and($v->fresh()->tjsp_ultima_completa_em)->toBeNull();
        if ($e->finalizada_em !== null) {
            break;
        }
        expect($r['pendentes'])->toBe(1)->and($v->fresh()->ultima_varredura_em)->toBeNull();
    }
    expect($pedidas)->toBe([[null, 1], [506, 1], [506, 2], [506, 1], [506, 2]])
        ->and($r['pendentes'])->toBe(0)->and($e->finalizada_em)->not->toBeNull()
        ->and($e->acervos['cpopg']['status'])->toBe('parcial')
        ->and($e->acervos['cpopg']['pagina'])->toBe(2)
        ->and($e->acervos['cpopg_foro506']['status'])->toBe('concluida')
        ->and($e->acervos['cpopg_foro506']['cobertura_integral'])->toBeFalse()
        ->and($e->acervos['cpopg_foro506']['ressalva'])->toContain('demais foros')
        ->and($v->fresh()->tjsp_ultima_valida_em)->not->toBeNull()
        ->and($v->fresh()->varreduras_total)->toBe(1)
        ->and(Processo::where('user_id', $v->user_id)->count())->toBe(2)
        ->and(ProcessoDocumento::where('user_id', $v->user_id)->count())->toBe(2);
    $descobertas = VigilanciaDescoberta::where('execucao_id', $e->id)->get();
    expect($descobertas)->toHaveCount(2)->and($descobertas->pluck('acervo')->unique()->all())->toBe(['cpopg'])
        ->and($descobertas->pluck('evento')->unique()->all())->toBe(['linha_de_base'])
        ->and($descobertas->whereNotNull('alertada_em'))->toHaveCount(0)
        ->and(DB::table('credit_transactions')->where('user_id', $v->user_id)->count())->toBe(0)
        ->and(\App\Models\FranquiaConsumoRegistro::where('account_id', $conta->id)
            ->where('eixo', 'parte_verificacao')->where('alvo_chave', 'vigilancia:'.$v->id)->count())->toBe(1)
        ->and(Alerta::where('user_id', $v->user_id)->count())->toBe(0);
    expect(ProcessoDocumento::where('user_id', $v->user_id)->first()->evidencias['cpopg:1']['foro_relacao'])->toBe(506);
    Notification::assertNothingSent();
    Mail::assertNothingSent();
    Bus::assertNothingDispatched();
})->with([1, 3]);

it('retoma página filtrada indisponível sem reler relação truncada nem reiniciar partição', function () {
    $v = vigilanciaTjspTeste($this->user);
    $provider = Mockery::mock(EsajProvider::class);
    $provider->shouldReceive('consultar')->once()->withArgs(fn ($s, $p) => ! isset($p['foro_relacao']))
        ->andReturn(respostaTjspTeste(1, [registroTjspTeste()], 1000));
    $indice = Mockery::mock(IndiceDistribuicaoProvider::class);
    $indice->shouldReceive('consultar')->once()->andReturn(respostaTjspTeste(1, [], 0));
    $motor = motorTjspTeste($provider, $indice);
    $motor->executar($v);
    $provider->shouldReceive('consultar')->once()->withArgs(fn ($s, $p) => $p['foro_relacao'] === 506 && $p['pagina'] === 1)
        ->andReturn(respostaTjspTeste(1, [registroTjspTeste()]));
    $motor->executar($v);
    $provider->shouldReceive('consultar')->once()->withArgs(fn ($s, $p) => $p['foro_relacao'] === 506 && $p['pagina'] === 2)
        ->andReturn(new RespostaProvider('retry', 503, []));
    $motor->executar($v);
    $e = VigilanciaExecucao::where('vigilancia_id', $v->id)->sole();
    expect($e->acervos['cpopg_foro506']['status'])->toBe('indisponivel')
        ->and($e->acervos['cpopg_foro506']['pagina'])->toBe(2)->and($e->finalizada_em)->toBeNull();
    $provider->shouldReceive('consultar')->once()->withArgs(fn ($s, $p) => $p['foro_relacao'] === 506 && $p['pagina'] === 2)
        ->andReturn(respostaTjspTeste(2, []));
    $motor->executar($v);
    expect($e->fresh()->acervos['cpopg_foro506']['passagem'])->toBe(2)
        ->and($e->fresh()->acervos['cpopg_foro506']['pagina'])->toBe(1)
        ->and(VigilanciaDescoberta::where('execucao_id', $e->id)->count())->toBe(1)
        ->and($v->fresh()->tjsp_ultima_valida_em)->toBeNull();
});

it('checkpoint truncado anterior ganha partição e cancelamento impede próxima leitura', function () {
    $v = vigilanciaTjspTeste($this->user, paginas: 3);
    $e = cicloTjspTeste($v);
    $e->update(['acervos' => ['cpopg' => ['status' => 'parcial', 'problemas' => ['teto1000_origem'], 'pagina' => 41],
        'indice_distribuicao' => ['fim' => true]]]);
    $provider = Mockery::mock(EsajProvider::class);
    $provider->shouldReceive('consultar')->once()->withArgs(fn ($s, $p) => $p['foro_relacao'] === 506 && $p['pagina'] === 1)
        ->andReturnUsing(function () use ($v) {
            $v->update(['status' => 'cancelada']);

            return respostaTjspTeste(1, [registroTjspTeste()]);
        });
    $indice = Mockery::mock(IndiceDistribuicaoProvider::class);
    $indice->shouldNotReceive('consultar');
    $r = motorTjspTeste($provider, $indice)->executar($v);
    expect($r['canceladas'])->toBe(1)->and($r['pendentes'])->toBe(1)
        ->and($e->fresh()->finalizada_em)->toBeNull()
        ->and($e->fresh()->acervos['cpopg']['pagina'])->toBe(41)
        ->and(Processo::where('user_id', $v->user_id)->count())->toBe(0)
        ->and(Alerta::where('user_id', $v->user_id)->count())->toBe(0);
    Notification::assertNothingSent();
});

it('falha de persistência reverte descobertas e não perde a página que abriu a partição', function () {
    $v = vigilanciaTjspTeste($this->user);
    $falhar = true;
    VigilanciaExecucao::updating(function (VigilanciaExecucao $e) use ($v, &$falhar) {
        if ($falhar && $e->vigilancia_id === $v->id && array_key_exists('cpopg_foro506', $e->acervos)) {
            $falhar = false;
            throw new RuntimeException('Falha sintética depois do registro, antes do checkpoint.');
        }
    });
    $provider = Mockery::mock(EsajProvider::class);
    $provider->shouldReceive('consultar')->twice()->withArgs(fn ($s, $p) => $p['pagina'] === 1 && ! isset($p['foro_relacao']))
        ->andReturn(respostaTjspTeste(1, [registroTjspTeste()], 1000));
    $indice = Mockery::mock(IndiceDistribuicaoProvider::class);
    $indice->shouldReceive('consultar')->once()->andReturn(respostaTjspTeste(1, [], 0));
    $motor = motorTjspTeste($provider, $indice);
    $motor->executar($v);
    $e = VigilanciaExecucao::where('vigilancia_id', $v->id)->sole();
    expect($e->acervos['cpopg']['status'])->toBe('erro')->and($e->finalizada_em)->toBeNull()
        ->and($e->acervos)->not->toHaveKey('cpopg_foro506')
        ->and(Processo::where('user_id', $v->user_id)->count())->toBe(0)
        ->and(VigilanciaDescoberta::where('execucao_id', $e->id)->count())->toBe(0);
    $motor->executar($v);
    expect($e->fresh()->acervos['cpopg']['pagina'])->toBe(2)
        ->and($e->fresh()->acervos['cpopg']['status'])->toBe('parcial')
        ->and($e->fresh()->acervos['cpopg_foro506'])->toBe([])
        ->and(Processo::where('user_id', $v->user_id)->count())->toBe(1)
        ->and(ProcessoDocumento::where('user_id', $v->user_id)->count())->toBe(1)
        ->and(VigilanciaDescoberta::where('execucao_id', $e->id)->count())->toBe(1)
        ->and(Alerta::where('user_id', $v->user_id)->count())->toBe(0);
});

it('retoma o mesmo cursor nominal depois de falha sem reiniciar o snapshot', function (string $falha) {
    $v = vigilanciaTjspTeste($this->user);
    $e = cicloTjspTeste($v);
    $estado = ['status' => 'identidade_pendente', 'cursor' => 'snapshot-pagina-2',
        'fim' => false, 'paginas_lidas' => 1, 'total_declarado' => 2001];
    $e->update(['acervos' => ['somente_indice' => true, 'indice_distribuicao' => $estado]]);
    $provider = Mockery::mock(EsajProvider::class);
    $provider->shouldNotReceive('consultar');
    $indice = Mockery::mock(IndiceDistribuicaoProvider::class);
    $chamada = $indice->shouldReceive('consultar')->once()
        ->withArgs(fn ($s, $p) => $p['cursor'] === 'snapshot-pagina-2');
    if ($falha === 'excecao') {
        $chamada->andThrow(new \RuntimeException('Índice temporariamente inacessível'));
    } else {
        $chamada->andReturn(new RespostaProvider('retry', 0, []));
    }
    motorTjspTeste($provider, $indice)->executarSomenteIndice($v);
    $salvo = $e->fresh();
    expect($salvo->acervos['indice_distribuicao']['cursor'])->toBe('snapshot-pagina-2')
        ->and($salvo->acervos['indice_distribuicao']['paginas_lidas'])->toBe(1)
        ->and($salvo->acervos['indice_distribuicao']['total_declarado'])->toBe(2001)
        ->and($salvo->finalizada_em)->toBeNull();

    $indice = Mockery::mock(IndiceDistribuicaoProvider::class);
    $indice->shouldReceive('consultar')->once()->withArgs(fn ($s, $p) => $p['cursor'] === 'snapshot-pagina-2')
        ->andReturn(new RespostaProvider('sucesso', 200, ['data' => [[
            'processos' => [registroTjspTeste() + ['grau' => 1, 'correspondencia' => 'nome']],
            'total_encontrado' => 2001, 'proximo_cursor' => null,
        ]]], billable: false, price: 0.0));
    motorTjspTeste($provider, $indice)->executarSomenteIndice($v);
    expect($e->fresh()->acervos['indice_distribuicao']['fim'])->toBeTrue()
        ->and($e->fresh()->acervos['indice_distribuicao']['paginas_lidas'])->toBe(2)
        ->and($e->fresh()->finalizada_em)->not->toBeNull()
        ->and(VigilanciaExecucao::where('vigilancia_id', $v->id)->count())->toBe(1)
        ->and(ProcessoDocumento::where('user_id', $v->user_id)->sole()->identidade)->toBe('pendente');
    Http::assertNothingSent();
    Notification::assertNothingSent();
})->with(['retry', 'excecao']);

it('fonte nominal inelegível preserva a continuação sem marcar conclusão', function () {
    $v = vigilanciaTjspTeste($this->user);
    $e = cicloTjspTeste($v);
    $e->update(['acervos' => ['somente_indice' => true, 'indice_distribuicao' => [
        'status' => 'identidade_pendente', 'cursor' => 'snapshot-pagina-2', 'fim' => false, 'paginas_lidas' => 1,
    ]]]);
    config()->set('consultas.providers.eproc_distribuicao.habilitado', false);
    $provider = Mockery::mock(EsajProvider::class);
    $provider->shouldNotReceive('consultar');
    $indice = Mockery::mock(IndiceDistribuicaoProvider::class);
    $indice->shouldNotReceive('consultar');
    motorTjspTeste($provider, $indice)->executarSomenteIndice($v);
    expect($e->fresh()->acervos['indice_distribuicao']['cursor'])->toBe('snapshot-pagina-2')
        ->and($e->fresh()->acervos['indice_distribuicao']['paginas_lidas'])->toBe(1)
        ->and($e->fresh()->finalizada_em)->toBeNull();
});

it('falha das Câmaras não impede Colégio ou índice e não renova cobertura', function () {
    $v = vigilanciaTjspTeste($this->user, grau: 2, paginas: 2);
    $provider = Mockery::mock(EsajProvider::class);
    $provider->shouldReceive('consultar')->once()->withArgs(fn ($s, $p) => $p['acervo'] === 'cposg')
        ->andReturn(new RespostaProvider('retry', 503, []));
    $provider->shouldReceive('consultar')->once()->withArgs(fn ($s, $p) => $p['acervo'] === 'cposgcr')
        ->andReturn(respostaTjspTeste(1, [registroTjspTeste()]));
    $indice = Mockery::mock(IndiceDistribuicaoProvider::class);
    $registro = registroTjspTeste('10015131220268260604') + ['grau' => 2, 'correspondencia' => 'nome'];
    $indice->shouldReceive('consultar')->once()->andReturn(respostaTjspTeste(1, [$registro]));
    $r = motorTjspTeste($provider, $indice)->executar($v);
    $e = VigilanciaExecucao::where('vigilancia_id', $v->id)->firstOrFail();
    expect($r['processos'])->toBe(2)->and($r['alertas'])->toBe(0)
        ->and($e->acervos['cposg']['status'])->toBe('indisponivel')
        ->and($e->acervos['cposgcr']['pagina'])->toBe(2)
        ->and($e->acervos['indice_distribuicao']['status'])->toBe('identidade_pendente')
        ->and($v->fresh()->tjsp_ultima_valida_em)->toBeNull()
        ->and($v->fresh()->tjsp_ultima_completa_em)->toBeNull()
        ->and($v->fresh()->ultima_varredura_em)->toBeNull()
        ->and(ProcessoDocumento::where('user_id', $v->user_id)->pluck('identidade')->all())->toContain('pendente', 'confirmada');
    Bus::assertNothingDispatched();
    Notification::assertNothingSent();
    Mail::assertNothingSent();
});

it('cache histórico das Câmaras não impede a sonda gratuita independente do Colégio', function () {
    $v = vigilanciaTjspTeste($this->user, documento: '00000000000191', grau: 2, paginas: 2);
    Cache::put('esaj:cego-zero:https://esaj.test/cposg', true, 300);
    expect((new \App\Services\Consultas\Fontes\Advocacia\TjspEsajSegundoGrauFonte)->aplicavelPara(['documento' => $v->documento()]))->toBeFalse();
    $provider = Mockery::mock(EsajProvider::class);
    $provider->shouldReceive('consultar')->once()->withArgs(fn ($s, $p) => $p['acervo'] === 'cposg' && $p['sem_custo'] === true)
        ->andReturn(new RespostaProvider('sucesso', 200, ['data' => [['documento_nao_indexado' => true]]]));
    $provider->shouldReceive('consultar')->once()->withArgs(fn ($s, $p) => $p['acervo'] === 'cposgcr' && $p['sem_custo'] === true)
        ->andReturn(respostaTjspTeste(1, [registroTjspTeste()]));
    $indice = Mockery::mock(IndiceDistribuicaoProvider::class);
    $indice->shouldReceive('consultar')->once()->andReturn(respostaTjspTeste(1, [], 0));
    motorTjspTeste($provider, $indice)->executar($v);
    $e = VigilanciaExecucao::where('vigilancia_id', $v->id)->firstOrFail();
    expect($e->acervos['cposg']['motivo'])->toBe('documento_nao_indexado')
        ->and($e->acervos['cposgcr']['pagina'])->toBe(2)
        ->and($v->fresh()->tjsp_ultima_completa_em)->toBeNull();
});

it('retoma o ciclo durável sem completar enquanto restam páginas ou falta eproc documental', function () {
    $v = vigilanciaTjspTeste($this->user, paginas: 3);
    $provider = Mockery::mock(EsajProvider::class);
    $provider->shouldReceive('consultar')->times(4)->andReturnUsing(fn ($s, $p) => respostaTjspTeste($p['pagina'],
        $p['pagina'] === 1 ? [registroTjspTeste()] : []));
    $indice = Mockery::mock(IndiceDistribuicaoProvider::class);
    $indice->shouldReceive('consultar')->once()->andReturn(respostaTjspTeste(1, [], 0));
    $motor = motorTjspTeste($provider, $indice);
    $motor->executar($v);
    $e = VigilanciaExecucao::where('vigilancia_id', $v->id)->firstOrFail();
    expect($e->finalizada_em)->toBeNull()->and($e->acervos['cpopg']['passagem'])->toBe(2)
        ->and($v->fresh()->ultima_varredura_em)->toBeNull();
    $motor->executar($v);
    $e->refresh();
    expect($e->status)->toBe('parcial')->and($e->finalizada_em)->not->toBeNull()
        ->and($e->acervos['cpopg']['status'])->toBe('concluida')
        ->and($v->fresh()->tjsp_ultima_valida_em)->not->toBeNull()
        ->and($v->fresh()->tjsp_ultima_completa_em)->toBeNull()
        ->and(VigilanciaExecucao::where('vigilancia_id', $v->id)->count())->toBe(1)
        ->and(VigilanciaDescoberta::where('execucao_id', $e->id)->count())->toBe(1);
});

it('um processo de dois documentos conserva dois vínculos e destinatários sem duplicar a capa', function () {
    config()->set('monitoramento_processos.vigilancia_parte.tjsp.enviar_alertas', true);
    $a = vigilanciaTjspTeste($this->user);
    $b = vigilanciaTjspTeste($this->user, '63025530000104');
    $payloads = [];
    $alertas = Mockery::mock(AlertaCentralService::class);
    $alertas->shouldReceive('registrarAlertaMonitoramento')->twice()->andReturnUsing(function ($p) use (&$payloads) {
        $payloads[] = $p;

        return new Alerta;
    });
    $registrador = new DescobertasTjsp(app(\App\Services\Consultas\Persistencia\PersistenciaProcessos::class), $alertas);
    $fonte = new TjspEsajPrimeiroGrauFonte;
    foreach ([$a, $b] as $v) {
        $raw = respostaTjspTeste(1, [registroTjspTeste() + ['partes_documentos' => [[
            'documento' => $v->documento(), 'polo' => 'réu',
        ]]]])->raw;
        $e = cicloTjspTeste($v);
        $registrador->registrar($v, $e, $fonte, $raw, 'cpopg', false);
        // Repetição da mesma execução e de outra execução não gera novo aviso por evento/parte.
        $registrador->registrar($v, $e, $fonte, $raw, 'cpopg', false);
        $registrador->registrar($v, cicloTjspTeste($v), $fonte, $raw, 'cpopg', false);
    }
    expect(Processo::where('user_id', $this->user->id)->count())->toBe(1)
        ->and(ProcessoDocumento::where('user_id', $this->user->id)->count())->toBe(2)
        ->and(array_column($payloads, 'cliente_id'))->toBe([$a->cliente_id, $b->cliente_id])
        ->and($payloads[0]['titulo'])->toStartWith('Distribuição nova contra')
        ->and($payloads[0]['dedup_extra'])->not->toBe($payloads[1]['dedup_extra']);
});

it('não chama autor, recorrente ou documento mascarado de ação contra', function () {
    $v = vigilanciaTjspTeste($this->user);
    $fonte = new TjspEsajPrimeiroGrauFonte;
    foreach (['autor', 'recorrente', 'recorrido'] as $i => $polo) {
        $registro = registroTjspTeste('1001513122026826060'.$i) + ['partes_documentos' => [['documento' => $v->documento(), 'polo' => $polo]]];
        app(DescobertasTjsp::class)->registrar($v, cicloTjspTeste($v), $fonte, respostaTjspTeste(1, [$registro])->raw, 'cpopg', false);
    }
    $descobertas = VigilanciaDescoberta::whereHas('execucao', fn ($q) => $q->where('user_id', $this->user->id))->get();
    expect($descobertas)->toHaveCount(3);
    foreach ($descobertas as $d) {
        expect($d->evidencia['alerta_planejado']['titulo'])->toStartWith('Distribuição nova envolvendo');
    }
});

it('papel de outro grau não qualifica alerta de primeira instância sem prova própria', function () {
    $a = vigilanciaTjspTeste($this->user);
    $recurso = VigilanciaParte::create(array_merge($a->only(['user_id', 'cliente_id', 'tribunal', 'status',
        'cobrado_ate', 'frequencia_dias', 'inicio_vigilancia_em']), ['grau' => 2]));
    $servico = app(DescobertasTjsp::class);
    $e1 = cicloTjspTeste($a);
    $e2 = cicloTjspTeste($recurso);
    $r = registroTjspTeste() + ['grau' => 2, 'partes_documentos' => [['documento' => $a->documento(), 'polo' => 'passivo']]];
    $servico->registrar($recurso, $e2, new \App\Services\Consultas\Fontes\Advocacia\TjspEsajSegundoGrauFonte,
        respostaTjspTeste(1, [$r])->raw, 'cposg', false);
    $servico->registrar($a, $e1, new TjspEsajPrimeiroGrauFonte, respostaTjspTeste(1, [registroTjspTeste()])->raw, 'cpopg', false);
    $d = VigilanciaDescoberta::where('execucao_id', $e1->id)->firstOrFail();
    expect($d->evidencia['papel_documental'])->toBeNull()
        ->and($d->evidencia['alerta_planejado']['titulo'])->toStartWith('Distribuição nova envolvendo');
    $link = ProcessoDocumento::where('user_id', $a->user_id)->firstOrFail();
    $servico->conferirFicha($link, $e2, $r);
    $servico->conferirHumana($link->fresh(), Processo::findOrFail($link->processo_id), true, $this->user->id);
    expect($d->fresh()->evidencia['alerta_planejado']['titulo'])->toStartWith('Distribuição nova envolvendo');
    $servico->conferirFicha($link, $e1, registroTjspTeste() + ['grau' => 1,
        'partes_documentos' => [['documento' => $a->documento(), 'polo' => 'réu']]]);
    expect($d->fresh()->evidencia['papel_documental'])->toBe('réu')
        ->and($d->fresh()->evidencia['alerta_planejado']['titulo'])->toStartWith('Distribuição nova contra');
});

it('linha de base e processo antigo encontrado depois não geram aviso de ação nova', function () {
    config()->set('monitoramento_processos.vigilancia_parte.tjsp.enviar_alertas', true);
    $v = vigilanciaTjspTeste($this->user);
    $fonte = new TjspEsajPrimeiroGrauFonte;
    $e = cicloTjspTeste($v);
    app(DescobertasTjsp::class)->registrar($v, $e, $fonte, respostaTjspTeste(1, [registroTjspTeste()])->raw, 'cpopg', true);
    $antigo = registroTjspTeste('10015131220268260604');
    $antigo['distribuicao'] = '01/01/2020';
    app(DescobertasTjsp::class)->registrar($v, $e, $fonte, respostaTjspTeste(1, [$antigo])->raw, 'cpopg', false);
    $eventos = VigilanciaDescoberta::where('execucao_id', $e->id)
        ->join('processo_documentos', 'processo_documentos.id', '=', 'vigilancia_descobertas.processo_documento_id')
        ->join('processos', 'processos.id', '=', 'processo_documentos.processo_id')
        ->pluck('vigilancia_descobertas.evento', 'processos.numero_cnj')->sortKeys()->all();
    expect($eventos)->toBe([
        '00419136220068260224' => 'linha_de_base',
        '10015131220268260604' => 'historico_descoberto',
    ])->and(VigilanciaDescoberta::where('execucao_id', $e->id)->whereNotNull('alertada_em')->count())->toBe(0)
        ->and(Alerta::where('user_id', $v->user_id)->count())->toBe(0);
    Notification::assertNothingSent();
    Mail::assertNothingSent();
});

it('cancelamento durante chamada impede persistência e alertas', function () {
    $v = vigilanciaTjspTeste($this->user);
    $provider = Mockery::mock(EsajProvider::class);
    $provider->shouldReceive('consultar')->once()->andReturnUsing(function () use ($v) {
        $v->update(['status' => 'cancelada']);

        return respostaTjspTeste(1, [registroTjspTeste()]);
    });
    $indice = Mockery::mock(IndiceDistribuicaoProvider::class);
    $indice->shouldReceive('consultar')->once()->andReturn(respostaTjspTeste(1, [], 0));
    motorTjspTeste($provider, $indice)->executar($v);
    expect(ProcessoDocumento::where('user_id', $v->user_id)->count())->toBe(0)
        ->and($v->fresh()->ultima_varredura_em)->toBeNull();
});

it('trava evita duas varreduras simultâneas da mesma vigilância', function () {
    $v = vigilanciaTjspTeste($this->user);
    $provider = Mockery::mock(EsajProvider::class);
    $provider->shouldNotReceive('consultar');
    $indice = Mockery::mock(IndiceDistribuicaoProvider::class);
    $indice->shouldNotReceive('consultar');
    $trava = Cache::lock('vigilancia-tjsp:'.$v->id, 900);
    expect($trava->get())->toBeTrue();
    try {
        $r = motorTjspTeste($provider, $indice)->executar($v);
        expect($r['chamadas'])->toBe(0)->and(VigilanciaExecucao::where('vigilancia_id', $v->id)->count())->toBe(0);
    } finally {
        $trava->release();
    }
});

it('job adiado persiste data e agenda continuação sem declarar conclusão nem tocar trava alheia', function () {
    config()->set('monitoramento_processos.vigilancia_parte.tjsp.habilitado', true);
    $v = vigilanciaTjspTeste($this->user);
    $e = cicloTjspTeste($v);
    $e->update(['acervos' => ['cpopg' => ['pagina' => 2], 'indice_distribuicao' => ['fim' => false]]]);
    $trava = Cache::lock('vigilancia-tjsp:'.$v->id, 900);
    expect($trava->get())->toBeTrue();
    $dono = $trava->owner();
    $cobranca = Mockery::mock(\App\Services\Monitoramento\CobrancaMonitoramento::class);
    $cobranca->shouldReceive('cobrarVigilancia')->twice()->andReturn(\App\Services\Monitoramento\CobrancaMonitoramento::VIGENTE);
    try {
        foreach ([1, 2] as $n) {
            (new \App\Jobs\VarrerVigilanciasParteJob([$v->id], $v->user_id, 'adiamento'))
                ->handle($cobranca, app(\App\Services\Monitoramento\VigilanciaPartes::class));
        }
        $p = Cache::get('progresso:'.$v->user_id.':adiamento');
        expect($p['status'])->toBe('processando')->and($p['progresso'])->toBe(0)
            ->and($p['pendentes_tjsp'])->toBe([$v->id])
            ->and($e->fresh()->acervos['cpopg']['pagina'])->toBe(2)
            ->and($v->fresh()->proxima_varredura_em->diffInSeconds(now(), true))->toBeGreaterThanOrEqual(903)
            ->and(Cache::lock('vigilancia-tjsp:'.$v->id, 900)->get())->toBeFalse()
            ->and($trava->owner())->toBe($dono);
        Bus::assertDispatchedTimes(\App\Jobs\RetomarVigilanciaTjspJob::class, 1);
        Bus::assertDispatched(\App\Jobs\RetomarVigilanciaTjspJob::class, fn ($job) => $job->vigilanciaId === $v->id
            && $job->connection === 'database' && $job->delay->isFuture());
        Http::assertNothingSent();
    } finally {
        $trava->release();
    }
});

it('continuação cancelada não consulta nem cobra e não conclui progresso', function () {
    config()->set('monitoramento_processos.vigilancia_parte.tjsp.habilitado', true);
    $v = vigilanciaTjspTeste($this->user);
    $job = new \App\Jobs\RetomarVigilanciaTjspJob($v->id, $v->documento(),
        $v->inicio_vigilancia_em->toIso8601String(), $v->user_id, 'cancelada');
    Cache::put('progresso:'.$v->user_id.':cancelada', ['pendentes_tjsp' => [$v->id], 'status' => 'processando', 'progresso' => 0]);
    $v->update(['status' => 'cancelada']);
    $motor = Mockery::mock(VigilanciaTjsp::class);
    $motor->shouldNotReceive('executar');
    $job->handle($motor, app(DescobertasTjsp::class));
    expect(Cache::get('progresso:'.$v->user_id.':cancelada')['status'])->toBe('erro')
        ->and(VigilanciaExecucao::where('vigilancia_id', $v->id)->count())->toBe(0);
    Http::assertNothingSent();
    Bus::assertNothingDispatched();
});

it('cancelamento entre cobrança e motor não consulta nem publica conclusão', function () {
    config()->set('monitoramento_processos.vigilancia_parte.tjsp.habilitado', true);
    $v = vigilanciaTjspTeste($this->user);
    $cobranca = Mockery::mock(\App\Services\Monitoramento\CobrancaMonitoramento::class);
    $cobranca->shouldReceive('cobrarVigilancia')->once()->andReturnUsing(function () use ($v) {
        $v->update(['status' => 'cancelada']);

        return \App\Services\Monitoramento\CobrancaMonitoramento::VIGENTE;
    });
    (new \App\Jobs\VarrerVigilanciasParteJob([$v->id], $v->user_id, 'cancelada-na-espera'))
        ->handle($cobranca, app(\App\Services\Monitoramento\VigilanciaPartes::class));
    $p = Cache::get('progresso:'.$v->user_id.':cancelada-na-espera');
    expect($p['status'])->toBe('erro')->and($p['vigilancias_feitas'])->toBe(0)
        ->and(VigilanciaExecucao::where('vigilancia_id', $v->id)->count())->toBe(0);
    Http::assertNothingSent();
    Bus::assertNothingDispatched();
});

it('continuação relê cancelamento antes de confirmar progresso', function () {
    config()->set('monitoramento_processos.vigilancia_parte.tjsp.habilitado', true);
    $v = vigilanciaTjspTeste($this->user);
    $job = new \App\Jobs\RetomarVigilanciaTjspJob($v->id, $v->documento(), $v->inicio_vigilancia_em->toIso8601String(),
        $v->user_id, 'cancelamento-tardio');
    Cache::put('progresso:'.$v->user_id.':cancelamento-tardio', ['pendentes_tjsp' => [$v->id], 'status' => 'processando', 'progresso' => 0]);
    $motor = Mockery::mock(VigilanciaTjsp::class);
    $motor->shouldReceive('executar')->once()->andReturnUsing(function () use ($v) {
        $v->update(['status' => 'cancelada']);

        return ['pendentes' => 0];
    });
    $job->handle($motor, app(DescobertasTjsp::class));
    $p = Cache::get('progresso:'.$v->user_id.':cancelamento-tardio');
    expect($p['status'])->toBe('erro')->and($p['progresso'])->toBe(0);
    Http::assertNothingSent();
    Bus::assertNothingDispatched();
});

it('continuação bloqueada libera o próprio job com atraso limitado sem liberar trava alheia', function () {
    config()->set('monitoramento_processos.vigilancia_parte.tjsp.habilitado', true);
    $v = vigilanciaTjspTeste($this->user);
    $e = cicloTjspTeste($v);
    $e->update(['acervos' => ['cpopg' => ['pagina' => 2]]]);
    $trava = Cache::lock('vigilancia-tjsp:'.$v->id, 900);
    expect($trava->get())->toBeTrue();
    $job = new \App\Jobs\RetomarVigilanciaTjspJob($v->id, $v->documento(), $v->inicio_vigilancia_em->toIso8601String());
    $fila = Mockery::mock(\Illuminate\Contracts\Queue\Job::class);
    $fila->shouldReceive('release')->once()->with(905);
    $job->setJob($fila);
    try {
        $job->handle(app(VigilanciaTjsp::class), app(DescobertasTjsp::class));
        expect($e->fresh()->acervos['cpopg']['pagina'])->toBe(2)
            ->and($job->retryUntil())->toBeGreaterThan(now()->addHours(23)->timestamp)
            ->and($job->timeout)->toBe(600)->and($job->tries)->toBe(2)
            ->and(Cache::lock('vigilancia-tjsp:'.$v->id, 900)->get())->toBeFalse();
        Http::assertNothingSent();
    } finally {
        $trava->release();
    }
});

it('continuação confirma progresso somente ao terminar e replay não inicia outro ciclo', function () {
    config()->set('monitoramento_processos.vigilancia_parte.tjsp.habilitado', true);
    $v = vigilanciaTjspTeste($this->user);
    $e = cicloTjspTeste($v);
    $job = new \App\Jobs\RetomarVigilanciaTjspJob($v->id, $v->documento(), $v->inicio_vigilancia_em->toIso8601String(),
        $v->user_id, 'retomada-final');
    $chave = 'progresso:'.$v->user_id.':retomada-final';
    Cache::put($chave, ['pendentes_tjsp' => [$v->id], 'total_vigilancias' => 1, 'vigilancias_feitas' => 0, 'status' => 'processando']);
    $motor = Mockery::mock(VigilanciaTjsp::class);
    $motor->shouldReceive('executar')->once()->andReturnUsing(function () use ($e) {
        $e->update(['finalizada_em' => now(), 'status' => 'parcial']);

        return ['pendentes' => 0];
    });
    $job->handle($motor, app(DescobertasTjsp::class));
    $job->handle($motor, app(DescobertasTjsp::class));
    expect(Cache::get($chave)['status'])->toBe('concluido')
        ->and(Cache::get($chave)['vigilancias_feitas'])->toBe(1)
        ->and(VigilanciaExecucao::where('vigilancia_id', $v->id)->count())->toBe(1);
    Http::assertNothingSent();
    Bus::assertNothingDispatched();
});

it('payload sem campos opcionais de progresso continua compatível', function () {
    config()->set('monitoramento_processos.vigilancia_parte.tjsp.habilitado', true);
    $v = vigilanciaTjspTeste($this->user);
    $e = cicloTjspTeste($v);
    $e->update(['finalizada_em' => now()]);
    $job = new \App\Jobs\RetomarVigilanciaTjspJob($v->id, $v->documento(), $v->inicio_vigilancia_em->toIso8601String());
    unset($job->userId, $job->tabId);
    $restaurado = unserialize(serialize($job));
    $motor = Mockery::mock(VigilanciaTjsp::class);
    $motor->shouldNotReceive('executar');
    $restaurado->handle($motor, app(DescobertasTjsp::class));
    expect($restaurado->userId)->toBeNull()->and($restaurado->tabId)->toBeNull();
    Http::assertNothingSent();
    Bus::assertNothingDispatched();
});

it('scheduler recupera checkpoint vencido sem cobrar novamente e respeita cancelamento', function () {
    config()->set('monitoramento_processos.vigilancia_parte.tjsp.habilitado', true);
    $v = vigilanciaTjspTeste($this->user, paginas: 1);
    $v->update(['proxima_varredura_em' => now()->subMinute()]);
    $e = cicloTjspTeste($v);
    $e->update(['acervos' => ['cpopg' => [], 'indice_distribuicao' => ['status' => 'pendente']]]);
    $provider = Mockery::mock(EsajProvider::class);
    $provider->shouldReceive('consultar')->once()->andReturn(respostaTjspTeste(1, [registroTjspTeste()]));
    $indice = Mockery::mock(IndiceDistribuicaoProvider::class);
    $indice->shouldReceive('consultar')->once()->andReturn(respostaTjspTeste(1, [], 0));
    app()->instance(VigilanciaTjsp::class, motorTjspTeste($provider, $indice));
    $cobranca = Mockery::mock(\App\Services\Monitoramento\CobrancaMonitoramento::class);
    $cobranca->shouldNotReceive('cobrarVigilancia');
    app()->instance(\App\Services\Monitoramento\CobrancaMonitoramento::class, $cobranca);
    $this->artisan('monitoramento:varrer-vigilancias')->assertSuccessful();
    expect($e->fresh()->acervos['cpopg']['pagina'])->toBe(2)
        ->and(VigilanciaExecucao::where('vigilancia_id', $v->id)->count())->toBe(1);
    $v->update(['status' => 'cancelada', 'proxima_varredura_em' => now()->subMinute()]);
    $this->artisan('monitoramento:varrer-vigilancias')->assertSuccessful();
    Http::assertNothingSent();
});

it('vigilância pausada ou expirada não consulta nem cria execução', function (string $estado) {
    $v = vigilanciaTjspTeste($this->user);
    $v->update($estado === 'expirada' ? ['cobrado_ate' => now()->subDay()] : ['status' => 'pausada']);
    $provider = Mockery::mock(EsajProvider::class);
    $provider->shouldNotReceive('consultar');
    $indice = Mockery::mock(IndiceDistribuicaoProvider::class);
    $indice->shouldNotReceive('consultar');
    expect(motorTjspTeste($provider, $indice)->executar($v)['chamadas'])->toBe(0);
})->with(['pausada', 'expirada']);

it('conferência documental confirma somente o vínculo exato; máscara permanece candidata', function () {
    $a = vigilanciaTjspTeste($this->user);
    $b = vigilanciaTjspTeste($this->user, '63025530000104');
    $fonte = new \App\Services\Consultas\Fontes\Advocacia\TjspEprocDistribuicaoFonte;
    $servico = app(DescobertasTjsp::class);
    $execucoes = [];
    foreach ([$a, $b] as $v) {
        $execucoes[$v->id] = cicloTjspTeste($v);
        $servico->registrar($v, $execucoes[$v->id], $fonte, respostaTjspTeste(1, [registroTjspTeste() + ['grau' => 1, 'correspondencia' => 'nome']])->raw,
            'indice_distribuicao', false);
    }
    $vinculoA = ProcessoDocumento::where('user_id', $this->user->id)->where('documento', $a->documento())->firstOrFail();
    $vinculoB = ProcessoDocumento::where('user_id', $this->user->id)->where('documento', $b->documento())->firstOrFail();
    $servico->conferirFicha($vinculoA, $execucoes[$a->id], ['partes_documentos' => [['documento_mascarado' => '299.**********', 'polo' => 'réu']]]);
    expect($vinculoA->fresh()->identidade)->toBe('pendente');
    $servico->conferirFicha($vinculoB, $execucoes[$b->id], ['partes_documentos' => [['documento' => $b->documento(), 'polo' => 'autor']]]);
    expect($vinculoB->fresh()->identidade)->toBe('confirmada')->and($vinculoA->fresh()->identidade)->toBe('pendente')
        ->and($vinculoB->fresh()->papel)->toBe('autor');
});

it('conferência humana de um documento não confirma nem apaga o outro documento do mesmo processo', function () {
    $a = vigilanciaTjspTeste($this->user);
    $b = vigilanciaTjspTeste($this->user, '63025530000104');
    $fonte = new \App\Services\Consultas\Fontes\Advocacia\TjspEprocDistribuicaoFonte;
    foreach ([$a, $b] as $v) {
        app(DescobertasTjsp::class)->registrar($v, cicloTjspTeste($v), $fonte,
            respostaTjspTeste(1, [registroTjspTeste() + ['grau' => 1, 'correspondencia' => 'nome']])->raw, 'indice_distribuicao', false);
    }
    $p = Processo::where('user_id', $this->user->id)->firstOrFail();
    $vinculoA = ProcessoDocumento::where('user_id', $this->user->id)->where('documento', $a->documento())->firstOrFail();
    $vinculoB = ProcessoDocumento::where('user_id', $this->user->id)->where('documento', $b->documento())->firstOrFail();
    $this->actingAs($this->user)->postJson('/app/processos/'.$p->id.'/conferencia', ['resposta' => 'sim'])->assertStatus(422);
    $this->postJson('/app/processos/'.$p->id.'/conferencia', ['resposta' => 'sim', 'vinculo_documento_id' => $vinculoB->id])->assertOk();
    $this->postJson('/app/processos/'.$p->id.'/conferencia', ['resposta' => 'nao', 'vinculo_documento_id' => $vinculoA->id])->assertOk()->assertJson(['removido' => false]);
    expect($vinculoB->fresh()->identidade)->toBe('confirmada')->and($vinculoA->fresh()->identidade)->toBe('descartada')
        ->and($vinculoB->fresh()->evidencias['conferencia_humana']['usuario_id'])->toBe($this->user->id)
        ->and($p->fresh())->not->toBeNull();
});

it('ficha carregada antes da decisão humana preserva descarte e prova sem promover identidade', function () {
    $v = vigilanciaTjspTeste($this->user);
    $e = cicloTjspTeste($v);
    $fonte = new \App\Services\Consultas\Fontes\Advocacia\TjspEprocDistribuicaoFonte;
    $servico = app(DescobertasTjsp::class);
    $raw = respostaTjspTeste(1, [registroTjspTeste() + ['grau' => 1, 'correspondencia' => 'nome']])->raw;
    $servico->registrar($v, $e, $fonte, $raw, 'indice_distribuicao', false);
    $antesDaRede = ProcessoDocumento::where('user_id', $v->user_id)->firstOrFail();
    $p = Processo::where('user_id', $v->user_id)->firstOrFail();
    $servico->conferirHumana($antesDaRede->fresh(), $p, false, $v->user_id);
    $servico->conferirFicha($antesDaRede, $e, ['grau' => 1, 'partes_documentos' => [['documento' => $v->documento(), 'polo' => 'réu']]]);
    $atual = $antesDaRede->fresh();
    expect($atual->identidade)->toBe('descartada')->and($atual->papel)->toBeNull()
        ->and($atual->evidencias['conferencia_humana']['confirmada'])->toBeFalse()
        ->and($atual->evidencias['conferencia_ficha']['identidade_integral'])->toBeTrue();
    $servico->registrar($v, $e, new TjspEsajPrimeiroGrauFonte, $raw, 'cpopg', false);
    expect($atual->fresh()->identidade)->toBe('descartada');
});

it('fila cancelada ou sem orçamento não consulta provider', function (bool $cancelada) {
    $v = vigilanciaTjspTeste($this->user);
    $e = cicloTjspTeste($v);
    $fonte = new \App\Services\Consultas\Fontes\Advocacia\TjspEprocDistribuicaoFonte;
    app(DescobertasTjsp::class)->registrar($v, $e, $fonte,
        respostaTjspTeste(1, [registroTjspTeste() + ['grau' => 1, 'correspondencia' => 'nome']])->raw, 'indice_distribuicao', false);
    if ($cancelada) {
        $v->update(['status' => 'cancelada']);
    }
    $providers = Mockery::mock(\App\Services\Consultas\ProviderResolver::class);
    $providers->shouldNotReceive('resolver');
    $link = ProcessoDocumento::where('user_id', $v->user_id)->firstOrFail();
    (new \App\Jobs\ConferirDocumentoTjspJob($link->id, $e->id))->handle(
        app(\App\Services\Monitoramento\TribunalRouter::class), $providers,
        app(\App\Services\Consultas\Persistencia\PersistenciaProcessos::class), app(DescobertasTjsp::class));
    expect($link->fresh()->identidade)->toBe('pendente');
    Http::assertNothingSent();
})->with([false, true]);

it('leitura local após coleta não consulta portal nem altera a cadência', function () {
    $v = vigilanciaTjspTeste($this->user);
    $v->update(['proxima_varredura_em' => now()->addDays(5)]);
    $proxima = $v->fresh()->proxima_varredura_em;
    $provider = Mockery::mock(EsajProvider::class);
    $provider->shouldNotReceive('consultar');
    $indice = Mockery::mock(IndiceDistribuicaoProvider::class);
    $indice->shouldReceive('consultar')->once()->andReturn(respostaTjspTeste(1, [], 0));
    motorTjspTeste($provider, $indice)->executarSomenteIndice($v);
    expect($v->fresh()->proxima_varredura_em->eq($proxima))->toBeTrue()
        ->and($v->fresh()->ultima_varredura_em)->toBeNull()
        ->and(VigilanciaExecucao::where('vigilancia_id', $v->id)->firstOrFail()->acervos['somente_indice'])->toBeTrue();
});
