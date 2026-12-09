<?php

use App\Models\FranquiaConsumoRegistro;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Api\GeradorOpenApi;
use App\Services\Api\TokenApiService;
use App\Services\Consultas\FranquiaCota;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    Queue::fake();
    config([
        'rpa.ativo' => true, 'rpa.token' => 'teste-sem-credencial-real',
        'consultas.car_imovel_provider' => 'sicar_wfs',
        'consultas.car_demonstrativo_provider' => 'sicar_demonstrativo',
        'advocacia.fontes_publicas_liberadas' => array_unique([
            ...config('advocacia.fontes_publicas_liberadas', []), 'car_imovel', 'car_demonstrativo',
        ]),
        'advocacia.custo_maximo.car_imovel' => 0,
        'advocacia.custo_maximo.car_demonstrativo' => 0,
        // 2026-11-08: o CAR saiu de `api.precos_por_fonte` — é caminho nosso (SICAR), então vale a
        // faixa própria. Estes casos exercitam a faixa como piso do canal, e por isso ela é a
        // variável de cenário aqui (0,30 / 0,0), não o valor de produção.
        'api.faixa_propria' => 0.30,
        'api.faixa_propria_avulsa' => 0.30,
        'api.precos_por_fonte.car_imovel' => null,
        'api.precos_por_fonte.car_demonstrativo' => null,
    ]);
});

function contaJustificativa(string $plano = 'profissional'): array
{
    (new \Database\Seeders\SubscriptionPlanSeeder)->run();
    if ($plano === 'personalizado') {
        (new \Database\Seeders\PlanoPersonalizadoSeeder)->run();
    }
    $dono = User::factory()->create();
    assinarPlanoTeste($dono, $plano);
    $conta = app(AccountService::class)->ensureForOwner($dono)->account;
    liberarApiTeste($dono);
    $token = app(TokenApiService::class)->emitir($conta->fresh(), $dono, 'Orçamento', ['consultas:todas']);

    return [$dono, $token['texto'], $conta];
}

function cotarCarJustificativa($teste, string $token, string $slug = 'car-imovel')
{
    return $teste->withHeader('Authorization', 'Bearer '.$token)
        ->postJson('/v1/orcamento/'.$slug, [
            'cpf_cnpj' => '19131243000197', 'car' => 'MG-3103405-4266D811310B4471B6F18330051D1255',
        ])->assertOk()->assertJsonPath('data.0.disponivel', true);
}

function ajustarCotaJustificativa(User $dono, int $limite, array $extras = []): void
{
    $plano = $dono->fresh()->subscription->plan;
    // Cota diária (08/12/2026): o limite que vale é o do dia; zero nos dois é "plano sem cota".
    $plano->update(['capabilities' => array_replace((array) $plano->capabilities, [
        'consultas_inclusas_dia' => $limite,
        'consultas_inclusas_mes' => $limite,
    ], $extras)]);
}

it('explica as duas consultas CAR na cota sem cobrar, reservar ou consultar origem', function (string $slug) {
    [$dono, $token] = contaJustificativa();
    $antes = app(FranquiaCota::class)->restante($dono, 'consultas');

    $resposta = cotarCarJustificativa($this, $token, $slug)
        ->assertJsonPath('data.0.preco.total', 0.0)
        ->assertJsonPath('data.0.preco.motivo', 'coberto_pela_cota')
        ->assertJsonPath('data.0.preco.piso_minimo_aplicado', false)
        ->assertJsonPath('data.0.cota.status', 'disponivel')
        ->assertJsonPath('data.0.cota.unidades_previstas', 1)
        ->assertJsonPath('data.0.cota.restante', $antes)
        ->assertJsonPath('data.0.cota.reservada', false)
        ->assertJsonPath('header.price', 0.0)
        ->assertJsonPath('header.billable', false);

    expect($resposta->json('data.0.preco.justificativa'))->toContain('1 unidade', 'não reserva cota');
    $this->assertDatabaseCount('franquia_consumos', 0);
    $this->assertDatabaseCount('credit_transactions', 0);
    $this->assertDatabaseCount('consulta_lotes', 0);
    Http::assertNothingSent();
    Queue::assertNothingPushed();
})->with(['car-imovel', 'car-demonstrativo']);

