<?php

use App\Actions\Monitoramento\AvaliarMudancaSituacao;
use App\Models\AccountSubscription;
use App\Models\Alerta;
use App\Models\Certidao;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\MonitoramentoAssinatura;
use App\Models\MonitoramentoConsulta;
use App\Models\MonitoramentoPlano;
use App\Models\Participante;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Support\Dinheiro;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    Bus::fake();
    $this->travelTo('2026-12-22 11:00:00');
    $this->seed(SubscriptionPlanSeeder::class);
    $this->admin = User::factory()->create(['is_admin' => true]);
    $this->actingAs($this->admin);
    $this->pagina = '/app/monitoramento?estudio=1';
    $this->contrato = AccountSubscription::create([
        'user_id' => $this->admin->id, 'subscription_plan_id' => SubscriptionPlan::where('codigo', 'essencial')->firstOrFail()->id,
        'status' => 'ativa', 'ciclo' => 'mensal', 'ultimo_grant_em' => now()->subDay(), 'limite_consumo_automatico' => 100,
    ]);
    $this->alvo = Participante::create([
        'cliente_id' => donoTeste($this->admin->id), 'user_id' => $this->admin->id,
        'documento' => '11222333000181', 'razao_social' => 'Estrela Comércio LTDA',
    ]);
    $this->assinatura = MonitoramentoAssinatura::create([
        'user_id' => $this->admin->id, 'participante_id' => $this->alvo->id,
        'fontes' => ['protestos', 'cndt'], 'frequencia_dias' => 7, 'status' => 'ativo',
        'proxima_execucao_em' => now()->addWeek(),
    ]);
    $this->ciclo = function (array $dados, array $extras = []) {
        return MonitoramentoConsulta::create($extras + [
            'user_id' => $this->admin->id, 'participante_id' => $this->alvo->id,
            'assinatura_id' => $this->assinatura->id, 'tipo' => 'assinatura',
            'status' => 'sucesso', 'executado_em' => '2026-12-22 10:12:00', 'resultado' => $dados,
        ]);
    };
});

it('calcula o mês só das ativas com quatro verificações semanais e controla o limite da conta', function () {
    $pausa = MonitoramentoAssinatura::create([
        'user_id' => $this->admin->id, 'participante_id' => $this->alvo->id,
        'plano_id' => MonitoramentoPlano::porCodigo('licitacao')->id, 'frequencia_dias' => 1,
        'status' => 'pausado', 'proxima_execucao_em' => now()->addDay(),
    ]);
    ($this->ciclo)([], ['status' => 'processando', 'executado_em' => null]);
    $mensal = round(4 * $this->assinatura->fresh()->custoCiclo(), 2);
    $this->get($this->pagina)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
        ->assertViewHas('mensal', $mensal)->assertSee('Sobram '.Dinheiro::brl(100 - $mensal))
        ->assertSee('1 Ativo')->assertSee('1 Pausado')->assertSee('Sem Custo')->assertSee('Nenhuma')
        ->assertSee('Verificando')->assertSee('Próxima Verificação em 29/12/2026')
        ->assertSee('data-icon="registro" role="img" title="Protestos" aria-label="Protestos"', false)
        ->assertDontSee('Sem previsão')->assertDontSee('Novo monitoramento');
    $this->postJson(route('app.monitoramento.limite-consumo'), ['limite' => '125.45'])->assertOk();
    $this->get($this->pagina)->assertOk()->assertViewHas('limite', 125.45);
    $this->postJson(route('app.monitoramento.limite-consumo'), ['limite' => -1])->assertUnprocessable();
    $this->postJson(route('app.monitoramento.limite-consumo'), ['limite' => 0])->assertOk();
    $this->get($this->pagina)->assertSee('Sem Limite')->assertDontSee('Excede');
    $this->postJson(route('app.monitoramento.assinatura.reativar', $pausa->id))->assertOk();
    $this->get($this->pagina)->assertSee('2 Ativos');
    $this->get('/app/monitoramento')->assertOk()->assertDontSee('monResumo');
    Http::assertNothingSent();
});

it('usa o dia de São Paulo para a agenda e a última verificação nas viradas de data UTC', function () {
    $this->assinatura->update(['proxima_execucao_em' => '2026-12-29 01:30:00']);
    ($this->ciclo)([], ['executado_em' => '2026-12-22 02:10:00']);

    $ficha = $this->get($this->pagina)->assertOk()->assertSee('Próxima Verificação em 28/12/2026')
        ->viewData('fichas')->sole();
    expect($ficha['proxima'])->toBe('28/12/2026')
        ->and($ficha['verificada'])->toBe('21/12/2026');
});

