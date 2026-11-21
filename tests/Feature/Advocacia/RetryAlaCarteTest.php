<?php

// Preços atualizados em 21/11/2026: o usuário sem plano é Gratuito, e certidão no Gratuito custa R$ 4,90
// (`advocacia.preco_gratuito_por_categoria`); o retry cobra 50% = R$ 2,45 por fonte.

use App\Models\ConsultaKit;
use App\Models\ConsultaLote;
use App\Models\ConsultaPendencia;
use App\Models\ConsultaResultado;
use App\Models\Participante;
use App\Models\User;
use App\Services\Consultas\FecharRetryService;
use App\Services\Consultas\RetryConsultaService;
use App\Services\SaldoService;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

it('não oferece retry de protestos nacionais antes do primeiro depósito', function () {
    config()->set('advocacia.fontes_exigem_deposito', ['protestos']);
    [$lote, $participante, $user] = montarLoteAlaCarte(['protestos']);
    // Saldo de bônus sem depósito: a trava segue (sem saldo nenhum a fonte abre — Pix da 1ª consulta).
    $user->forceFill(['trial_used' => true, 'trial_expires_at' => now()->addDays(30), 'credits' => 10])->save();
    gravarFontesErroAvulso($lote->id, $participante->id, [
        'protestos' => ['origem' => 'integracao', 'status' => 'retry', 'codigo' => 615, 'tentativas' => 0],
    ]);
    $pendentes = app(RetryConsultaService::class)->pendentesRetry($lote);
    expect($pendentes['elegiveis'])->toBeEmpty()
        ->and($pendentes['inelegiveis'][0]['fonte'])->toBe('protestos')
        ->and($pendentes['total_preco_creditos'])->toBe(0.0);
});

/**
 * Reconsulta no lote À LA CARTE (fontes/kits) — o formato que substituiu os planos.
 *
 * Até 2026-08-11 o botão era desligado nesse lote: o preço saía de `plano->custo_creditos` e o
 * lote à la carte tem `plano_id` null, então a conta dava R$ 0,00. Agora a unidade de cobrança é
 * a FONTE com erro, pelo unitário efetivamente cobrado (com kit) × desconto de retry.
 */

/** Grava o mapa `_fontes_erro` direto num ConsultaResultado do participante. */
function gravarFontesErroAvulso(int $loteId, int $participanteId, array $erros): void
{
    $linha = ConsultaResultado::firstOrNew([
        'consulta_lote_id' => $loteId,
        'participante_id' => $participanteId,
    ]);
    $dados = $linha->resultado_dados ?? [];
    $dados['_fontes_erro'] = $erros;
    $linha->resultado_dados = $dados;
    $linha->status = $linha->status ?: 'erro';
    $linha->save();
}

/** @return array{0: ConsultaLote, 1: Participante, 2: User} */
function montarLoteAlaCarte(array $fontes = ['cnd_federal', 'crf_fgts', 'sintegra']): array
{
    $user = User::factory()->create();
    $participante = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id, 'documento' => '19131243000197', 'razao_social' => 'PART', 'uf' => 'SP',
    ]);
    $lote = ConsultaLote::create([
        'user_id' => $user->id,
        'plano_id' => null,
        'fontes_selecionadas' => $fontes,
        'status' => ConsultaLote::STATUS_FINALIZADO,
        'total_participantes' => 1,
        'creditos_cobrados' => 3,
        'tab_id' => 'tab-test',
    ]);

    return [$lote, $participante, $user];
}

it('lote à la carte deixa de precificar R$ 0,00: cobra por FONTE com erro, não pelo carrinho', function () {
    config()->set('consultas.retry.desconto_pct', 50);
    config()->set('advocacia.preco_fonte_default', 1.00);
    [$lote, $p] = montarLoteAlaCarte();

    // 2 das 3 fontes selecionadas falharam. A 3ª (sintegra) veio e não pode ser cobrada de novo.
    gravarFontesErroAvulso($lote->id, $p->id, [
        'cnd_federal' => ['origem' => 'integracao', 'status' => 'retry', 'codigo' => 615, 'tentativas' => 0],
        'crf_fgts' => ['origem' => 'integracao', 'status' => 'retry', 'codigo' => 600, 'tentativas' => 0],
    ]);

    $out = app(RetryConsultaService::class)->pendentesRetry($lote->fresh());

    expect($out['por_fonte'])->toBeTrue();
    expect($out['elegiveis'])->toHaveCount(2);
    // R$ 1,00 por fonte × 50% = R$ 0,50 cada → R$ 1,00 no CNPJ (não os R$ 3,00 do carrinho).
    expect(collect($out['elegiveis'])->pluck('preco_creditos')->all())->toBe([2.45, 2.45]);
    expect($out['alvos'])->toHaveCount(1);
    expect($out['alvos'][0]['preco_creditos'])->toBe(4.9);
    expect($out['total_preco_creditos'])->toBe(4.9);
    expect($out['desconto_pct_efetivo'])->toBe(50);
});

