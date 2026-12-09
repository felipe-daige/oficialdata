<?php

use App\Models\Account;
use App\Models\FranquiaConsumoRegistro;
use App\Models\Participante;
use App\Models\User;
use App\Services\Consultas\Aplicabilidade\AplicabilidadeMatriz;
use App\Services\Consultas\Aplicabilidade\Modo;
use App\Services\Consultas\Cartorio\CotacaoRiDigital;
use App\Services\Consultas\ExecutarLoteAvulsoService;
use App\Services\Consultas\VolumeMensal;
use App\Services\SaldoService;
use App\Support\Consultas\EixoFranquia;
use App\Support\Consultas\MargemOnrResolver;
use Illuminate\Support\Facades\Bus;

/**
 * O lote cobra cada célula na faixa de volume da sua posição e grava a posição no ledger (Felipe,
 * 07/12/2026). Spec: docs/superpowers/specs/2026-12-07-faixas-volume-cartorio-design.md.
 */
uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    \Illuminate\Support\Facades\Http::preventStrayRequests();
    Bus::fake();
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'token-de-teste');
    config()->set('consultas.registradores.login', 'teste@exemplo.com');
    config()->set('consultas.registradores.senha', 'senha-de-teste');
    config()->set('consultas.registradores.certificado_caminho', '');
    config()->set('advocacia.fontes_publicas_liberadas', ['registradores_matricula']);
    $this->mock(CotacaoRiDigital::class, function ($mock) {
        $mock->shouldReceive('emolumento')->andReturn(23.36);
        $mock->shouldReceive('prazoTexto')->andReturn(null);
    });
});

function contaGratuitaVolume(int $atosNoMes = 0): User
{
    $user = User::factory()->create();
    Account::firstOrCreate(['owner_user_id' => $user->id], ['nome' => 'Conta '.$user->id]);
    $user = $user->fresh();
    app(SaldoService::class)->add($user, 500, 'manual_add', 'Crédito de teste');
    foreach (range(1, $atosNoMes) as $i) {
        if ($atosNoMes > 0) {
            app(VolumeMensal::class)->registrar($user, EixoFranquia::VOLUME_CARTORIO, 'registradores_matricula', "anterior:{$i}", null);
        }
    }
    app(VolumeMensal::class)->esquecer();

    return $user->fresh();
}

function matrizMatriculas(User $user, int $quantos, ?string $canal = null): \App\Services\Consultas\Aplicabilidade\Matriz
{
    static $seq = 0;
    $alvos = [];
    foreach (range(1, $quantos) as $i) {
        $seq++;
        $cnpj = str_pad((string) (19131243000197 + $seq * 100), 14, '0', STR_PAD_LEFT);
        $participante = Participante::create([
            'user_id' => $user->id, 'cliente_id' => donoTeste($user->id),
            'documento' => $cnpj, 'razao_social' => "ALVO {$i}",
        ]);
        $alvos[] = [
            'tipo' => 'participante', 'id' => $participante->id, 'tipo_pessoa' => 'PJ',
            'documento' => $cnpj, 'cnpj' => $cnpj, 'razao_social' => "ALVO {$i}", 'user_id' => $user->id,
            'uf' => 'SP', 'imovel_uf' => 'SP', 'imovel_municipio' => 'São Paulo', 'imovel_cartorio' => '1',
            'imovel_matricula' => (string) (12345 + $i),
        ] + ($canal !== null ? ['canal' => $canal] : []);
    }

    return app(AplicabilidadeMatriz::class)->montar(['registradores_matricula'], $alvos, Modo::EXECUCAO);
}

