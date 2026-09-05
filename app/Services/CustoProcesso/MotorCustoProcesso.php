<?php

namespace App\Services\CustoProcesso;

use App\Models\ItemCustoProcesso;

/**
 * Motor do Cálculo de Custo de Processo. Ver docs/produtos/calculos/custo-processo.md.
 *
 * O QUE ELE FAZ: soma linhas de custo ao longo de um período. Nada além disso.
 *
 * O QUE ELE DELIBERADAMENTE NÃO FAZ: inferir aproveitamento de tempo do
 * escritório. Não existe aqui taxa de ocupação, hora faturável, rateio
 * automático de overhead nem custo-hora derivado de salário + encargos. Esses
 * números dependem da realidade de cada banca e a calculadora não tem como
 * saber — ela oferece os campos, o usuário informa quanto custa cada coisa.
 * O único ajuste de proporção é `alocacao_pct`, que é botão do usuário.
 *
 * Invariante: DINHEIRO É INTEIRO EM CENTAVOS. Os multiplicadores de tempo são
 * float (4,33 semanas/mês não é inteiro), então cada linha arredonda uma única
 * vez, no fim; o total é a soma de linhas já arredondadas — assim o que a tela
 * mostra linha a linha fecha exatamente com o total, sem centavo órfão.
 */
class MotorCustoProcesso
{
    public const DIAS_UTEIS_MES_PADRAO = 21;

    public const SEMANAS_MES_PADRAO = 4.33;

    /** Teto do período. Estimativa de processo além disso é chute, não cálculo. */
    public const DURACAO_MAXIMA_MESES = 600;

    public const CATEGORIA_LABEL = [
        'equipe' => 'Equipe',
        'escritorio' => 'Escritório',
        'deslocamento' => 'Deslocamento',
        'judicial' => 'Custos judiciais',
        'outros' => 'Outros',
    ];

    public const TIPO_LABEL = [
        'hora' => 'Por hora',
        'recorrente' => 'Mensal',
        'avulso' => 'Avulso',
    ];

    public const FREQUENCIA_LABEL = [
        'dia' => 'por dia',
        'semana' => 'por semana',
        'mes' => 'por mês',
        'total' => 'no total',
    ];

    /**
     * @param  array<string,mixed>  $in  payload do formulário (ver SalvarCalculoCustoProcessoRequest)
     * @return array<string,mixed>
     */
    public function calcular(array $in): array
    {
        $duracao = $this->inteiroMin($in['duracao_meses'] ?? 12, 1);
        $duracao = min($duracao, self::DURACAO_MAXIMA_MESES);

        $diasUteis = $this->inteiroMin($in['dias_uteis_mes'] ?? self::DIAS_UTEIS_MES_PADRAO, 1);
        $semanas = (float) ($in['semanas_mes'] ?? self::SEMANAS_MES_PADRAO);
        if ($semanas <= 0) {
            $semanas = self::SEMANAS_MES_PADRAO;
        }

        $linhas = [];
        $fluxo = array_fill(1, $duracao, 0);
        $avisos = [];

        foreach (array_values($in['itens'] ?? []) as $i => $item) {
            $linha = $this->linha($item, $duracao, $diasUteis, $semanas);
            $linha['ordem'] = $i;
            $linhas[] = $linha;

            $this->distribuir($fluxo, $linha, $duracao);

            if ($linha['recortado']) {
                $avisos[] = sprintf(
                    '"%s" começa no mês %d e foi limitada a %d %s: o período do processo tem %d.',
                    $linha['descricao'] !== '' ? $linha['descricao'] : 'Linha '.($i + 1),
                    $linha['mes_inicio'],
                    $linha['meses_efetivos'],
                    $linha['meses_efetivos'] === 1 ? 'mês' : 'meses',
                    $duracao,
                );
            }
        }

        $total = array_sum(array_column($linhas, 'total_cents'));
        $reembolsavel = array_sum(array_map(
            fn ($l) => $l['reembolsavel'] ? $l['total_cents'] : 0,
            $linhas,
        ));

        return [
            'duracao_meses' => $duracao,
            'dias_uteis_mes' => $diasUteis,
            'semanas_mes' => $semanas,
            'linhas' => $linhas,
            'por_categoria' => $this->porCategoria($linhas, $total),
            'horas_totais' => round(array_sum(array_column($linhas, 'horas_totais')), 2),
            'total_cents' => (int) $total,
            'total_reembolsavel_cents' => (int) $reembolsavel,
            'custo_liquido_cents' => (int) ($total - $reembolsavel),
            // Média, não parcela: o fluxo mensal abaixo mostra a distribuição real.
            'media_mensal_cents' => (int) round($total / $duracao),
            'fluxo_mensal' => $this->fluxo($fluxo),
            'avisos' => $avisos,
        ];
    }

