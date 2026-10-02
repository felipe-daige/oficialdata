<?php

namespace App\Services\Correcao;

use App\Models\IndiceEconomicoCache;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;

class RepositorioIndices
{
    private const TTL_SEGUNDOS = 86400; // 24h

    /**
     * TTL do fallback de banco, quando a fonte está fora do ar.
     *
     * Curto de propósito: é o intervalo entre uma tentativa e a próxima de reencostar na
     * fonte. Não cachear o fallback fazia CADA leitura da série pagar o timeout inteiro do
     * upstream morto — e a tela do processo lê a série quatro vezes num cálculo só, então
     * IPEADATA fora do ar virava 40s de espera por abertura de processo (nginx 499, usuário
     * desistindo). O dado servido é o mesmo dos dois jeitos; o que muda é quantas vezes se
     * bate na porta fechada.
     */
    private const TTL_FALLBACK_SEGUNDOS = 600; // 10min

    /** Índices servidos pelo BCB (não IPEADATA). */
    private const BCB_INDICES = ['poupanca', 'tr', 'cdi', 'tjlp', 'taxa_legal'];

    public function __construct(
        private IpeadataClient $client,
        private BcbClient $bcbClient,
        private ?SidraClient $sidraClient = null,
    ) {
        // O container do Laravel NÃO autowira parâmetro opcional: sem isto o SIDRA ficava null em
        // produção e o IPCA seguia saindo do IPEADATA calado (pego em 2026-09-24). `app()` e não
        // `new` para respeitar o mock dos testes.
        $this->sidraClient ??= app(SidraClient::class);
    }

    /**
     * Memo por instância: um cálculo lê a mesma série várias vezes (mês inicial, mês final,
     * último disponível), e mesmo com o cache quente isso eram N idas ao store por request.
     *
     * @var array<string,array<string,float>>
     */
    private array $memo = [];

    public function indiceDoMes(string $indice, CarbonInterface $mes): ?float
    {
        $chave = $mes->copy()->startOfMonth()->format('Y-m-01');

        return $this->serie($indice)[$chave] ?? null;
    }

    public function ultimoMesDisponivel(string $indice): ?Carbon
    {
        $chaves = array_keys($this->serie($indice));
        if ($chaves === []) {
            return null;
        }

        return Carbon::parse(max($chaves));
    }

    /**
     * Variação percentual do mês em relação ao anterior, derivada do número-índice.
     * Ex.: idx[set]=110, idx[ago]=100 → 10.0 (%). Null se faltar algum dos meses.
     */
    public function variacaoMensalPct(string $indice, CarbonInterface $mes): ?float
    {
        $serie = $this->serie($indice);
        $inicioMes = $mes->copy()->startOfMonth();
        $atual = $serie[$inicioMes->format('Y-m-01')] ?? null;
        $anterior = $serie[$inicioMes->copy()->subMonth()->format('Y-m-01')] ?? null;

        if ($atual === null || $anterior === null || $anterior == 0.0) {
            return null;
        }

        return round(($atual / $anterior - 1) * 100, 10);
    }

    /**
     * Busca a série na fonte AGORA, ignorando cache quente e disjuntor, e grava no banco.
     *
     * A leitura normal só vai à fonte quando alguém abre um cálculo e o cache venceu — índice que
     * ninguém usava ficava com o banco parado (IGP-M e IPCA-E presos em 08/2026 com setembro já
     * publicado, 2026-10-02), e é esse banco que serve de fallback quando IPEADATA/BCB oscila.
     * Chamado pelo `indices:atualizar` agendado. Falha LANÇA: devolver o banco aqui esconderia
     * justamente a defasagem que o refresh existe para resolver.
     */
    public function atualizar(string $indice): Carbon
    {
        $pontos = $this->buscarNaFonte($indice);
        if ($pontos === []) {
            throw new IndiceIndisponivelException("Fonte de {$indice} devolveu série vazia.");
        }

        $this->persistir($indice, $pontos);
        $mapa = collect($pontos)->pluck('valor', 'mes')->map(fn ($v) => (float) $v)->all();
        Cache::put("indice_serie:{$indice}", $mapa, self::TTL_SEGUNDOS);
        Cache::forget("indice_fonte_fora:{$indice}");
        $this->memo[$indice] = $mapa;

        return Carbon::parse(max(array_keys($mapa)));
    }

