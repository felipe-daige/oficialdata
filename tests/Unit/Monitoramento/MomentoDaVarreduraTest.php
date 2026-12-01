<?php

use App\Models\Processo;
use Carbon\CarbonImmutable;

// Em arquivo, não por teste: `->uses()` numa chamada de teste não liga o trait no Pest 3, e o
// processo/usuário criados aqui ficavam GRAVADOS no banco de teste. Os testes seguintes da mesma
// rodada achavam esse processo a mais (`Processo::first()`, contagens) e falhavam só no CI.
uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Vencimento ESPALHADO (fila de 2026-10-01): 03:00 SP + deslocamento estável por `id` numa janela
 * de 3 h. Antes todo processo vencia às 06:00 UTC e o dia inteiro caía num tick só.
 * Spec: docs/produtos/monitoramento-processos/fila-varredura.md §4.
 */
function processoComId(int $id): Processo
{
    $p = new Processo;
    $p->id = $id;

    return $p;
}

test('cai entre 03:00 e 06:00 de São Paulo do dia pedido', function (int $id) {
    $momento = processoComId($id)->momentoDaVarredura(CarbonImmutable::parse('2026-10-05 15:00', 'America/Sao_Paulo'));
    $sp = $momento->setTimezone('America/Sao_Paulo');

    expect($sp->toDateString())->toBe('2026-10-05')
        ->and($sp->hour)->toBeGreaterThanOrEqual(3)
        ->and($sp->hour)->toBeLessThan(6)
        ->and($momento->getTimezone()->getName())->toBe('UTC');
})->with([1, 2, 77, 179, 180, 9999]);

test('o mesmo processo cai sempre no mesmo minuto, e processos vizinhos se espalham', function () {
    $dia = CarbonImmutable::parse('2026-10-05', 'America/Sao_Paulo');

    expect(processoComId(42)->momentoDaVarredura($dia)->equalTo(processoComId(42)->momentoDaVarredura($dia)))->toBeTrue();

    $minutos = collect(range(1, 50))->map(fn ($id) => processoComId($id)->momentoDaVarredura($dia)->format('H:i'))->unique();

    expect($minutos->count())->toBeGreaterThan(40);
});

test('agendarProxima usa o momento espalhado, em dia útil', function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-01 14:00', 'America/Sao_Paulo'));
    $user = App\Models\User::factory()->create();
    $p = Processo::create(['user_id' => $user->id, 'numero_cnj' => '10034807520248260115', 'monitorado' => true, 'frequencia_dias' => 1]);

    app(App\Services\Monitoramento\MonitorarProcessoService::class)->agendarProxima($p, true);

    expect($p->fresh()->proxima_varredura_em->equalTo($p->momentoDaVarredura(CarbonImmutable::parse('2026-10-02', 'America/Sao_Paulo'))))->toBeTrue();
});