it('reconsultar 1 fonte custa 1 fonte — o preço acompanha quantas falharam', function () {
    config()->set('consultas.retry.desconto_pct', 50);
    config()->set('advocacia.preco_fonte_default', 1.00);
    [$lote, $p] = montarLoteAlaCarte();

    gravarFontesErroAvulso($lote->id, $p->id, [
        'cnd_federal' => ['origem' => 'integracao', 'status' => 'retry', 'codigo' => 615, 'tentativas' => 0],
    ]);

    expect(app(RetryConsultaService::class)->pendentesRetry($lote->fresh())['total_preco_creditos'])->toBe(2.45);
});

it('kit nao desconta fonte elegivel ao preco fixo do plano: retry cobra 50% do unitario do plano', function () {
    config()->set('consultas.retry.desconto_pct', 50);
    config()->set('advocacia.preco_fonte_default', 1.00);
    // `kitPara` só casa um kit contra fontes SELECIONÁVEIS (`Fonte::pronta()`), e o container de
    // teste neutraliza o gate do InfoSimples — sem ligá-lo aqui, nenhum kit casa e o teste
    // passaria a medir o preço de tabela em vez do preço com desconto.
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'tok-teste');
    [$lote, $p] = montarLoteAlaCarte(['cnd_federal', 'crf_fgts']);

    // Kit global cobrindo a seleção EXATA do lote — mas cnd_federal/crf_fgts são elegíveis ao
    // preço fixo por plano (2026-08-22): o 40% off do kit NÃO se aplica a elas (kit reflete a
    // soma do que o comprador já paga avulso, não desconta por cima). O kit CASA (aparece
    // informativamente), mas o unitário cobrado segue sendo o do plano (Free = R$ 1,00 cheio).
    ConsultaKit::create([
        'user_id' => null, 'nome' => 'Kit Teste', 'slug' => 'kit-teste',
        'fontes' => ['cnd_federal', 'crf_fgts'], 'desconto_percentual' => 40,
        'publico' => 'todos', 'ativo' => true, 'ordem' => 1,
    ]);

    gravarFontesErroAvulso($lote->id, $p->id, [
        'cnd_federal' => ['origem' => 'integracao', 'status' => 'retry', 'codigo' => 615, 'tentativas' => 0],
    ]);

    // R$ 1,00 (unitário do plano, kit não desconta) × 50% de retry = R$ 0,50.
    expect(app(RetryConsultaService::class)->pendentesRetry($lote->fresh())['total_preco_creditos'])->toBe(2.45);
});

it('fonte PENDURADA não é elegível nem entra no preço (o valor dela já está retido)', function () {
    config()->set('consultas.retry.desconto_pct', 50);
    config()->set('advocacia.preco_fonte_default', 1.00);
    [$lote, $p, $user] = montarLoteAlaCarte();

    gravarFontesErroAvulso($lote->id, $p->id, [
        'cnd_federal' => ['origem' => 'integracao', 'status' => 'retry', 'codigo' => 615, 'tentativas' => 0],
        'crf_fgts' => ['origem' => 'integracao', 'status' => 'retry', 'codigo' => 615, 'tentativas' => 0],
    ]);
    ConsultaPendencia::create([
        'user_id' => $user->id, 'tipo' => ConsultaPendencia::TIPO_CONSULTA_CNPJ,
        'referencia_id' => $lote->id, 'fonte' => 'crf_fgts',
        'alvo_tipo' => 'participante', 'alvo_id' => $p->id, 'alvo_documento' => $p->documento,
        'status' => ConsultaPendencia::STATUS_AGUARDANDO, 'tentativas' => 1,
        'proximo_reteste_em' => now()->addHour(), 'valor_retido' => 1.00,
    ]);

    $out = app(RetryConsultaService::class)->pendentesRetry($lote->fresh());

    expect(collect($out['elegiveis'])->pluck('fonte')->all())->toBe(['cnd_federal']);
    expect(collect($out['inelegiveis'])->firstWhere('fonte', 'crf_fgts')['motivo'])->toBe('pendurada');
    expect($out['total_preco_creditos'])->toBe(2.45); // só a cnd_federal
});

