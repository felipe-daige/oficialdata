<?php

use App\Models\IndiceEconomicoCache;
use App\Services\Correcao\BcbClient;
use App\Services\Correcao\IndiceIndisponivelException;
use App\Services\Correcao\IpeadataClient;
use App\Services\Correcao\RepositorioIndices;
use App\Services\Correcao\SidraClient;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;

// Sem RefreshDatabase na suíte (ver tests/Pest.php): a unique
// (indice, mes_referencia) colidiria na 2ª rodada. Aqui os fakes de client
// TÊM sucesso, então a série é cacheada de verdade — sem o flush, a série
// deste arquivo vazaria para os testes de regime.
beforeEach(function () {
    Cache::flush();
    IndiceEconomicoCache::truncate();
});

function fakeClient(array $serie): IpeadataClient
{
    return new class($serie) extends IpeadataClient
    {
        public int $chamadas = 0;

        public function __construct(private array $serie) {}

        public function buscarSerie(string $indice): array
        {
            $this->chamadas++;

            return $this->serie;
        }
    };
}

function fakeBcbClient(): BcbClient
{
    return new class extends BcbClient
    {
        public function __construct() {}

        public function buscarSerie(string $indice): array
        {
            throw new RuntimeException('offline');
        }
    };
}

it('busca no client, popula o banco e cacheia', function () {
    $client = fakeClient([
        ['mes' => '2021-01-01', 'valor' => 100.0],
        ['mes' => '2021-02-01', 'valor' => 110.0],
    ]);
    $repo = new RepositorioIndices($client, fakeBcbClient());

    $valor = $repo->indiceDoMes('inpc', Carbon::parse('2021-02-15'));

    expect($valor)->toBe(110.0);
    expect(IndiceEconomicoCache::where('indice', 'inpc')->count())->toBe(2);

    // segunda chamada vem do cache: client não é chamado de novo
    $repo->indiceDoMes('inpc', Carbon::parse('2021-01-10'));
    expect($client->chamadas)->toBe(1);
});

it('retorna null para mês fora da série', function () {
    $repo = new RepositorioIndices(fakeClient([
        ['mes' => '2021-01-01', 'valor' => 100.0],
    ]), fakeBcbClient());

    expect($repo->indiceDoMes('inpc', Carbon::parse('2021-05-01')))->toBeNull();
});

it('ultimoMesDisponivel retorna o mês mais recente da série', function () {
    $repo = new RepositorioIndices(fakeClient([
        ['mes' => '2021-01-01', 'valor' => 100.0],
        ['mes' => '2021-03-01', 'valor' => 120.0],
    ]), fakeBcbClient());

    expect($repo->ultimoMesDisponivel('inpc')->format('Y-m-d'))->toBe('2021-03-01');
});

it('cai pro banco quando o client falha', function () {
    IndiceEconomicoCache::create([
        'indice' => 'inpc', 'mes_referencia' => '2021-01-01', 'valor' => 100.0, 'coletado_em' => now(),
    ]);

    $client = new class extends IpeadataClient
    {
        public function buscarSerie(string $indice): array
        {
            throw new \RuntimeException('IPEADATA fora do ar');
        }
    };

    expect((new RepositorioIndices($client, fakeBcbClient()))->indiceDoMes('inpc', Carbon::parse('2021-01-01')))->toBe(100.0);
});

it('lança IndiceIndisponivelException quando client falha e banco está vazio', function () {
    Cache::flush();
    $client = new class extends IpeadataClient
    {
        public function buscarSerie(string $indice): array
        {
            throw new \RuntimeException('fora do ar');
        }
    };

    (new RepositorioIndices($client, fakeBcbClient()))->indiceDoMes('inpc', Carbon::parse('2021-01-01'));
})->throws(IndiceIndisponivelException::class);

// ─── IPCA direto do IBGE (SIDRA) ──────────────────────────────────────────────

function fakeSidra(?array $serie): SidraClient
{
    return new class($serie) extends SidraClient
    {
        public int $chamadas = 0;

        public function __construct(private ?array $serie) {}

        public function buscarSerie(string $indice): array
        {
            $this->chamadas++;

            return $this->serie ?? throw new RuntimeException('SIDRA fora do ar');
        }
    };
}

