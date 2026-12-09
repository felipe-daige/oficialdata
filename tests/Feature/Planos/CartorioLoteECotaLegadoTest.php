<?php

use App\Models\Account;
use App\Models\FranquiaConsumoRegistro;
use App\Models\Participante;
use App\Models\User;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\Aplicabilidade\AplicabilidadeMatriz;
use App\Services\Consultas\Aplicabilidade\Modo;
use App\Services\Consultas\Cartorio\CotacaoRiDigital;
use App\Services\Consultas\ExecutarLoteAvulsoService;
use App\Services\SaldoService;
use App\Support\Consultas\EixoFranquia;
use App\Support\Consultas\MargemOnrResolver;
use App\Support\Planos\EscadaPlanos;
use Illuminate\Support\Facades\Bus;

/*
 * Cartório ONR dentro da cota (Felipe, 2026-10-15): enquanto o plano tem consultas sobrando, a
 * pesquisa prévia, a visualização e o inteiro teor saem SÓ pelo emolumento — sem taxa de serviço e
 * sem custo de execução — e gastam 1 consulta da cota. Acabou a cota, volta a taxa. Vale na tela e
 * na API (a API não usa cota para as demais fontes, F7).
 *
 * Desde 2026-10-27 (Felipe) a cota do cartório tem taxa reduzida por degrau da escada — Essencial
 * 5/8/10, Profissional 2/4/5, Escritório para cima 1/2/3 —, congelada no alvo do job
 * (`_cota_onr_taxa`) junto da marca. Fora da cota, a taxa da tela com o desconto do plano.
 *
 * Cota diária (08/12/2026): Escritório e Comercial ganharam atos de cartório POR DIA sem taxa
 * (`CotaDiariaCartorioTest`), e o Comercial um degrau próprio (1,90/1,90/2,90). Aqui o Escritório
 * entra SEM a cota de cartório (`contaEscritorioCartorioNaCota`), para medir o caso extraordinário.
 */

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    \Illuminate\Support\Facades\Http::preventStrayRequests();
    Bus::fake();
    // Matrícula pronta para o lote: credencial de senha, InfoSimples ligada e fonte liberada.
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'token-de-teste');
    config()->set('consultas.registradores.login', 'teste@exemplo.com');
    config()->set('consultas.registradores.senha', 'senha-de-teste');
    config()->set('consultas.registradores.certificado_caminho', '');
    config()->set('advocacia.fontes_publicas_liberadas', ['registradores_matricula']);
    $this->mock(CotacaoRiDigital::class, function ($mock) {
        $mock->shouldReceive('emolumento')->andReturnUsing(fn ($uf, $municipio, $cartorio, $servico) => $servico === CotacaoRiDigital::SERVICO_CERTIDAO ? 57.57 : 23.36);
        $mock->shouldReceive('prazoTexto')->andReturn(null);
    });
});

it('marca de cota sem taxa congelada (pedido anterior) cobra só o emolumento, na tela e na API', function (?string $canal) {
    // Na API também: a chamada paga a operação uma vez, e aqui quem pagou foi a cota — o piso de
    // R$ 0,30 do canal (2026-10-16) NÃO entra.
    config()->set('api.piso_taxa_cartorio', 0.30);
    $user = usuarioNoPlano('escritorio');
    $catalogo = app(CatalogoFontesAvulsas::class);
    $alvo = alvoImovelCartorioNaCota() + ($canal ? ['canal' => $canal] : []);

    foreach (['pesquisa_previa_bens' => 7.62, 'registradores_matricula' => 23.36, 'registradores_certidao' => 57.57] as $chave => $emolumento) {
        expect($catalogo->precoDe($chave, $alvo + ['_cota_onr' => [$chave]], $user->id))->toBe($emolumento)
            // A marca de UMA fonte não barateia a outra.
            ->and($catalogo->precoDe($chave, $alvo + ['_cota_onr' => ['outra_fonte']], $user->id))->toBeGreaterThan($emolumento);
    }
})->with([null, MargemOnrResolver::CANAL_API]);