it('pendência já encerrada volta a ser reconsultável (o valor não está mais retido)', function () {
    config()->set('consultas.retry.desconto_pct', 50);
    config()->set('advocacia.preco_fonte_default', 1.00);
    [$lote, $p, $user] = montarLoteAlaCarte();

    gravarFontesErroAvulso($lote->id, $p->id, [
        'crf_fgts' => ['origem' => 'integracao', 'status' => 'retry', 'codigo' => 615, 'tentativas' => 0],
    ]);
    ConsultaPendencia::create([
        'user_id' => $user->id, 'tipo' => ConsultaPendencia::TIPO_CONSULTA_CNPJ,
        'referencia_id' => $lote->id, 'fonte' => 'crf_fgts',
        'alvo_tipo' => 'participante', 'alvo_id' => $p->id,
        'status' => ConsultaPendencia::STATUS_ESTORNADA, 'tentativas' => 3,
        'valor_retido' => 1.00, 'encerrada_em' => now(),
    ]);

    $out = app(RetryConsultaService::class)->pendentesRetry($lote->fresh());

    expect(collect($out['elegiveis'])->pluck('fonte')->all())->toBe(['crf_fgts']);
});

it('executar debita a soma das fontes e grava o envelope de cobrança POR FONTE', function () {
    Bus::fake();
    config()->set('consultas.retry.desconto_pct', 50);
    config()->set('advocacia.preco_fonte_default', 1.00);
    [$lote, $p, $user] = montarLoteAlaCarte();
    app(SaldoService::class)->add($user, 100);

    gravarFontesErroAvulso($lote->id, $p->id, [
        'cnd_federal' => ['origem' => 'integracao', 'status' => 'retry', 'codigo' => 615, 'tentativas' => 0],
        'crf_fgts' => ['origem' => 'integracao', 'status' => 'retry', 'codigo' => 600, 'tentativas' => 0],
    ]);
    $saldoAntes = app(SaldoService::class)->getBalance($user);

    app(RetryConsultaService::class)->executar($lote->fresh());

    expect(app(SaldoService::class)->getBalance($user->fresh()))->toBe($saldoAntes - 4.9);
    $envelope = Cache::get("consulta_retry_charge:{$lote->id}:participante:{$p->id}");
    expect($envelope['fontes'])->toHaveCount(2)
        ->and($envelope['fontes']['cnd_federal'])->toBe(2.45)
        ->and($envelope['fontes']['crf_fgts'])->toBe(2.45);
    Bus::assertBatched(fn ($batch) => $batch->name === "consulta-retry-{$lote->id}");
});

it('settlement estorna SÓ a fonte que re-falhou — a que voltou fica paga', function () {
    config()->set('consultas.retry.desconto_pct', 50);
    [$lote, $p, $user] = montarLoteAlaCarte();
    app(SaldoService::class)->add($user, 100);

    // Depois da reconsulta: cnd_federal voltou (fora de _fontes_erro), crf_fgts re-falhou.
    gravarFontesErroAvulso($lote->id, $p->id, [
        'crf_fgts' => ['origem' => 'integracao', 'status' => 'retry', 'codigo' => 615, 'tentativas' => 1],
    ]);
    Cache::put(
        "consulta_retry_charge:{$lote->id}:participante:{$p->id}",
        ['fontes' => ['cnd_federal' => 0.5, 'crf_fgts' => 0.5]],
        86400
    );
    $saldoAntes = app(SaldoService::class)->getBalance($user);

    app(FecharRetryService::class)->fechar($lote->id, [
        ['alvo_tipo' => 'participante', 'alvo_id' => $p->id, 'fonte' => 'cnd_federal'],
        ['alvo_tipo' => 'participante', 'alvo_id' => $p->id, 'fonte' => 'crf_fgts'],
    ]);

    // Estorna R$ 0,50 (crf_fgts). No tudo-ou-nata antigo, a cnd_federal bem-sucedida blindava
    // a cobrança inteira e o usuário pagava pela fonte que não entregou.
    expect(app(SaldoService::class)->getBalance($user->fresh()))->toBe($saldoAntes + 0.5);
});