    /**
     * Uma linha de custo. Devolve a conta inteira aberta — a tela e o PDF
     * mostram `detalhe` para o usuário conferir sem refazer a multiplicação.
     *
     * @param  array<string,mixed>  $item
     * @return array<string,mixed>
     */
    private function linha(array $item, int $duracao, int $diasUteis, float $semanas): array
    {
        $tipo = in_array($item['tipo'] ?? null, ItemCustoProcesso::TIPOS, true) ? $item['tipo'] : 'avulso';
        $categoria = in_array($item['categoria'] ?? null, ItemCustoProcesso::CATEGORIAS, true) ? $item['categoria'] : 'outros';
        $frequencia = in_array($item['frequencia'] ?? null, ItemCustoProcesso::FREQUENCIAS, true) ? $item['frequencia'] : 'mes';

        $quantidade = max(0.0, (float) ($item['quantidade'] ?? 1));
        $horas = max(0.0, (float) ($item['horas'] ?? 0));
        $valorUnit = max(0, (int) ($item['valor_unit_cents'] ?? 0));
        $alocacao = min(100.0, max(0.0, (float) ($item['alocacao_pct'] ?? 100)));

        // Mês de início fora do período seria uma linha silenciosamente zerada;
        // grudar no último mês mantém o custo visível e gera aviso.
        $mesInicioBruto = $this->inteiroMin($item['mes_inicio'] ?? 1, 1);
        $mesInicio = min($mesInicioBruto, $duracao);
        $restante = $duracao - $mesInicio + 1;

        $mesesPedidos = isset($item['meses']) && $item['meses'] !== null && $item['meses'] !== ''
            ? $this->inteiroMin($item['meses'], 1)
            : $restante;
        $meses = min($mesesPedidos, $restante);

        $recortado = $mesInicioBruto !== $mesInicio || $meses !== $mesesPedidos;

        $horasTotais = 0.0;
        $bruto = 0.0;

        if ($tipo === 'hora') {
            $ocorrencias = match ($frequencia) {
                'dia' => $diasUteis * $meses,
                'semana' => $semanas * $meses,
                'mes' => $meses,
                default => 1, // 'total': o usuário já informou o esforço fechado.
            };
            $horasTotais = $quantidade * $horas * $ocorrencias;
            $bruto = $horasTotais * $valorUnit;
        } elseif ($tipo === 'recorrente') {
            $bruto = $quantidade * $valorUnit * $meses;
        } else {
            $bruto = $quantidade * $valorUnit;
        }

        $brutoCents = (int) round($bruto);
        $totalCents = (int) round($brutoCents * $alocacao / 100);

        return [
            'categoria' => $categoria,
            'categoria_label' => self::CATEGORIA_LABEL[$categoria],
            'descricao' => trim((string) ($item['descricao'] ?? '')),
            'tipo' => $tipo,
            'tipo_label' => self::TIPO_LABEL[$tipo],
            'quantidade' => $quantidade,
            'horas' => $horas,
            'frequencia' => $tipo === 'hora' ? $frequencia : null,
            'valor_unit_cents' => $valorUnit,
            'mes_inicio' => $mesInicio,
            'meses_efetivos' => $tipo === 'avulso' ? 1 : $meses,
            'recortado' => $recortado,
            'alocacao_pct' => $alocacao,
            'reembolsavel' => (bool) ($item['reembolsavel'] ?? false),
            'horas_totais' => round($horasTotais, 2),
            'bruto_cents' => $brutoCents,
            'total_cents' => $totalCents,
            'detalhe' => $this->detalhe($tipo, $frequencia, $quantidade, $horas, $valorUnit, $meses, $diasUteis, $semanas, $horasTotais),
        ];
    }