it('distingue cota esgotada de plano sem cota', function (bool $temCota, string $status) {
    [$dono, $token, $conta] = contaJustificativa();
    ajustarCotaJustificativa($dono, $temCota ? 1 : 0);
    if ($temCota) {
        FranquiaConsumoRegistro::create([
            'account_id' => $conta->id, 'eixo' => 'consultas', 'unidades' => 1,
            'fonte_chave' => 'car_imovel', 'alvo_chave' => 'anterior', 'created_at' => now(),
        ]);
    }

    cotarCarJustificativa($this, $token)
        ->assertJsonPath('data.0.preco.total', (float) config('api.faixa_propria'))
        ->assertJsonPath('data.0.preco.motivo', 'cobranca_avulsa')
        ->assertJsonPath('data.0.cota.status', $status)
        ->assertJsonPath('data.0.cota.unidades_previstas', 0);
})->with([[true, 'esgotada'], [false, 'plano_sem_cota']]);

it('explica fonte fora da cota mesmo quando o plano tem unidades', function () {
    [, $token] = contaJustificativa();
    config(['planos.ordinarias' => array_diff(config('planos.ordinarias'), ['car_imovel'])]);

    cotarCarJustificativa($this, $token)
        ->assertJsonPath('data.0.preco.total', (float) config('api.faixa_propria'))
        ->assertJsonPath('data.0.cota.status', 'fonte_fora_da_cota')
        ->assertJsonPath('data.0.cota.restante', null)
        ->assertJsonPath('data.0.cota.unidades_previstas', 0);
});

it('plano gratuito não significa consulta gratuita', function () {
    [, $token] = contaJustificativa('free');
    cotarCarJustificativa($this, $token)
        ->assertJsonPath('data.0.preco.total', (float) config('api.faixa_propria'))
        ->assertJsonPath('data.0.preco.motivo', 'cobranca_avulsa')
        ->assertJsonPath('data.0.cota.status', 'plano_sem_cota');
});

it('identifica a cota do trial manual sem chamar de gratuidade permanente', function () {
    [$dono, $token] = contaJustificativa('free');
    $dono->forceFill([
        'trial_used' => true, 'trial_source' => 'trial_empresarial_admin', 'trial_started_at' => now()->subDay(),
        'trial_expires_at' => now()->addDays(6),
    ])->save();

    $resposta = cotarCarJustificativa($this, $token)
        ->assertJsonPath('data.0.preco.motivo', 'coberto_pela_cota')
        ->assertJsonPath('data.0.cota.origem', 'trial');
    expect($resposta->json('data.0.preco.justificativa'))->toContain('período de avaliação');
});

it('acordo personalizado vigente preserva a origem da cota durante trial', function () {
    [$dono, $token] = contaJustificativa('personalizado');
    $dono->subscription->update(['acordo_personalizado' => [
        'modo_consultas' => 'normal', 'cotas' => ['consultas_inclusas_mes' => 2],
    ]]);
    $dono->forceFill([
        'trial_used' => true, 'trial_source' => 'trial_empresarial_admin',
        'trial_started_at' => now()->subDay(), 'trial_expires_at' => now()->addDays(6),
    ])->save();
    cotarCarJustificativa($this, $token)
        ->assertJsonPath('data.0.preco.motivo', 'coberto_pela_cota')
        ->assertJsonPath('data.0.cota.origem', 'plano')
        ->assertJsonPath('data.0.cota.limite', 2);
});

it('trial vencido não publica cota de avaliação nem gratuidade', function () {
    [$dono, $token] = contaJustificativa('free');
    $dono->forceFill([
        'trial_used' => true, 'trial_source' => 'trial_empresarial_admin',
        'trial_started_at' => now()->subDays(8), 'trial_expires_at' => now()->subDay(),
    ])->save();
    cotarCarJustificativa($this, $token)
        ->assertJsonPath('data.0.preco.total', (float) config('api.faixa_propria'))
        ->assertJsonPath('data.0.cota.origem', 'plano')
        ->assertJsonPath('data.0.cota.status', 'plano_sem_cota');
});

