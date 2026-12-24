<?php

use App\Jobs\AvisarPedidoTrialAdminJob;
use App\Models\Account;
use App\Models\FranquiaConsumoRegistro;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Models\VigilanciaParte;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Comercial\BonusQualificacaoRecusado;
use App\Services\Comercial\BonusQualificacaoService;
use App\Services\Consultas\FranquiaCota;
use App\Services\Entitlements\EntitlementService;
use App\Services\Monitoramento\FranquiaPartes;
use App\Services\Monitoramento\VigilanciaPartes;
use App\Services\Relatorios\ComposicaoEssencial;
use App\Services\Relatorios\FranquiaRelatorios;
use App\Services\Relatorios\RelatorioPedidoService;
use App\Services\SaldoService;
use App\Services\Whatsapp\EvolutionWhatsappService;
use App\Support\Consultas\AcordoComercial;
use App\Support\Consultas\EixoFranquia;
use App\Support\Planos\EscadaPlanos;
use Database\Seeders\PlanoPersonalizadoSeeder;
use Illuminate\Support\Facades\Queue;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

dataset('planos de cobrança dos relatórios', [
    'Gratuito' => ['free', 0, 0, 0],
    // Um desconto só por plano desde 14/10/2026: 15/30/50/80%.
    'Essencial' => ['essencial', 15, 0, 0],
    'Profissional' => ['profissional', 30, 0, 0],
    'Escritório' => ['escritorio', 50, 0, 0],
    'Comercial' => ['corporativo', 80, 1, 0],
    'Empresarial' => ['empresarial', 80, 1, 1],
    // Parceiro = Comercial da cota diária com desconto (09/12/2026): 1 Essencial, sem Completo.
    'Parceiro' => ['parceiro_brasil_salomao', 80, 1, 0],
    // Trial manual = Escritório por 7 dias (Felipe, 09/12/2026; era o Comercial): 50%, sem relatório incluso.
    'Trial Escritório' => ['trial_empresarial_admin', 50, 0, 0],
]);