it('settlement por fonte NÃO estorna re-falha erro_participante (a fonte oficial respondeu e é faturada)', function () {
    [$lote, $p, $user] = montarLoteAlaCarte();
    app(SaldoService::class)->add($user, 100);

    gravarFontesErroAvulso($lote->id, $p->id, [
        'crf_fgts' => ['origem' => 'integracao', 'status' => 'erro_participante', 'codigo' => 620, 'tentativas' => 1],
        'cnd_federal' => ['origem' => 'integracao', 'status' => 'retry', 'codigo' => 615, 'tentativas' => 1],
    ]);
    Cache::put(
        "consulta_retry_charge:{$lote->id}:participante:{$p->id}",
        ['fontes' => ['cnd_federal' => 0.5, 'crf_fgts' => 0.5]],
        86400
    );
    $saldoAntes = app(SaldoService::class)->getBalance($user);

    app(FecharRetryService::class)->fechar($lote->id, [
        ['alvo_tipo' => 'participante', 'alvo_id' => $p->id, 'fonte' => 'cnd_federal'],
        ['alvo_tipo' => 'participante', 'alvo_id' => $p->id, 'fonte' => 'crf_fgts'],
    ]);

    expect(app(SaldoService::class)->getBalance($user->fresh()))->toBe($saldoAntes + 0.5);
});

it('GET retry/pendentes de lote à la carte lista os elegíveis (antes voltava sempre vazio)', function () {
    config()->set('consultas.retry.desconto_pct', 50);
    config()->set('advocacia.preco_fonte_default', 1.00);
    [$lote, $p, $user] = montarLoteAlaCarte();

    gravarFontesErroAvulso($lote->id, $p->id, [
        'cnd_federal' => ['origem' => 'integracao', 'status' => 'retry', 'codigo' => 615, 'tentativas' => 0],
    ]);

    $this->actingAs($user)
        ->getJson(route('app.consulta.lote.retry.pendentes', ['id' => $lote->id]))
        ->assertOk()
        ->assertJsonPath('por_fonte', true)
        ->assertJsonPath('total_preco_creditos', 2.45)
        ->assertJsonPath('elegiveis.0.fonte', 'cnd_federal');
});

it('GET retry/pendentes?html=1 devolve o corpo e o rodapé do modal renderizados', function () {
    config()->set('consultas.retry.desconto_pct', 50);
    config()->set('advocacia.preco_fonte_default', 1.00);
    [$lote, $p, $user] = montarLoteAlaCarte();
    app(SaldoService::class)->add($user, 10);

    gravarFontesErroAvulso($lote->id, $p->id, [
        'cnd_federal' => ['origem' => 'integracao', 'status' => 'retry', 'codigo' => 615, 'tentativas' => 0],
    ]);

    $res = $this->actingAs($user)
        ->getJson(route('app.consulta.lote.retry.pendentes', ['id' => $lote->id, 'html' => 1]))
        ->assertOk();

    expect($res->json('corpo'))->toContain('form-retry-'.$lote->id)->toContain('Vai reconsultar')
        ->and($res->json('rodape'))->toContain('Confirmar reconsulta')->toContain(\App\Support\Dinheiro::brl(2.45))->toContain(\App\Support\Dinheiro::brl(7.55));
});

it('POST retry de lote à la carte cobra e despacha (não é mais 422)', function () {
    Bus::fake();
    config()->set('consultas.retry.desconto_pct', 50);
    config()->set('advocacia.preco_fonte_default', 1.00);
    [$lote, $p, $user] = montarLoteAlaCarte();
    app(SaldoService::class)->add($user, 100);

    gravarFontesErroAvulso($lote->id, $p->id, [
        'cnd_federal' => ['origem' => 'integracao', 'status' => 'retry', 'codigo' => 615, 'tentativas' => 0],
    ]);

    $this->actingAs($user)
        ->postJson(route('app.consulta.lote.retry', ['id' => $lote->id]))
        ->assertOk()
        ->assertJsonPath('valor_cobrado_reais', 2.45);

    // Só a fonte com erro é reconsultada — não o carrinho inteiro.
    $erros = ConsultaResultado::where('consulta_lote_id', $lote->id)->first()->resultado_dados['_fontes_erro'];
    expect($erros['cnd_federal']['tentativas'])->toBe(1);
});

// ---------------------------------------------------------------------------
// Correções do code review de 2026-08-11 — todas cobram ou devolvem dinheiro.
// ---------------------------------------------------------------------------