it('separa os títulos novos e a validade, sem trocar a data do protesto por outra data', function () {
    $antigo = ['data_protesto' => '19/12/2026', 'valor_protestado' => 500];
    ($this->ciclo)(['protestos' => ['status' => 'Positiva', 'registros' => [$antigo]]]);
    $dados = [
        'protestos' => ['status' => 'Positiva', 'registros' => [
            $antigo, ['data_protesto' => '2026-12-18', 'valor_protestado' => 4380],
            ['data_vencimento' => '02/12/2026', 'valor_protestado' => 45],
        ]],
        'cndt' => ['status' => 'Negativa', 'data_validade' => '27/12/2026'],
    ];
    ($this->ciclo)($dados);
    $res = $this->get($this->pagina)->assertOk()->assertSee('Encontrado hoje, às 07:12')
        ->assertSee('18/12/2026')->assertSee(Dinheiro::brl(4380))->assertSee('Data Não Informada pela Fonte')
        ->assertDontSee('02/12/2026')->assertSee('Certidão Trabalhista Vencendo')->assertSee('27/12/2026');
    expect($res->viewData('avisos')->pluck('titulo')->countBy()->all())
        ->toMatchArray(['Protesto Novo' => 2, 'Certidão Trabalhista Vencendo' => 1]);
    $avisos = $res->viewData('avisos');
    $aviso = $avisos->firstWhere('titulo', 'Protesto Novo');
    $url = URL::signedRoute('app.monitoramento.assinatura.visto', [$this->assinatura->id, $aviso['id']], absolute: false);
    $res->assertSee($url);
    $this->postJson($url)->assertOk();
    $this->postJson($url)->assertOk();
    $this->assertDatabaseCount('monitoramento_leituras', 1);
    ($this->ciclo)($dados);
    $res = $this->get($this->pagina)->assertOk()->assertDontSee($url);
    expect($res->viewData('avisos'))->toHaveCount(2)
        ->and($res->viewData('fichas')->first()['historico'])->toHaveCount(3);
    foreach ($res->viewData('avisos') as $outro) {
        $this->postJson(URL::signedRoute('app.monitoramento.assinatura.visto', [$this->assinatura->id, $outro['id']], absolute: false))->assertOk();
    }
    $this->get($this->pagina)->assertViewHas('comAviso', 0)->assertDontSee('data-visto=')->assertSee('Nada Novo por Enquanto')
        ->assertSee('Protestado em 18/12/2026')->assertSee('Data Não Informada pela Fonte')
        ->assertSee('Vence em 5 Dias')->assertSee('Sem Mudança')->assertSee('Histórico');
    Http::assertNothingSent();
});

it('reaproveita os alertas de origem no lote, sem duplicar o resumo nem dar baixa na Central', function () {
    foreach (['Negativa', 'Positiva'] as $i => $status) {
        $lote = ConsultaLote::create([
            'user_id' => $this->admin->id, 'status' => ConsultaLote::STATUS_CONCLUIDO,
            'total_participantes' => 1, 'creditos_cobrados' => 0, 'tab_id' => 'exemplo-'.$i,
        ]);
        ConsultaResultado::create([
            'consulta_lote_id' => $lote->id, 'participante_id' => $this->alvo->id,
            'status' => ConsultaResultado::STATUS_SUCESSO,
            'resultado_dados' => ['protestos' => ['status' => $status], 'cndt' => ['status' => $status]],
        ]);
        $ciclo = ($this->ciclo)([], ['resultado' => null, 'consulta_lote_id' => $lote->id,
            'situacao_geral' => $i ? 'irregular' : 'regular', 'tem_pendencias' => (bool) $i]);
    }
    app(AvaliarMudancaSituacao::class)->execute($ciclo);
    $res = $this->get($this->pagina)->assertOk()->assertSee('Protesto Novo')->assertSee('Certidão Trabalhista Mudou')
        ->assertSee('Data Não Informada pela Fonte');
    expect($res->viewData('avisos'))->toHaveCount(2);
    $aviso = $res->viewData('avisos')->firstWhere('chave', 'cndt');
    $this->postJson(URL::signedRoute('app.monitoramento.assinatura.visto', [$this->assinatura->id, $aviso['id']], absolute: false))->assertOk();
    expect(Alerta::where('hash', $aviso['id'])->firstOrFail()->visto_em)->toBeNull();
});