test('orçamento, pedido e débito dos cinco relatórios seguem o plano da conta', function (string $codigo, int $desconto, int $essenciais, int $completos) {
    Queue::fake();
    Illuminate\Support\Facades\Http::preventStrayRequests();
    Illuminate\Support\Facades\Storage::fake('local');
    config()->set('relatorios.reserva_operacional', []);
    // Reserva de dez chamadas a R$ 1: no desconto de 80%, o piso tributado vence.
    config(['advocacia.custo_proprio.sigef_detalhes_parcela' => 1, 'advocacia.custo_proprio.sigef_parcelas' => 0,
        'advocacia.custo_impostos_taxas_pct' => 15, 'rpa.onr.cobertura_por_uf.SP.valor' => 7.62,
        'planos.onr.taxas.pesquisa_previa_bens' => 15]);

    $owner = contaEscadaOrdinarias(in_array($codigo, ['empresarial', 'parceiro_brasil_salomao', 'trial_empresarial_admin'], true) ? 'free' : $codigo);
    if (in_array($codigo, ['empresarial', 'parceiro_brasil_salomao'], true)) {
        (new PlanoPersonalizadoSeeder)->run();
        $owner->subscription()->update([
            'subscription_plan_id' => SubscriptionPlan::where('codigo', 'personalizado')->value('id'),
            'acordo_personalizado' => json_encode(AcordoComercial::condicoesDaOferta($codigo)),
        ]);
    } elseif ($codigo === 'trial_empresarial_admin') {
        $owner->forceFill(['trial_used' => true, 'trial_started_at' => now(), 'trial_expires_at' => now()->addDays(7), 'trial_source' => $codigo])->save();
    }
    $owner = $owner->fresh();
    $ator = User::factory()->create(['is_admin' => true]);
    $saldo = app(SaldoService::class);
    $saldo->add($owner, 2000, type: 'purchase');

    // Disponibilidade fixa; sem consultas externas. Os preços/descontos e débitos são reais.
    $cat = Mockery::mock(CatalogoFontesAvulsas::class);
    // A pesquisa prévia entra na lista: o preço por UF do relatório de bens só existe com ela disponível.
    $cat->shouldReceive('chavesDisponiveis')->andReturn(['cadastro', 'cadastro_quod', 'credito_score_pf', 'credito_score_pj', 'renda_presumida', 'pesquisa_previa_bens']);
    $cat->shouldReceive('aceitaTipo')->andReturnTrue();
    $cat->shouldReceive('fonteDe')->andReturnNull();
    app()->instance(CatalogoFontesAvulsas::class, $cat);
    $service = app(RelatorioPedidoService::class);

    foreach (['essencial' => 39.0, 'completo' => 69.0, 'bens' => 49.0, 'inquilino' => 39.0] as $tipo => $bruto) {
        $ufs = $tipo === 'bens' ? [] : ['SP'];
        $inclusos = $tipo === 'essencial' ? $essenciais : ($tipo === 'completo' ? $completos : 0);
        foreach (['00000000000191', '11222333000181'] as $i => $documento) {
            $orcamento = $service->precificar($owner, 'PJ', $ufs, 'SP', $tipo);
            $esperado = $i < $inclusos ? 0.0 : round($bruto * (1 - $desconto / 100), 2);
            if ($tipo === 'bens' && $desconto === 80) {
                $esperado = 11.77;
            }
            expect($orcamento['total'])->toBe($esperado);
            $antes = $saldo->getBalance($owner->fresh());
            $pedido = $service->abrir($owner, $ator, [
                'tipo' => $tipo, 'documento' => $documento, 'tipo_pessoa' => 'PJ', 'ufs' => $ufs, 'uf_base' => 'SP',
                'finalidade' => 'Análise de risco para contratação comercial.', 'aluguel' => 2500,
            ]);
            expect((float) $pedido->preco_cobrado)->toBe($esperado)
                ->and((float) data_get($pedido->composicao, 'preco.total'))->toBe($esperado)
                ->and(round($antes - $saldo->getBalance($owner->fresh()), 2))->toBe($esperado);
            if ($esperado > 0) {
                expect(App\Models\SaldoTransacao::findOrFail($pedido->saldo_transacao_id)->amount)->toBe(-$esperado);
            }
        }
    }

    // Imóvel com matrícula já paga: exercita a contratação sem novo ato de cartório.
    $path = 'comprovantes/'.$owner->id.'/matricula-teste.pdf';
    Illuminate\Support\Facades\Storage::disk('local')->put($path, '%PDF-1.4 teste');
    $lote = App\Models\ConsultaLote::create(['user_id' => $owner->id, 'status' => 'finalizado', 'total_participantes' => 1, 'creditos_cobrados' => 0]);
    $resultado = App\Models\ConsultaResultado::create([
        'consulta_lote_id' => $lote->id, 'status' => 'sucesso', 'consultado_em' => now(),
        'resultado_dados' => ['registradores_matricula' => ['status_consulta' => 'SUCESSO', 'comprovante_arquivo' => $path,
            'matricula' => '555', 'cartorio' => '1', 'municipio' => 'São Paulo', 'uf' => 'SP']],
    ]);
    $dados = ['vendedores' => [['documento' => '00000000000191', 'nome' => 'ALVO TESTE']], 'acervo_resultado_id' => $resultado->id];
    $imovel = app(App\Services\Relatorios\PedidoRelatorioImovel::class);
    $orcamento = $imovel->orcar($owner, $dados);
    $esperado = round(129 * (1 - $desconto / 100), 2);
    expect($orcamento['preco']['total'])->toBe($esperado);
    $antes = $saldo->getBalance($owner->fresh());
    $pedido = $imovel->abrir($owner, $ator, $dados);
    expect((float) $pedido->preco_cobrado)->toBe($esperado)
        ->and(App\Models\SaldoTransacao::findOrFail($pedido->saldo_transacao_id)->amount)->toBe(-$esperado)
        ->and(round($antes - $saldo->getBalance($owner->fresh()), 2))->toBe($esperado);

    // Repasse integral; acordos explicitamente ao custo preservam a isenção da taxa.
    $bens = app(App\Services\Relatorios\PrecoRelatorioBens::class)->precificar($owner, 'PJ', ['SP']);
    // Taxa da prévia pelo degrau do plano (`planos.onr.taxas_por_degrau`, 09/11/2026): Essencial 6,
    // Profissional 4, Escritório 2,90 e Comercial 1,90 (degrau próprio desde 08/12/2026; o trial empresta
    // o Escritório desde 09/12/2026); sem plano, a tabela.
    $taxaPesquisa = match ($codigo) {
        'empresarial' => 0.0,
        'essencial' => 6.0,
        'profissional' => 4.0,
        'escritorio', 'trial_empresarial_admin' => 2.9,
        'corporativo', 'parceiro_brasil_salomao' => 1.9,
        default => 15.0,
    };
    expect($bens['base_total'])->toBe($desconto === 80 ? 11.77 : round(49 * (1 - $desconto / 100), 2))
        ->and($bens['emolumentos'])->toBe(7.62)
        ->and($bens['taxas_pesquisa'])->toBe($taxaPesquisa)
        ->and($bens['total'])->toBe(round($bens['base_total'] + 7.62 + $taxaPesquisa, 2));
    $cotacao = app(App\Services\Relatorios\PrecoRelatorioImovel::class)->precificar($owner, [['tipo_pessoa' => 'PJ']], 'SP', false, 20);
    expect($cotacao['total'])->toBe(round($esperado + 20, 2));
})->with('planos de cobrança dos relatórios');