it('fonte com origem fora do ar (pausada/breaker) não é oferecida — cobraria sem chamar', function () {
    config()->set('consultas.retry.desconto_pct', 50);
    config()->set('advocacia.preco_fonte_default', 1.00);
    [$lote, $p] = montarLoteAlaCarte();
    // `FonteRegistry::get()` segue devolvendo a fonte pausada (o follow-up de 2 etapas precisa
    // dela), mas `fontesDe()` a exclui da execução: o job pularia e a cobrança ficaria de pé.
    config()->set('consultas.fontes_pausadas', ['crf_fgts']);

    gravarFontesErroAvulso($lote->id, $p->id, [
        'cnd_federal' => ['origem' => 'integracao', 'status' => 'retry', 'codigo' => 615, 'tentativas' => 0],
        'crf_fgts' => ['origem' => 'integracao', 'status' => 'retry', 'codigo' => 615, 'tentativas' => 0],
    ]);

    $out = app(RetryConsultaService::class)->pendentesRetry($lote->fresh());

    expect(collect($out['elegiveis'])->pluck('fonte')->all())->toBe(['cnd_federal']);
    expect($out['total_preco_creditos'])->toBe(2.45);
});

it('fonte que exige entrada extra ausente no contexto não é oferecida (cairia em nao_aplicavel)', function () {
    config()->set('consultas.retry.desconto_pct', 50);
    config()->set('advocacia.preco_fonte_default', 1.00);
    [$lote, $p] = montarLoteAlaCarte(['cnd_federal', 'ibama_autuacoes']);

    // A reconsulta reusa o alvo gravado — não abre formulário. Sem `ano` no contexto a fonte
    // seria cobrada e pulada sem uma única chamada ao provedor.
    gravarFontesErroAvulso($lote->id, $p->id, [
        'cnd_federal' => ['origem' => 'integracao', 'status' => 'retry', 'codigo' => 615, 'tentativas' => 0],
        'ibama_autuacoes' => ['origem' => 'integracao', 'status' => 'retry', 'codigo' => 615, 'tentativas' => 0],
    ]);

    $out = app(RetryConsultaService::class)->pendentesRetry($lote->fresh());

    expect(collect($out['elegiveis'])->pluck('fonte')->all())->toBe(['cnd_federal']);
    expect(collect($out['inelegiveis'])->firstWhere('fonte', 'ibama_autuacoes')['motivo'])->toBe('sem_entrada');
});

it('a mesma fonte é oferecida quando o contexto do alvo tem a entrada exigida', function () {
    config()->set('consultas.retry.desconto_pct', 50);
    config()->set('advocacia.preco_fonte_default', 1.00);
    [$lote, $p] = montarLoteAlaCarte(['ibama_autuacoes']);

    $linha = ConsultaResultado::firstOrNew(['consulta_lote_id' => $lote->id, 'participante_id' => $p->id]);
    $linha->resultado_dados = [
        '_alvo_contexto' => ['documento' => $p->documento, 'tipo_pessoa' => 'PJ', 'ano' => '2025'],
        '_fontes_erro' => ['ibama_autuacoes' => ['origem' => 'integracao', 'status' => 'retry', 'codigo' => 615, 'tentativas' => 0]],
    ];
    $linha->status = 'erro';
    $linha->save();

    $out = app(RetryConsultaService::class)->pendentesRetry($lote->fresh());

    expect(collect($out['elegiveis'])->pluck('fonte')->all())->toBe(['ibama_autuacoes']);
});

it('montarJob leva precosVenda no lote à la carte (pendura retém o preço PAGO, não o custo interno)', function () {
    config()->set('advocacia.preco_fonte_default', 1.00);
    [$lote, $p] = montarLoteAlaCarte(['cnd_federal']);

    $job = app(RetryConsultaService::class)->montarJob($lote->fresh(), 'participante', $p->id, ['cnd_federal']);

    expect($job->precosVenda)->toBe(['cnd_federal' => 4.9]);
});

