<?php

namespace App\Services\Financeiro;

use App\Models\SaldoTransacao;
use App\Models\User;
use App\Support\Financeiro\TipoSaldo;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Extrato de CONSUMO: para onde o saldo do usuário foi, lido do ledger.
 *
 * 🔴 A fonte é `credit_transactions`, nunca `consulta_lotes.creditos_cobrados`. Aquela coluna é o
 * BRUTO cobrado na abertura do lote: não desconta o estorno por fonte fatal, soma a reconsulta
 * como se fosse consulta nova e ignora clearance, monitoramento e vigilância. Em produção ela
 * marcava R$ 853,57 onde o ledger de consultas fecha em R$ 275,22 — a tela de dinheiro mentia
 * 3x para cima e ainda escondia quatro produtos.
 *
 * Toda leitura é do DONO DA CONTA (`accountOwner`), como a cobrança: colaborador gasta o saldo
 * do dono e precisa ver o mesmo extrato, não um zerado.
 */
class ExtratoConsumoService
{
    /** Quantos meses a régua mensal cobre. */
    public const MESES_NA_REGUA = 6;

    /**
     * ⚠️ Mês em pt-BR na mão porque `app.locale` é `en` — `translatedFormat()` devolveria
     * "Aug/26" numa tela de dinheiro em reais. Mesmo padrão de `EfdImportacao` e
     * `HistoricoImportacaoPresenter`.
     */
    private const MESES_CURTOS = ['Jan', 'Fev', 'Mar', 'Abr', 'Mai', 'Jun', 'Jul', 'Ago', 'Set', 'Out', 'Nov', 'Dez'];

    private const MESES_LONGOS = ['Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho', 'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro'];

    /**
     * Resolve o período pedido na querystring.
     *
     * Aceita `6m` (padrão), `tudo` e `YYYY-MM` — o mês vem do clique numa barra da régua, então
     * o formato precisa ser adivinhável a olho nu na URL.
     *
     * @return array{chave: string, label: string, inicio: ?CarbonImmutable, fim: ?CarbonImmutable}
     */
    public function resolverPeriodo(?string $chave): array
    {
        $hoje = CarbonImmutable::now();
        $chave = trim((string) $chave);

        if ($chave === 'tudo') {
            return ['chave' => 'tudo', 'label' => 'Todo o histórico', 'inicio' => null, 'fim' => null];
        }

        if (preg_match('/^\d{4}-\d{2}$/', $chave) === 1) {
            $mes = CarbonImmutable::createFromFormat('Y-m-d H:i:s', $chave.'-01 00:00:00');

            if ($mes !== false && $mes->lessThanOrEqualTo($hoje->endOfMonth())) {
                return [
                    'chave' => $chave,
                    'label' => self::MESES_LONGOS[(int) $mes->month - 1].' de '.$mes->year,
                    'inicio' => $mes->startOfMonth(),
                    'fim' => $mes->endOfMonth(),
                ];
            }
        }

        if ($chave === 'mes') {
            return [
                'chave' => 'mes',
                'label' => 'Este mês',
                'inicio' => $hoje->startOfMonth(),
                'fim' => $hoje->endOfMonth(),
            ];
        }

        return [
            'chave' => '6m',
            'label' => 'Últimos 6 meses',
            'inicio' => $hoje->startOfMonth()->subMonths(self::MESES_NA_REGUA - 1),
            'fim' => $hoje->endOfMonth(),
        ];
    }

    /**
     * Totais do período.
     *
     * `consumo` é LÍQUIDO (débito de produto menos o estorno do mesmo período) porque é o que o
     * cliente de fato pagou. `estornado` aparece à parte para o número não sumir: estorno
     * invisível vira ticket de suporte.
     *
     * @return array{consumo: float, bruto: float, estornado: float, entradas: float,
     *               expirado: float, consultas: int, custo_medio: float}
     */
    public function resumo(User $user, ?CarbonImmutable $inicio, ?CarbonImmutable $fim): array
    {
        $linhas = $this->linhas($user, $inicio, $fim);

        $bruto = 0.0;
        $estornado = 0.0;
        $entradas = 0.0;
        $expirado = 0.0;
        $consultas = 0;

        foreach ($linhas as $linha) {
            $meta = TipoSaldo::meta($linha->type);
            $valor = (float) $linha->amount;

            match ($meta['natureza']) {
                TipoSaldo::NATUREZA_CONSUMO => $bruto += abs($valor),
                TipoSaldo::NATUREZA_ESTORNO => $estornado += abs($valor),
                TipoSaldo::NATUREZA_ENTRADA => $entradas += $valor,
                TipoSaldo::NATUREZA_EXPIRACAO => $expirado += abs($valor),
                default => null,
            };

            if ($linha->type === 'consulta_lote') {
                $consultas++;
            }
        }

        $consumo = round(max(0, $bruto - $estornado), 2);

        return [
            'consumo' => $consumo,
            'bruto' => round($bruto, 2),
            'estornado' => round($estornado, 2),
            'entradas' => round($entradas, 2),
            'expirado' => round($expirado, 2),
            'consultas' => $consultas,
            'custo_medio' => $consultas > 0 ? round($consumo / $consultas, 2) : 0.0,
        ];
    }