function contaEscadaOrdinarias(string $codigo = 'corporativo'): User
{
    $user = usuarioNoPlano($codigo);
    Account::firstOrCreate(['owner_user_id' => $user->id], ['nome' => 'Conta de teste']);

    return $user->fresh();
}

/** Acordo de topo, de cota mensal: o Empresarial (o Parceiro virou o Comercial diário em 09/12/2026). */
function topoEscadaOrdinarias(): User
{
    $user = contaEscadaOrdinarias('free');
    (new PlanoPersonalizadoSeeder)->run();
    $user->subscription()->update([
        'subscription_plan_id' => SubscriptionPlan::where('codigo', 'personalizado')->value('id'),
        'acordo_personalizado' => json_encode(AcordoComercial::condicoesDaOferta('empresarial')),
    ]);

    return $user->fresh();
}

test('a oferta Empresarial supera o Comercial nas cotas do mês', function () {
    $user = topoEscadaOrdinarias();
    $topo = EscadaPlanos::caps($user);
    $comercial = SubscriptionPlan::where('codigo', 'corporativo')->firstOrFail();
    expect($topo['consultas_inclusas_mes'])->toBe(480)
        ->and($topo['certidoes_inclusas_mes'])->toBe(0)
        ->and($topo['partes_inclusas'])->toBe(10)
        ->and($topo['oabs_monitoradas'])->toBe(15)
        ->and($topo['relatorios_essencial_inclusos_mes'])->toBe(1)
        ->and($topo['relatorios_completo_inclusos_mes'])->toBe(1)
        ->and($comercial->capability('consultas_inclusas_mes'))->toBe(320)
        ->and($comercial->capability('partes_inclusas'))->toBe(5);
});