it('lote da API que atravessa a divisa cobra cada célula na sua faixa', function () {
    $user = contaGratuitaVolume(9);

    // A faixa de volume do cartório vale só na API desde 08/12/2026 (cota diária); a tela soma no
    // contador mas paga a Padrão.
    $r = app(ExecutarLoteAvulsoService::class)->executar($user, matrizMatriculas($user, 3, MargemOnrResolver::CANAL_API), ['tab_id' => 'v1', 'modo' => 'api']);

    $precos = [];
    Bus::assertBatched(function ($batch) use (&$precos) {
        foreach ($batch->jobs as $job) {
            $precos[] = $job->precosVenda['registradores_matricula'];
            expect($job->alvo['_posicao_volume']['registradores_matricula'] ?? null)->toBeInt();
        }

        return true;
    });
    sort($precos);

    // 10º ato na Padrão (29,90), 11º e 12º na Volume (14,90): R$ 15,00 de diferença por ato.
    expect(round($precos[2] - $precos[0], 2))->toBe(15.00)
        ->and($precos[0])->toBe($precos[1])
        ->and(FranquiaConsumoRegistro::where('consulta_lote_id', $r['lote']->id)->where('eixo', EixoFranquia::VOLUME_CARTORIO)->count())->toBe(3)
        ->and(app(VolumeMensal::class)->noMes($user, EixoFranquia::VOLUME_CARTORIO))->toBe(12);
});

it('estorno pelo fechamento libera a posição e o preço do job fica congelado', function () {
    $user = contaGratuitaVolume(10);
    $r = app(ExecutarLoteAvulsoService::class)->executar($user, matrizMatriculas($user, 1), ['tab_id' => 'v2']);
    $lote = $r['lote'];

    $job = null;
    Bus::assertBatched(function ($batch) use (&$job) {
        $job = $batch->jobs->first();

        return true;
    });
    $congelado = $job->precosVenda['registradores_matricula'];

    // A conta sobe para o Atacado antes do estorno; o job segue com a posição 11.
    foreach (range(1, 50) as $i) {
        app(VolumeMensal::class)->registrar($user, EixoFranquia::VOLUME_CARTORIO, 'registradores_matricula', "depois:{$i}", null);
    }
    expect($job->alvo['_posicao_volume']['registradores_matricula'])->toBe(11)
        ->and($job->precosVenda['registradores_matricula'])->toBe($congelado);

    // O mesmo estorno por fonte que o `FecharLoteService` usa marca a linha de volume.
    app(\App\Services\Consultas\FranquiaCota::class)->estornarFontes(
        FranquiaConsumoRegistro::query()->where('consulta_lote_id', $lote->id)->where('alvo_chave', $job->alvo['tipo'].':'.$job->alvo['id']),
        ['registradores_matricula'],
    );
    app(VolumeMensal::class)->esquecer();

    expect(app(VolumeMensal::class)->noMes($user, EixoFranquia::VOLUME_CARTORIO))->toBe(60);
});

it('a consulta comum da tela não soma em volume_api', function () {
    $user = contaGratuitaVolume();
    $r = app(ExecutarLoteAvulsoService::class)->executar($user, matrizMatriculas($user, 1), ['tab_id' => 'v3']);

    expect(FranquiaConsumoRegistro::where('consulta_lote_id', $r['lote']->id)->where('eixo', EixoFranquia::VOLUME_API)->count())->toBe(0)
        ->and(FranquiaConsumoRegistro::where('consulta_lote_id', $r['lote']->id)->where('eixo', EixoFranquia::VOLUME_CARTORIO)->count())->toBe(1);
});

it('API e tela somam no mesmo contador do cartório', function () {
    $user = contaGratuitaVolume();
    app(ExecutarLoteAvulsoService::class)->executar($user, matrizMatriculas($user, 1), ['tab_id' => 'v4']);
    app(ExecutarLoteAvulsoService::class)->executar($user, matrizMatriculas($user, 1, MargemOnrResolver::CANAL_API), ['tab_id' => 'v5']);
    app(VolumeMensal::class)->esquecer();

    expect(app(VolumeMensal::class)->noMes($user, EixoFranquia::VOLUME_CARTORIO))->toBe(2);
});