it('IPCA vem do SIDRA, não do IPEADATA', function () {
    // Pedido de cliente (2026-09-24): cumprimento de sentença exige "IPCA do IBGE" com fonte
    // citável. O número é o mesmo nas duas fontes; o que muda é de quem ele vem.
    $ipea = fakeClient([['mes' => '2026-08-01', 'valor' => 1.0]]);
    $sidra = fakeSidra([['mes' => '2026-08-01', 'valor' => 7633.23]]);

    $repo = new RepositorioIndices($ipea, fakeBcbClient(), $sidra);

    expect($repo->indiceDoMes('ipca', Carbon::parse('2026-08-01')))->toBe(7633.23);
    expect($ipea->chamadas)->toBe(0);
});

it('SIDRA fora do ar: IPCA cai no IPEADATA (mesma série do IBGE) antes do banco', function () {
    $ipea = fakeClient([['mes' => '2026-08-01', 'valor' => 7633.23]]);

    $repo = new RepositorioIndices($ipea, fakeBcbClient(), fakeSidra(null));

    expect($repo->indiceDoMes('ipca', Carbon::parse('2026-08-01')))->toBe(7633.23);
    expect($ipea->chamadas)->toBe(1);
});

it('o repositório resolvido pelo container usa o SIDRA para o IPCA', function () {
    // Regressão: o parâmetro opcional não era autowirado e o IPCA seguia vindo do IPEADATA.
    $this->mock(IpeadataClient::class)->shouldReceive('buscarSerie')->never();
    $this->mock(SidraClient::class)->shouldReceive('buscarSerie')->once()->with('ipca')
        ->andReturn([['mes' => '2026-08-01', 'valor' => 7633.23]]);

    expect(app(RepositorioIndices::class)->indiceDoMes('ipca', Carbon::parse('2026-08-01')))->toBe(7633.23);
});

it('índice que o SIDRA não serve nem encosta nele', function () {
    $sidra = fakeSidra([['mes' => '2021-01-01', 'valor' => 999.0]]);

    $repo = new RepositorioIndices(fakeClient([['mes' => '2021-01-01', 'valor' => 100.0]]), fakeBcbClient(), $sidra);

    expect($repo->indiceDoMes('inpc', Carbon::parse('2021-01-01')))->toBe(100.0);
    expect($sidra->chamadas)->toBe(0);
});

// ─── variacaoMensalPct ────────────────────────────────────────────────────────

it('variacaoMensalPct deriva a variação % do número-índice', function () {
    // IPEADATA "offline" → RepositorioIndices usa o fallback do banco.
    $this->mock(IpeadataClient::class)
        ->shouldReceive('buscarSerie')->andThrow(new RuntimeException('offline'));
    $this->mock(SidraClient::class)
        ->shouldReceive('buscarSerie')->andThrow(new RuntimeException('offline'));

    IndiceEconomicoCache::insert([
        ['indice' => 'ipca', 'mes_referencia' => '2024-08-01', 'valor' => 100, 'created_at' => now(), 'updated_at' => now()],
        ['indice' => 'ipca', 'mes_referencia' => '2024-09-01', 'valor' => 110, 'created_at' => now(), 'updated_at' => now()],
    ]);

    $repo = app(RepositorioIndices::class);

    // 110/100 − 1 = 10%
    expect($repo->variacaoMensalPct('ipca', Carbon::parse('2024-09-01')))->toBe(10.0);
});

it('variacaoMensalPct devolve null sem o mês anterior', function () {
    // IPEADATA "offline" → RepositorioIndices usa o fallback do banco.
    $this->mock(IpeadataClient::class)
        ->shouldReceive('buscarSerie')->andThrow(new RuntimeException('offline'));
    $this->mock(SidraClient::class)
        ->shouldReceive('buscarSerie')->andThrow(new RuntimeException('offline'));

    IndiceEconomicoCache::insert([
        ['indice' => 'ipca', 'mes_referencia' => '2024-09-01', 'valor' => 110, 'created_at' => now(), 'updated_at' => now()],
    ]);

    expect(app(RepositorioIndices::class)->variacaoMensalPct('ipca', Carbon::parse('2024-09-01')))->toBeNull();
});