test('certidão e consulta ordinária gastam a mesma cota, uma unidade cada', function () {
    cndFederalPelaRevenda();
    $user = contaEscadaOrdinarias('essencial');
    $user->subscription->plan->update(['capabilities' => array_replace($user->subscription->plan->capabilities, ['consultas_inclusas_mes' => 2, 'consultas_inclusas_dia' => 2])]);
    $user = $user->fresh();
    $celulas = [['alvo' => 'a', 'fonte' => 'certidao_stj'], ['alvo' => 'b', 'fonte' => 'cadastro'], ['alvo' => 'c', 'fonte' => 'certidao_stj'], ['alvo' => 'd', 'fonte' => 'cnd_federal']];
    $cota = app(FranquiaCota::class);
    // A CND federal (revenda) entra na cota especial desde 16/12/2026, à parte das consultas.
    expect($cota->alocar($user, $celulas))->toBe(['a|certidao_stj' => true, 'b|cadastro' => true, 'c|certidao_stj' => false, 'd|cnd_federal' => true]);
    expect($cota->reservar($user, 0, array_slice($celulas, 0, 2)))->toBe(2)
        ->and($cota->alocar($user, [$celulas[2]])['c|certidao_stj'])->toBeFalse()
        ->and(FranquiaConsumoRegistro::where('eixo', 'consultas')->sum('unidades'))->toBe(2);
});

test('fonte cara ou desconhecida não entra na cota; cartório ONR tem eixo próprio no Escritório e no Comercial', function () {
    cndFederalPelaRevenda();
    // Cota diária (08/12/2026): o cartório da cota tem eixo PRÓPRIO, não gasta consultas.
    expect(EixoFranquia::de('registradores_matricula', true, cartorio: true))->toBe('cartorio')
        ->and(EixoFranquia::de('registradores_matricula', true))->toBeNull()
        ->and(EixoFranquia::de('cnd_federal', true))->toBeNull()
        ->and(EixoFranquia::de('fonte_futura', true))->toBeNull()
        ->and(EixoFranquia::de('certidao_stj', true))->toBe('consultas')
        ->and(EixoFranquia::unidades('certidao_stj', true))->toBe(1);
});

test('extraordinária do Empresarial cobra custo mais dez centavos com gross-up', function () {
    cndFederalPelaRevenda();
    $user = topoEscadaOrdinarias();
    $catalogo = app(CatalogoFontesAvulsas::class);
    expect($catalogo->precoDe('cnd_federal', [], $user->id))->toBe(0.48)
        ->and(EscadaPlanos::comImpostos(0.4))->toBe(0.48)
        ->and(EscadaPlanos::comImpostos(1.39))->toBe(1.64);
});

test('acordo legado não migra para ordinárias sem concessão explícita', function () {
    $user = topoEscadaOrdinarias();
    $user->subscription()->update(['acordo_personalizado' => json_encode(['modo_consultas' => 'custo'])]);
    $caps = EscadaPlanos::caps($user->fresh());
    expect($caps['escada_ordinarias'])->toBeFalse()
        ->and($caps['certidoes_inclusas_mes'])->toBe(200)
        ->and($caps['protesto_divida_inclusas_mes'])->toBe(100);
});

test('cortesia de relatório é reservada pelo pedido e estorno total devolve a cota', function () {
    Queue::fake();
    $user = contaEscadaOrdinarias();
    $composicao = Mockery::mock(ComposicaoEssencial::class, [app(CatalogoFontesAvulsas::class)])->makePartial();
    $composicao->comDisponiveis(['cadastro']);
    $composicao->shouldReceive('todasDoPedido')->andReturn(['cadastro']);
    $composicao->shouldReceive('processosDaUf', 'processosFederais')->andReturn([]);
    app()->instance(ComposicaoEssencial::class, $composicao);
    $service = app(RelatorioPedidoService::class);
    $dados = ['documento' => '00000000000191', 'tipo_pessoa' => 'PJ', 'ufs' => ['SP'], 'finalidade' => 'Avaliação de contrato comercial.'];
    $pedido = $service->abrir($user, $user, $dados);
    expect((float) $pedido->preco_cobrado)->toBe(0.0)
        ->and(app(FranquiaRelatorios::class)->restante($user, 'essencial'))->toBe(0)
        ->and($service->precificar($user, 'PJ', ['SP'])['total'])->toBe(7.8);
    $service->estornarTotal($pedido, 'Falha de identificação');
    expect(app(FranquiaRelatorios::class)->restante($user, 'essencial'))->toBe(1);
});