it('com a marca e a taxa congelada, cobra emolumento + a taxa da cota, sem execução', function (?string $canal) {
    config()->set('api.piso_taxa_cartorio', 0.30);
    $user = usuarioNoPlano('profissional');
    $catalogo = app(CatalogoFontesAvulsas::class);
    $alvo = alvoImovelCartorioNaCota() + ($canal ? ['canal' => $canal] : []);

    foreach (['pesquisa_previa_bens' => [7.62, 2.0], 'registradores_matricula' => [23.36, 4.0], 'registradores_certidao' => [57.57, 5.0]] as $chave => [$emolumento, $taxa]) {
        $marca = ['_cota_onr' => [$chave], '_cota_onr_taxa' => [$chave => $taxa]];
        expect($catalogo->precoDe($chave, $alvo + $marca, $user->id))->toBe(round($emolumento + $taxa, 2));
    }
})->with([null, MargemOnrResolver::CANAL_API]);

it('taxa do cartório dentro da cota, por plano', function (string $codigo, ?array $esperado) {
    $user = usuarioNoPlano($codigo);
    $taxas = $esperado === null ? null : array_combine(\App\Support\Consultas\PrecoOnr::FONTES, $esperado);

    foreach (\App\Support\Consultas\PrecoOnr::FONTES as $fonte) {
        expect(\App\Support\Consultas\PrecoOnr::taxaNaCota($fonte, $user))->toBe($taxas[$fonte] ?? null);
    }
})->with([
    'Gratuito' => ['free', null],
    'Essencial' => ['essencial', [6.0, 8.0, 10.0]],
    'Profissional' => ['profissional', [4.0, 5.0, 7.0]],
    // Com cota diária de cartório o ato da cota sai sem taxa (08/12/2026).
    'Escritório' => ['escritorio', [0.0, 0.0, 0.0]],
    'Comercial' => ['corporativo', [0.0, 0.0, 0.0]],
]);

it('conta com promessa de cartório ao custo fica sem taxa na cota', function () {
    $user = usuarioNoPlano('escritorio');
    $conta = Account::firstOrCreate(['owner_user_id' => $user->id], ['nome' => 'Conta '.$user->id]);
    config()->set('planos.onr.cota_sem_taxa_contas', [$conta->id]);

    expect(\App\Support\Consultas\PrecoOnr::taxaNaCota('registradores_matricula', $user->fresh()))->toBe(0.0);
});

it('ONR não entra em eixo de cota nenhum, com `$cartorio` verdadeiro ou falso', function () {
    foreach (['pesquisa_previa_bens', 'registradores_matricula', 'registradores_certidao'] as $chave) {
        // 🔴 Nem com `cartorio: true`: a exceção de 15/10/2026 morreu em 31/10, e `cartorioNaCota()`
        // devolve `false` — nenhum chamador real passa `true` aqui.
        expect(EixoFranquia::de($chave, ordinarias: true, cartorio: false))->toBeNull()
            ->and(EixoFranquia::de($chave, ordinarias: true))->toBeNull()
            ->and(EixoFranquia::de($chave))->toBeNull();
    }
});

it('cartório não entra na cota nos planos sem cota diária de cartório', function (string $codigo) {
    expect(EscadaPlanos::cartorioNaCota(EscadaPlanos::caps(usuarioNoPlano($codigo))))->toBeFalse();
})->with(['free', 'essencial', 'profissional']);

/** O degrau sobrevive à saída da cota — ele é quem dá a TAXA. Só deixou de decidir consumo. */
it('o degrau do cartório sai do tamanho da cota, agora só para a taxa', function () {
    expect(EscadaPlanos::degrauCartorio(['escada_ordinarias' => true, 'consultas_inclusas_mes' => 5]))->toBeNull()
        ->and(EscadaPlanos::degrauCartorio(['escada_ordinarias' => true, 'consultas_inclusas_mes' => 15]))->toBe('essencial')
        ->and(EscadaPlanos::degrauCartorio(['escada_ordinarias' => true, 'consultas_inclusas_mes' => 35]))->toBe('profissional')
        // 480 por mês passa da cota mensal do Comercial (320): degrau próprio dele desde 08/12/2026.
        ->and(EscadaPlanos::degrauCartorio(['escada_ordinarias' => true, 'consultas_inclusas_mes' => 480]))->toBe('corporativo')
        ->and(EscadaPlanos::degrauCartorio(['escada_ordinarias' => false, 'consultas_inclusas_mes' => 480]))->toBeNull()
        // A marca explícita dá o maior degrau da escada: o do Comercial desde 08/12/2026.
        ->and(EscadaPlanos::degrauCartorio(['escada_ordinarias' => true, 'consultas_inclusas_mes' => 5, 'cartorio_na_cota' => true]))->toBe('corporativo')
        // Ter degrau não põe mais o cartório na cota.
        ->and(EscadaPlanos::cartorioNaCota(['escada_ordinarias' => true, 'consultas_inclusas_mes' => 15]))->toBeFalse();
});