it('exige a assinatura da URL, o titular piloto e a posse do monitoramento', function () {
    ($this->ciclo)(['cndt' => ['status' => 'Negativa', 'data_validade' => '27/12/2026']]);
    $id = $this->assinatura->id;
    $mudanca = $this->get($this->pagina)->assertOk()->viewData('avisos')->sole()['id'];
    $url = URL::signedRoute('app.monitoramento.assinatura.visto', [$id, $mudanca], absolute: false);
    $this->postJson(explode('?', $url)[0])->assertForbidden();
    $outro = User::factory()->create(['is_admin' => true]);
    DB::table('monitoramento_leituras')->insert([
        'user_id' => $outro->id, 'assinatura_id' => $id, 'mudanca' => $mudanca, 'visto_em' => now(),
    ]);
    $this->get($this->pagina)->assertViewHas('comAviso', 1);
    $this->actingAs($outro)->get($this->pagina)->assertOk()->assertDontSee('Estrela Comércio')->assertDontSee('data-visto=');
    $this->postJson($url)->assertNotFound();
    $this->actingAs(User::factory()->create())->postJson($url)->assertForbidden();
    $this->assertDatabaseCount('monitoramento_leituras', 1);
});

it('preserva o histórico de validade após a renovação e ignora falhas e diferenças de formato entre ciclos', function () {
    ($this->ciclo)([
        'protestos' => ['status' => 'Negativa'],
        'cndt' => ['status' => 'Negativa', 'data_validade' => '2027-03-06'],
    ]);
    ($this->ciclo)([
        'protestos' => ['status' => 'Positiva', 'registros' => [['data_protesto' => '2026-12-18', 'valor_protestado' => 'R$ 1.234,56']]],
        'cndt' => ['status' => 'Negativa', 'data_validade' => '2026-12-27'],
    ]);
    $res = $this->get($this->pagina)->assertOk()->assertSee(Dinheiro::brl(1234.56));
    expect($res->viewData('avisos'))->toHaveCount(2);
    foreach ($res->viewData('avisos') as $aviso) {
        $this->postJson(URL::signedRoute('app.monitoramento.assinatura.visto', [$this->assinatura->id, $aviso['id']], absolute: false))->assertOk();
    }

    ($this->ciclo)(['protestos' => ['status_consulta' => 'ERRO']]);
    ($this->ciclo)([
        'protestos' => ['status' => 'Positiva', 'registros' => [['data_protesto' => '18/12/2026', 'valor_protestado' => 1234.56]]],
        'cndt' => ['status' => 'Negativa', 'data_validade' => '2027-06-27'],
    ]);
    $res = $this->get($this->pagina)->assertOk()->assertViewHas('comAviso', 0);
    $historico = $res->viewData('fichas')->first()['historico'];
    expect($historico->where('visto', true))->toHaveCount(2)
        ->and($historico->firstWhere('chave', 'cndt')['campos']['Validade'])->toBe('27/12/2026');
    Http::assertNothingSent();
});

it('compara com a última resposta válida, preserva títulos iguais e rejeita datas impossíveis', function () {
    $titulo = ['data_protesto' => '31/02/2026', 'valor_protestado' => 213];
    ($this->ciclo)(['protestos' => ['status' => 'Negativa', 'status_consulta' => 'NAO_ENCONTRADO']]);
    ($this->ciclo)(['protestos' => ['status' => 'Positiva', 'registros' => [$titulo]]]);
    ($this->ciclo)(['protestos' => ['status' => 'INDETERMINADO', 'status_consulta' => 'INDETERMINADO']]);
    ($this->ciclo)(['protestos' => ['status' => 'Positiva', 'registros' => [$titulo, $titulo]]]);
    $res = $this->get($this->pagina)->assertOk()->assertDontSee('31/02/2026');
    $avisos = $res->viewData('avisos');
    expect($avisos)->toHaveCount(2)
        ->and($avisos->pluck('id')->unique())->toHaveCount(2)
        ->and($avisos->pluck('campos.Data do Protesto')->unique()->all())->toBe(['Data Não Informada pela Fonte']);
});