test('UF extra e custo acima do orçamento não recebem cortesia', function () {
    $user = topoEscadaOrdinarias();
    $cota = app(FranquiaRelatorios::class);
    expect($cota->cobre($user, 'essencial', 2, 0, 0, 1))->toBeFalse()
        ->and($cota->cobre($user, 'essencial', 1, 1, 0, 1))->toBeFalse()
        ->and($cota->cobre($user, 'completo', 1, 0, 0, 5.28))->toBeFalse()
        ->and($cota->cobre($user, 'completo', 1, 0, 0, 5.27))->toBeTrue();
});

test('partes têm teto de custo por combinação e intervalo semanal', function () {
    $user = topoEscadaOrdinarias();
    $vigilancia = Mockery::mock(VigilanciaPartes::class)->makePartial();
    $vigilancia->shouldReceive('custoCombinacao')->with('8.26', 1, null)->andReturn(0.08);
    $vigilancia->shouldReceive('custoCombinacao')->with('8.26', 2, null)->andReturn(0.09);
    app()->instance(VigilanciaPartes::class, $vigilancia);
    $cota = app(FranquiaPartes::class);
    expect($cota->destinoElegivel($user, '8.26', 1, 7))->toBeTrue()
        ->and($cota->destinoElegivel($user, '8.26', 1, 3))->toBeFalse()
        ->and($cota->destinoElegivel($user, '8.26', 2, 7))->toBeFalse();
});

test('formulário só registra pedido e enfileira aviso, sem liberar saldo ou trial', function () {
    Queue::fake();
    $user = User::factory()->create(['email_verified_at' => now(), 'trial_used' => false]);
    $antes = app(SaldoService::class)->getBalance($user);
    $pedido = app(BonusQualificacaoService::class)->enviar($user, ['resolver_agora' => 'Monitorar partes']);
    expect($pedido->status)->toBe('respondido')
        ->and($pedido->valor_formulario)->toBe(0.0)
        ->and($user->fresh()->hasActiveTrial())->toBeFalse()
        ->and(app(SaldoService::class)->getBalance($user->fresh()))->toBe($antes);
    Queue::assertPushed(AvisarPedidoTrialAdminJob::class, fn ($job) => $job->qualificacaoId === $pedido->id);
});

test('somente admin aprova três dias do Escritório e a expiração remove as vantagens', function () {
    Queue::fake();
    $user = User::factory()->create(['email_verified_at' => now(), 'trial_used' => false]);
    $service = app(BonusQualificacaoService::class);
    $pedido = $service->enviar($user, []);
    $admin = User::factory()->create(['is_admin' => true]);
    $service->concluir($pedido, $admin);
    $user = $user->fresh();
    expect($user->trial_expires_at->diffInDays($user->trial_started_at, true))->toBe(3.0)
        ->and($user->hasActiveTrial())->toBeTrue()
        ->and(app(EntitlementService::class)->consultasInclusasDia($user))->toBe(75)
        ->and(app(EntitlementService::class)->oabsMonitoradasInclusas($user))->toBe(5)
        ->and(app(EntitlementService::class)->planFor($user)->codigo)->toBe('escritorio')
        ->and(app(EntitlementService::class)->planFor($user)->nome)->toBe('Escritório (trial)')
        ->and(app(EntitlementService::class)->margemAvulsa($user))->toBe(['tipo' => 'desconto', 'valor' => 50.0])
        ->and((float) $user->trial_credits_granted)->toBe(0.0);
    $this->travelTo($user->trial_expires_at->copy()->addSecond());
    expect($user->fresh()->hasActiveTrial())->toBeFalse()
        ->and(EscadaPlanos::ativa($user->fresh()))->toBeFalse();
});

test('usuário não pode aprovar o próprio pedido', function () {
    Queue::fake();
    $user = User::factory()->create(['email_verified_at' => now(), 'trial_used' => false]);
    $service = app(BonusQualificacaoService::class);
    $pedido = $service->enviar($user, []);
    expect(fn () => $service->concluir($pedido, $user))->toThrow(BonusQualificacaoRecusado::class)
        ->and($user->fresh()->hasActiveTrial())->toBeFalse();
});

