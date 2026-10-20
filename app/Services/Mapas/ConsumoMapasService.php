<?php

namespace App\Services\Mapas;

use App\Models\ProvedorCusto;
use App\Support\AccountContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * O caixa da OficialData no Google Maps — quanto se consumiu no mês, quanto isso custa e quando
 * parar.
 *
 * ## Por que este provedor não cabe na tela de `/app/admin/provedores`
 *
 * Lá o modelo é PRÉ-PAGO: existe um saldo, ele é conferido na origem e o gasto o consome. O Google
 * é PÓS-PAGO com franquia mensal — não há saldo para ler, há uma conta que chega. As duas telas
 * respondem perguntas diferentes: "quanto ainda tenho" contra "quanto já gastei este mês e onde
 * isso para".
 *
 * ## 🔴 Este número é uma ESTIMATIVA, e a tela precisa dizer isso
 *
 * Duas razões independentes, nenhuma contornável:
 *
 * 1. **O Google nunca declara preço na resposta.** Diferente da InfoSimples (`header.price`), aqui
 *    o custo é derivado da nossa tabela — que é o preço público, não a fatura. Por isso as linhas
 *    de `google_maps` no ledger nascem com `billable = false` enquanto dentro da franquia: R$ 0,00
 *    ali é FATO, não estimativa.
 * 2. **A imagem é baixada pelo NAVEGADOR.** Só o que o servidor emite é contável; se o card foi
 *    renderizado e a miniatura carregou, isso é quase certo, mas o `preview` do painel só é pago
 *    se alguém abriu o painel. Contamos a EMISSÃO, que é o teto do que pode ter sido cobrado.
 *
 * A autoridade sobre o valor real é o console de faturamento do Google. Esta tela existe para
 * pegar a curva subindo ANTES da fatura, não para substituí-la.
 */
class ConsumoMapasService
{
    public const PROVEDOR = 'google_maps';

    /** Uma chamada de geocodificação ao Google (a única paga que o servidor faz por conta própria). */
    public const GEOCODE = 'geocoding';

    /** Metadado do Street View: grátis e ilimitado, contado só para explicar a curva. */
    public const METADATA = 'streetview-metadata';

    /** URL de imagem de satélite EMITIDA (o download é do navegador). */
    public const SATELITE = 'staticmap';

    /** URL de fachada EMITIDA. */
    public const FACHADA = 'streetview';

    /**
     * Resposta memoizada de `tetoAtingido()` para o mês corrente. Vale por instância, e o serviço é
     * `scoped` no container (`AppServiceProvider`) — sem isso cada `app()` traria instância nova e
     * o memo nunca seria reusado.
     */
    private ?bool $tetoAtingidoMemo = null;

    /**
     * Registra uma unidade consumida.
     *
     * O custo entra ZERO enquanto o mês está dentro da franquia — e isso não é arredondamento
     * conveniente: dentro dela a chamada não gera centavo nenhum na fatura. Passando dela, o valor
     * é o preço público convertido pelo câmbio configurado.
     */
    public function registrar(string $tipo, int $quantidade = 1): void
    {
        // Gasto novo invalida a resposta memoizada do freio: dentro do mesmo request, emitir é
        // exatamente o que pode cruzar o teto.
        $this->tetoAtingidoMemo = null;

        if ($quantidade < 1 || ! in_array($tipo, $this->tipos(), true)) {
            return;
        }

        $usadasAntes = $this->contagemDoMes($tipo);
        $custo = $this->custoDe($tipo, $usadasAntes, $quantidade);

        ProvedorCusto::create([
            'provedor' => self::PROVEDOR,
            'slug' => $tipo,
            // `fonte_chave` fica nula de propósito: mapa não é fonte do catálogo, e preenchê-la
            // faria a prévia de endereço aparecer na análise de margem POR FONTE como se fosse
            // uma consulta vendida.
            'fonte_chave' => null,
            'custo_reais' => $custo,
            // `false` = a franquia absorveu. `true` = passou dela e isto vai para a fatura.
            'billable' => $custo > 0,
            'origem' => 'investigacao',
            // A prévia roda no request da investigação: o titular é a conta da sessão. Sem isto a
            // trilha mostrava a chamada como "conta não registrada".
            'account_id' => app()->bound(AccountContext::class) ? rescue(fn () => app(AccountContext::class)->account()->id, null, false) : null,
            'status' => $quantidade > 1 ? 'lote:'.$quantidade : null,
        ]);

        Cache::forget($this->chaveContagem($tipo, now()));
    }

    /**
     * Consumo do mês por tipo, com custo e percentual da franquia.
     *
     * @return array<string, array{rotulo:string, usadas:int, franquia:int, restantes:int, percentual:float, custo:float, gratis:bool}>
     */
    public function resumoDoMes(?Carbon $mes = null): array
    {
        $mes ??= now();
        $resumo = [];

        foreach ($this->tipos() as $tipo) {
            $usadas = $this->contagemDoMes($tipo, $mes);
            $franquia = (int) config("mapas.custos.{$tipo}.franquia_mensal", 0);
            $gratis = (float) config("mapas.custos.{$tipo}.usd_por_mil", 0) <= 0;

            $resumo[$tipo] = [
                'rotulo' => (string) config("mapas.custos.{$tipo}.rotulo", $tipo),
                'usadas' => $usadas,
                'franquia' => $franquia,
                'restantes' => max(0, $franquia - $usadas),
                'percentual' => $franquia > 0 ? min(100, round($usadas / $franquia * 100, 1)) : 0.0,
                'custo' => $this->custoAcumulado($tipo, $mes),
                'gratis' => $gratis,
            ];
        }

        return $resumo;
    }