it('informa o motivo efetivo do acordo e o piso que continua cobrado', function (string $modo, ?float $valor, float $piso, float $total, string $motivo, bool $aplicouPiso) {
    [$dono, $token] = contaJustificativa('personalizado');
    $dono->subscription->update(['acordo_personalizado' => [
        'modo_consultas' => 'normal',
        'fontes' => ['car_imovel' => ['modo' => $modo, 'valor' => $valor]],
        'cotas' => ['consultas_inclusas_mes' => 0],
    ]]);
    config(['api.faixa_propria' => $piso, 'api.faixa_propria_avulsa' => $piso]);

    $resposta = cotarCarJustificativa($this, $token)
        ->assertJsonPath('data.0.preco.total', $total)
        ->assertJsonPath('data.0.preco.motivo', $motivo)
        ->assertJsonPath('data.0.preco.piso_minimo_aplicado', $aplicouPiso);
    if ($aplicouPiso) {
        expect($resposta->json('data.0.preco.justificativa'))->toContain('piso mínimo da API permanece cobrado');
    }
})->with([
    ['fixo', 1.25, 0.30, 1.25, 'preco_negociado', false],
    ['fixo', 0.10, 0.30, 0.30, 'preco_negociado', true],
    ['cortesia', null, 0.30, 0.30, 'cortesia', true],
    ['cortesia', null, 0.0, 0.0, 'cortesia', false],
    ['custo', null, 0.30, 0.30, 'preco_ao_custo', true],
]);

it('a cota prevalece sobre o acordo quando efetivamente aplicada', function () {
    [$dono, $token] = contaJustificativa('personalizado');
    $dono->subscription->update(['acordo_personalizado' => [
        'modo_consultas' => 'normal', 'cotas' => ['consultas_inclusas_mes' => 2],
        'fontes' => ['car_imovel' => ['modo' => 'fixo', 'valor' => 1.25]],
    ]]);
    cotarCarJustificativa($this, $token)
        ->assertJsonPath('data.0.preco.total', 0.0)
        ->assertJsonPath('data.0.preco.motivo', 'coberto_pela_cota')
        ->assertJsonPath('data.0.cota.unidades_previstas', 1);
});

/**
 * Cartório EXTRAORDINÁRIO (31/10/2026): o Escritório paga a taxa do degrau dele — R$ 2,90 na
 * pesquisa prévia — e o pedido não consome cota. O emolumento de MS (R$ 16,90) continua repasse
 * puro ao lado dela. Antes media 18,90 com cota e 26,90 sem, trocando o motivo.
 */
it('explica a taxa do plano no cartório, sem consumir cota', function () {
    // Profissional: o Escritório tem atos de cartório por dia sem taxa desde 08/12/2026 (abaixo).
    [, $token] = contaJustificativa('profissional');
    $this->withHeader('Authorization', 'Bearer '.$token)
        ->postJson('/v1/orcamento/pesquisa-previa-bens', ['cpf_cnpj' => '19131243000197', 'uf' => 'MS'])
        ->assertOk()
        ->assertJsonPath('data.0.preco.total', 20.90)
        ->assertJsonPath('data.0.preco.motivo', 'taxa_do_plano')
        // 🔴 Zero: cartório não gasta cota.
        ->assertJsonPath('data.0.cota.unidades_previstas', 0);
    Http::assertNothingSent();
});

/** Cota diária (08/12/2026): o Escritório tem 3 atos de cartório por dia sem taxa, num eixo próprio. */
it('explica o cartório da cota diária do Escritório: só o emolumento, eixo cartorio', function () {
    [, $token] = contaJustificativa('escritorio');
    $this->withHeader('Authorization', 'Bearer '.$token)
        ->postJson('/v1/orcamento/pesquisa-previa-bens', ['cpf_cnpj' => '19131243000197', 'uf' => 'MS'])
        ->assertOk()
        ->assertJsonPath('data.0.preco.total', 16.90)
        ->assertJsonPath('data.0.preco.motivo', 'somente_emolumentos')
        ->assertJsonPath('data.0.cota.eixo', 'cartorio')
        ->assertJsonPath('data.0.cota.limite', 3)
        ->assertJsonPath('data.0.cota.unidades_previstas', 1)
        ->assertJsonPath('data.0.cota.reservada', false);
    Http::assertNothingSent();
});

it('sem plano, o cartório paga a tabela do canal', function () {
    // `contaJustificativa()` assina o Profissional por padrão, e ele TEM degrau — por isso o
    // Gratuito vem escrito aqui: é o único jeito de medir a tabela do canal.
    [, $token] = contaJustificativa('free');
    $this->withHeader('Authorization', 'Bearer '.$token)
        ->postJson('/v1/orcamento/pesquisa-previa-bens', ['cpf_cnpj' => '19131243000197', 'uf' => 'MS'])
        ->assertOk()
        // R$ 16,90 de emolumento + R$ 29,90 da tela: o Gratuito paga na API o mesmo da tela (25/11/2026),
        // que desde 07/12/2026 é a faixa Padrão do volume do mês.
        ->assertJsonPath('data.0.preco.total', 46.80)
        ->assertJsonPath('data.0.preco.motivo', 'faixa_volume');
    Http::assertNothingSent();
});

