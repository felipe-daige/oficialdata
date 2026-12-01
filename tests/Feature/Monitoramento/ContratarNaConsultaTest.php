<?php

use App\Models\ConsultaLote;
use App\Models\MonitoramentoAssinatura;
use App\Models\MonitoramentoConsulta;
use App\Models\Participante;
use App\Models\User;
use App\Services\Entitlements\EntitlementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

/**
 * F2 (2026-08-17) — pipeline ÚNICA: contratar monitoramento é a etapa 3 de `/app/consultas`.
 *
 * A vitrine `/app/monitoramento/contratar` morreu: era o MESMO `CatalogoFontesAvulsas` reskinado,
 * e o produto não convertia ali (8 assinaturas contra 100 lotes em prod). Agora o mesmo POST que
 * cobra a consulta contrata a repetição, e `Apenas uma vez` é o default — recorrência é opt-in.
 *
 * O que este arquivo protege:
 *  · os dois endereços mortos continuam levando a algum lugar;
 *  · `uma_vez` não cria nada (a maioria dos lotes é avulsa e não pode ganhar assinatura por acidente);
 *  · o lote recém-rodado É o ciclo 1, sem segunda cobrança no mesmo dia;
 *  · fonte não-monitorável roda hoje e fica FORA da assinatura, nomeada;
 *  · contratar de novo o mesmo alvo faz MERGE — duplicata cobraria dois ciclos para sempre.
 */
beforeEach(function () {
    // Motor de cobrança POR VERIFICAÇÃO: o Gratuito virou mensal em 2026-10-08 (ver o helper).
    gratuitoPorVerificacao();
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
});

function alvoPjParaRecorrencia(User $user, string $doc = '19131243000197'): int
{
    return DB::table('participantes')->insertGetId([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id, 'documento' => $doc, 'razao_social' => 'ACME '.$doc,
        'uf' => 'SP', 'created_at' => now(), 'updated_at' => now(),
    ]);
}

it('a contratação tem tela própria em Monitoramento e mantém o atalho antigo', function () {
    $user = User::factory()->create();
    $pid = alvoPjParaRecorrencia($user);

    actingAs($user)->get('/app/monitoramento/contratar?fonte=cndt&alvo=participante:'.$pid.'&frequencia=mensal&fluxo=alvos')
        ->assertOk()
        ->assertSee('Novo monitoramento')
        ->assertSee('data-modo-monitoramento="1"', false)
        ->assertSee('data-fluxo-alvos="0"', false)
        ->assertSee('Com que frequência')
        ->assertDontSee('value="uma_vez"', false)
        ->assertSee('value="mensal"', false);

    actingAs($user)->get('/app/monitoramento/nova')
        ->assertRedirect('/app/monitoramento/contratar');
});

it('a etapa 3 pergunta a frequência, com "apenas uma vez" marcado por padrão', function () {
    $html = actingAs(User::factory()->create())->get('/app/consultas')->assertOk()->getContent();

    expect($html)
        ->toContain('Com que frequência')
        ->toContain('value="uma_vez" data-dias="0" checked')
        ->toContain('value="mensal"')
        ->toContain('value="diario"')
        // Os dois avisos que a recorrência exige: o que ficou de fora e o alvo já monitorado.
        ->toContain('id="freq-barradas"')
        ->toContain('id="freq-ja-monitorado"')
        // E o segundo número do preço.
        ->toContain('id="fontes-resumo-recorrencia"');
});

it('sem frequência (ou com uma_vez) o lote roda e NADA vira assinatura', function () {
    Bus::fake();
    Http::fake();
    $user = User::factory()->create(['credits' => 10.0]);
    $pid = alvoPjParaRecorrencia($user);

    actingAs($user)->postJson('/app/consulta/nova/fontes/executar', [
        'participante_ids' => [$pid],
        'fontes' => ['cndt'],
        'tab_id' => 'tab-uma-vez',
        'frequencia' => 'uma_vez',
        'fluxo' => 'alvos',
    ])->assertOk()->assertJson(['success' => true, 'monitoramento' => null]);

    expect(MonitoramentoAssinatura::count())->toBe(0)
        ->and(MonitoramentoConsulta::count())->toBe(0);
});

