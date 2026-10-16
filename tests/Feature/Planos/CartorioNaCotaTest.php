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
use Illuminate\Support\Facades\Bus;

/*
 * Cartório ONR dentro da cota (Felipe, 2026-10-15): enquanto o plano tem consultas sobrando, a
 * pesquisa prévia, a visualização e o inteiro teor saem SÓ pelo emolumento — sem taxa de serviço e
 * sem custo de execução — e gastam 1 consulta da cota. Acabou a cota, volta a taxa. Vale na tela e
 * na API (a API não usa cota para as demais fontes, F7).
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

it('com a marca de cota, o preço ONR é só o emolumento, na tela e na API', function (?string $canal) {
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

it('ONR entra no eixo de consultas da escada e fica fora sem ela', function () {
    foreach (['pesquisa_previa_bens', 'registradores_matricula', 'registradores_certidao'] as $chave) {
        expect(EixoFranquia::de($chave, ordinarias: true))->toBe(EixoFranquia::CONSULTAS)
            ->and(EixoFranquia::unidades($chave, ordinarias: true))->toBe(1)
            ->and(EixoFranquia::de($chave))->toBeNull();
    }
});

it('lote da tela dentro da cota cobra só o emolumento, reserva 1 e leva a marca ao job', function () {
    $user = contaEscritorioCartorioNaCota(consultas: 5);
    $saldoAntes = (float) app(SaldoService::class)->getBalance($user);

    $r = app(ExecutarLoteAvulsoService::class)->executar($user, matrizCartorioNaCota($user), ['tab_id' => 'c1']);

    expect($r['custo_total'])->toBe(23.36)
        ->and((float) app(SaldoService::class)->getBalance($user->fresh()))->toBe(round($saldoAntes - 23.36, 2))
        ->and(FranquiaConsumoRegistro::where('consulta_lote_id', $r['lote']->id)->where('fonte_chave', 'registradores_matricula')->sum('unidades'))->toBe(1);

    Bus::assertBatched(function ($batch) {
        $job = $batch->jobs->first();

        return $job->precosVenda['registradores_matricula'] === 23.36
            && ($job->alvo['_cota_onr'] ?? []) === ['registradores_matricula'];
    });
});

it('cota esgotada volta a cobrar a taxa e não reserva', function () {
    $user = contaEscritorioCartorioNaCota(consultas: 0);

    $r = app(ExecutarLoteAvulsoService::class)->executar($user, matrizCartorioNaCota($user), ['tab_id' => 'c2']);

    expect($r['custo_total'])->toBe(53.84)
        ->and(FranquiaConsumoRegistro::where('consulta_lote_id', $r['lote']->id)->count())->toBe(0);
    Bus::assertBatched(fn ($batch) => ! array_key_exists('_cota_onr', $batch->jobs->first()->alvo));
});

it('pela API o cartório também gasta a cota e sai só pelo emolumento, sem o piso do canal', function () {
    config()->set('api.preco_consulta', 0.30);
    $user = contaEscritorioCartorioNaCota(consultas: 5);

    $r = app(ExecutarLoteAvulsoService::class)->executar(
        $user,
        matrizCartorioNaCota($user, MargemOnrResolver::CANAL_API),
        ['tab_id' => 'c3', 'modo' => 'api'],
    );

    expect($r['custo_total'])->toBe(23.36)
        ->and(FranquiaConsumoRegistro::where('consulta_lote_id', $r['lote']->id)->sum('unidades'))->toBe(1);
});

it('aplicarFranquia com alvos dá ao orçamento o mesmo número do débito, e sem alvo não zera o cartório', function () {
    $user = contaEscritorioCartorioNaCota(consultas: 5);
    $precos = ['0' => ['precos' => ['registradores_matricula' => 53.84], 'total' => 53.84]];
    $servico = app(ExecutarLoteAvulsoService::class);

    $comAlvo = $servico->aplicarFranquia($user, $precos, alvos: ['0' => alvoImovelCartorioNaCota()]);
    $semAlvo = $servico->aplicarFranquia($user, $precos);

    expect($comAlvo['precos_por_alvo']['0']['total'])->toBe(23.36)
        ->and($comAlvo['cota_onr'])->toBe(['0' => ['registradores_matricula']])
        ->and($semAlvo['precos_por_alvo']['0']['total'])->toBe(53.84)
        ->and($semAlvo['cobertas'])->toBe([]);
});

it('a marca de cota vinda de fora é descartada: sem cota, cobra a taxa', function () {
    $user = contaEscritorioCartorioNaCota(consultas: 0);
    $matriz = app(AplicabilidadeMatriz::class)->montar(['registradores_matricula'], [
        ['tipo' => 'participante', 'id' => 1, 'tipo_pessoa' => 'PJ', '_cota_onr' => ['registradores_matricula']] + alvoImovelCartorioNaCota(),
    ], Modo::EXECUCAO);

    expect($matriz->alvosComFonte()[0])->not->toHaveKey('_cota_onr');
});

function alvoImovelCartorioNaCota(): array
{
    return ['uf' => 'SP', 'imovel_uf' => 'SP', 'imovel_municipio' => 'São Paulo', 'imovel_cartorio' => '1', 'imovel_matricula' => '12345'];
}

function contaEscritorioCartorioNaCota(int $consultas): User
{
    $user = usuarioNoPlano('escritorio');
    $plano = $user->subscription->plan;
    $plano->update(['capabilities' => array_merge((array) $plano->capabilities, ['consultas_inclusas_mes' => $consultas])]);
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
