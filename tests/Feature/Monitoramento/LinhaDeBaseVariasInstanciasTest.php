<?php

use App\Models\Processo;
use App\Models\ProcessoMovimentacao;
use App\Models\User;
use App\Services\Consultas\Fontes\Advocacia\TjmtProcessosFonte;
use App\Services\Consultas\Persistencia\PersistenciaProcessos;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * O mesmo número chega em VÁRIAS instâncias na mesma resposta (TJMT: PJe 2º grau, PJe 1º grau e
 * Apolo do `0007620-10.2019.8.11.0004`). Medido ao vivo em 2026-10-16: a 1ª varredura de um processo
 * recém-monitorado gravou a 1ª instância como linha de base e as outras duas como NOVIDADE — 378
 * alertas de atos antigos no primeiro dia de monitoramento.
 */
function rawDuasInstancias(array $extra = []): array
{
    $movs = fn (string $prefixo, int $n, int $dia0) => array_map(
        fn ($i) => ['data' => sprintf('%02d/%02d/2025', ($dia0 + $i) % 28 + 1, intdiv($dia0 + $i, 28) % 12 + 1), 'movimento' => "{$prefixo} {$i}"],
        range(1, $n),
    );

    return ['data' => [['processos' => [
        ['processo' => '0007620-10.2019.8.11.0004', 'grau' => 1, 'sistema_origem' => 'PJe', 'ultimas_movimentacoes' => $movs('Ato do 1º grau', 5, 0)],
        ['processo' => '0007620-10.2019.8.11.0004', 'grau' => 2, 'sistema_origem' => 'PJe',
            'ultimas_movimentacoes' => array_merge($movs('Ato do 2º grau', 6, 40), $extra)],
    ], 'pagina_atual' => 1, 'paginas' => 1, 'total_encontrado' => 2]]];
}

beforeEach(function () {
    $this->user = User::factory()->create();
    donoTeste($this->user->id);
    $this->fonte = new TjmtProcessosFonte;
    $this->persistencia = app(PersistenciaProcessos::class);
});

it('primeira captura de processo com várias instâncias é linha de base inteira, sem alerta', function () {
    $p = Processo::create(['user_id' => $this->user->id, 'numero_cnj' => '00076201020198110004', 'tribunal' => '8.11', 'monitorado' => true]);

    $r = $this->persistencia->gravar($this->fonte, rawDuasInstancias(), $this->user->id);

    expect($r['movimentacoes_novas'])->toBe(0)
        ->and($r['movimentacoes_historicas'])->toBe(11)
        ->and($r['notificadas'])->toBe(0)
        ->and(ProcessoMovimentacao::where('processo_id', $p->id)->whereNull('notificada_em')->count())->toBe(0);
});

it('na captura seguinte, o ato novo de qualquer instância vira novidade', function () {
    Processo::create(['user_id' => $this->user->id, 'numero_cnj' => '00076201020198110004', 'tribunal' => '8.11', 'monitorado' => true]);
    $this->persistencia->gravar($this->fonte, rawDuasInstancias(), $this->user->id);

    $r = $this->persistencia->gravar($this->fonte, rawDuasInstancias([['data' => '15/10/2026', 'movimento' => 'Conclusos para julgamento']]), $this->user->id);

    expect($r['movimentacoes_novas'])->toBe(1);
});