it('o lote da tela cobra emolumento + taxa do degrau, e NÃO reserva cota', function (string $codigo, float $taxa) {
    $user = contaCartorioNaCota($codigo);
    $saldoAntes = (float) app(SaldoService::class)->getBalance($user);
    $total = round(23.36 + $taxa, 2);

    $r = app(ExecutarLoteAvulsoService::class)->executar($user, matrizCartorioNaCota($user), ['tab_id' => 'c1']);

    expect($r['custo_total'])->toBe($total)
        ->and((float) app(SaldoService::class)->getBalance($user->fresh()))->toBe(round($saldoAntes - $total, 2))
        // 🔴 Zero: é a prova de que o cartório virou extraordinário.
        ->and(FranquiaConsumoRegistro::where('consulta_lote_id', $r['lote']->id)->whereNotIn('eixo', [EixoFranquia::VOLUME_CARTORIO, EixoFranquia::VOLUME_API])->count())->toBe(0);

    Bus::assertBatched(function ($batch) use ($total) {
        $job = $batch->jobs->first();

        // Sem marca de cota no alvo do job: não há cota para congelar, e o estorno devolve o
        // valor cheio em reais.
        return $job->precosVenda['registradores_matricula'] === $total
            && ! array_key_exists('_cota_onr', $job->alvo);
    });
})->with([
    'Essencial' => ['essencial', 8.0],
    'Profissional' => ['profissional', 5.0],
    // O Escritório tem cota diária de cartório desde 08/12/2026: ver `CotaDiariaCartorioTest`.
]);

// ⚠️ Daqui para baixo, "dentro da cota" é vocabulário HISTÓRICO: desde 31/10/2026 o cartório é
// extraordinário e nenhum destes lotes reserva franquia. O que se mede é que o preço é o mesmo
// (emolumento + taxa do degrau) e que a cota fica intacta.

it('Essencial com a cota esgotada paga a mesma taxa do degrau', function () {
    $user = contaCartorioNaCota('essencial', consultas: 0);

    $r = app(ExecutarLoteAvulsoService::class)->executar($user, matrizCartorioNaCota($user), ['tab_id' => 'c5']);

    // 23,36 de emolumento + R$ 8 do degrau do Essencial, com ou sem consultas sobrando (08/12/2026;
    // antes era a taxa da tela com 15%, R$ 49,26).
    expect($r['custo_total'])->toBe(31.36)
        ->and(FranquiaConsumoRegistro::where('consulta_lote_id', $r['lote']->id)->whereNotIn('eixo', [EixoFranquia::VOLUME_CARTORIO, EixoFranquia::VOLUME_API])->count())->toBe(0);
    Bus::assertBatched(fn ($batch) => ! array_key_exists('_cota_onr', $batch->jobs->first()->alvo));
});

it('conta com promessa de custo paga só o emolumento, agora por `taxas_por_conta`', function () {
    $user = contaEscritorioCartorioNaCota(consultas: 5);
    // A promessa saiu de `cota_sem_taxa_contas` (que dependia da cota) para a lista de exceções
    // por conta, que vale em qualquer canal e sem cota.
    config()->set('planos.onr.taxas_por_conta', [
        $user->ownedAccount()->first()->id => array_fill_keys(\App\Support\Consultas\PrecoOnr::FONTES, 0.0),
    ]);

    $r = app(ExecutarLoteAvulsoService::class)->executar($user, matrizCartorioNaCota($user), ['tab_id' => 'c6']);

    expect($r['custo_total'])->toBe(23.36);
});