it('settlement NÃO estorna fonte que a própria reconsulta pendurou (o valor já está retido lá)', function () {
    [$lote, $p, $user] = montarLoteAlaCarte();
    app(SaldoService::class)->add($user, 100);

    // crf_fgts re-falhou E foi pendurada pelo job: a pendência retém o valor e vai retestar.
    gravarFontesErroAvulso($lote->id, $p->id, [
        'crf_fgts' => ['origem' => 'integracao', 'status' => 'retry', 'codigo' => 615, 'tentativas' => 1],
    ]);
    ConsultaPendencia::create([
        'user_id' => $user->id, 'tipo' => ConsultaPendencia::TIPO_CONSULTA_CNPJ,
        'referencia_id' => $lote->id, 'fonte' => 'crf_fgts',
        'alvo_tipo' => 'participante', 'alvo_id' => $p->id,
        'status' => ConsultaPendencia::STATUS_AGUARDANDO, 'tentativas' => 1,
        'proximo_reteste_em' => now()->addHour(), 'valor_retido' => 0.5,
    ]);
    Cache::put("consulta_retry_charge:{$lote->id}:participante:{$p->id}", ['fontes' => ['crf_fgts' => 0.5]], 86400);
    $saldoAntes = app(SaldoService::class)->getBalance($user);

    app(FecharRetryService::class)->fechar($lote->id, [
        ['alvo_tipo' => 'participante', 'alvo_id' => $p->id, 'fonte' => 'crf_fgts'],
    ]);

    // Sem esta regra saía crédito dobrado: estorno aqui + estorno da pendência ao fim da escada.
    expect(app(SaldoService::class)->getBalance($user->fresh()))->toBe($saldoAntes);
});

it('fonte NAO IDEMPOTENTE nunca é oferecida — repetir paga outro emolumento no cartório', function () {
    config()->set('consultas.retry.desconto_pct', 50);
    config()->set('advocacia.preco_fonte_default', 1.00);
    [$lote, $p] = montarLoteAlaCarte(['cnd_federal', 'registradores_matricula']);

    // 605 = timeout. Volta `billable: false`, então PARECE reteste seguro — e é justamente o caso
    // perigoso: diz que a resposta não chegou, não que o cartório deixou de protocolar.
    gravarFontesErroAvulso($lote->id, $p->id, [
        'cnd_federal' => ['origem' => 'integracao', 'status' => 'retry', 'codigo' => 615, 'tentativas' => 0],
        'registradores_matricula' => ['origem' => 'integracao', 'status' => 'retry', 'codigo' => 605, 'tentativas' => 0],
    ]);

    $out = app(RetryConsultaService::class)->pendentesRetry($lote->fresh());

    expect(collect($out['elegiveis'])->pluck('fonte')->all())->toBe(['cnd_federal']);
    expect($out['total_preco_creditos'])->toBe(2.45); // não cobra a que não pode repetir

    $barrada = collect($out['inelegiveis'])->firstWhere('fonte', 'registradores_matricula');
    expect($barrada['motivo'])->toBe('nao_idempotente');
    // O texto vem da fonte e precisa falar do dinheiro; sem ele o cliente refaz por fora.
    expect($barrada['motivo_detalhe'] ?? '')->not->toBe('');
});

/**
 * 🔴 Regressão do lote 571 (2026-09-04): reconsulta de graça quando o caminho DIRETO roda.
 *
 * O lote vende `cnd_federal`; quando o `CaminhoDiretoResolver` troca a instância, o job grava o erro
 * sob `cnd_federal_direta`. `precosVendaDoAlvo` precifica sobre `fontes_selecionadas` — a chave
 * vendida — e o card lia o preço pela chave do erro: `?? 0.0`, R$ 0,00 na tela. Não sangra caixa de
 * provedor (o robô é nosso), mas anuncia ao cliente um preço que não é o do produto e cada clique
 * gasta minutos de RPA contra a Receita.
 */
it('reconsulta pelo caminho DIRETO custa o preço da fonte vendida, não R$ 0,00', function () {
    config()->set('consultas.retry.desconto_pct', 50);
    config()->set('advocacia.preco_fonte_default', 1.00);
    [$lote, $p] = montarLoteAlaCarte(['cnd_federal']);

    // A chave do ERRO é a que ROdou (robô), não a que foi vendida (provedor).
    gravarFontesErroAvulso($lote->id, $p->id, [
        'cnd_federal_direta' => ['origem' => 'integracao', 'status' => 'retry', 'codigo' => 0, 'tentativas' => 0],
    ]);

    $out = app(RetryConsultaService::class)->pendentesRetry($lote->fresh());

    expect($out['elegiveis'])->toHaveCount(1)
        ->and($out['elegiveis'][0]['fonte'])->toBe('cnd_federal_direta')
        ->and($out['elegiveis'][0]['preco_cheio_creditos'])->toBe(4.9)
        ->and($out['elegiveis'][0]['preco_creditos'])->toBe(2.45)
        ->and($out['total_preco_creditos'])->toBe(2.45);
});