    /**
     * Memória da linha em uma frase. É o que separa "confie no total" de
     * "confira o total": o usuário lê e refaz a conta de cabeça.
     */
    private function detalhe(
        string $tipo,
        string $frequencia,
        float $quantidade,
        float $horas,
        int $valorUnit,
        int $meses,
        int $diasUteis,
        float $semanas,
        float $horasTotais,
    ): string {
        $qtd = $this->numero($quantidade);
        $porHora = $this->reais($valorUnit).'/h';

        if ($tipo === 'hora') {
            $base = $qtd.' × '.$this->numero($horas).' h '.self::FREQUENCIA_LABEL[$frequencia];

            $base .= match ($frequencia) {
                'dia' => ' × '.$diasUteis.' dias × '.$meses.' '.$this->mes($meses),
                'semana' => ' × '.$this->numero($semanas).' semanas × '.$meses.' '.$this->mes($meses),
                'mes' => ' × '.$meses.' '.$this->mes($meses),
                default => '',
            };

            return $base.' = '.$this->numero($horasTotais).' h × '.$porHora;
        }

        if ($tipo === 'recorrente') {
            return $qtd.' × '.$this->reais($valorUnit).'/mês × '.$meses.' '.$this->mes($meses);
        }

        return $qtd.' × '.$this->reais($valorUnit);
    }

    /**
     * Espalha o custo da linha pelos meses que ela ocupa. Avulso cai inteiro no
     * mês de início (é desembolso pontual); hora e recorrente diluem por igual.
     *
     * @param  array<int,int>  $fluxo
     * @param  array<string,mixed>  $linha
     */
    private function distribuir(array &$fluxo, array $linha, int $duracao): void
    {
        $inicio = $linha['mes_inicio'];
        $total = $linha['total_cents'];

        if ($linha['tipo'] === 'avulso' || $linha['frequencia'] === 'total' || $linha['meses_efetivos'] <= 1) {
            $fluxo[$inicio] += $total;

            return;
        }

        $meses = $linha['meses_efetivos'];
        $porMes = intdiv($total, $meses);
        // A sobra da divisão inteira vai no primeiro mês em vez de sumir: sem
        // isso a soma do fluxo não bateria com o total do cálculo.
        $sobra = $total - ($porMes * $meses);

        for ($m = 0; $m < $meses; $m++) {
            $mes = $inicio + $m;
            if ($mes > $duracao) {
                break;
            }
            $fluxo[$mes] += $porMes + ($m === 0 ? $sobra : 0);
        }
    }

    /**
     * @param  list<array<string,mixed>>  $linhas
     * @return list<array<string,mixed>>
     */
    private function porCategoria(array $linhas, int $total): array
    {
        $saida = [];

        foreach (array_keys(self::CATEGORIA_LABEL) as $categoria) {
            $doGrupo = array_values(array_filter($linhas, fn ($l) => $l['categoria'] === $categoria));
            if ($doGrupo === []) {
                continue;
            }

            $soma = (int) array_sum(array_column($doGrupo, 'total_cents'));
            $saida[] = [
                'categoria' => $categoria,
                'label' => self::CATEGORIA_LABEL[$categoria],
                'linhas' => count($doGrupo),
                'horas' => round(array_sum(array_column($doGrupo, 'horas_totais')), 2),
                'total_cents' => $soma,
                'pct' => $total > 0 ? round($soma * 100 / $total, 1) : 0.0,
            ];
        }

        return $saida;
    }

    /**
     * @param  array<int,int>  $fluxo
     * @return list<array{mes:int,total_cents:int,acumulado_cents:int}>
     */
    private function fluxo(array $fluxo): array
    {
        $saida = [];
        $acumulado = 0;

        foreach ($fluxo as $mes => $valor) {
            $acumulado += $valor;
            $saida[] = [
                'mes' => $mes,
                'total_cents' => (int) $valor,
                'acumulado_cents' => (int) $acumulado,
            ];
        }

        return $saida;
    }

    private function inteiroMin(mixed $valor, int $min): int
    {
        return max($min, (int) $valor);
    }

    private function mes(int $n): string
    {
        return $n === 1 ? 'mês' : 'meses';
    }

    private function numero(float $n): string
    {
        // Sem casas quando é redondo: "3 pessoas", não "3,00 pessoas".
        return floor($n) === $n
            ? number_format($n, 0, ',', '.')
            : rtrim(rtrim(number_format($n, 2, ',', '.'), '0'), ',');
    }

    private function reais(int $cents): string
    {
        return 'R$ '.number_format($cents / 100, 2, ',', '.');
    }
}
