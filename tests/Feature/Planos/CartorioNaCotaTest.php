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
    config()->set('api.preco_consulta', 0.30);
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
    config()->set('api.preco_consulta', 0.30);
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
    'Essencial' => ['essencial', [5.0, 8.0, 10.0]],
    'Profissional' => ['profissional', [2.0, 4.0, 5.0]],
    'Escritório' => ['escritorio', [1.0, 2.0, 3.0]],
    'Comercial' => ['corporativo', [1.0, 2.0, 3.0]],
]);

it('conta com promessa de cartório ao custo fica sem taxa na cota', function () {
    $user = usuarioNoPlano('escritorio');
    $conta = Account::firstOrCreate(['owner_user_id' => $user->id], ['nome' => 'Conta '.$user->id]);
    config()->set('planos.onr.cota_sem_taxa_contas', [$conta->id]);

    expect(\App\Support\Consultas\PrecoOnr::taxaNaCota('registradores_matricula', $user->fresh()))->toBe(0.0);
});

it('ONR entra no eixo de consultas só com a escada e o cartório na cota', function () {
    foreach (['pesquisa_previa_bens', 'registradores_matricula', 'registradores_certidao'] as $chave) {
        expect(EixoFranquia::de($chave, ordinarias: true, cartorio: true))->toBe(EixoFranquia::CONSULTAS)
            ->and(EixoFranquia::unidades($chave, ordinarias: true))->toBe(1)
            ->and(EixoFranquia::de($chave, ordinarias: true))->toBeNull()
            ->and(EixoFranquia::de($chave))->toBeNull();
    }
});

it('cartório entra na cota em todo plano da escada', function (string $codigo, bool $esperado) {
    expect(EscadaPlanos::cartorioNaCota(EscadaPlanos::caps(usuarioNoPlano($codigo))))->toBe($esperado);
})->with([
    'Gratuito' => ['free', false],
    'Essencial' => ['essencial', true],
    'Profissional' => ['profissional', true],
    'Escritório' => ['escritorio', true],
    'Comercial' => ['corporativo', true],
]);

it('o degrau do cartório sai do tamanho da cota; marca explícita vale o topo', function () {
    expect(EscadaPlanos::degrauCartorio(['escada_ordinarias' => true, 'consultas_inclusas_mes' => 5]))->toBeNull()
        ->and(EscadaPlanos::degrauCartorio(['escada_ordinarias' => true, 'consultas_inclusas_mes' => 15]))->toBe('essencial')
        ->and(EscadaPlanos::degrauCartorio(['escada_ordinarias' => true, 'consultas_inclusas_mes' => 35]))->toBe('profissional')
        ->and(EscadaPlanos::degrauCartorio(['escada_ordinarias' => true, 'consultas_inclusas_mes' => 480]))->toBe('escritorio')
        ->and(EscadaPlanos::degrauCartorio(['escada_ordinarias' => false, 'consultas_inclusas_mes' => 480]))->toBeNull()
        ->and(EscadaPlanos::degrauCartorio(['escada_ordinarias' => true, 'consultas_inclusas_mes' => 480, 'cartorio_na_cota' => false]))->toBeNull()
        ->and(EscadaPlanos::degrauCartorio(['escada_ordinarias' => true, 'consultas_inclusas_mes' => 5, 'cartorio_na_cota' => true]))->toBe('escritorio')
        ->and(EscadaPlanos::cartorioNaCota(['escada_ordinarias' => true, 'consultas_inclusas_mes' => 5]))->toBeFalse()
        ->and(EscadaPlanos::cartorioNaCota(['escada_ordinarias' => true, 'consultas_inclusas_mes' => 15]))->toBeTrue();
});

it('lote da tela dentro da cota cobra emolumento + taxa do plano, reserva 1 e congela a taxa no job', function (string $codigo, float $taxa) {
    $user = contaCartorioNaCota($codigo);
    $saldoAntes = (float) app(SaldoService::class)->getBalance($user);
    $total = round(23.36 + $taxa, 2);

    $r = app(ExecutarLoteAvulsoService::class)->executar($user, matrizCartorioNaCota($user), ['tab_id' => 'c1']);

    expect($r['custo_total'])->toBe($total)
        ->and((float) app(SaldoService::class)->getBalance($user->fresh()))->toBe(round($saldoAntes - $total, 2))
        ->and(FranquiaConsumoRegistro::where('consulta_lote_id', $r['lote']->id)->where('fonte_chave', 'registradores_matricula')->sum('unidades'))->toBe(1);

    Bus::assertBatched(function ($batch) use ($total, $taxa) {
        $job = $batch->jobs->first();

        return $job->precosVenda['registradores_matricula'] === $total
            && ($job->alvo['_cota_onr'] ?? []) === ['registradores_matricula']
            && ($job->alvo['_cota_onr_taxa'] ?? []) === ['registradores_matricula' => $taxa];
    });
})->with([
    'Essencial' => ['essencial', 8.0],
    'Profissional' => ['profissional', 4.0],
    'Escritório' => ['escritorio', 2.0],
]);

