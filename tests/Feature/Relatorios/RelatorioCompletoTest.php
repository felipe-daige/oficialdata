<?php

use App\Jobs\Relatorios\GerarRelatorioJob;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\RelatorioPedido;
use App\Models\User;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Entitlements\EntitlementService;
use App\Services\Relatorios\ComposicaoEssencial;
use App\Services\Relatorios\CreditoRelatorio;
use App\Services\Relatorios\MontarRelatorio;
use App\Services\Relatorios\RelatorioPedidoService;
use App\Services\SaldoService;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

function completoDados(string $pessoa = 'PJ'): array
{
    return ['tipo' => 'completo', 'documento' => $pessoa === 'PJ' ? '00000000000191' : '52998224725', 'tipo_pessoa' => $pessoa,
        'nome' => 'ALVO TESTE', 'ufs' => ['SP'], 'uf_base' => 'SP', 'finalidade' => 'Análise de risco para contrato de fornecimento.'];
}

function completoOwner(bool $deposito = true): User
{
    $u = User::factory()->create(['is_admin' => true, 'cnpj' => '11222333000181', 'empresa' => 'TESTE']);
    app(SaldoService::class)->add($u, 500, type: $deposito ? 'purchase' : 'manual_add');

    return $u;
}

function completoComposicao(array $disponiveis): ComposicaoEssencial
{
    $catalogo = Mockery::mock(CatalogoFontesAvulsas::class)->makePartial();
    $catalogo->shouldReceive('aceitaTipo')->andReturnTrue();
    $catalogo->shouldReceive('fonteDe')->andReturnNull();
    $c = (new ComposicaoEssencial($catalogo))->comDisponiveis($disponiveis);
    app()->instance(ComposicaoEssencial::class, $c);

    return $c;
}

beforeEach(function () {
    Bus::fake();
    Http::preventStrayRequests();
    config()->set('services.gemini.key', '');
    config()->set('advocacia.fontes_exigem_deposito', ['cadastro_quod', 'credito_score_pf', 'credito_score_pj', 'renda_presumida']);
    config()->set('relatorios.liberado_para', 'admin');
    config()->set('relatorios.completo.liberado_para', 'admin');
    completoComposicao(['cadastro', 'cadastro_pf', 'cadastro_quod', 'credito_score_pf', 'credito_score_pj', 'renda_presumida']);
});

it('preserva composição do Essencial e roda os adicionais somente uma vez na UF base', function (string $tipo, string $score) {
    $c = completoComposicao(['cadastro', 'investigativa_cpf', 'participacao_societaria', 'cadastro_quod', 'credito_score_pf', 'credito_score_pj', 'renda_presumida', 'certidao_tjsp_civel', 'certidao_tjrj_civel']);
    $essencial = $c->principal($tipo, 'SP', ['SP', 'RJ']);
    $completo = $c->principal($tipo, 'SP', ['SP', 'RJ'], 'completo');
    expect(array_diff($essencial['SP'], $completo['SP']))->toBe([])
        ->and($completo['SP'])->toContain($score)
        ->and($completo['RJ'])->toBe($essencial['RJ'])
        ->and(array_count_values($c->todasDoPedido($tipo, 'SP', ['SP', 'RJ'], 'completo'))['cadastro_quod'])->toBe(1)
        ->and($c->identificacao($tipo, 'completo'))->toContain('cadastro_quod')
        ->and($c->identificacao($tipo))->not->toContain('cadastro_quod');
    if ($tipo === 'PJ') {
        expect($completo['SP'])->not->toContain('renda_presumida', 'credito_score_pf', 'cheque_sem_fundo', 'restricoes_socios_pj');
    } else {
        expect($completo['SP'])->toContain('renda_presumida')->not->toContain('credito_score_pj');
    }
})->with([['PF', 'credito_score_pf'], ['PJ', 'credito_score_pj']]);

