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
use App\Services\Monitoramento\MudancasEstudio;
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
    $porDocumento = fn () => app(\App\Services\Monitoramento\MonitoramentoEstudio::class)
        ->porDocumento($this->admin->id)[$this->alvo->documento]['novidades'];
    expect($porDocumento())->toBe(3);
    $avisos = $res->viewData('avisos');
    $aviso = $avisos->firstWhere('titulo', 'Protesto Novo');
    $url = URL::signedRoute('app.monitoramento.assinatura.visto', [$this->assinatura->id, $aviso['id']], absolute: false);
    $res->assertSee($url);
    $this->postJson($url)->assertOk();
    $this->postJson($url)->assertOk();
    $this->assertDatabaseCount('monitoramento_leituras', 1);
    expect($porDocumento())->toBe(2);
    ($this->ciclo)($dados);
    $res = $this->get($this->pagina)->assertOk()->assertDontSee($url);
    expect($res->viewData('avisos'))->toHaveCount(2)
        ->and($res->viewData('fichas')->first()['historico'])->toHaveCount(3);
    foreach ($res->viewData('avisos') as $outro) {
        $this->postJson(URL::signedRoute('app.monitoramento.assinatura.visto', [$this->assinatura->id, $outro['id']], absolute: false))->assertOk();
    }
    expect($porDocumento())->toBe(0);
    $this->get($this->pagina)->assertViewHas('comAviso', 0)->assertDontSee('data-visto=')->assertSee('Nada Novo por Enquanto')
        ->assertSee('Protestado em 18/12/2026')->assertSee('Data Não Informada pela Fonte')
        ->assertSee('Vence em 5 Dias')->assertSee('Sem Mudança')->assertSee('Histórico');
    Http::assertNothingSent();
});

