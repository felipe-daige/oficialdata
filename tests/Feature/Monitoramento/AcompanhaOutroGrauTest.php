<?php

use App\Jobs\VarrerProcessosJob;
use App\Models\Alerta;
use App\Models\Processo;
use App\Models\ProcessoMovimentacao;
use App\Models\User;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\TjalEsajPrimeiroGrauFonte;
use App\Services\Consultas\Fontes\Advocacia\TjalEsajSegundoGrauFonte;
use App\Services\Monitoramento\TribunalRouter;
use App\Services\Monitoramento\VarreduraProcessos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;

uses(RefreshDatabase::class);

/**
 * O processo sobe em recurso com o MESMO número e o andamento passa ao 2º grau. Medido no TRT23 em
 * 2026-10-16: lendo só o grau gravado, o monitoramento ficava cego para o recurso.
 */
function rawTjal(array $movs): array
{
    // `situacao` vai para `extras` na persistência — como os campos extras da ficha do TRT23.
    return ['data' => [['processos' => [['processo' => '0700001-00.2025.8.02.0001', 'classe' => 'Apelação', 'situacao' => 'Em andamento',
        'ultimas_movimentacoes' => array_map(fn ($m) => ['data' => $m[0], 'movimento' => $m[1]], $movs)]]]]];
}

function providerPorGrau(?array $raw1, ?array $raw2, ?object &$espiao = null): void
{
    $espiao = (object) ['chamadas' => []];
    $provider = Mockery::mock(ConsultaProvider::class);
    $provider->shouldReceive('nome')->andReturn('fake');
    $provider->shouldReceive('consultar')->andReturnUsing(function (string $slug) use ($raw1, $raw2, $espiao) {
        $espiao->chamadas[] = $slug;
        $raw = str_ends_with($slug, 'primeiro-grau') ? $raw1 : $raw2;

        return $raw === null ? new RespostaProvider('nao_encontrado', 200, []) : new RespostaProvider('sucesso', 200, $raw);
    });
    app()->instance(ConsultaProvider::class, $provider);
}

beforeEach(function () {
    gratuitoPorVerificacao();
    Bus::fake([VarrerProcessosJob::class]);
    config()->set('advocacia.fontes_publicas_liberadas', ['tjal_esaj_primeiro_grau', 'tjal_esaj_segundo_grau']);
    app()->instance(TribunalRouter::class, new TribunalRouter(new FonteRegistry([new TjalEsajPrimeiroGrauFonte, new TjalEsajSegundoGrauFonte])));
    $this->user = User::factory()->create();
    donoTeste($this->user->id);
    $this->p = Processo::create(['user_id' => $this->user->id, 'numero_cnj' => '07000010020258020001', 'tribunal' => '8.02',
        'grau' => 1, 'fonte_chave' => 'tjal_esaj_primeiro_grau', 'monitorado' => true]);
    ProcessoMovimentacao::create(['processo_id' => $this->p->id, 'data' => '2026-05-27', 'texto' => 'Remetidos os autos ao Tribunal de Justiça',
        'hash' => ProcessoMovimentacao::hashDe('2026-05-27', 'Remetidos os autos ao Tribunal de Justiça'), 'notificada_em' => now(), 'detectada_em' => now()]);
    $this->recente = now('America/Sao_Paulo')->subDays(3)->format('d/m/Y');
});

it('processo que subiu: capa vai ao 2º grau, atos antigos no histórico, recente avisa e um aviso da troca', function () {
    providerPorGrau(rawTjal([['27/05/2026', 'Remetidos os autos ao Tribunal de Justiça']]),
        rawTjal([['10/06/2026', 'Recebidos os autos no Tribunal'], [$this->recente, 'Pauta de julgamento publicada']]));

    $r = app(VarreduraProcessos::class)->executar(collect([$this->p]));
    $p = $this->p->fresh();

    expect($p->grau)->toBe(2)->and($p->fonte_chave)->toBe('tjal_esaj_segundo_grau')
        ->and(((array) $p->extras)['graus_lidos'] ?? null)->toBe([1, 2])
        ->and(ProcessoMovimentacao::where('processo_id', $p->id)->where('texto', 'Recebidos os autos no Tribunal')->value('historica'))->toBeTrue()
        ->and(ProcessoMovimentacao::where('processo_id', $p->id)->where('texto', 'Pauta de julgamento publicada')->value('historica'))->toBeFalse()
        ->and($r['movimentacoes_novas'])->toBe(1)
        ->and(Alerta::where('user_id', $this->user->id)->where('titulo', 'like', '%2º grau%')->count())->toBe(1);
});