test('aviso de pedido usa o WhatsApp do admin e não duplica após confirmação', function () {
    Queue::fake();
    $user = User::factory()->create(['email_verified_at' => now(), 'trial_used' => false]);
    $pedido = app(BonusQualificacaoService::class)->enviar($user, []);
    $whatsapp = Mockery::mock(EvolutionWhatsappService::class);
    $whatsapp->shouldReceive('enviarTexto')->once()->with('5567999844366', Mockery::on(fn ($texto) => str_contains($texto, 'Novo pedido de trial do Escritório') && str_contains($texto, $user->email)))->andReturn(['key' => ['id' => 'teste']]);
    $job = new AvisarPedidoTrialAdminJob($pedido->id);
    $job->handle($whatsapp);
    $job->handle($whatsapp);
    expect(data_get($pedido->fresh()->respostas, '_aviso_admin_em'))->not->toBeNull();
});

test('aprovação não pode ser repetida nem conceder bônus de saldo', function () {
    Queue::fake();
    $user = User::factory()->create(['email_verified_at' => now(), 'trial_used' => false]);
    $admin = User::factory()->create(['is_admin' => true]);
    $service = app(BonusQualificacaoService::class);
    $pedido = $service->enviar($user, []);
    expect(fn () => $service->concluir($pedido, $admin, 10))->toThrow(BonusQualificacaoRecusado::class);
    $service->concluir($pedido, $admin);
    $expira = $user->fresh()->trial_expires_at;
    expect(fn () => $service->concluir($pedido->fresh(), $admin))->toThrow(BonusQualificacaoRecusado::class)
        ->and($user->fresh()->trial_expires_at->equalTo($expira))->toBeTrue();
});

test('trial aprovado também concede as cotas do Escritório a quem tem plano menor', function () {
    Queue::fake();
    $user = contaEscadaOrdinarias('essencial');
    $user->forceFill(['email_verified_at' => now(), 'trial_used' => false])->save();
    $service = app(BonusQualificacaoService::class);
    $pedido = $service->enviar($user, []);
    $service->concluir($pedido, User::factory()->create(['is_admin' => true]));
    expect(app(EntitlementService::class)->consultasInclusasDia($user->fresh()))->toBe(75);
    $this->travelTo($user->fresh()->trial_expires_at->copy()->addSecond());
    expect(app(EntitlementService::class)->consultasInclusasDia($user->fresh()))->toBe(10);
});

test('verificação de parte mantém sete dias mesmo quando vira o ciclo', function () {
    $user = topoEscadaOrdinarias();
    $motor = Mockery::mock(VigilanciaPartes::class)->makePartial();
    $motor->shouldReceive('custoCombinacao')->andReturn(0.08);
    app()->instance(VigilanciaPartes::class, $motor);
    $v = VigilanciaParte::create(['user_id' => $user->id, 'tribunal' => '8.26', 'grau' => 1, 'frequencia_dias' => 7, 'inclusa_plano' => true]);
    $franquia = app(FranquiaPartes::class);
    expect($franquia->reservarVerificacao($v))->toBeTrue()
        ->and($franquia->reservarVerificacao($v))->toBeFalse();
    $this->travel(2)->days();
    $user->subscription()->update(['renova_em' => now()]);
    expect($franquia->reservarVerificacao($v->fresh()))->toBeFalse();
    $this->travel(5)->days();
    expect($franquia->reservarVerificacao($v->fresh()))->toBeTrue();
});

test('trial não zera cadências pagas fora das combinações incluídas', function () {
    Queue::fake();
    $user = contaEscadaOrdinarias('free');
    $user->forceFill(['email_verified_at' => now(), 'trial_used' => false])->save();
    $service = app(BonusQualificacaoService::class);
    $service->concluir($service->enviar($user, []), User::factory()->create(['is_admin' => true]));
    expect(app(VigilanciaPartes::class)->precoMensal(1, $user->fresh()))->toBeGreaterThan(0)
        ->and(app(VigilanciaPartes::class)->precoMensal(7, $user->fresh()))->toBeGreaterThan(0);
});