it('distingue a última verificação, a leitura de avisos e o ciclo em andamento na gaveta', function () {
    ($this->ciclo)(['protestos' => ['status' => 'Negativa']]);
    ($this->ciclo)(['protestos' => [
        'status' => 'Positiva', 'registros' => [['data_protesto' => '2026-12-18', 'valor_protestado' => 4380]],
    ], 'cndt' => ['status' => 'Negativa', 'data_validade' => '2026-12-23']]);
    ($this->ciclo)([], ['status' => 'pendente', 'executado_em' => null]);
    $res = $this->get($this->pagina)->assertOk()->assertSee('Verificando')->assertSee('Vence em 1 Dia')
        ->assertSee('Protestado em 18/12/2026')->assertSee('Mudou')->assertSee('Última Verificação')
        ->assertSee('Próxima Verificação')->assertSee('Mudar o Que Acompanhar')->assertDontSee('Salvar Frequência');
    foreach ($res->viewData('avisos') as $aviso) {
        $this->postJson(URL::signedRoute('app.monitoramento.assinatura.visto', [$this->assinatura->id, $aviso['id']], absolute: false))->assertOk();
    }
    $a = $this->get($this->pagina)->assertViewHas('comAviso', 0)->viewData('fichas')->sole();
    expect($a['estado'])->toBe('verificando')
        ->and($a['itens']['protestos']['selo'])->toBe('Mudou')
        ->and($a['historico']->where('visto', true))->toHaveCount(2)
        ->and($a['verificada'])->toBe('22/12/2026');
    $this->travel(1)->day();
    $this->get($this->pagina)->assertViewHas('comAviso', 0)->assertSee('Vence Hoje');
    $this->travel(1)->day();
    $this->get($this->pagina)->assertViewHas('comAviso', 0)->assertSee('Vencida');
});

it('reúne renovações por alvo e preserva as ações individuais por assinatura', function () {
    $renovacoes = [];
    foreach (['cnd_federal', 'cndt'] as $i => $chave) {
        Certidao::create([
            'user_id' => $this->admin->id, 'participante_id' => $this->alvo->id, 'alvo_tipo' => 'participante',
            'alvo_documento' => $this->alvo->documento, 'tipo' => $chave, 'status' => 'Negativa',
            'emitida_em' => now()->subWeek(), 'valida_ate' => now()->addDays(5 + $i),
        ]);
        $renovacoes[] = MonitoramentoAssinatura::create([
            'user_id' => $this->admin->id, 'participante_id' => $this->alvo->id, 'fontes' => [$chave],
            'modo' => 'vencimento', 'frequencia_dias' => 30, 'status' => $i ? 'pausado' : 'ativo',
            'proxima_execucao_em' => now()->addDays(3),
        ]);
    }
    $res = $this->get($this->pagina)->assertOk()->assertSee('data-renovacao', false)
        ->assertSee(route('app.monitoramento.assinatura.pausar', $renovacoes[0]->id))
        ->assertSee(route('app.monitoramento.assinatura.reativar', $renovacoes[1]->id))
        ->assertSee('Vence em 5 Dias')->assertSee('Vence em 6 Dias');
    expect($res->viewData('fichas'))->toHaveCount(2)
        ->and($res->viewData('avisos'))->toHaveCount(2)
        ->and($res->viewData('comAviso'))->toBe(1);
    $this->postJson(route('app.monitoramento.assinatura.reativar', $renovacoes[1]->id))->assertOk();
    $this->postJson(route('app.monitoramento.assinatura.pausar', $renovacoes[0]->id))->assertOk();
    expect($renovacoes[0]->refresh()->status)->toBe('pausado')
        ->and($renovacoes[1]->refresh()->status)->toBe('ativo');
    Http::assertNothingSent();
});

it('mantém a leitura da certidão que iniciou a renovação mesmo sem um ciclo anterior', function () {
    $certidao = Certidao::create([
        'user_id' => $this->admin->id, 'participante_id' => $this->alvo->id, 'alvo_tipo' => 'participante',
        'alvo_documento' => $this->alvo->documento, 'tipo' => 'cndt', 'status' => 'Negativa',
        'emitida_em' => now()->subDays(25), 'valida_ate' => now()->addDays(5),
    ]);
    $assinatura = MonitoramentoAssinatura::create([
        'user_id' => $this->admin->id, 'participante_id' => $this->alvo->id, 'fontes' => ['cndt'],
        'modo' => 'vencimento', 'frequencia_dias' => 30, 'status' => 'ativo',
    ]);
    $aviso = $this->get($this->pagina)->assertOk()->viewData('avisos')->sole();
    $this->postJson(URL::signedRoute('app.monitoramento.assinatura.visto', [$assinatura->id, $aviso['id']], absolute: false))->assertOk();
    $certidao->update(['emitida_em' => now(), 'valida_ate' => now()->addDays(90), 'status' => 'Positiva']);
    $res = $this->get($this->pagina)->assertOk()->assertViewHas('comAviso', 0);
    $ficha = $res->viewData('fichas')->firstWhere('id', $assinatura->id);
    expect($ficha['historico']->sole()['campos']['Validade'])->toBe('27/12/2026')
        ->and($ficha['historico']->sole()['campos']['Situação'])->toBe('Negativa')
        ->and($ficha['historico']->sole()['visto'])->toBeTrue()
        ->and($ficha['itens']['cndt']['validade'])->toBe('22/03/2027');
    Http::assertNothingSent();
});