it('na varredura seguinte, o 1º grau mais antigo não volta a capa', function () {
    providerPorGrau(rawTjal([['27/05/2026', 'Remetidos os autos ao Tribunal de Justiça']]),
        rawTjal([['10/06/2026', 'Recebidos os autos no Tribunal'], [$this->recente, 'Pauta de julgamento publicada']]));
    app(VarreduraProcessos::class)->executar(collect([$this->p]));

    app(VarreduraProcessos::class)->executar(collect([$this->p->fresh()]));
    $p = $this->p->fresh();

    expect($p->grau)->toBe(2)->and($p->fonte_chave)->toBe('tjal_esaj_segundo_grau')
        ->and(((array) $p->extras)['graus_lidos'] ?? null)->toBe([1, 2])
        ->and(Alerta::where('user_id', $this->user->id)->where('titulo', 'like', '%2º grau%')->count())->toBe(1);
});

it('processo recém-monitorado faz linha de base nos dois graus: sem aviso de ato nem de troca', function () {
    ProcessoMovimentacao::where('processo_id', $this->p->id)->delete();
    providerPorGrau(rawTjal([['27/05/2026', 'Remetidos os autos ao Tribunal de Justiça']]),
        rawTjal([['10/06/2026', 'Recebidos os autos no Tribunal'], [$this->recente, 'Pauta de julgamento publicada']]));

    $r = app(VarreduraProcessos::class)->executar(collect([$this->p]));

    expect($this->p->fresh()->grau)->toBe(2)->and($r['movimentacoes_novas'])->toBe(0)
        ->and(Alerta::where('user_id', $this->user->id)->count())->toBe(0);
});

it('sem o processo no outro grau, nada muda', function () {
    providerPorGrau(rawTjal([['27/05/2026', 'Remetidos os autos ao Tribunal de Justiça']]), null, $espiao);

    app(VarreduraProcessos::class)->executar(collect([$this->p]));

    expect($this->p->fresh()->grau)->toBe(1)->and($espiao->chamadas)->toHaveCount(2);
});

it('origem com custo por chamada só lê o outro grau com sinal de recurso ou trilha parada', function () {
    $paga = new class extends TjalEsajSegundoGrauFonte
    {
        public function custoCreditos(): float
        {
            return 0.04;
        }
    };
    app()->instance(TribunalRouter::class, new TribunalRouter(new FonteRegistry([new TjalEsajPrimeiroGrauFonte, $paga])));
    ProcessoMovimentacao::where('processo_id', $this->p->id)->delete();
    providerPorGrau(rawTjal([[$this->recente, 'Juntada de petição']]), rawTjal([[$this->recente, 'Outro ato']]), $espiao);

    app(VarreduraProcessos::class)->executar(collect([$this->p]));

    expect($espiao->chamadas)->toBe(['esaj/tjal/primeiro-grau'])->and($this->p->fresh()->grau)->toBe(1);
});

it('origem com custo por chamada lê o outro grau quando um dos últimos atos é remessa ao tribunal', function () {
    $paga = new class extends TjalEsajSegundoGrauFonte
    {
        public function custoCreditos(): float
        {
            return 0.04;
        }
    };
    app()->instance(TribunalRouter::class, new TribunalRouter(new FonteRegistry([new TjalEsajPrimeiroGrauFonte, $paga])));
    providerPorGrau(rawTjal([['27/05/2026', 'Remetidos os autos ao Tribunal de Justiça']]),
        rawTjal([[$this->recente, 'Pauta de julgamento publicada']]), $espiao);

    app(VarreduraProcessos::class)->executar(collect([$this->p]));

    expect($espiao->chamadas)->toBe(['esaj/tjal/primeiro-grau', 'esaj/tjal/segundo-grau'])->and($this->p->fresh()->grau)->toBe(2);
});