test('vitrines públicas e autenticada usam o mesmo card e cotas atuais', function () {
    $user = contaEscadaOrdinarias('free');
    // A home tem card próprio desde 05/12/2026 (`partials/home/planos`), com as mesmas cotas.
    $this->get('/')->assertOk()->assertSee('data-home-planos', false)->assertSee('data-home-plano="essencial"', false)
        ->assertDontSee('480 certidões');
    foreach (['/precos', '/app/planos'] as $url) {
        $response = $url === '/app/planos' ? $this->actingAs($user)->get($url) : $this->get($url);
        $response->assertOk()->assertSee('data-plano-card="essencial"', false)
            ->assertSee('data-plano-card="empresarial"', false)
            ->assertSee('od-plan-card__quota-per', false)->assertSee('Monitoramento semanal de partes')
            ->assertSee('data-cota-mensal="480"', false)->assertDontSee('480 certidões');
    }
});

test('escritores antigos não podem conceder saldo promocional novo', function () {
    $user = User::factory()->create(['credits' => 0, 'trial_used' => false]);
    $saldo = app(SaldoService::class);
    expect(fn () => $saldo->grantTrial($user, 20, now()->addDays(30)))->toThrow(LogicException::class)
        ->and(fn () => $saldo->concederBonusQualificacao($user, 10, 'Formulário'))->toThrow(RuntimeException::class)
        ->and($user->fresh()->trial_used)->toBeFalse()
        ->and((float) $user->fresh()->credits)->toBe(0.0);
});

test('opção semanal mostra as vagas da conta incluindo membros e excluindo canceladas', function () {
    $user = contaEscadaOrdinarias('escritorio');
    $membro = User::factory()->create(['email_verified_at' => now()]);
    $conta = Account::where('owner_user_id', $user->id)->firstOrFail();
    App\Models\AccountMember::create([
        'account_id' => $conta->id, 'user_id' => $membro->id, 'papel' => App\Models\AccountMember::PAPEL_OPERADOR,
        'permissoes' => App\Models\AccountMember::permissoesPadrao(App\Models\AccountMember::PAPEL_OPERADOR), 'entrou_em' => now(),
    ]);
    $cliente = donoTeste($user->id);
    foreach ([[$user->id, 1, 'ativa', true], [$membro->id, 2, 'ativa', true], [$user->id, 2, 'cancelada', true], [$user->id, 1, 'ativa', false]] as [$id, $grau, $status, $inclusa]) {
        VigilanciaParte::create(['user_id' => $id, 'cliente_id' => $cliente, 'tribunal' => $inclusa ? '8.26' : '8.13', 'grau' => $grau, 'status' => $status, 'frequencia_dias' => 7, 'inclusa_plano' => $inclusa]);
    }
    $html = $this->actingAs($user)->get('/app/vigilancia')->assertOk()->getContent();
    // Resumo da carteira e topo da escolha de frequência. Desde os cartões enxutos (27/10/2026) o
    // contador fica no topo da seção, não dentro do cartão semanal.
    expect(substr_count($html, '1 de 3 vagas disponíveis'))->toBe(2)
        ->and($html)->toContain('data-cota-partes-painel', 'data-cota-partes-semanal');
    preg_match('/data-cadencia-opcao="7".*?<\/label>/s', $html, $semanal);
    expect($semanal[0])->toContain('vig-frequencia__nome">Semanal<');
    preg_match('/id="vig-bloco-frequencia".*?<div class="vig-frequencias"/s', $html, $topo);
    expect($topo[0])->toContain('data-cota-partes-semanal', '1 de 3 vagas disponíveis');
    preg_match('/data-cadencia-opcao="1".*?<\/label>/s', $html, $diaria);
    expect($diaria[0])->not->toContain('data-cota-partes-semanal');
});
