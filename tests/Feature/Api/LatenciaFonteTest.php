<?php

use App\Models\ConsultaLote;
use App\Models\User;
use App\Services\Api\EspecificacaoRegistradoresCertidao;
use App\Services\Api\LatenciaFonteService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;

uses(RefreshDatabase::class);

/**
 * Latência publicada nos `limites()` — a invariante 7 (o que não foi medido não é publicado).
 */
function loteMedido(User $owner, int $segundos, string $fonte = 'registradores_certidao'): void
{
    $inicio = now()->subHours(2);

    $lote = ConsultaLote::create([
        'user_id' => $owner->id,
        'status' => ConsultaLote::STATUS_CONCLUIDO,
        'origem' => ConsultaLote::ORIGEM_API,
        'fontes_selecionadas' => [$fonte],
        'total_participantes' => 1,
        'processado_em' => $inicio->copy()->addSeconds($segundos),
    ]);

    // 🔴 `created_at` não é `$fillable` (o Eloquent o gerencia), então passá-lo no `create()` é
    // silenciosamente ignorado e o lote nasce com `now()` — o que dava duração NEGATIVA aqui.
    $lote->forceFill(['created_at' => $inicio])->saveQuietly();
}

beforeEach(fn () => Cache::flush());

it('não publica percentil com poucas amostras — é SLA inventado', function () {
    $owner = User::factory()->create();

    // 19 amostras: uma abaixo do mínimo. Um p95 tirado daqui seria "a pior das poucas que eu vi".
    foreach (range(1, 19) as $i) {
        loteMedido($owner, 100 + $i);
    }

    expect(app(LatenciaFonteService::class)->medir('registradores_certidao'))
        ->toMatchArray(['latencia_p50_s' => null, 'latencia_p95_s' => null, 'amostras' => 19]);
});

it('publica p50 e p95 a partir de 20 amostras, arredondando para cima', function () {
    $owner = User::factory()->create();

    foreach (range(1, 20) as $i) {
        loteMedido($owner, $i * 10);
    }

    $medido = app(LatenciaFonteService::class)->medir('registradores_certidao');

    expect($medido['amostras'])->toBe(20);
    // 🔴 Para CIMA: o cliente dimensiona timeout com este número, e um segundo a menos vira
    // timeout dele numa consulta que teria respondido.
    expect($medido['latencia_p50_s'])->toBe(105);
    expect($medido['latencia_p95_s'])->toBe(191);

    // E chega à doc pelo `limites()`, que é o que a página publica.
    expect(app(EspecificacaoRegistradoresCertidao::class)->limites())
        ->toMatchArray(['latencia_p50_s' => 105, 'timeout_maximo_s' => 540]);
});

it('ignora consulta feita na TELA — ela fecha quando a última fonte do lote termina', function () {
    $owner = User::factory()->create();

    foreach (range(1, 30) as $i) {
        // `origem` nula = veio da tela. Um lote de tela pode carregar várias fontes e fechar na
        // mais lenta; atribuir essa espera a uma fonte rápida publicaria latência que ela não tem.
        ConsultaLote::create([
            'user_id' => $owner->id,
            'status' => ConsultaLote::STATUS_CONCLUIDO,
            'origem' => null,
            'fontes_selecionadas' => ['registradores_certidao'],
            'total_participantes' => 1,
            'processado_em' => now()->addSeconds(9999),
        ]);
    }

    expect(app(LatenciaFonteService::class)->medir('registradores_certidao')['amostras'])->toBe(0);
});

it('não mistura fontes: cada uma publica a própria espera', function () {
    $owner = User::factory()->create();

    foreach (range(1, 25) as $i) {
        loteMedido($owner, 30, 'registradores_matricula');
    }

    expect(app(LatenciaFonteService::class)->medir('registradores_matricula')['latencia_p50_s'])->toBe(30);
    expect(app(LatenciaFonteService::class)->medir('registradores_certidao')['amostras'])->toBe(0);
});

it('a Pesquisa Prévia usa os 11 pedidos da tela enquanto a API não dá amostras', function () {
    // Mediana 76 s e máximo 126 s nos pedidos da tela até 2026-10-08 — cedem lugar ao percentil
    // da API assim que ele existir.
    $limites = app(App\Services\Api\EspecificacaoPesquisaPreviaBens::class)->limites();
    expect($limites['latencia_p50_s'])->toBe(76)
        ->and($limites['latencia_p95_s'])->toBe(130);

    $owner = User::factory()->create();
    foreach (range(1, 20) as $i) {
        loteMedido($owner, 200, 'pesquisa_previa_bens');
    }
    Cache::flush();

    expect(app(App\Services\Api\EspecificacaoPesquisaPreviaBens::class)->limites()['latencia_p50_s'])->toBe(200);
});

/** Lote da busca nacional: leva as fontes de todos os tribunais em `fontes_selecionadas`. */
function loteBuscaNacionalMedido(User $owner, int $segundos, array $fontes, ?int $reaproveitadoDe = null): void
{
    $inicio = now()->subHours(3);
    $lote = ConsultaLote::create([
        'user_id' => $owner->id, 'status' => ConsultaLote::STATUS_CONCLUIDO, 'origem' => ConsultaLote::ORIGEM_API,
        'fontes_selecionadas' => $fontes, 'total_participantes' => 1,
        'processado_em' => $inicio->copy()->addSeconds($segundos),
        'resultado_resumo' => ['api_slug' => 'busca-processual-nacional', 'busca_nacional' => ['fontes' => $fontes]]
            + ($reaproveitadoDe !== null ? ['reaproveitado_de' => $reaproveitadoDe] : []),
    ]);
    $lote->forceFill(['created_at' => $inicio])->saveQuietly();
}

it('a busca nacional não entra na latência do endpoint de um tribunal', function () {
    $owner = User::factory()->create();
    foreach (range(1, 20) as $i) {
        loteMedido($owner, 10, 'tjmg_pje_primeiro_grau');
    }
    foreach (range(1, 5) as $i) {
        loteBuscaNacionalMedido($owner, 3600, ['tjmg_pje_primeiro_grau', 'tjsp_esaj_primeiro_grau']);
    }

    expect(app(LatenciaFonteService::class)->medir('tjmg_pje_primeiro_grau'))
        ->toMatchArray(['latencia_p50_s' => 10, 'latencia_p95_s' => 10, 'amostras' => 20]);
});

it('mede a busca nacional pelas buscas reais dela, sem os resultados guardados', function () {
    $owner = User::factory()->create();
    foreach (range(1, 20) as $i) {
        loteBuscaNacionalMedido($owner, 1000 + $i * 10, ['tjsp_esaj_primeiro_grau']);
    }
    foreach (range(1, 10) as $i) {
        loteBuscaNacionalMedido($owner, 0, ['tjsp_esaj_primeiro_grau'], reaproveitadoDe: 1);
    }

    $medido = app(LatenciaFonteService::class)->medirApi('busca-processual-nacional');

    expect($medido)->toMatchArray(['latencia_p50_s' => 1105, 'latencia_p95_s' => 1191, 'amostras' => 20])
        ->and(app(\App\Services\Api\EspecificacaoBuscaProcessualNacional::class)->limites())
        ->toMatchArray(['latencia_p50_s' => 1105, 'latencia_p95_s' => 1191]);
});