    /**
     * Rateio do consumo por produto, do maior para o menor.
     *
     * O estorno abate o grupo que o gerou (estorno de consulta abate consulta), senão o rateio
     * somaria mais do que o total e a soma das barras não bateria com o KPI.
     *
     * @return list<array{chave: string, label: string, hex: string, bruto: float,
     *                    estorno: float, liquido: float, lancamentos: int, pct: float}>
     */
    public function porProduto(User $user, ?CarbonImmutable $inicio, ?CarbonImmutable $fim): array
    {
        $acc = [];

        foreach ($this->linhas($user, $inicio, $fim) as $linha) {
            $meta = TipoSaldo::meta($linha->type);
            $grupo = $meta['grupo'];

            if ($grupo === null || ! in_array($meta['natureza'], [TipoSaldo::NATUREZA_CONSUMO, TipoSaldo::NATUREZA_ESTORNO], true)) {
                continue;
            }

            $acc[$grupo] ??= ['bruto' => 0.0, 'estorno' => 0.0, 'lancamentos' => 0];
            $valor = abs((float) $linha->amount);

            if ($meta['natureza'] === TipoSaldo::NATUREZA_CONSUMO) {
                $acc[$grupo]['bruto'] += $valor;
                $acc[$grupo]['lancamentos']++;
            } else {
                $acc[$grupo]['estorno'] += $valor;
            }
        }

        $itens = [];

        foreach (TipoSaldo::gruposOrdenados() as $grupo) {
            if (! isset($acc[$grupo])) {
                continue;
            }

            $liquido = round(max(0, $acc[$grupo]['bruto'] - $acc[$grupo]['estorno']), 2);

            $itens[] = [
                'chave' => $grupo,
                'label' => TipoSaldo::grupoLabel($grupo),
                'hex' => TipoSaldo::grupoHex($grupo),
                'bruto' => round($acc[$grupo]['bruto'], 2),
                'estorno' => round($acc[$grupo]['estorno'], 2),
                'liquido' => $liquido,
                'lancamentos' => $acc[$grupo]['lancamentos'],
                'pct' => 0.0,
            ];
        }

        $total = array_sum(array_column($itens, 'liquido'));

        usort($itens, fn (array $a, array $b) => $b['liquido'] <=> $a['liquido']);

        return array_map(function (array $item) use ($total) {
            $item['pct'] = $total > 0 ? round($item['liquido'] / $total * 100, 1) : 0.0;

            return $item;
        }, $itens);
    }

    /**
     * Régua mensal em R$ (líquido do mês).
     *
     * ⚠️ Em reais com centavos, não em inteiro: a versão anterior truncava com `(int)` e um mês
     * inteiro de consultas de R$ 0,75 aparecia como zero — "nenhum consumo registrado" numa conta
     * que gastou.
     *
     * @return list<array{chave: string, label: string, valor: float, pct: float}>
     */
    public function mensal(User $user, int $meses = self::MESES_NA_REGUA): array
    {
        $hoje = CarbonImmutable::now();
        $inicio = $hoje->startOfMonth()->subMonths($meses - 1);

        $porMes = [];

        foreach ($this->linhas($user, $inicio, $hoje->endOfMonth()) as $linha) {
            $meta = TipoSaldo::meta($linha->type);

            if (! in_array($meta['natureza'], [TipoSaldo::NATUREZA_CONSUMO, TipoSaldo::NATUREZA_ESTORNO], true)) {
                continue;
            }

            $chave = CarbonImmutable::parse($linha->created_at)->format('Y-m');
            $porMes[$chave] ??= 0.0;
            $porMes[$chave] += $meta['natureza'] === TipoSaldo::NATUREZA_CONSUMO
                ? abs((float) $linha->amount)
                : -abs((float) $linha->amount);
        }

        $serie = [];

        for ($i = 0; $i < $meses; $i++) {
            $mes = $inicio->addMonths($i);
            $chave = $mes->format('Y-m');
            $serie[] = [
                'chave' => $chave,
                'label' => self::MESES_CURTOS[(int) $mes->month - 1].'/'.$mes->format('y'),
                'valor' => round(max(0, $porMes[$chave] ?? 0.0), 2),
                'pct' => 0.0,
            ];
        }

        $max = max(array_column($serie, 'valor') ?: [0.0]);

        return array_map(function (array $mes) use ($max) {
            $mes['pct'] = $max > 0 ? round($mes['valor'] / $max * 100, 1) : 0.0;

            return $mes;
        }, $serie);
    }