it('com frequência cria a assinatura e usa o lote recém-rodado como ciclo 1', function () {
    Bus::fake();
    Http::fake();
    $user = User::factory()->create(['credits' => 10.0]);
    $pid = alvoPjParaRecorrencia($user);

    $resp = actingAs($user)->postJson('/app/consulta/nova/fontes/executar', [
        'participante_ids' => [$pid],
        'fontes' => ['cndt'],
        'tab_id' => 'tab-mensal',
        'frequencia' => 'mensal',
    ])->assertOk()->assertJson(['success' => true]);

    $loteId = $resp->json('consulta_lote_id');
    $assinatura = MonitoramentoAssinatura::where('user_id', $user->id)->sole();

    expect($assinatura->participante_id)->toBe($pid)
        ->and($assinatura->plano_id)->toBeNull()
        ->and($assinatura->fontesSelecionadas())->toBe(['cndt'])
        ->and($assinatura->frequencia_dias)->toBe(30)
        ->and($assinatura->status)->toBe('ativo')
        // 🔴 A próxima execução é daqui a 30 dias, não hoje: o ciclo 1 acabou de rodar. Sem isto o
        // scheduler dispararia de novo no mesmo dia e o cliente pagaria duas vezes.
        ->and($assinatura->proxima_execucao_em->isAfter(now()->addDays(29)))->toBeTrue();

    $ciclo = MonitoramentoConsulta::where('assinatura_id', $assinatura->id)->sole();

    expect($ciclo->consulta_lote_id)->toBe((int) $loteId)
        ->and($ciclo->tipo)->toBe('assinatura')
        // O dinheiro saiu pelo débito do lote; repetir aqui contaria a mesma cobrança duas vezes.
        ->and((float) $ciclo->creditos_cobrados)->toBe(0.0);

    // Cobrança única: só o lote debitou.
    expect((float) $user->fresh()->credits)->toBe(10.0 - (float) ConsultaLote::find($loteId)->creditos_cobrados);
});

it('uma assinatura por alvo quando o lote tem vários', function () {
    Bus::fake();
    Http::fake();
    $user = User::factory()->create(['credits' => 20.0]);
    $a = alvoPjParaRecorrencia($user, '19131243000197');
    $b = alvoPjParaRecorrencia($user, '11222333000181');

    actingAs($user)->postJson('/app/consulta/nova/fontes/executar', [
        'participante_ids' => [$a, $b],
        'fontes' => ['cndt'],
        'tab_id' => 'tab-multi',
        'frequencia' => 'semanal',
    ])->assertOk()->assertJson(['monitoramento' => ['criadas' => 2, 'atualizadas' => 0]]);

    expect(MonitoramentoAssinatura::where('user_id', $user->id)->count())->toBe(2)
        ->and(MonitoramentoAssinatura::where('user_id', $user->id)->pluck('frequencia_dias')->unique()->all())->toBe([7])
        // Um ciclo 1 por assinatura, todos no MESMO lote.
        ->and(MonitoramentoConsulta::where('user_id', $user->id)->pluck('consulta_lote_id')->unique()->count())->toBe(1);
});

it('fonte sensível ENTRA na assinatura quando a finalidade é declarada, e a declaração vai junto', function () {
    Bus::fake();
    Http::fake();
    config()->set('advocacia.fontes_sensiveis.cndt', true);

    // Saldo folgado: o assunto é a declaração de finalidade, não o preço do dia das duas fontes.
    $user = User::factory()->create(['credits' => 50.0]);
    $pid = alvoPjParaRecorrencia($user);

    $resp = actingAs($user)->postJson('/app/consulta/nova/fontes/executar', [
        'participante_ids' => [$pid],
        'fontes' => ['cndt', 'cnd_federal'],
        'tab_id' => 'tab-barrada',
        'frequencia' => 'mensal',
        'finalidade_sensivel' => 'diligencia do processo numero 123 para contratacao',
    ])->assertOk();

    expect(ConsultaLote::find($resp->json('consulta_lote_id'))->fontes_selecionadas)
        ->toContain('cndt')->toContain('cnd_federal');

    // 🔴 A declaração de finalidade é o que autoriza a repetição da fonte sensível: ela é
    // congelada na assinatura e carimbada no lote de cada ciclo, no lugar do humano que digitaria
    // o texto na consulta avulsa. Sem ela a fonte continua barrada (ver MonitoramentoSensivelTest).
    $assinatura = MonitoramentoAssinatura::sole();

    expect($assinatura->fontesSelecionadas())->toBe(['cnd_federal', 'cndt'])
        ->and($resp->json('monitoramento.barradas'))->toBe([])
        ->and($assinatura->sensivel_finalidade)->toContain('diligencia do processo numero 123')
        ->and($assinatura->sensivel_base_legal)->toBe(config('advocacia.sensivel.base_legal'))
        ->and($assinatura->sensivel_declarado_em)->not->toBeNull();
});