it('a cota do plano fica intacta: o preço do cartório não depende dela', function () {
    // Cota cheia e cota zerada dão o MESMO total, e nenhuma das duas reserva franquia — é a prova
    // de que o cartório saiu da cota. Antes de 31/10 davam 25,36 (com cota) e 38,84 (sem).
    $cheia = app(ExecutarLoteAvulsoService::class)->executar(
        $u1 = contaEscritorioCartorioNaCota(consultas: 5), matrizCartorioNaCota($u1), ['tab_id' => 'c2a']);
    $zerada = app(ExecutarLoteAvulsoService::class)->executar(
        $u2 = contaEscritorioCartorioNaCota(consultas: 0), matrizCartorioNaCota($u2), ['tab_id' => 'c2b']);

    expect($cheia['custo_total'])->toBe(27.26)
        ->and($zerada['custo_total'])->toBe(27.26)
        ->and(FranquiaConsumoRegistro::where('consulta_lote_id', $cheia['lote']->id)->whereNotIn('eixo', [EixoFranquia::VOLUME_CARTORIO, EixoFranquia::VOLUME_API])->count())->toBe(0)
        ->and(FranquiaConsumoRegistro::where('consulta_lote_id', $zerada['lote']->id)->whereNotIn('eixo', [EixoFranquia::VOLUME_CARTORIO, EixoFranquia::VOLUME_API])->count())->toBe(0);
});

it('pela API o assinante paga a taxa do degrau, não a tabela do avulso', function () {
    config()->set('api.piso_taxa_cartorio', 0.30);
    $user = contaEscritorioCartorioNaCota(consultas: 5);

    $r = app(ExecutarLoteAvulsoService::class)->executar(
        $user,
        matrizCartorioNaCota($user, MargemOnrResolver::CANAL_API),
        ['tab_id' => 'c3', 'modo' => 'api'],
    );

    // 23,36 de emolumento + R$ 3,90 do Escritório. A tabela do avulso (R$ 15) não se aplica a quem
    // assina, e o piso de R$ 0,30 do canal já está coberto pela taxa.
    expect($r['custo_total'])->toBe(27.26)
        ->and(FranquiaConsumoRegistro::where('consulta_lote_id', $r['lote']->id)->whereNotIn('eixo', [EixoFranquia::VOLUME_CARTORIO, EixoFranquia::VOLUME_API])->count())->toBe(0);
});

it('aplicarFranquia cobre a ordinária e deixa o cartório fora, no mesmo lote', function () {
    $user = contaEscritorioCartorioNaCota(consultas: 5);
    // 🔴 O CONTROLE. Sem uma ordinária ao lado, "cartório não foi coberto" passaria também se a
    // franquia inteira estivesse morta, e o teste não distinguiria um caso do outro.
    // `tjsp_esaj_primeiro_grau` é da cota diária; localização (Skynet) saiu dela em 08/12/2026.
    $precos = ['0' => [
        'precos' => ['registradores_matricula' => 27.26, 'tjsp_esaj_primeiro_grau' => 0.50],
        'total' => 27.76,
    ]];
    $servico = app(ExecutarLoteAvulsoService::class);

    $comAlvo = $servico->aplicarFranquia($user, $precos, alvos: ['0' => alvoImovelCartorioNaCota()]);
    $semAlvo = $servico->aplicarFranquia($user, $precos);

    expect(array_column($comAlvo['cobertas'], 'fonte'))->toBe(['tjsp_esaj_primeiro_grau'])
        ->and($comAlvo['cota_onr'])->toBe([])
        ->and($comAlvo['precos_por_alvo']['0']['precos']['tjsp_esaj_primeiro_grau'])->toBe(0.0)
        // O orçamento e o débito leem o MESMO método: divergir aqui é anunciar um preço e
        // faturar outro.
        ->and($comAlvo['precos_por_alvo']['0']['precos']['registradores_matricula'])->toBe(27.26)
        ->and($semAlvo['precos_por_alvo']['0']['precos']['registradores_matricula'])->toBe(27.26);
});

