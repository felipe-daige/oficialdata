<?php

use App\Models\AccountSubscription;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Consultas\ExpansaoPaginasService;
use App\Support\Consultas\AcordoComercial;
use Database\Seeders\PlanoPersonalizadoSeeder;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * O teto de páginas por consulta (200 por padrão, decisão de 2026-09-23) é liberado CONTA A CONTA
 * pelo admin, no acordo personalizado — o mesmo lugar dos outros benefícios e limites. Vazio herda
 * o padrão; um número vira o teto da conta; 0 = sem teto.
 */
beforeEach(function () {
    $this->seed([SubscriptionPlanSeeder::class, PlanoPersonalizadoSeeder::class]);
    config()->set('advocacia.paginacao.teto_paginas_por_consulta', 200);
    config()->set('advocacia.paginacao.max_paginas', 50);
    $this->dono = User::factory()->create(['credits' => 100]);
});

function acordoComTeto(User $dono, ?int $teto): void
{
    AccountSubscription::create([
        'user_id' => $dono->id,
        'subscription_plan_id' => SubscriptionPlan::where('codigo', SubscriptionPlan::CODIGO_PERSONALIZADO)->value('id'),
        'status' => 'ativa',
        'ciclo' => 'mensal',
        'iniciada_em' => now()->subDay(),
        'acordo_personalizado' => [
            'modo_consultas' => 'normal',
            'cenprot_liberado' => false,
            'beneficios' => $teto === null ? [] : ['teto_paginas' => $teto],
            'fontes' => [],
            'termina_em' => now()->addDays(15)->toIso8601String(),
        ],
    ]);
}

function resultadoGrande(User $dono): ConsultaResultado
{
    $lote = ConsultaLote::create([
        'user_id' => $dono->id, 'status' => 'concluido', 'total_participantes' => 1,
        'creditos_cobrados' => 1.0, 'fontes_selecionadas' => ['tjsp_primeiro_grau'],
    ]);

    return ConsultaResultado::create([
        'consulta_lote_id' => $lote->id, 'status' => 'sucesso',
        'resultado_dados' => [
            '_alvo_contexto' => ['documento' => '01409580000138', 'tipo_pessoa' => 'PJ'],
            'tjsp_primeiro_grau' => ['total_paginas' => 7989, 'pagina_atual' => 1, 'tem_mais_paginas' => true, 'registros' => []],
        ],
    ]);
}

it('sem acordo, vale o teto padrão', function () {
    expect(app(ExpansaoPaginasService::class)->tetoPaginas(resultadoGrande($this->dono)))->toBe(200);
});

it('acordo com teto próprio amplia (ou reduz) o alcance da conta', function () {
    acordoComTeto($this->dono, 1000);
    $r = resultadoGrande($this->dono);

    expect(app(ExpansaoPaginasService::class)->tetoPaginas($r))->toBe(1000)
        ->and(app(ExpansaoPaginasService::class)->orcamento($r, 'tjsp_primeiro_grau')['paginas_disponiveis'])->toBe(999);
});

it('teto 0 no acordo = sem teto: a oferta não fala em suporte', function () {
    acordoComTeto($this->dono, 0);
    $r = resultadoGrande($this->dono);
    $servico = app(ExpansaoPaginasService::class);

    expect($servico->tetoPaginas($r))->toBeNull()
        ->and($servico->orcamento($r, 'tjsp_primeiro_grau')['paginas_disponiveis'])->toBe(7988)
        ->and($servico->oferta($r, 'tjsp_primeiro_grau')['teto_da_conta'])->toBeNull();
});

it('acordo sem o campo herda o padrão', function () {
    acordoComTeto($this->dono, null);

    expect(app(ExpansaoPaginasService::class)->tetoPaginas(resultadoGrande($this->dono)))->toBe(200);
});

it('o admin grava o teto no acordo — vazio herda, 0 é sem teto', function () {
    $base = ['modo_consultas' => 'normal', 'cenprot_liberado' => false];

    expect(AcordoComercial::validar($base + ['beneficios' => ['teto_paginas' => '1000']])['beneficios']['teto_paginas'])->toBe(1000)
        ->and(AcordoComercial::validar($base + ['beneficios' => ['teto_paginas' => '0']])['beneficios']['teto_paginas'])->toBe(0)
        ->and(AcordoComercial::validar($base + ['beneficios' => ['teto_paginas' => null]])['beneficios'])->not->toHaveKey('teto_paginas');
});