it('Essencial com a cota esgotada paga a taxa da tela com o desconto do plano', function () {
    $user = contaCartorioNaCota('essencial', consultas: 0);

    $r = app(ExecutarLoteAvulsoService::class)->executar($user, matrizCartorioNaCota($user), ['tab_id' => 'c5']);

    // 23,36 de emolumento + 0,48 de execução + 25,50 (R$ 30 com 15% do Essencial).
    expect($r['custo_total'])->toBe(49.34)
        ->and(FranquiaConsumoRegistro::where('consulta_lote_id', $r['lote']->id)->count())->toBe(0);
    Bus::assertBatched(fn ($batch) => ! array_key_exists('_cota_onr', $batch->jobs->first()->alvo));
});

it('conta com promessa de custo paga só o emolumento dentro da cota', function () {
    $user = contaEscritorioCartorioNaCota(consultas: 5);
    config()->set('planos.onr.cota_sem_taxa_contas', [$user->ownedAccount()->first()->id]);

    $r = app(ExecutarLoteAvulsoService::class)->executar($user, matrizCartorioNaCota($user), ['tab_id' => 'c6']);

    expect($r['custo_total'])->toBe(23.36);
});

it('cota esgotada volta a cobrar a taxa e não reserva', function () {
    $user = contaEscritorioCartorioNaCota(consultas: 0);

    $r = app(ExecutarLoteAvulsoService::class)->executar($user, matrizCartorioNaCota($user), ['tab_id' => 'c2']);

    // Fora da cota, a taxa do Escritório: R$ 30 com 50% de desconto.
    expect($r['custo_total'])->toBe(38.84)
        ->and(FranquiaConsumoRegistro::where('consulta_lote_id', $r['lote']->id)->count())->toBe(0);
    Bus::assertBatched(fn ($batch) => ! array_key_exists('_cota_onr', $batch->jobs->first()->alvo));
});

it('pela API o cartório também gasta a cota com a taxa do plano, sem o piso do canal', function () {
    config()->set('api.preco_consulta', 0.30);
    $user = contaEscritorioCartorioNaCota(consultas: 5);

    $r = app(ExecutarLoteAvulsoService::class)->executar(
        $user,
        matrizCartorioNaCota($user, MargemOnrResolver::CANAL_API),
        ['tab_id' => 'c3', 'modo' => 'api'],
    );

    expect($r['custo_total'])->toBe(25.36)
        ->and(FranquiaConsumoRegistro::where('consulta_lote_id', $r['lote']->id)->sum('unidades'))->toBe(1);
});

it('aplicarFranquia com alvos dá ao orçamento o mesmo número do débito, e sem alvo não zera o cartório', function () {
    $user = contaEscritorioCartorioNaCota(consultas: 5);
    $precos = ['0' => ['precos' => ['registradores_matricula' => 53.84], 'total' => 53.84]];
    $servico = app(ExecutarLoteAvulsoService::class);

    $comAlvo = $servico->aplicarFranquia($user, $precos, alvos: ['0' => alvoImovelCartorioNaCota()]);
    $semAlvo = $servico->aplicarFranquia($user, $precos);

    expect($comAlvo['precos_por_alvo']['0']['total'])->toBe(25.36)
        ->and($comAlvo['cota_onr'])->toBe(['0' => ['registradores_matricula']])
        ->and($comAlvo['cota_onr_taxa'])->toBe(['0' => ['registradores_matricula' => 2.0]])
        ->and($semAlvo['precos_por_alvo']['0']['total'])->toBe(53.84)
        ->and($semAlvo['cobertas'])->toBe([]);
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
    // A cota encolhe para simular o fim do mês; o Escritório segue no degrau dele (marca explícita).
    return contaCartorioNaCota('escritorio', $consultas, ['cartorio_na_cota' => true]);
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

it('a página do plano mostra a taxa de cartório do próprio plano', function () {
    $this->actingAs(usuarioNoPlano('essencial'))
        ->get('/app/faixa-comercial')
        ->assertOk()
        // Fora da cota, R$ 30 com os 15% do Essencial; dentro dela, a taxa reduzida do degrau.
        ->assertSee('pesquisa prévia R$ 25,50', false)
        ->assertSee('inteiro teor R$ 34,00', false)
        ->assertSee('Dentro da cota: pesquisa prévia R$ 5,00, visualização R$ 8,00 e inteiro teor R$ 10,00', false)
        ->assertDontSee('não diminuem por uso ou plano', false);
});

it('a vitrine não promete taxa de cartório fixa em todo plano', function () {
    $this->get('/precos')
        ->assertOk()
        ->assertDontSee('Taxas fixas, independentemente do plano', false)
        ->assertDontSee('Do Escritório em diante', false)
        ->assertSee('taxa reduzida do plano', false);
});