it('contratar o mesmo alvo de novo faz MERGE — nunca uma segunda assinatura', function () {
    Bus::fake();
    Http::fake();
    $user = User::factory()->create(['credits' => 20.0]);
    $pid = alvoPjParaRecorrencia($user);

    MonitoramentoAssinatura::create([
        'user_id' => $user->id, 'participante_id' => $pid, 'plano_id' => null,
        'fontes' => ['cnd_federal'], 'status' => 'pausado', 'pausada_motivo' => 'manual',
        'frequencia_dias' => 30, 'proxima_execucao_em' => now()->subDay(),
    ]);

    actingAs($user)->postJson('/app/consulta/nova/fontes/executar', [
        'participante_ids' => [$pid],
        'fontes' => ['cndt'],
        'tab_id' => 'tab-merge',
        'frequencia' => 'semanal',
    ])->assertOk()->assertJson(['monitoramento' => ['criadas' => 0, 'atualizadas' => 1]]);

    // 🔴 As uniques usam `plano_id`, NULL no à la carte — em Postgres `NULL != NULL`, então nada
    // no banco impede a duplicata. Quem impede é o merge.
    $assinatura = MonitoramentoAssinatura::where('user_id', $user->id)->sole();

    expect($assinatura->fontesSelecionadas())->toBe(['cnd_federal', 'cndt'])
        ->and($assinatura->frequencia_dias)->toBe(7)
        // Reativa: contratar de novo é intenção de monitorar, e uma pausa velha calaria o produto.
        ->and($assinatura->status)->toBe('ativo')
        ->and($assinatura->pausada_motivo)->toBeNull();
});

it('não mexe na assinatura por PLANO — não a converte em à la carte pelas costas', function () {
    Bus::fake();
    Http::fake();
    $user = User::factory()->create(['credits' => 20.0]);
    $pid = alvoPjParaRecorrencia($user);

    $plano = \App\Models\MonitoramentoPlano::create([
        'codigo' => 'cadastral_gratuito_teste', 'nome' => 'Cadastral', 'descricao' => 'teste',
        'custo_creditos' => 0, 'ativo' => true, 'consultas_incluidas' => ['situacao_cadastral'],
    ]);
    $legada = MonitoramentoAssinatura::create([
        'user_id' => $user->id, 'participante_id' => $pid, 'plano_id' => $plano->id,
        'fontes' => null, 'status' => 'ativo', 'frequencia_dias' => 30,
        'proxima_execucao_em' => now()->addDays(30),
    ]);

    $resp = actingAs($user)->postJson('/app/consulta/nova/fontes/executar', [
        'participante_ids' => [$pid],
        'fontes' => ['cndt'],
        'tab_id' => 'tab-legado',
        'frequencia' => 'semanal',
    ])->assertOk();

    // 🔴 Escrever `fontes` numa assinatura de plano faz `usaAlaCarte()` virar true e o ciclo
    // passa a cobrar por fonte. No monitor cadastral GRATUITO isso começaria a debitar quem hoje
    // não paga nada — sem o cliente ter pedido. A tela diz o que aconteceu, e nada é convertido.
    $legada->refresh();

    expect($legada->fontes)->toBeNull()
        ->and($legada->plano_id)->toBe($plano->id)
        ->and($legada->frequencia_dias)->toBe(30)
        ->and(MonitoramentoAssinatura::where('user_id', $user->id)->count())->toBe(1)
        ->and($resp->json('monitoramento.criadas'))->toBe(0)
        ->and($resp->json('monitoramento.atualizadas'))->toBe(0)
        ->and($resp->json('monitoramento.plano_legado'))->toHaveCount(1);
});