it('a marca de cota vinda de fora é descartada: sem cota, cobra a taxa', function () {
    $user = contaEscritorioCartorioNaCota(consultas: 0);
    $matriz = app(AplicabilidadeMatriz::class)->montar(['registradores_matricula'], [
        ['tipo' => 'participante', 'id' => 1, 'tipo_pessoa' => 'PJ', '_cota_onr' => ['registradores_matricula'], '_cota_onr_taxa' => ['registradores_matricula' => 0.0]] + alvoImovelCartorioNaCota(),
    ], Modo::EXECUCAO);

    expect($matriz->alvosComFonte()[0])->not->toHaveKey('_cota_onr')->not->toHaveKey('_cota_onr_taxa');
});

function alvoImovelCartorioNaCota(): array
{
    return ['uf' => 'SP', 'imovel_uf' => 'SP', 'imovel_municipio' => 'São Paulo', 'imovel_cartorio' => '1', 'imovel_matricula' => '12345'];
}

function contaEscritorioCartorioNaCota(int $consultas): User
{
    // A cota mensal encolhe para simular o fim do mês; o degrau sai da cota DIÁRIA (75) e segue o do
    // Escritório. Sem a cota diária de cartório, o ato é extraordinário como no desenho de 31/10/2026.
    return contaCartorioNaCota('escritorio', $consultas, ['cartorio_inclusos_dia' => 0]);
}

/** Conta no plano, com saldo; `$consultas` encolhe a cota (o degrau sai do tamanho dela). */
function contaCartorioNaCota(string $codigo, ?int $consultas = null, array $extras = []): User
{
    $user = usuarioNoPlano($codigo);
    if ($consultas !== null || $extras !== []) {
        $plano = $user->subscription->plan;
        $plano->update(['capabilities' => array_merge((array) $plano->capabilities, $consultas === null ? [] : ['consultas_inclusas_mes' => $consultas], $extras)]);
    }
    Account::firstOrCreate(['owner_user_id' => $user->id], ['nome' => 'Conta '.$user->id]);
    app(SaldoService::class)->add($user->fresh(), 200, 'manual_add', 'Crédito de teste');

    return $user->fresh();
}

function matrizCartorioNaCota(User $user, ?string $canal = null): \App\Services\Consultas\Aplicabilidade\Matriz
{
    $participante = Participante::create([
        'user_id' => $user->id,
        'cliente_id' => donoTeste($user->id),
        'documento' => '19131243000197',
        'razao_social' => 'ALVO CARTORIO',
    ]);
    $alvo = [
        'tipo' => 'participante', 'id' => $participante->id, 'tipo_pessoa' => 'PJ',
        'documento' => '19131243000197', 'cnpj' => '19131243000197', 'razao_social' => 'ALVO CARTORIO',
        'user_id' => $user->id,
    ] + alvoImovelCartorioNaCota() + ($canal !== null ? ['canal' => $canal] : []);

    return app(AplicabilidadeMatriz::class)->montar(['registradores_matricula'], [$alvo], Modo::EXECUCAO);
}

it('a página do plano mostra a taxa do próprio plano e diz que não gasta cota', function () {
    $this->actingAs(usuarioNoPlano('essencial'))
        ->get('/app/faixa-comercial')
        ->assertOk()
        // A taxa do degrau do Essencial, que agora vale sempre — não mais "fora da cota R$ 25,50".
        ->assertSee('pesquisa prévia R$ 6,00', false)
        ->assertSee('inteiro teor R$ 10,00', false)
        ->assertSee('não consomem a cota', false)
        ->assertDontSee('Dentro da cota', false)
        ->assertDontSee('não diminuem por uso ou plano', false);
});

it('a vitrine diz que a taxa varia por plano e que o cartório não gasta a cota de consultas', function () {
    $this->get('/precos')
        ->assertOk()
        ->assertDontSee('Taxas fixas, independentemente do plano', false)
        ->assertDontSee('Do Escritório em diante', false)
        // O espírito do caso original: a vitrine não pode prometer taxa igual para todo plano.
        ->assertSee('a taxa do plano', false)
        ->assertSee('não gastam a cota de consultas', false)
        ->assertSee('Escritório e Comercial têm atos por dia sem taxa', false)
        ->assertDontSee('taxa reduzida do plano', false);
});