it('cobra R$ 69 com uma UF e R$ 9,90 por extra, desconta com piso no custo', function () {
    $u = completoOwner();
    $s = app(RelatorioPedidoService::class);
    $p = $s->precificar($u, 'PF', ['SP'], 'SP', 'completo');
    expect($p['bruto'])->toBe(69.0)->and($p['custo_estimado'])->toBe(round(1.8 + (float) \App\Support\Consultas\CustoFonte::de('cadastro_pf'), 2))
        ->and($s->precificar($u, 'PJ', ['SP', 'RJ'], 'SP', 'completo')['total'])->toBe(78.9);
    $ent = Mockery::mock(EntitlementService::class)->makePartial();
    $ent->shouldReceive('margemRelatorios')->andReturn(['tipo' => 'desconto', 'valor' => 99]);
    app()->instance(EntitlementService::class, $ent);
    $p = app(RelatorioPedidoService::class)->precificar($u, 'PJ', ['SP'], 'SP', 'completo');
    expect($p['total'])->toBe($p['custo_estimado'])->and($p['custo_estimado'])->toBe(2.08);
});

it('recusa sem score ou primeiro depósito antes de debitar', function () {
    $u = completoOwner(false);
    expect(fn () => app(RelatorioPedidoService::class)->abrir($u, $u, completoDados()))->toThrow(RuntimeException::class, \App\Support\Consultas\ExigeDeposito::MOTIVO);
    completoComposicao(['cadastro', 'cadastro_quod']);
    app()->forgetInstance(RelatorioPedidoService::class);
    expect(fn () => app(RelatorioPedidoService::class)->abrir($u, $u, completoDados()))->toThrow(RuntimeException::class, 'fonte de score')
        ->and(RelatorioPedido::count())->toBe(0)->and(app(SaldoService::class)->getBalance($u->fresh()))->toBe(500.0);
});