    /**
     * Linhas do extrato prontas para a tabela, com rótulo, cor e link para a origem.
     *
     * `total` é o que existe no período e `linhas` é o pedaço mostrado: sem os dois, uma tabela
     * cortada no limite parece o extrato inteiro e some com o resto sem avisar.
     *
     * @return array{total: int, exibindo: int, linhas: list<array{data: \Illuminate\Support\Carbon,
     *               tipo: string, label: string, hex: string, natureza: string, descricao: string,
     *               valor: float, saldo_apos: ?float, href: ?string}>}
     */
    public function extrato(User $user, ?CarbonImmutable $inicio, ?CarbonImmutable $fim, int $limite = 30): array
    {
        $todas = $this->linhas($user, $inicio, $fim);

        $linhas = $todas
            ->take($limite)
            ->map(function (SaldoTransacao $linha) {
                $meta = TipoSaldo::meta($linha->type);

                return [
                    'data' => $linha->created_at,
                    'tipo' => (string) $linha->type,
                    'label' => $meta['label'],
                    'hex' => $meta['hex'],
                    'natureza' => $meta['natureza'],
                    'descricao' => $this->descricao($linha, $meta['label']),
                    'valor' => (float) $linha->amount,
                    'saldo_apos' => $linha->balance_after === null ? null : (float) $linha->balance_after,
                    'href' => $this->origemHref($linha),
                ];
            })
            ->values()
            ->all();

        return ['total' => $todas->count(), 'exibindo' => count($linhas), 'linhas' => $linhas];
    }

    /**
     * Descrição legível. O débito de consulta nasceu sem descrição por muito tempo (o débito
     * acontece ANTES de o lote existir), então a linha antiga cai no rótulo do tipo em vez de
     * exibir célula vazia.
     */
    private function descricao(SaldoTransacao $linha, string $fallback): string
    {
        $descricao = trim((string) $linha->description);

        return $descricao !== '' ? $descricao : $fallback;
    }

    /** Link para a origem, quando o registro tem tela própria. */
    private function origemHref(SaldoTransacao $linha): ?string
    {
        if ($linha->source_id === null) {
            return null;
        }

        return match ($linha->source_type) {
            \App\Models\ConsultaLote::class => '/app/consulta/lote/'.$linha->source_id,
            \App\Models\Processo::class => '/app/processos/'.$linha->source_id,
            default => null,
        };
    }

    /**
     * Linhas cruas do ledger do dono da conta, memoizadas por período: `resumo`, `porProduto` e
     * `extrato` leem a mesma janela e não precisam de três queries iguais.
     *
     * @return Collection<int, SaldoTransacao>
     */
    private function linhas(User $user, ?CarbonImmutable $inicio, ?CarbonImmutable $fim): Collection
    {
        $ownerId = $user->accountOwner()->id;
        $memo = $ownerId.'|'.($inicio?->toDateTimeString() ?? '-').'|'.($fim?->toDateTimeString() ?? '-');

        return $this->memo[$memo] ??= SaldoTransacao::query()
            ->where('user_id', $ownerId)
            ->when($inicio !== null, fn ($q) => $q->where('created_at', '>=', $inicio))
            ->when($fim !== null, fn ($q) => $q->where('created_at', '<=', $fim))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();
    }

    /** @var array<string, Collection<int, SaldoTransacao>> */
    private array $memo = [];
}