    public function custoDoMes(?Carbon $mes = null): float
    {
        $mes ??= now();

        return (float) ProvedorCusto::where('provedor', self::PROVEDOR)
            ->whereBetween('created_at', [$mes->copy()->startOfMonth(), $mes->copy()->endOfMonth()])
            ->sum('custo_reais');
    }

    /**
     * O teto mensal foi atingido?
     *
     * 🔴 O teto é um freio de mão, não um alarme: quando bate, `PreviaLocalizacao` para de emitir
     * imagem e o nó volta a ser texto. Sem isso, "gerenciar o gasto" seria só olhar o número subir.
     * Teto `0` desliga o freio (gasto sem limite), e a tela diz isso com todas as letras.
     */
    public function tetoAtingido(?Carbon $mes = null): bool
    {
        // Memoizado para o MÊS CORRENTE (o caso do gate, o único que roda em laço). `PreviaLocalizacao`
        // pergunta uma vez por nó de endereço, e o canvas de uma investigação grande tem dezenas:
        // sem isto eram 28 `SUM(custo_reais)` + 28 leituras de parâmetro numa tela só (medido em
        // 2026-08-29). O freio não perde nada em precisão — a janela é a de UM request, e a emissão
        // que estoura o teto no meio dele é uma imagem, não uma conta.
        if ($mes !== null) {
            $teto = $this->teto();

            return $teto > 0 && $this->custoDoMes($mes) >= $teto;
        }

        if ($this->tetoAtingidoMemo === null) {
            $teto = $this->teto();
            $this->tetoAtingidoMemo = $teto > 0 && $this->custoDoMes() >= $teto;
        }

        return $this->tetoAtingidoMemo;
    }

    /**
     * O teto vale do `comercial_parametros` (editável em `/app/admin/mapas`, sem deploy) e cai no
     * `config/mapas.php` quando ninguém nunca o definiu. A ordem importa: apertar o freio de gasto
     * é decisão de minutos, e depender de deploy transforma um susto numa janela de horas.
     */
    public function teto(): float
    {
        return (float) app(\App\Services\Admin\ComercialParametroService::class)
            ->valor('mapas_teto_mensal_reais', (float) config('mapas.teto_mensal_reais', 0));
    }

    /**
     * Série diária do mês, para a tela mostrar a CURVA. O número acumulado esconde exatamente o
     * que interessa: gasto que dobra de um dia para o outro.
     *
     * @return array<int, array{dia:string, chamadas:int, custo:float}>
     */
    public function porDia(?Carbon $mes = null): array
    {
        $mes ??= now();

        return ProvedorCusto::where('provedor', self::PROVEDOR)
            ->whereBetween('created_at', [$mes->copy()->startOfMonth(), $mes->copy()->endOfMonth()])
            ->selectRaw('DATE(created_at) as dia, COUNT(*) as chamadas, SUM(custo_reais) as custo')
            ->groupBy(DB::raw('DATE(created_at)'))
            ->orderBy('dia')
            ->get()
            ->map(fn ($linha) => [
                'dia' => (string) $linha->dia,
                'chamadas' => (int) $linha->chamadas,
                'custo' => (float) $linha->custo,
            ])
            ->all();
    }

    /** @return list<string> */
    public function tipos(): array
    {
        return [self::GEOCODE, self::METADATA, self::SATELITE, self::FACHADA];
    }

    /**
     * Contagem do mês, memoizada por uma hora.
     *
     * A leitura acontece a cada emissão de prévia (para saber se a franquia acabou); sem cache
     * seria um `COUNT(*)` por nó desenhado. O desvio de até uma hora é irrelevante contra uma
     * franquia de 10 mil, e `registrar()` invalida a chave do mês corrente assim que grava.
     */
    private function contagemDoMes(string $tipo, ?Carbon $mes = null): int
    {
        $mes ??= now();

        return (int) Cache::remember(
            $this->chaveContagem($tipo, $mes),
            now()->addHour(),
            fn () => ProvedorCusto::where('provedor', self::PROVEDOR)
                ->where('slug', $tipo)
                ->whereBetween('created_at', [$mes->copy()->startOfMonth(), $mes->copy()->endOfMonth()])
                ->count(),
        );
    }

    private function custoAcumulado(string $tipo, Carbon $mes): float
    {
        return (float) ProvedorCusto::where('provedor', self::PROVEDOR)
            ->where('slug', $tipo)
            ->whereBetween('created_at', [$mes->copy()->startOfMonth(), $mes->copy()->endOfMonth()])
            ->sum('custo_reais');
    }

    private function chaveContagem(string $tipo, Carbon $mes): string
    {
        return 'mapas:uso:'.$mes->format('Y-m').':'.$tipo;
    }

    /**
     * Custo em reais de `$quantidade` unidades, sabendo que `$usadasAntes` já foram consumidas.
     *
     * A franquia é por MÊS e por API, então o cálculo precisa saber quantas das novas unidades
     * ainda cabem nela. Cobrar tudo ao passar do limite (ou nada até passar) erraria justamente no
     * mês da virada, que é o único em que o número importa.
     */
    private function custoDe(string $tipo, int $usadasAntes, int $quantidade): float
    {
        $usdPorMil = (float) config("mapas.custos.{$tipo}.usd_por_mil", 0);

        if ($usdPorMil <= 0) {
            return 0.0;
        }

        $franquia = (int) config("mapas.custos.{$tipo}.franquia_mensal", 0);
        $cobraveis = max(0, ($usadasAntes + $quantidade) - max($franquia, $usadasAntes));

        if ($cobraveis === 0) {
            return 0.0;
        }

        $cambio = (float) config('mapas.cambio_usd_brl', 5.0);

        return round($cobraveis * ($usdPorMil / 1000) * $cambio, 4);
    }
}