    /**
     * Cache quente (24h) → client (atualiza o banco) → banco (fallback de falha, 10min).
     *
     * @return array<string,float> mapa 'Y-m-01' => valor
     */
    private function serie(string $indice): array
    {
        if (isset($this->memo[$indice])) {
            return $this->memo[$indice];
        }

        $cacheKey = "indice_serie:{$indice}";

        if (($mapa = Cache::get($cacheKey)) !== null) {
            return $this->memo[$indice] = $mapa;
        }

        try {
            // Disjuntor: com a fonte reconhecidamente fora, nem tenta — vai direto ao banco. É o
            // `throw` daqui que leva ao fallback, então o caminho é o mesmo de uma falha real.
            if (Cache::get("indice_fonte_fora:{$indice}") !== null) {
                throw new IndiceIndisponivelException("Fonte de {$indice} marcada como fora do ar.");
            }

            $pontos = $this->buscarNaFonte($indice);
            $this->persistir($indice, $pontos);
            $mapa = collect($pontos)->pluck('valor', 'mes')->map(fn ($v) => (float) $v)->all();
            Cache::put($cacheKey, $mapa, self::TTL_SEGUNDOS);

            return $this->memo[$indice] = $mapa;
        } catch (\Throwable $e) {
            // Fallback durável: usa o que houver no banco. O disjuntor segura a PRÓXIMA tentativa
            // de rede — retentar a cada leitura não trazia dado novo, trazia o timeout do upstream
            // de volta em toda request.
            Cache::put("indice_fonte_fora:{$indice}", true, self::TTL_FALLBACK_SEGUNDOS);

            $doBanco = IndiceEconomicoCache::where('indice', $indice)
                ->get()
                ->mapWithKeys(fn ($r) => [$r->mes_referencia->format('Y-m-01') => (float) $r->valor])
                ->all();

            // Série vazia NÃO vira cache: `serie()` devolvendo `[]` faria `indiceDoMes()` responder
            // null e o cálculo seguir mudo, com número errado, em vez de falhar. Quem segura o
            // timeout aqui é o disjuntor acima.
            if ($doBanco === []) {
                throw new IndiceIndisponivelException("Índice {$indice} indisponível.", 0, $e);
            }

            Cache::put($cacheKey, $doBanco, self::TTL_FALLBACK_SEGUNDOS);

            return $this->memo[$indice] = $doBanco;
        }
    }

    /**
     * IPCA sai do IBGE (SIDRA). Se o SIDRA falhar, o IPEADATA serve a MESMA série do IBGE, com a
     * mesma base (dez/1993 = 100) — por isso pode completar o banco sem misturar escala.
     *
     * @return array<int,array{mes:string,valor:float}>
     */
    private function buscarNaFonte(string $indice): array
    {
        if (in_array($indice, self::BCB_INDICES, true)) {
            return $this->bcbClient->buscarSerie($indice);
        }

        if ($this->sidraClient !== null && SidraClient::serve($indice)) {
            try {
                return $this->sidraClient->buscarSerie($indice);
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return $this->client->buscarSerie($indice);
    }

    /** @param array<int,array{mes:string,valor:float}> $pontos */
    private function persistir(string $indice, array $pontos): void
    {
        foreach ($pontos as $p) {
            IndiceEconomicoCache::updateOrCreate(
                ['indice' => $indice, 'mes_referencia' => $p['mes']],
                ['valor' => $p['valor'], 'coletado_em' => now()],
            );
        }
    }
}