it('guarda as novidades de Pessoas por quem vê e refaz a leitura quando a carteira muda', function () {
    $antigo = ['data_protesto' => '19/12/2026', 'valor_protestado' => 500];
    ($this->ciclo)(['protestos' => ['status' => 'Positiva', 'registros' => [$antigo]]]);
    ($this->ciclo)(['protestos' => ['status' => 'Positiva', 'registros' => [$antigo, ['data_protesto' => '2026-12-18', 'valor_protestado' => 4380]]]]);
    // Cada requisição monta o serviço de novo; o que fica guardado é a leitura.
    $porDocumento = fn () => app(\App\Services\Monitoramento\MonitoramentoEstudio::class)->porDocumento($this->admin->id);
    $primeira = $porDocumento();
    expect($primeira[$this->alvo->documento]['novidades'])->toBe(1);

    // A segunda carga da mesma conta, para o mesmo usuário, faz só a consulta da marca.
    DB::flushQueryLog();
    DB::enableQueryLog();
    expect($porDocumento())->toBe($primeira)
        ->and(DB::getQueryLog())->toHaveCount(1);
    DB::disableQueryLog();

    // Um ciclo novo muda a marca: a resposta é a mesma de uma leitura sem nada guardado.
    ($this->ciclo)(['protestos' => ['status' => 'Positiva', 'registros' => [$antigo, ['data_protesto' => '2026-12-18', 'valor_protestado' => 4380],
        ['data_protesto' => '2026-12-21', 'valor_protestado' => 90]]]]);
    $depois = $porDocumento();
    \Illuminate\Support\Facades\Cache::flush();
    expect($depois)->toBe($porDocumento())
        ->and($depois[$this->alvo->documento]['novidades'])->toBe(2);

    // O aviso lido baixa a contagem na hora, sem esperar o minuto guardado.
    $aviso = $this->get($this->pagina)->assertOk()->viewData('avisos')->first();
    expect($porDocumento()[$this->alvo->documento]['novidades'])->toBe(2);
    DB::table('monitoramento_leituras')->insert(['user_id' => $this->admin->id, 'assinatura_id' => $this->assinatura->id,
        'mudanca' => $aviso['id'], 'visto_em' => now()]);
    expect($porDocumento()[$this->alvo->documento]['novidades'])->toBe(1);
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

it('lê só os ciclos dos últimos 90 dias e avisa o recorte no fim do Histórico', function () {
    $titulo = fn (string $data, int $valor) => ['data_protesto' => $data, 'valor_protestado' => $valor];
    ($this->ciclo)(['protestos' => ['status' => 'Negativa']], ['executado_em' => now()->subDays(95)]);
    ($this->ciclo)([
        'protestos' => ['status' => 'Positiva', 'registros' => [$titulo('01/09/2026', 300)]],
        'cndt' => ['status' => 'Negativa', 'data_validade' => '30/06/2027'],
    ], ['executado_em' => now()->subDays(91)]);
    ($this->ciclo)(['protestos' => ['status' => 'Positiva', 'registros' => [
        $titulo('01/09/2026', 300), $titulo('20/09/2026', 700),
    ]]], ['executado_em' => now()->subDays(89)]);

    $res = $this->get($this->pagina)->assertOk()->assertSee('Mostrando os Últimos 90 Dias');
    $ficha = $res->viewData('fichas')->sole();
    // O título achado há 91 dias sai. O de 89 fica, comparado com o último ciclo antes da janela,
    // que também mantém a leitura da certidão que o ciclo novo não trouxe.
    expect($ficha['historico']->pluck('campos.Valor')->all())->toBe([Dinheiro::brl(700)])
        ->and($res->viewData('avisos'))->toHaveCount(1)
        ->and($ficha['itens']['protestos']['protestos'])->toHaveCount(2)
        ->and($ficha['itens']['cndt']['resultado'])->toBe('Negativa');

    config(['monitoramento.estudio.janela_dias' => 3650]);
    $res = $this->get($this->pagina)->assertOk()->assertDontSee('Mostrando os Últimos');
    expect($res->viewData('fichas')->sole()['historico']->pluck('campos.Valor')->all())
        ->toBe([Dinheiro::brl(700), Dinheiro::brl(300)]);
    Http::assertNothingSent();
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

it('acompanha CPF e CNPJ pela ponte sem empresa própria e preserva a contratação antiga', function (string $documento) {
    $user = User::factory()->create(['is_admin' => true, 'cnpj' => null, 'cpf' => null]);
    $this->actingAs($user);

    $this->get(route('app.monitoramento.nova'))->assertRedirect()->assertRedirectContains('modo=monitoramento');
    $this->postJson(route('app.monitoramento.adicionar-cnpj'), ['cnpjs' => '11444777000161'])
        ->assertUnprocessable()->assertJsonPath('message', 'Empresa própria não encontrada. Complete o cadastro da sua empresa antes de adicionar CNPJs.');

    $dados = ['documento' => $documento, 'nome' => 'Alvo de Teste', 'finalidade' => 'Acompanhar a regularidade cadastral.'];
    $origem = route('app.investigacao.estudio.monitoramento.cotar');
    $salvar = route('app.investigacao.estudio.monitoramento.salvar');
    $cotacao = $this->postJson($origem, $dados)->assertOk()
        ->assertJsonPath('frequencia', 'mensal')->assertJsonPath('selecionadas', [])->json();
    expect(array_column($cotacao['fontes'], 'chave'))->toContain('tcu_contas_irregulares');
    $this->assertDatabaseMissing('pessoas', ['user_id' => $user->id]);
    $this->assertDatabaseMissing('clientes', ['user_id' => $user->id]);

    $pedido = $dados + ['fontes' => ['tcu_contas_irregulares'], 'frequencia' => 'mensal'];
    $preco = $this->postJson($origem, $pedido)->assertOk()->json('total');
    expect($preco)->toBeGreaterThan(0);
    $pedido['preco_confirmado'] = $preco;
    $id = $this->postJson($salvar, $pedido)->assertOk()->assertJsonPath('mudou', false)->json('id');
    $assinatura = MonitoramentoAssinatura::findOrFail($id);
    $this->assertDatabaseHas('pessoas', ['user_id' => $user->id, 'cliente_id' => $assinatura->cliente_id, 'documento' => $documento]);
    $this->assertDatabaseMissing('clientes', ['user_id' => $user->id, 'is_empresa_propria' => true]);

    $this->postJson($salvar, $pedido)->assertConflict();
    $this->assertSame(1, MonitoramentoAssinatura::where('user_id', $user->id)->count());
    $this->assertDatabaseMissing('monitoramento_consultas', ['user_id' => $user->id]);
    $this->assertDatabaseMissing('credit_transactions', ['user_id' => $user->id, 'type' => 'monitoramento_assinatura']);
    $this->get($this->pagina)->assertOk()->assertSee('Verificando');

    $ficha = DB::table('pessoas')->where(['user_id' => $user->id, 'documento' => $documento])->value('id');
    $this->postJson($origem, ['id' => $ficha])->assertOk()->assertJsonPath('assinatura_id', $id)->assertJsonPath('selecionadas', ['tcu_contas_irregulares']);
    $mudanca = ['id' => $ficha, 'assinatura_id' => $id, 'fontes' => ['tcu_contas_irregulares'], 'frequencia' => 'quinzenal'];
    $mudanca['preco_confirmado'] = $this->postJson($origem, $mudanca)->assertOk()->json('total');
    $this->postJson($salvar, $mudanca)->assertOk()->assertJsonPath('mudou', true)->assertJsonPath('id', $id);
    expect($assinatura->fresh()->frequencia_dias)->toBe(15);
    Http::assertNothingSent();
    Bus::assertNothingDispatched();
})->with(['CPF' => '12345678909', 'CNPJ' => '11444777000161']);

it('recusa fonte indisponível, seleção só gratuita e orçamento acima do limite antes de gravar', function () {
    $this->contrato->update(['limite_consumo_automatico' => 0.01]);
    $dados = ['documento' => '11444777000161', 'frequencia' => 'mensal'];
    $cotar = route('app.investigacao.estudio.monitoramento.cotar');
    $salvar = route('app.investigacao.estudio.monitoramento.salvar');
    $this->postJson($salvar, $dados + ['fontes' => ['ignorada'], 'preco_confirmado' => 0])
        ->assertUnprocessable()->assertJsonPath('fontes_barradas.0.chave', 'ignorada');
    $pago = $dados + ['fontes' => ['tcu_contas_irregulares']];
    $cotacao = $this->postJson($cotar, $pago)->assertOk()->json();
    expect($cotacao['excesso'])->toBeGreaterThan(0);
    $this->postJson($salvar, $pago + ['preco_confirmado' => $cotacao['total']])->assertConflict();
    $this->postJson($salvar, $dados + ['fontes' => ['cadastro'], 'preco_confirmado' => 0])
        ->assertUnprocessable()->assertJsonPath('error', 'Selecione ao menos uma consulta paga. Para o monitoramento cadastral gratuito, use o plano Gratuito.');
    $this->assertDatabaseMissing('pessoas', ['user_id' => $this->admin->id, 'documento' => $dados['documento']]);
    $this->assertDatabaseCount('monitoramento_assinaturas', 1);
    // Sem verificação e com a primeira daqui a uma semana, a linha antiga continua Ativa.
    $this->get($this->pagina)->assertOk()->assertSee('data-state="ativo" data-id="'.$this->assinatura->id.'"', false);
    Http::assertNothingSent();
    Bus::assertNothingDispatched();
});

it('mudanças comparam o ciclo com o resultado da mesma pessoa', function () {
    $conta = $this->admin->id;
    [$outra, $marina] = array_map(fn (string $doc) => DB::table('pessoas')->insertGetId([
        'user_id' => $conta, 'documento' => $doc, 'nome' => 'Pessoa '.$doc,
    ]), ['11144477735', '52998224725']);
    // Assinatura e ciclo ligados só pela pessoa.
    $assinatura = DB::table('monitoramento_assinaturas')->insertGetId([
        'user_id' => $conta, 'pessoa_id' => $marina, 'fontes' => json_encode(['protestos']),
        'frequencia_dias' => 7, 'status' => 'ativo', 'proxima_execucao_em' => now()->addWeek(),
    ]);
    $lote = ConsultaLote::create([
        'user_id' => $conta, 'status' => ConsultaLote::STATUS_CONCLUIDO,
        'total_participantes' => 2, 'creditos_cobrados' => 0, 'tab_id' => 'exemplo-pessoa',
    ]);
    foreach ([$outra => 'Positiva', $marina => 'Negativa'] as $pessoa => $status) {
        DB::table('consulta_resultados')->insert([
            'consulta_lote_id' => $lote->id, 'pessoa_id' => $pessoa, 'status' => ConsultaResultado::STATUS_SUCESSO,
            'resultado_dados' => json_encode(['protestos' => ['status' => $status]]),
        ]);
    }
    DB::table('monitoramento_consultas')->insert([
        'user_id' => $conta, 'pessoa_id' => $marina, 'assinatura_id' => $assinatura, 'consulta_lote_id' => $lote->id,
        'tipo' => 'assinatura', 'status' => 'sucesso', 'executado_em' => '2026-12-22 10:12:00',
    ]);

    $carteira = app(MudancasEstudio::class)->carteira($conta, [$assinatura => ['protestos']], [], collect());

    expect($carteira[$assinatura]['itens']['protestos']['resultado'])->toBe('Negativa');
});

it('ciclo só da pessoa não pega o resultado sem pessoa de outro alvo do lote', function () {
    $conta = $this->admin->id;
    $marina = DB::table('pessoas')->insertGetId(['user_id' => $conta, 'documento' => '52998224725', 'nome' => 'Marina']);
    $assinatura = DB::table('monitoramento_assinaturas')->insertGetId([
        'user_id' => $conta, 'pessoa_id' => $marina, 'fontes' => json_encode(['protestos']),
        'frequencia_dias' => 7, 'status' => 'ativo', 'proxima_execucao_em' => now()->addWeek(),
    ]);
    $lote = ConsultaLote::create([
        'user_id' => $conta, 'status' => ConsultaLote::STATUS_CONCLUIDO,
        'total_participantes' => 1, 'creditos_cobrados' => 0, 'tab_id' => 'exemplo-alheio',
    ]);
    DB::table('consulta_resultados')->insert([
        'consulta_lote_id' => $lote->id, 'status' => ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => json_encode(['protestos' => ['status' => 'Positiva']]),
    ]);
    DB::table('monitoramento_consultas')->insert([
        'user_id' => $conta, 'pessoa_id' => $marina, 'assinatura_id' => $assinatura, 'consulta_lote_id' => $lote->id,
        'tipo' => 'assinatura', 'status' => 'sucesso', 'executado_em' => '2026-12-22 10:12:00',
    ]);

    $carteira = app(MudancasEstudio::class)->carteira($conta, [$assinatura => ['protestos']], [], collect());

    expect(data_get($carteira, $assinatura.'.itens.protestos.resultado'))->not->toBe('Positiva');
});

it('mudanças acham o resultado pelo participante quando a linha ainda não tem pessoa', function () {
    $conta = $this->admin->id;
    $outro = Participante::create([
        'cliente_id' => donoTeste($conta), 'user_id' => $conta,
        'documento' => '52998224725', 'razao_social' => 'Outra Pessoa',
    ]);
    $lote = ConsultaLote::create([
        'user_id' => $conta, 'status' => ConsultaLote::STATUS_CONCLUIDO,
        'total_participantes' => 2, 'creditos_cobrados' => 0, 'tab_id' => 'exemplo-sem-pessoa',
    ]);
    foreach ([$outro->id => 'Positiva', $this->alvo->id => 'Negativa'] as $participante => $status) {
        DB::table('consulta_resultados')->insert([
            'consulta_lote_id' => $lote->id, 'participante_id' => $participante, 'status' => ConsultaResultado::STATUS_SUCESSO,
            'resultado_dados' => json_encode(['protestos' => ['status' => $status]]),
        ]);
    }
    // Só a pessoa_id muda: o gatilho não dispara e a linha fica sem ficha.
    DB::table('consulta_resultados')->where('consulta_lote_id', $lote->id)->update(['pessoa_id' => null]);
    DB::table('monitoramento_consultas')->insert([
        'user_id' => $conta, 'participante_id' => $this->alvo->id, 'assinatura_id' => $this->assinatura->id,
        'consulta_lote_id' => $lote->id, 'tipo' => 'assinatura', 'status' => 'sucesso', 'executado_em' => '2026-12-22 10:12:00',
    ]);
    expect(DB::table('monitoramento_consultas')->where('assinatura_id', $this->assinatura->id)->value('pessoa_id'))->not->toBeNull()
        ->and(DB::table('consulta_resultados')->where('consulta_lote_id', $lote->id)->whereNotNull('pessoa_id')->exists())->toBeFalse();

    $carteira = app(MudancasEstudio::class)->carteira($conta, [$this->assinatura->id => ['protestos']], [], collect());

    expect($carteira[$this->assinatura->id]['itens']['protestos']['resultado'])->toBe('Negativa');
});