// ─── número-índice gigante (SELIC acumulada) ───────────────────────────────────

it('comporta número-índice acima de 10^9 e ainda deriva a variação', function () {
    // Regressão: a coluna valor era decimal(15,6) (teto < 10^9) e a SELIC
    // acumulada desde 1974 atravessa a hiperinflação, chegando a ~1,3×10^16.
    // No PostgreSQL o insert estourava (SQLSTATE 22003), abortando a persistência
    // da série moderna → SELIC pura e os juros da Taxa Legal caíam no nominal.
    // Aqui a suíte roda em PostgreSQL de verdade (oficialdata_test), então o
    // teto de decimal(30,6) é exercido pra valer: se a coluna encolher, o
    // INSERT falha e este teste quebra na hora.
    $junho = 1.2988353926204e16;
    $maio = $junho / 1.0116; // ~1,16% no mês

    $client = fakeClient([
        ['mes' => '2026-05-01', 'valor' => $maio],
        ['mes' => '2026-06-01', 'valor' => $junho],
    ]);
    $repo = new RepositorioIndices($client, fakeBcbClient());

    expect($repo->indiceDoMes('selic', Carbon::parse('2026-06-01')))->toBe($junho);

    // Persistiu a série inteira (não abortou no meio).
    expect(IndiceEconomicoCache::where('indice', 'selic')->count())->toBe(2);

    // Razão de dois valores ~10^16 ainda resolve a variação (~1,16%).
    expect($repo->variacaoMensalPct('selic', Carbon::parse('2026-06-01')))
        ->toBeGreaterThan(1.0)
        ->toBeLessThan(1.3);
});

// ─── fonte fora do ar não é retentada a cada leitura ──────────────────────────

it('com a fonte fora do ar, tenta a rede UMA vez e serve o banco nas seguintes', function () {
    // Regressão de produção (2026-08-28): o IPEADATA saiu do ar e o fallback do banco não era
    // cacheado, então TODA leitura da série repetia o timeout de conexão. A tela do processo lê a
    // série quatro vezes num cálculo só — 40s por abertura, nginx registrando 499.
    IndiceEconomicoCache::insert([
        ['indice' => 'inpc', 'mes_referencia' => '2021-01-01', 'valor' => 100, 'created_at' => now(), 'updated_at' => now()],
        ['indice' => 'inpc', 'mes_referencia' => '2021-02-01', 'valor' => 110, 'created_at' => now(), 'updated_at' => now()],
    ]);

    $client = new class extends IpeadataClient
    {
        public int $chamadas = 0;

        public function buscarSerie(string $indice): array
        {
            $this->chamadas++;

            throw new \RuntimeException('IPEADATA fora do ar');
        }
    };

    // Instâncias diferentes de propósito: o serviço é transiente, então o memo de request não
    // pode ser o que segura a retentativa — quem segura tem que ser o cache.
    expect((new RepositorioIndices($client, fakeBcbClient()))->indiceDoMes('inpc', Carbon::parse('2021-01-01')))->toBe(100.0);
    expect((new RepositorioIndices($client, fakeBcbClient()))->indiceDoMes('inpc', Carbon::parse('2021-02-01')))->toBe(110.0);
    expect((new RepositorioIndices($client, fakeBcbClient()))->ultimoMesDisponivel('inpc')->format('Y-m-d'))->toBe('2021-02-01');

    expect($client->chamadas)->toBe(1);
});

it('banco vazio continua lançando, mesmo com a fonte marcada como fora', function () {
    // O disjuntor economiza rede, não engole erro: série sem dado nenhum tem que falhar alto, senão
    // `indiceDoMes()` devolveria null e o cálculo monetário seguiria mudo, com número errado.
    $client = new class extends IpeadataClient
    {
        public function buscarSerie(string $indice): array
        {
            throw new \RuntimeException('fora do ar');
        }
    };

    foreach ([1, 2] as $_) {
        expect(fn () => (new RepositorioIndices($client, fakeBcbClient()))->indiceDoMes('inpc', Carbon::parse('2021-01-01')))
            ->toThrow(IndiceIndisponivelException::class);
    }
});
