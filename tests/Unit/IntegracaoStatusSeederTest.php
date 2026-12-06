<?php

use App\Models\IntegracaoStatus;
use App\Services\Consultas\FonteRegistry;
use Database\Seeders\IntegracaoStatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(Tests\TestCase::class, RefreshDatabase::class);

/**
 * O seeder DERIVA as linhas de consulta do FonteRegistry + `advocacia.grupos` (2026-08-05); antes
 * era uma lista de 7 fontes escrita à mão. Asseverar a contagem literal aqui volta a quebrar a cada
 * fonte nova sem apontar defeito nenhum — o que importa é a DERIVAÇÃO.
 *
 * A invariante principal (fonte registrada SEM linha é fonte que o breaker ignora em silêncio —
 * ver FonteSaudeService::publicar) já é cravada em `tests/Feature/Consultas/StatusPaginaTest.php`,
 * junto com idempotência e não-sobrescrita da decisão do operador. Aqui ficam só as asserções que
 * NÃO vivem lá: o sentido inverso da cobertura, o mapa de família e a lista fixa de plataforma.
 */
it('não semeia linha de consulta órfã (toda chave existe no registry)', function () {
    (new IntegracaoStatusSeeder)->run();

    $registradas = array_keys(app(FonteRegistry::class)->todas());
    $semeadas = IntegracaoStatus::query()->grupo('consultas')->pluck('chave')->all();

    expect($semeadas)->not->toBeEmpty();
    expect(array_diff($semeadas, $registradas))->toBe([]);
});

it('classifica a fonte na família do catálogo, e em "outras" quando nenhuma a lista', function () {
    (new IntegracaoStatusSeeder)->run();

    $registry = app(FonteRegistry::class);
    $doCatalogo = [];
    foreach ((array) config('advocacia.grupos', []) as $chaveFamilia => $familia) {
        foreach ((array) ($familia['fontes'] ?? []) as $chave) {
            if ($registry->get($chave) !== null) {
                $doCatalogo[$chave] ??= $chaveFamilia;
            }
        }
    }

    expect($doCatalogo)->not->toBeEmpty();
    foreach ($doCatalogo as $chave => $esperada) {
        expect(IntegracaoStatus::where('chave', $chave)->value('familia'))->toBe($esperada);
    }

    // Fonte registrada fora do catálogo (`trt_processos`, `certidao_tjsp`…) cai em "outras" — sem
    // isso ela sumiria do agrupamento da tela em vez de aparecer sem família.
    $orfas = array_diff(array_keys($registry->todas()), array_keys($doCatalogo));
    foreach ($orfas as $chave) {
        expect(IntegracaoStatus::where('chave', $chave)->value('familia'))->toBe('outras');
    }
});

it('semeia as 4 integrações de plataforma (lista fixa, não derivada)', function () {
    (new IntegracaoStatusSeeder)->run();

    // As camadas do mapa ONR (`semearTecnicas`, uma por observação de `onr_mapa`) também moram no
    // grupo plataforma, mas vêm do config: a lista FIXA continua com 4.
    $camadas = count((array) config('onr_mapa.observacoes.onr_mapa', []));
    expect(IntegracaoStatus::query()->grupo('plataforma')->where('chave', 'not like', 'onr_mapa_%')->count())->toBe(4)
        ->and(IntegracaoStatus::query()->grupo('plataforma')->count())->toBe(4 + $camadas);
    expect(IntegracaoStatus::where('chave', 'whatsapp')->value('nome'))->toBe('WhatsApp');
    expect(IntegracaoStatus::where('chave', 'mensageria_email')->value('nome'))->toBe('Mensageria / E-mail');
});