it('gate independente impede orçamento e pedido e oculta opção para não admin', function () {
    config()->set('relatorios.liberado_para', 'todos');
    $u = completoOwner();
    $u->update(['is_admin' => false]);
    $this->actingAs($u)->postJson('/app/relatorios/orcamento', completoDados())->assertForbidden();
    $this->postJson('/app/relatorios', completoDados())->assertForbidden();
    $this->get('/app/relatorios', ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->assertDontSee('id="rel-novo-completo"', false)->assertDontSee('value="completo"', false);
    expect(RelatorioPedido::count())->toBe(0);
});

it('admin vê card, conteúdo real e preço configurado, sem promessa de fontes reprovadas', function () {
    config()->set('relatorios.precos.completo', 71.0);
    $this->actingAs(completoOwner())->get('/app/relatorios', ['X-Requested-With' => 'XMLHttpRequest'])
        ->assertOk()->assertSee('Escolher Completo')->assertSee('R$ 71,00')->assertDontSee('veículos no CPF')->assertDontSee('politicamente exposta');
});

it('separa Essencial e Completo e repetição cobra uma vez, estorno idempotente', function () {
    $u = completoOwner();
    $s = app(RelatorioPedidoService::class);
    $p = $s->abrir($u, $u, completoDados());
    $deNovo = $s->abrir($u, $u, completoDados());
    $e = $s->abrir($u, $u, ['tipo' => 'essencial'] + completoDados());
    expect($deNovo->id)->toBe($p->id)->and($e->id)->not->toBe($p->id)
        ->and($p->rotuloTipo())->toBe('Completo')->and(app(SaldoService::class)->getBalance($u->fresh()))->toBe(392.0);
    $s->estornarTotal($p, 'fatal');
    $s->estornarTotal($p->fresh(), 'fatal');
    expect(app(SaldoService::class)->getBalance($u->fresh()))->toBe(461.0);
});

it('crédito ausente ou incompleto permanece indeterminado e zero de score é preservado', function () {
    $s = app(CreditoRelatorio::class);
    $c = $s->ler(['credito_score_pf' => ['status' => 'INDETERMINADO', 'score' => 0], 'renda_presumida' => ['status' => 'Negativa', 'classe_economica' => 'X', 'renda_familiar' => '0']], 'PF');
    expect($c['score']['score'])->toBe(0)->and($c['score']['negativacoes'])->toContain('Indeterminado')
        ->and($c['renda']['renda_familiar'])->toBeNull()->and($c['renda']['classe_economica'])->toBeNull()
        ->and($s->ler([], 'PJ')['score']['negativacoes'])->toContain('Indeterminado');
});

it('monta PDF PF/PJ com crédito separado, sem contatos, credores na IA ou anexos sintéticos', function (string $tipo) {
    Storage::fake('local');
    $u = completoOwner();
    $p = app(RelatorioPedidoService::class)->abrir($u, $u, completoDados($tipo));
    $score = $tipo === 'PF' ? 'credito_score_pf' : 'credito_score_pj';
    $p->update(['dados_identificacao' => ['nome' => 'ALVO TESTE', 'situacao' => 'REGULAR'], 'composicao' => [
        'identificacao' => ['cadastro_quod'], 'principal' => ['SP' => [$score, 'renda_presumida']],
    ]]);
    $l = ConsultaLote::create(['user_id' => $u->id, 'status' => 'concluido', 'total_participantes' => 1, 'creditos_cobrados' => 0, 'origem' => 'relatorio']);
    ConsultaResultado::create(['consulta_lote_id' => $l->id, 'participante_id' => $p->alvo_id, 'status' => 'sucesso', 'consultado_em' => now(), 'resultado_dados' => [
        $score => ['status' => 'Positiva', 'score' => 0, 'score_faixa' => 'Baixo', 'total_registros' => 1, 'valor_total' => 'R$ 123,45', 'telefone' => 'SEGREDO-CONTATO', 'registros' => [['informante' => 'CREDOR TESTE', 'valor' => 'R$ 123,45', 'email' => 'SEGREDO-EMAIL']], 'comprovante_sintetico' => true, 'comprovante_arquivo' => "comprovantes/{$u->id}/sintetico.pdf"],
        'cadastro_quod' => ['status' => 'Positiva', 'nome' => 'ALVO TESTE', 'data_nascimento' => '01/01/1980', 'registros' => [['tipo' => 'Telefone', 'contato' => 'SEGREDO-QUOD']]],
        'renda_presumida' => ['status' => 'Negativa', 'classe_economica' => 'X', 'renda_familiar' => '0', 'profissao' => 'SEGREDO-PROFISSAO'],
        '_fontes_meta' => [$score => ['em' => '2026-10-08 12:00:00', 'status' => 'sucesso']],
    ]]);
    $p->update(['lotes' => ['principal' => [$l->id]]]);
    $s = app(MontarRelatorio::class);
    $d = $s->dados($p->fresh());
    expect($d['semaforo']['cor'])->toBe('verde')->and($d['anexos'])->toBe([])
        ->and(json_encode($d['credito']))->not->toContain('SEGREDO')
        ->and(json_encode($s->fatosParaLeitura($d)))->not->toContain('SEGREDO', 'CREDOR TESTE');
    $html = view('reports.relatorio.essencial', $d)->render();
    expect($html)->toContain('RELATÓRIO COMPLETO', 'Crédito e renda estimada', 'CREDOR TESTE', 'R$ 123,45')->not->toContain('SEGREDO');
    $s->gerar($p->fresh());
    expect($p->fresh()->status)->toBe('pronto');
    $pdf = Storage::disk('local')->get($p->fresh()->arquivo_path);
    expect($pdf)->toStartWith('%PDF')->and(strlen($pdf))->toBeGreaterThan(1000);
})->with(['PF', 'PJ']);

it('assinatura Corporativo paga custo e trial mantém preço de tabela', function () {
    (new Database\Seeders\SubscriptionPlanSeeder)->run();
    $corporativo = usuarioNoPlano('enterprise');
    $p = app(RelatorioPedidoService::class)->precificar($corporativo, 'PJ', ['SP'], 'SP', 'completo');
    expect($p['regra'])->toBe('custo')->and($p['total'])->toBe($p['custo_estimado']);
    $trial = User::factory()->trialAtivo()->create();
    app(SaldoService::class)->add($trial, 100, type: 'purchase');
    $p = app(RelatorioPedidoService::class)->precificar($trial, 'PJ', ['SP'], 'SP', 'completo');
    expect($p['regra'])->toBe('tabela')->and($p['total'])->toBe(69.0);
});

it('inclui teto de páginas pagas e protesto com datas no orçamento conservador', function () {
    $u = completoOwner();
    completoComposicao(['cadastro', 'cadastro_quod', 'credito_score_pj', 'protestos_resumo', 'protestos', 'tjba_pje_primeiro_grau']);
    config()->set('advocacia.custo_proprio.tjba_pje_primeiro_grau', 0.4);
    $p = app(RelatorioPedidoService::class)->precificar($u, 'PJ', ['BA'], 'BA', 'completo');
    // 🔴 R$ 11,88, não R$ 12,16: o pior caso perdeu os R$ 0,28 do RESUMO em 2026-11-11, quando a
    // consulta COM datas passou a entrar direto e o resumo saiu da composição (a Sollos desativou
    // #39/#40 no nosso contrato). A de datas segue contada UMA vez — o que o orçamento conservador
    // tem de garantir é que ela não seja contada duas, agora que não vem mais por cascata.
    expect($p['chamadas_estimadas']['tjba_pje_primeiro_grau'])->toBe(20)
        ->and($p['chamadas_estimadas']['protestos'])->toBe(1)
        ->and($p['chamadas_estimadas'])->not->toHaveKey('protestos_resumo')
        ->and($p['custo_estimado'])->toBe(11.88)
        ->and($p['limites_estimativa'])->toContain('Retentativas');
});

it('job reutiliza identificação Quod, lotes sem débito e quatro etapas até o PDF', function () {
    Storage::fake('local');
    $u = completoOwner();
    $p = app(RelatorioPedidoService::class)->abrir($u, $u, completoDados('PF'));
    $rodar = function () use ($p) {
        app()->call([new GerarRelatorioJob($p->id), 'handle']);
        $p->refresh();
    };
    $fechar = function (string $etapa, array $dados) use ($p) {
        foreach ($p->lotesDa($etapa) as $id) {
            $l = ConsultaLote::findOrFail($id);
            expect((float) $l->creditos_cobrados)->toBe(0.0);
            $l->update(['status' => 'concluido', 'processado_em' => now()]);
            ConsultaResultado::updateOrCreate(['consulta_lote_id' => $id, 'participante_id' => $p->alvo_id], ['status' => 'sucesso', 'consultado_em' => now(), 'resultado_dados' => $dados]);
        }
    };
    $rodar();
    expect($p->composicao['identificacao'])->toContain('cadastro_quod');
    $fechar('identificacao', ['cadastro_quod' => ['status' => 'Positiva', 'nome' => 'ALVO TESTE', 'data_nascimento' => '01/01/1980']]);
    $rodar(); // abre confirmação na Receita
    $fechar('identificacao', ['cadastro_quod' => ['status' => 'Positiva', 'nome' => 'ALVO TESTE', 'data_nascimento' => '01/01/1980'], 'cadastro_pf' => ['nome' => 'ALVO TESTE', 'situacao_cadastral' => 'REGULAR']]);
    $rodar();
    expect($p->etapa)->toBe('principal')->and($p->dados_identificacao['nascimento_confirmado'])->toBeTrue();
    $rodar();
    expect($p->composicao['principal']['SP'])->toContain('credito_score_pf', 'renda_presumida');
    $fechar('principal', ['credito_score_pf' => ['status' => 'Negativa', 'score' => 371], 'renda_presumida' => ['status' => 'Negativa']]);
    $rodar();
    $rodar();
    $rodar();
    expect($p->status)->toBe('pronto')->and($p->rotuloTipo())->toBe('Completo')
        ->and(app(SaldoService::class)->getBalance($u->fresh()))->toBe(431.0);
    Storage::disk('local')->assertExists($p->arquivo_path);
});

it('sem score responde indisponível no orçamento e POST antes de buscar ficha ou cobrar', function () {
    completoComposicao(['cadastro_quod']);
    $u = completoOwner();
    $ficha = Mockery::mock(App\Services\Investigacao\FichaCadastralPublica::class);
    $ficha->shouldNotReceive('consultar');
    app()->instance(App\Services\Investigacao\FichaCadastralPublica::class, $ficha);
    $this->actingAs($u)->postJson('/app/relatorios/orcamento', completoDados())->assertUnprocessable()->assertJsonPath('success', false);
    $this->postJson('/app/relatorios', completoDados())->assertUnprocessable()->assertJsonPath('success', false);
    expect(RelatorioPedido::count())->toBe(0)->and(app(SaldoService::class)->getBalance($u->fresh()))->toBe(500.0);
});

it('saldo do trial e bônus isolados não liberam crédito', function () {
    $u = User::factory()->trialAtivo()->create(['is_admin' => true]);
    app(SaldoService::class)->add($u, 100, type: 'bonus');
    expect(fn () => app(RelatorioPedidoService::class)->precificar($u, 'PF', ['SP'], 'SP', 'completo'))
        ->toThrow(RuntimeException::class, App\Support\Consultas\ExigeDeposito::MOTIVO);
});

it('finalidade é obrigatória no serviço antes de cobrar', function () {
    $u = completoOwner();
    expect(fn () => app(RelatorioPedidoService::class)->abrir($u, $u, ['finalidade' => ''] + completoDados()))
        ->toThrow(RuntimeException::class, 'finalidade declarada');
    expect(RelatorioPedido::count())->toBe(0);
});

it('gate independente protege detalhes e download mesmo com Essencial aberto', function () {
    $u = completoOwner();
    $p = app(RelatorioPedidoService::class)->abrir($u, $u, completoDados());
    $u->update(['is_admin' => false]);
    config()->set('relatorios.liberado_para', 'todos');
    $this->actingAs($u)->getJson('/app/relatorios/'.$p->id)->assertForbidden();
    $this->get('/app/relatorios/'.$p->id.'/baixar')->assertForbidden();
    $this->postJson('/app/relatorios/'.$p->id.'/dados', ['nascimento' => '1980-01-01'])->assertForbidden();
});

it('depósito do ator não substitui depósito da conta responsável', function () {
    $owner = completoOwner(false);
    $ator = completoOwner(true);
    expect(fn () => app(RelatorioPedidoService::class)->abrir($owner, $ator, completoDados()))
        ->toThrow(RuntimeException::class, App\Support\Consultas\ExigeDeposito::MOTIVO);
    app(SaldoService::class)->add($owner, 1, type: 'purchase');
    $p = app(RelatorioPedidoService::class)->abrir($owner->fresh(), $ator, completoDados());
    expect($p->user_id)->toBe($owner->id)->and($p->ator_user_id)->toBe($ator->id);
});

it('destaca crédito negativo e nunca usa alerta verde para fonte ausente ou positiva', function () {
    foreach (['negativa', 'positiva', 'nao_respondeu', 'nao_consultada', 'indeterminada'] as $situacao) {
        $html = view('reports.relatorio._editorial-credito-status', ['situacaoCredito' => $situacao])->render();
        if ($situacao === 'negativa') {
            expect($html)->toContain('Sem negativações', 'Nenhum registro na base consultada.', '#e6f3ec');
        } else {
            expect($html)->not->toContain('Sem negativações', '#e6f3ec');
        }
    }
});

it('crédito distingue ausência de consulta, falha e resultado inconclusivo sem inventar datas ou ações', function () {
    foreach (['nao_consultada' => 'Crédito não consultado', 'nao_respondeu' => 'Crédito sem resposta', 'indeterminada' => 'Crédito inconclusivo'] as $situacao => $rotulo) {
        $html = view('reports.relatorio._editorial-credito-status', ['situacaoCredito' => $situacao])->render();
        expect($html)->toContain($rotulo)->not->toContain('Consulta:', 'Confira credor');
    }
    $html = view('reports.relatorio._editorial-credito-status', ['situacaoCredito' => 'positiva', 'temRegistrosCredito' => false])->render();
    expect($html)->toContain('sem detalhar os registros')->not->toContain('abaixo');
    $html = view('reports.relatorio._editorial-credito-status', ['situacaoCredito' => 'positiva', 'temRegistrosCredito' => true, 'dataConsultaCredito' => '12/10/2026'])->render();
    expect($html)->toContain('Confira credor, valor e data', 'Consulta: 12/10/2026');
});