it('indisponibilidade mantém preço e justificativa nulos com motivo próprio', function (?string $uf) {
    [, $token] = contaJustificativa();
    $this->withHeader('Authorization', 'Bearer '.$token)
        ->postJson('/v1/orcamento/pesquisa-previa-bens', ['cpf_cnpj' => '19131243000197', 'uf' => $uf])
        ->assertOk()->assertJsonPath('data.0.disponivel', false)
        ->assertJsonPath('data.0.preco.total', null)
        ->assertJsonPath('data.0.preco.motivo', null)
        ->assertJsonPath('data.0.preco.justificativa', null)
        ->assertJsonPath('data.0.cota', null)
        ->assertJsonPath('data.0.motivo_codigo', $uf === null ? 'falta_dado' : 'sem_preco');
})->with([null, 'MA']);

it('peso maior que o restante informa insuficiente sem consumir a última unidade', function () {
    [$dono, $token] = contaJustificativa();
    ajustarCotaJustificativa($dono, 1, ['escada_ordinarias' => false]);
    config(['advocacia.custo_proprio.car_imovel' => 0.20]);
    $situacao = app(FranquiaCota::class)->situacao($dono->fresh(), 'car_imovel');
    expect($situacao['status'])->toBe('insuficiente')
        ->and($situacao['restante'])->toBe(1)
        ->and($situacao['unidades_necessarias'])->toBeGreaterThan(1);
    cotarCarJustificativa($this, $token)
        ->assertJsonPath('data.0.cota.status', 'insuficiente')
        ->assertJsonPath('data.0.cota.unidades_previstas', 0)
        ->assertJsonPath('data.0.preco.motivo', 'cobranca_avulsa');
    $this->assertDatabaseCount('franquia_consumos', 0);
});

it('fonte gratuita não vira cortesia e só é grátis no canal quando o piso permite', function (float $piso) {
    [$dono, $token] = contaJustificativa();
    ajustarCotaJustificativa($dono, 0, ['extraordinarias_margem_centavos' => 10]);
    config(['advocacia.precos.car_imovel' => 0.0, 'api.faixa_propria' => $piso, 'api.faixa_propria_avulsa' => $piso]);
    cotarCarJustificativa($this, $token)
        ->assertJsonPath('data.0.preco.total', $piso)
        ->assertJsonPath('data.0.preco.motivo', 'fonte_gratuita')
        ->assertJsonPath('data.0.preco.piso_minimo_aplicado', $piso > 0)
        ->assertJsonPath('data.0.cota.unidades_previstas', 0);
})->with([0.0, 0.30]);

it('cortesia geral da conta também informa o piso da API', function () {
    [$dono, $token] = contaJustificativa('personalizado');
    $dono->subscription->update(['acordo_personalizado' => [
        'modo_consultas' => 'cortesia', 'cotas' => ['consultas_inclusas_mes' => 0],
    ]]);
    cotarCarJustificativa($this, $token)
        ->assertJsonPath('data.0.preco.total', 0.30)
        ->assertJsonPath('data.0.preco.motivo', 'cortesia')
        ->assertJsonPath('data.0.preco.piso_minimo_aplicado', true);
});

it('condição ao custo de cartório sem cota explica o mínimo do serviço', function () {
    [$dono, $token] = contaJustificativa('enterprise');
    ajustarCotaJustificativa($dono, 0);
    $resposta = $this->withHeader('Authorization', 'Bearer '.$token)
        ->postJson('/v1/orcamento/pesquisa-previa-bens', ['cpf_cnpj' => '19131243000197', 'uf' => 'MS'])
        ->assertOk()->assertJsonPath('data.0.preco.total', 17.20)
        ->assertJsonPath('data.0.preco.motivo', 'preco_ao_custo')
        ->assertJsonPath('data.0.preco.piso_minimo_aplicado', true);
    expect($resposta->json('data.0.preco.justificativa'))->toContain('piso mínimo');
});

it('exceção fixa de cartório conserva a regra realmente aplicada mesmo com cota', function () {
    [$dono, $token] = contaJustificativa('personalizado');
    $dono->subscription->update(['acordo_personalizado' => [
        'modo_consultas' => 'normal', 'cotas' => ['consultas_inclusas_mes' => 2],
        'fontes' => ['pesquisa_previa_bens' => ['modo' => 'fixo', 'valor' => 20.0]],
    ]]);
    $this->withHeader('Authorization', 'Bearer '.$token)
        ->postJson('/v1/orcamento/pesquisa-previa-bens', ['cpf_cnpj' => '19131243000197', 'uf' => 'MS'])
        ->assertOk()->assertJsonPath('data.0.preco.total', 20.0)
        ->assertJsonPath('data.0.preco.motivo', 'preco_negociado');
});