it('separa na tela quem é monitorado por plano de quem é por fontes', function () {
    $user = User::factory()->create();
    $porPlano = alvoPjParaRecorrencia($user, '19131243000197');
    $porFontes = alvoPjParaRecorrencia($user, '11222333000181');

    $plano = \App\Models\MonitoramentoPlano::create([
        'codigo' => 'plano_teste_ui', 'nome' => 'Plano', 'descricao' => 'teste',
        'custo_creditos' => 0, 'ativo' => true, 'consultas_incluidas' => ['situacao_cadastral'],
    ]);
    MonitoramentoAssinatura::create([
        'user_id' => $user->id, 'participante_id' => $porPlano, 'plano_id' => $plano->id,
        'status' => 'ativo', 'frequencia_dias' => 30, 'proxima_execucao_em' => now(),
    ]);
    MonitoramentoAssinatura::create([
        'user_id' => $user->id, 'participante_id' => $porFontes, 'plano_id' => null,
        'fontes' => ['cndt'], 'status' => 'ativo', 'frequencia_dias' => 30, 'proxima_execucao_em' => now(),
    ]);

    // A frase da etapa 3 muda entre os dois: "entra na assinatura que já existe" só vale para o
    // à la carte. Prometer soma na do plano seria mentir sobre o que o POST faz.
    actingAs($user)->get('/app/consultas')
        ->assertOk()
        ->assertViewHas('jaMonitorados', function (array $todos) use ($porPlano, $porFontes) {
            sort($todos);

            return $todos === collect(['participante:'.$porPlano, 'participante:'.$porFontes])->sort()->values()->all();
        })
        ->assertViewHas('jaMonitoradosPorPlano', ['participante:'.$porPlano]);
});

it('recusa cadência abaixo do teto do plano, sem debitar', function () {
    Bus::fake();
    Http::fake();
    $user = User::factory()->create(['credits' => 10.0]);
    $pid = alvoPjParaRecorrencia($user);

    // A tela já desabilita o radio; o POST é chamável direto, e cadência abaixo do teto viraria
    // débito recorrente que o plano não vendeu.
    $this->partialMock(EntitlementService::class, function ($mock) {
        $mock->shouldReceive('frequenciaMinimaMonitoramento')->andReturn(30);
    });

    actingAs($user)->postJson('/app/consulta/nova/fontes/executar', [
        'participante_ids' => [$pid],
        'fontes' => ['cndt'],
        'tab_id' => 'tab-teto',
        'frequencia' => 'diario',
    ])->assertForbidden();

    expect(MonitoramentoAssinatura::count())->toBe(0)
        ->and(ConsultaLote::count())->toBe(0)
        ->and((float) $user->fresh()->credits)->toBe(10.0);
});

it('o preview de custo devolve o valor do CICLO, que é menor quando há fonte barrada', function () {
    config()->set('advocacia.fontes_sensiveis.cndt', true);
    $user = User::factory()->create(['credits' => 10.0]);

    $resp = actingAs($user)->postJson('/app/consulta/nova/fontes/calcular-custo', [
        'fontes' => ['cndt', 'cnd_federal'],
        'quantidade' => 1,
        'tipos_pessoa' => ['PJ'],
    ])->assertOk();

    // Anunciar "depois R$ X" com o total da compra cobraria na tela um valor que o ciclo nunca
    // vai debitar.
    expect($resp->json('monitoravel.custo_ciclo_reais'))->toBeLessThan($resp->json('custo_total_reais'))
        ->and($resp->json('monitoravel.alvos'))->toBe(1)
        ->and(collect($resp->json('monitoravel.barradas'))->pluck('chave')->all())->toBe(['cndt']);
});

it('a tela leva os alvos já monitorados e o teto de cadência do plano', function () {
    $user = User::factory()->create();
    $p = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id, 'documento' => '11222333000181', 'uf' => 'SP', 'razao_social' => 'ACME',
    ]);
    MonitoramentoAssinatura::create([
        'user_id' => $user->id, 'participante_id' => $p->id, 'plano_id' => null,
        'fontes' => ['cndt'], 'status' => 'ativo', 'frequencia_dias' => 30,
        'proxima_execucao_em' => now(),
    ]);

    actingAs($user)->get('/app/consultas')
        ->assertOk()
        ->assertViewHas('jaMonitorados', ['participante:'.$p->id])
        ->assertViewHas('freqMinDias');
});

it('aceita a carteira inteira e a frequência por querystring (o atalho da tela do lote)', function () {
    $user = User::factory()->create();
    $a = alvoPjParaRecorrencia($user, '19131243000197');
    $b = alvoPjParaRecorrencia($user, '11222333000181');

    actingAs($user)->get("/app/consultas?fonte=cndt&alvo=participante:{$a},participante:{$b}&frequencia=mensal")
        ->assertOk()
        ->assertViewHas('prefill', function (array $prefill) use ($a, $b) {
            return $prefill['fontes'] === ['cndt']
                && $prefill['frequencia'] === 'mensal'
                && collect($prefill['alvos'])->pluck('id')->sort()->values()->all() === collect([$a, $b])->sort()->values()->all();
        });
});

