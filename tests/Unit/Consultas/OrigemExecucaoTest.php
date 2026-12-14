<?php

use App\Models\User;
use App\Services\Consultas\CaminhoDiretoResolver;
use App\Services\Consultas\Contracts\Fonte;
use App\Services\Consultas\Contracts\FonteCertidaoDireta;
use App\Services\Consultas\FonteRegistry;
use App\Support\Consultas\OrigemExecucao;

// Este arquivo grava no banco (usuário, chamada de fonte, custo de provedor) e não tinha
// transação: a linha sobrevivia ao teste e aparecia nos testes seguintes da mesma rodada.
uses(Illuminate\Foundation\Testing\DatabaseTransactions::class);

/**
 * Base própria × integração direta × fornecedor externo — o canto inferior direito do card da
 * vitrine (e o selo do topo, quando é fornecedor externo). Ver `OrigemExecucao`.
 */
function fonteFalsa(string $provider, array $pessoas = ['PF', 'PJ'], bool $pronta = true, ?bool $protocolo = null): Fonte
{
    $fonte = $protocolo === null ? Mockery::mock(Fonte::class) : Mockery::mock(FonteCertidaoDireta::class);
    $fonte->shouldReceive('provider')->andReturn($provider);
    $fonte->shouldReceive('aceitaPessoa')->andReturn($pessoas);
    $fonte->shouldReceive('pronta')->andReturn($pronta);
    if ($protocolo !== null) {
        $fonte->shouldReceive('protocoloPronto')->andReturn($protocolo);
    }

    return $fonte;
}

/** Registry com só as fontes dadas, por chave. */
function registryCom(array $fontes): void
{
    $registry = Mockery::mock(FonteRegistry::class);
    $registry->shouldReceive('get')->andReturnUsing(fn (string $chave) => $fontes[$chave] ?? null);
    app()->instance(FonteRegistry::class, $registry);
}

it('classifica o provider pelo que há entre nós e a origem, não pelo custo', function () {
    expect(OrigemExecucao::tipoDoProvider('infosimples'))->toBe(OrigemExecucao::FORNECEDOR_EXTERNO)
        ->and(OrigemExecucao::tipoDoProvider('minhareceita'))->toBe(OrigemExecucao::FORNECEDOR_EXTERNO)
        ->and(OrigemExecucao::tipoDoProvider('pgfn_dados_abertos'))->toBe(OrigemExecucao::BASE_PROPRIA)
        // Fatura emolumento, mas o robô é nosso e o ONR é a origem oficial.
        ->and(OrigemExecucao::tipoDoProvider('rpa_onr'))->toBe(OrigemExecucao::INTEGRACAO_DIRETA)
        ->and(OrigemExecucao::tipoDoProvider('esaj'))->toBe(OrigemExecucao::INTEGRACAO_DIRETA);
});

it('todo provider pago está classificado de propósito', function () {
    // Provider pago novo cairia em "integração direta" por omissão — e é justamente o que o card
    // não pode dizer de um terceiro. Ou entra como externo, ou como exceção declarada.
    $semDono = array_diff(
        (array) config('api.provedores_pagos', []),
        OrigemExecucao::PROVIDERS_EXTERNOS,
        OrigemExecucao::PAGOS_DIRETOS,
    );

    expect(array_values($semDono))->toBe([]);
});

it('o caminho direto ativo vence a revenda registrada', function () {
    registryCom([
        'certidao_stj' => fonteFalsa('infosimples'),
        CaminhoDiretoResolver::CAMINHOS_DIRETOS['certidao_stj'] => fonteFalsa('stj_certidoes'),
    ]);

    $origem = OrigemExecucao::de('certidao_stj', orgao: 'Superior Tribunal de Justiça');

    expect($origem['tipo'])->toBe(OrigemExecucao::INTEGRACAO_DIRETA)
        ->and($origem['parcial'])->toBeFalse()
        ->and($origem['texto'])->toContain('Superior Tribunal de Justiça');
});

it('caminho direto desligado deixa a revenda no card', function () {
    registryCom([
        'cnd_federal' => fonteFalsa('infosimples'),
        CaminhoDiretoResolver::CAMINHOS_DIRETOS['cnd_federal'] => fonteFalsa('rfb_certidoes', pronta: false),
    ]);

    expect(OrigemExecucao::de('cnd_federal')['tipo'])->toBe(OrigemExecucao::FORNECEDOR_EXTERNO);
});

it('certidão direta que só CONFERE não tira a revenda do protocolo', function () {
    registryCom([
        'certidao_tjsp' => fonteFalsa('infosimples'),
        CaminhoDiretoResolver::CAMINHOS_DIRETOS['certidao_tjsp'] => fonteFalsa('eproc_certidoes', pronta: true, protocolo: false),
    ]);

    expect(OrigemExecucao::de('certidao_tjsp')['tipo'])->toBe(OrigemExecucao::FORNECEDOR_EXTERNO);
});

it('direta que não cobre todo documento é fornecedor externo em parte dos casos', function () {
    registryCom([
        'certidao_trf' => fonteFalsa('infosimples', ['PF', 'PJ']),
        CaminhoDiretoResolver::CAMINHOS_DIRETOS['certidao_trf'] => fonteFalsa('rpa_cjf', ['PJ']),
    ]);

    $origem = OrigemExecucao::de('certidao_trf');

    expect($origem['tipo'])->toBe(OrigemExecucao::FORNECEDOR_EXTERNO)
        ->and($origem['parcial'])->toBeTrue()
        ->and($origem['texto'])->toContain('em parte dos casos');
});

it('direta que depende da UF do alvo é fornecedor externo em parte dos casos', function () {
    registryCom([
        'cnd_estadual' => fonteFalsa('infosimples'),
        CaminhoDiretoResolver::CAMINHOS_DIRETOS['cnd_estadual'] => fonteFalsa('sefaz_mg_cdt'),
    ]);

    expect(OrigemExecucao::de('cnd_estadual')['parcial'])->toBeTrue();
});

it('chave sem fonte registrada não ganha origem', function () {
    registryCom([]);

    expect(OrigemExecucao::de('fonte_de_roadmap'))->toBeNull();
});

it('o card de fornecedor externo leva o selo no topo e o MESMO texto no rodapé', function () {
    // PGFN pela base própria dos dados abertos, como em produção; o phpunit força a revenda.
    config(['consultas.pgfn_devedores_provider' => 'pgfn_dados_abertos']);
    $html = $this->actingAs(User::factory()->create())->get('/app/consultas')->assertOk()->getContent();

    $card = function (string $chave) use ($html): string {
        foreach (preg_split('/<label class="fonte-opt /', $html) as $trecho) {
            if (str_contains($trecho, 'name="fontes[]" value="'.$chave.'"')) {
                return $trecho;
            }
        }
        throw new RuntimeException("card {$chave} fora da vitrine");
    };

    $externo = $card('cadastro');
    $texto = e(OrigemExecucao::de('cadastro')['texto']);
    expect($externo)->toContain('fonte-opt-fornecedor')
        ->and(substr_count($externo, 'data-tip="'.$texto.'"'))->toBe(2);

    $base = $card('pgfn_devedores');
    expect($base)->not->toContain('fonte-opt-fornecedor')
        ->and($base)->toContain('Base própria');
})->group('render');