it('reorçar reflete a cota gasta por outra execução sem ter reservado no orçamento', function () {
    [$dono, $token, $conta] = contaJustificativa();
    ajustarCotaJustificativa($dono, 1);
    cotarCarJustificativa($this, $token)->assertJsonPath('data.0.preco.motivo', 'coberto_pela_cota');
    $this->assertDatabaseCount('franquia_consumos', 0);
    FranquiaConsumoRegistro::create([
        'account_id' => $conta->id, 'eixo' => 'consultas', 'unidades' => 1,
        'fonte_chave' => 'car_demonstrativo', 'alvo_chave' => 'outra-execucao', 'created_at' => now(),
    ]);
    cotarCarJustificativa($this, $token)
        ->assertJsonPath('data.0.preco.total', (float) config('api.faixa_propria'))
        ->assertJsonPath('data.0.preco.motivo', 'cobranca_avulsa')
        ->assertJsonPath('data.0.cota.status', 'esgotada');
});

it('OpenAPI publica os motivos e a cota em todos os orçamentos', function () {
    $doc = app(GeradorOpenApi::class)->documento();
    $motivos = $doc['components']['schemas']['Orcamento']['properties']['preco']['properties']['motivo']['enum'];
    expect($motivos)->toContain('coberto_pela_cota', 'preco_negociado', 'somente_emolumentos', 'taxa_na_cota', null);
    foreach ($doc['paths'] as $path => $operacoes) {
        if (str_starts_with($path, '/v1/orcamento/')) {
            expect($operacoes['post']['responses']['200']['content']['application/json']['schema']['allOf'][1]['properties']['data']['items']['$ref'])
                ->toBe('#/components/schemas/Orcamento');
        }
    }
});

// Desconto por volume no mês (07/12/2026): o orçamento devolve a faixa da conta em `volume_mensal`,
// com o preço do PRÓXIMO ato, e não ocupa posição nenhuma.
it('volume: o orçamento do cartório mostra a faixa e cobra a taxa dela', function () {
    [$dono, $token] = contaJustificativa('free');
    foreach (range(1, 49) as $i) {
        app(\App\Services\Consultas\VolumeMensal::class)
            ->registrar($dono, \App\Support\Consultas\EixoFranquia::VOLUME_CARTORIO, 'registradores_matricula', "antes:{$i}", null);
    }

    $resposta = $this->withHeader('Authorization', 'Bearer '.$token)
        ->postJson('/v1/orcamento/pesquisa-previa-bens', ['cpf_cnpj' => '19131243000197', 'uf' => 'MS'])
        ->assertOk()
        // R$ 16,90 de emolumento + R$ 14,90 da faixa Volume (50º ato do mês).
        ->assertJsonPath('data.0.preco.total', 31.80)
        ->assertJsonPath('data.0.preco.motivo', 'faixa_volume')
        ->assertJsonPath('data.0.volume_mensal', ['contador' => 'cartorio', 'no_mes' => 49, 'faixa' => 'volume', 'proxima_faixa_em' => 51]);

    expect((string) $resposta->json('data.0.preco.justificativa'))->toContain('faixa de volume');
    Http::assertNothingSent();
});

it('volume: orçamentos repetidos não ocupam posição', function () {
    [$dono, $token] = contaJustificativa('free');
    foreach (range(1, 3) as $i) {
        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/v1/orcamento/pesquisa-previa-bens', ['cpf_cnpj' => '19131243000197', 'uf' => 'MS'])
            ->assertOk();
    }

    expect(\App\Models\FranquiaConsumoRegistro::whereIn('eixo', [\App\Support\Consultas\EixoFranquia::VOLUME_CARTORIO, \App\Support\Consultas\EixoFranquia::VOLUME_API])->count())->toBe(0);
});

it('volume: consulta comum mostra o contador das consultas', function () {
    [, $token] = contaJustificativa('free');

    cotarCarJustificativa($this, $token)
        ->assertJsonPath('data.0.volume_mensal', ['contador' => 'consultas', 'no_mes' => 0, 'faixa' => 'padrao', 'proxima_faixa_em' => 501]);
});