it('não pré-marca alvo de outro usuário nem contrata por querystring inválida', function () {
    $dono = User::factory()->create();
    $alheio = alvoPjParaRecorrencia($dono);

    actingAs(User::factory()->create())
        ->get('/app/consultas?fonte=cndt&alvo=participante:'.$alheio.'&frequencia=nunca')
        ->assertOk()
        ->assertViewHas('prefill', fn (array $prefill) => $prefill['alvos'] === [] && $prefill['frequencia'] === null);
});

/**
 * A trilha continua sendo o partial compartilhado `_trilha-etapas` — a peça sobreviveu à morte da
 * vitrine. O pincel (`trilha-etapas.js`) vem do LAYOUT: no SPA, `<script src>` é anexado como tag
 * async e dependência declarada na view carregaria em ordem não determinística.
 */
it('a consulta usa o partial de trilha, com a etapa 3 nomeando a frequência', function () {
    $html = actingAs(User::factory()->create())->get('/app/consultas')->assertOk()->getContent();

    expect($html)
        ->toContain('id="etapa-trilha"')
        ->toContain('id="etapa-progresso-barra"')
        ->toContain('class="etapa-passo-rotulo')
        ->toContain('Revisão e frequência')
        ->toContain('js/trilha-etapas.js');
});

/**
 * 🔴 Lote MISTO PF+PJ. `certidao_tjms_criminal` é aplicável aos DOIS tipos, mas pede dados do CPF
 * (`requer_dados`): sai da repetição da pessoa física e FICA na da jurídica. O gate julga por par (fonte,
 * alvo) — antes da F2 ele julgava a fonte solta, e por causa disso a CND Federal (que também tem
 * requisito de PF) caía do monitoramento de TODA pessoa jurídica.
 *
 * Era a `bcb_valores_receber` até ela ganhar o motivo `muda` (sem veredito para comparar): saiu da
 * repetição dos dois tipos e deixou de exercitar o corte por alvo.
 */
it('congela a linha de CADA alvo: a mesma fonte pode sair da repetição de um e ficar na do outro', function () {
    Bus::fake();
    Http::fake();
    config()->set('advocacia.fontes_publicas_liberadas', ['certidao_tjms_criminal']);

    $user = User::factory()->create(['credits' => 30.0]);
    $pj = alvoPjParaRecorrencia($user, '19131243000197');
    $pf = DB::table('participantes')->insertGetId([
        'cliente_id' => donoTeste($user->id), 'user_id' => $user->id,
        'documento' => '52998224725', 'tipo_documento' => 'PF', 'razao_social' => 'MARIA DA SILVA',
        'uf' => 'MS', 'created_at' => now(), 'updated_at' => now(),
    ]);

    actingAs($user)->postJson('/app/consulta/nova/fontes/executar', [
        'participante_ids' => [$pj, $pf],
        'fontes' => ['certidao_tjms_criminal'],
        'tab_id' => 'tab-misto',
        'frequencia' => 'mensal',
        'dados_pf' => [[
            'tipo' => 'participante', 'id' => $pf,
            'nome' => 'MARIA DA SILVA', 'birthdate' => '1980-05-10',
        ]],
    ])->assertOk();

    // O CNPJ assina; o CPF não tem nada monitorável e não vira assinatura nenhuma (em vez de virar
    // uma assinatura vazia, que cobraria ciclo sem consultar nada).
    expect(MonitoramentoAssinatura::where('participante_id', $pj)->sole()->fontesSelecionadas())
        ->toBe(['certidao_tjms_criminal'])
        ->and(MonitoramentoAssinatura::where('participante_id', $pf)->count())->toBe(0);
});

it('o preview marca como PARCIAL a fonte que sai da repetição de só um dos alvos', function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['certidao_tjms_criminal']);
    $user = User::factory()->create(['credits' => 30.0]);

    // Um alvo de cada tipo. Sem o `parcial`, a etapa 3 diria "não entra na repetição" — falso para
    // metade da seleção, e é dinheiro recorrente que o usuário está decidindo ali.
    $resp = actingAs($user)->postJson('/app/consulta/nova/fontes/calcular-custo', [
        'fontes' => ['certidao_tjms_criminal'],
        'quantidade' => 2,
        'tipos_pessoa' => ['PJ', 'PF'],
    ])->assertOk();

    $barrada = collect($resp->json('monitoravel.barradas'))->firstWhere('chave', 'certidao_tjms_criminal');

    expect($barrada)->not->toBeNull()
        ->and($barrada['parcial'])->toBeTrue()
        ->and($barrada['alvos_barrados'])->toBe(1);
});
