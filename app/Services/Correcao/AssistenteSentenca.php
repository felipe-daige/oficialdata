<?php

namespace App\Services\Correcao;

use Carbon\Carbon;
use Illuminate\Validation\Rule;

/**
 * Traduz as respostas do assistente em etapas no payload que o editor avançado manda — o motor não
 * sabe que existe assistente. É aqui, e só aqui, que "particular, dano moral, citação em…, intimado
 * e não pagou" vira fases, lançamento, multa e honorários: o JS não conhece regra jurídica.
 *
 * Spec: docs/produtos/calculos/assistente.md (§5).
 */
final class AssistenteSentenca
{
    public const VERSAO = 1;

    private const INDICES = ['inpc', 'ipca', 'igpm', 'igpdi', 'inccdi', 'ipcae', 'selic', 'poupanca', 'tr', 'cdi', 'tjlp', 'nenhum'];

    private const CASOS = [
        'dano_moral' => 'dano moral',
        'dano_material' => 'dano material',
        'outro' => 'valor da condenação',
    ];

    /**
     * Sugestões de autocompletar para a descrição da custa — o usuário descreve com as próprias
     * palavras; nada aqui é obrigatório (arts. 82, §2º, e 84 do CPC).
     */
    public const SUGESTOES_CUSTAS = [
        'Custas iniciais', 'Custas de preparo recursal', 'Porte de remessa e retorno',
        'Honorários periciais', 'Honorários do assistente técnico', 'Diligência de oficial de justiça',
        'Custas de distribuição da carta precatória', 'Publicação de edital', 'Emolumentos de certidão',
    ];

    /** Sugestões de autocompletar para a descrição da verba — nunca obrigatórias. */
    public const SUGESTOES_VERBAS = [
        'Indenização por danos morais', 'Indenização por danos materiais', 'Lucros cessantes',
        'Danos emergentes', 'Restituição de valores pagos', 'Repetição do indébito em dobro',
        'Aluguéis vencidos', 'Diferenças salariais', 'Multa contratual', 'Astreintes',
        'Custas iniciais', 'Custas de preparo recursal', 'Honorários periciais',
        'Depósito judicial', 'Pagamento parcial',
    ];

    /** Formato antigo (lista fechada) — só para ler cálculos salvos antes da descrição livre. */
    public const TIPOS_CUSTAS = [
        'iniciais' => 'Custas iniciais',
        'preparo' => 'Preparo de recurso',
        'pericia' => 'Honorários periciais',
        'diligencia' => 'Diligência de oficial de justiça',
        'outra' => 'Outra despesa',
    ];

    /** @return array<string,mixed> */
    public static function regras(): array
    {
        $r = 'respostas_assistente.respostas.';
        $sentenca = 'required_if:respostas_assistente.fluxo,sentenca';
        $semCustas = 'exclude_unless:'.$r.'tem_custas,true';

        return [
            'respostas_assistente' => ['nullable', 'array'],
            'respostas_assistente.versao' => ['required_with:respostas_assistente', Rule::in([self::VERSAO])],
            'respostas_assistente.fluxo' => ['required_with:respostas_assistente', Rule::in(['sentenca', 'atualizacao'])],
            'respostas_assistente.etapa' => ['nullable', 'string', 'max:32'],
            'respostas_assistente.respostas' => ['required_with:respostas_assistente', 'array'],

            $r.'pagamento' => ['nullable', Rule::in(['unico', 'parcelado'])],
            $r.'quantidade_parcelas' => ['exclude_unless:'.$r.'pagamento,parcelado', 'required', 'integer', 'min:2', 'max:100', 'lte:'.$r.'valor_cents'],
            $r.'primeiro_vencimento' => ['exclude_if:'.$r.'personalizar_vencimentos,true', 'exclude_unless:'.$r.'pagamento,parcelado', 'required', 'date_format:Y-m-d', 'after_or_equal:'.$r.'data_base'],
            $r.'personalizar_vencimentos' => ['nullable', 'boolean'],
            $r.'vencimentos' => ['exclude_unless:'.$r.'pagamento,parcelado', 'exclude_unless:'.$r.'personalizar_vencimentos,true', 'required', 'array', 'list', 'min:2', 'max:100'],
            $r.'vencimentos.*' => ['exclude_unless:'.$r.'pagamento,parcelado', 'exclude_unless:'.$r.'personalizar_vencimentos,true', 'required', 'date_format:Y-m-d', 'after_or_equal:'.$r.'data_base'],
            $r.'processo_id' => ['nullable', 'integer'],
            // Formato com `verbas` (lista livre) dispensa o valor único do formato antigo.
            $r.'valor_cents' => ['exclude_without:respostas_assistente', 'required_without:'.$r.'verbas', 'nullable', 'integer', 'min:1'],
            $r.'data_base' => ['exclude_without:respostas_assistente', 'required_without:'.$r.'verbas', 'nullable', 'date'],
            $r.'data_calculo' => ['required_with:respostas_assistente', 'date',
                Rule::when(fn ($in) => filled(data_get($in, 'respostas_assistente.respostas.data_base')) && data_get($in, 'respostas_assistente.respostas.pagamento') !== 'parcelado', ['after:'.$r.'data_base'])],

            $r.'verbas' => ['nullable', 'array', 'min:1', 'max:100', function (string $attr, mixed $verbas, \Closure $fail): void {
                $temPrincipal = collect(is_array($verbas) ? $verbas : [])
                    ->contains(fn ($v) => ($v['natureza'] ?? null) === 'principal' && ($v['situacao'] ?? null) === 'devido');
                if (! $temPrincipal) {
                    $fail('Inclua ao menos um valor a receber, além das custas e dos pagamentos.');
                }
            }],
            $r.'verbas.*.descricao' => ['required', 'string', 'max:150'],
            $r.'verbas.*.natureza' => ['required', Rule::in(['principal', 'custas'])],
            $r.'verbas.*.situacao' => ['required', Rule::in(['devido', 'pago'])],
            $r.'verbas.*.valor_cents' => ['required', 'integer', 'min:1'],
            $r.'verbas.*.data_correcao' => ['required', 'date', 'before_or_equal:'.$r.'data_calculo'],
            $r.'verbas.*.data_juros' => ['nullable', 'date'],
            $r.'custas_base_523' => ['nullable', 'boolean'],

            $r.'reu' => [$sentenca, 'nullable', Rule::in(['particular', 'fazenda'])],
            $r.'caso' => ['exclude_with:'.$r.'verbas', $sentenca, 'nullable', Rule::in(array_keys(self::CASOS))],
            $r.'juros_desde' => ['nullable', Rule::in(['citacao', 'evento', 'outra'])],
            $r.'caso_outro' => ['nullable', 'string', 'max:100'],
            $r.'juros_outra' => ['nullable', 'string', 'max:100'],
            $r.'data_juros' => ['nullable', 'date'],
            $r.'sentenca_fixou' => ['nullable', 'boolean'],
            $r.'indice' => ['nullable', Rule::in(self::INDICES)],
            $r.'juros_taxa_mensal' => ['nullable', 'numeric', 'min:0', 'max:100'],
            $r.'virada_legal' => ['nullable', 'boolean'],
            $r.'intimado_523' => ['nullable', 'boolean'],
            $r.'data_intimacao' => ['nullable', 'date'],
            $r.'sucumbencia' => ['nullable', Rule::in(['nao', 'percentual', 'fixo'])],
            $r.'sucumbencia_pct' => ['nullable', 'numeric', 'min:0', 'max:100'],
            $r.'sucumbencia_fixo_cents' => ['nullable', 'integer', 'min:0'],
            $r.'juros' => ['nullable', Rule::in(['nao', 'mensal'])],
            $r.'tem_custas' => ['nullable', 'boolean'],
            // Com "não há custas" a lista é ignorada inteira — a tela guarda os itens para o caso de
            // o usuário voltar ao "sim", e item pela metade ali não pode travar o cálculo.
            $r.'custas' => [$semCustas, 'nullable', 'array', 'max:50'],
            $r.'custas.*.tipo' => [$semCustas, 'nullable', Rule::in(array_keys(self::TIPOS_CUSTAS))],
            $r.'custas.*.descricao' => [$semCustas, 'required_without:'.$r.'custas.*.tipo', 'nullable', 'string', 'max:100'],
            $r.'custas.*.valor_cents' => [$semCustas, 'required', 'integer', 'min:1'],
            $r.'custas.*.data' => [$semCustas, 'required', 'date'],
            $r.'custas_juros' => [$semCustas, 'nullable', Rule::in(['nao', 'pagamento', 'data'])],
            $r.'custas_juros_data' => [$semCustas, 'nullable', 'required_if:'.$r.'custas_juros,data', 'date'],
        ];
    }

    /** @return array<string,string> mensagens de uma linha, na língua de quem usa */
    public static function mensagens(): array
    {
        $r = 'respostas_assistente.respostas.';

        return [
            $r.'primeiro_vencimento.after_or_equal' => 'O primeiro vencimento precisa ser na data do valor ou depois dela.',
            $r.'vencimentos.required' => 'Informe o vencimento de cada parcela.',
            $r.'vencimentos.*.required' => 'Informe o vencimento de cada parcela.',
            $r.'vencimentos.*.date_format' => 'Informe uma data válida para cada parcela.',
            $r.'vencimentos.*.after_or_equal' => 'Os vencimentos precisam ser na data do valor ou depois dela.',
            $r.'quantidade_parcelas.lte' => 'O valor precisa permitir ao menos um centavo por parcela.',
            $r.'quantidade_parcelas.min' => 'Informe entre 2 e 100 parcelas.',
            $r.'quantidade_parcelas.max' => 'Informe entre 2 e 100 parcelas.',
            $r.'data_calculo.after' => 'A data do cálculo precisa ser depois da data do valor.',
            $r.'valor_cents.min' => 'Informe o valor.',
            $r.'valor_cents.required_without' => 'Informe o valor.',
            $r.'data_base.required_without' => 'Informe a data do valor.',
            $r.'verbas.*.descricao.required' => 'Descreva cada verba.',
            $r.'verbas.*.valor_cents.min' => 'Informe o valor de cada verba.',
            $r.'verbas.*.valor_cents.required' => 'Informe o valor de cada verba.',
            $r.'verbas.*.data_correcao.required' => 'Informe a data de correção de cada verba.',
            $r.'verbas.*.data_correcao.before_or_equal' => 'A data de correção de cada verba precisa ser até a data do cálculo.',
            $r.'reu.required_if' => 'Escolha contra quem é a condenação.',
            $r.'caso.required_if' => 'Escolha o tipo de condenação.',
            $r.'custas.*.descricao.required_without' => 'Descreva cada custa ou despesa.',
            $r.'custas.*.valor_cents.min' => 'Informe o valor de cada custa.',
            $r.'custas.*.valor_cents.required' => 'Informe o valor de cada custa.',
            $r.'custas.*.data.required' => 'Informe a data do pagamento de cada custa.',
            $r.'custas_juros_data.required_if' => 'Informe a partir de quando correm os juros das custas.',
        ];
    }

    public static function versaoValida(mixed $salvo): bool
    {
        return is_array($salvo)
            && ($salvo['versao'] ?? null) === self::VERSAO
            && in_array($salvo['fluxo'] ?? null, ['sentenca', 'atualizacao'], true)
            && is_array($salvo['respostas'] ?? null);
    }

    /**
     * @param  array<string,mixed>  $salvo  {versao, fluxo, etapa, respostas} já validado
     * @return array<string,mixed>
     */
    public static function payload(array $salvo): array
    {
        $r = $salvo['respostas'];

        return ($salvo['fluxo'] === 'atualizacao')
            ? self::atualizacao($r)
            : self::sentenca($r);
    }

    /**
     * Formato genérico: cada verba descrita pelo usuário vira um lançamento. Natureza decide o tipo
     * (principal → débito, custas → custas); "pago" vira crédito, que abate. Juros só com data —
     * vazio é "sem juros moratórios"; nas custas, nunca antes do desembolso.
     *
     * @return array<int,array<string,mixed>>
     */
    private static function verbas(array $r): array
    {
        return array_map(function (array $v): array {
            $juros = ! empty($v['data_juros']) ? Carbon::parse($v['data_juros'])->toDateString() : null;
            $data = Carbon::parse($v['data_correcao'])->toDateString();
            $base = ['descricao' => trim($v['descricao']), 'valor_cents' => (int) $v['valor_cents'], 'data' => $data];

            $semJuros = $juros === null ? ['rende_juros' => false] : [];
            if (($v['situacao'] ?? 'devido') === 'pago') {
                return ['tipo' => 'credito'] + $base + ['data_inicio_juros' => $juros] + $semJuros;
            }
            if (($v['natureza'] ?? 'principal') === 'custas') {
                return ['tipo' => 'custas'] + $base + [
                    'data_inicio_juros' => $juros !== null ? max($juros, $data) : null,
                    'rende_juros' => $juros !== null,
                ];
            }

            return ['tipo' => 'debito'] + $base + ['data_inicio_juros' => $juros] + $semJuros;
        }, array_values($r['verbas']));
    }

    /** @return array<string,mixed> */
    private static function sentenca(array $r): array
    {
        $reu = $r['reu'];
        $intimado = (bool) ($r['intimado_523'] ?? false);
        $sucumbencia = $r['sucumbencia'] ?? 'nao';

        if (! empty($r['verbas'])) {
            $lancamentos = self::verbas($r);
        } else {
            // Formato antigo: uma condenação (caso + valor) e a lista de custas à parte.
            $caso = $r['caso'] === 'outro' ? trim($r['caso_outro'] ?? '') : '';
            $descricao = 'Condenação — '.($caso !== '' ? $caso : self::CASOS[$r['caso']]);
            $marcoJuros = $r['juros_desde'] ?? null;
            $detalheJuros = $marcoJuros === 'outra' ? trim($r['juros_outra'] ?? '') : '';
            if ($detalheJuros !== '') {
                $descricao .= ' · Juros desde: '.$detalheJuros;
            }
            $lancamentos = [[
                'tipo' => 'debito',
                'descricao' => $descricao,
                'valor_cents' => (int) $r['valor_cents'],
                'data' => $r['data_base'],
                'data_inicio_juros' => $r['data_juros'] ?? null,
            ], ...self::custas($r)];
        }

        return self::base($r) + [
            'fases' => self::fasesSentenca($reu, $r),
            'lancamentos' => $lancamentos,
            // Custas reembolsáveis entram na base da multa e dos honorários do 523 (REsp 1.757.033),
            // salvo se o usuário tirar.
            'custas_na_base_523' => (bool) ($r['custas_base_523'] ?? true),
            // Art. 523 §1º CPC: multa de 10% e honorários de 10% sobre o débito. Honorários do 523
            // nunca sobre a multa (decisão ii).
            'multa_pct' => $intimado ? 10.0 : 0.0,
            'multa_sobre_juros' => true,
            'pct_cumprimento' => $intimado ? 10.0 : 0.0,
            'tipo_sucumbenciais' => $sucumbencia === 'fixo' ? 'fixo' : 'percentual',
            'pct_sucumbenciais' => $sucumbencia === 'percentual' ? (float) ($r['sucumbencia_pct'] ?? 0) : 0.0,
            'sucumbenciais_fixo_cents' => $sucumbencia === 'fixo' ? (int) ($r['sucumbencia_fixo_cents'] ?? 0) : 0,
        ];
    }

    /**
     * Cada custa vira um lançamento `custas`: o motor corrige desde a data do pagamento e não
     * aplica juros.
     *
     * @return array<int,array<string,mixed>>
     */
    private static function custas(array $r): array
    {
        if (! ($r['tem_custas'] ?? false)) {
            return [];
        }

        // Juros das custas: escolha do usuário. "data" nunca começa antes do pagamento — o
        // Personalizado contaria juros anteriores à data-base (regra da Súm. 54, que não vale aqui).
        $juros = $r['custas_juros'] ?? 'nao';
        $aPartir = $juros === 'data' ? ($r['custas_juros_data'] ?? null) : null;

        return array_map(function (array $c) use ($juros, $aPartir): array {
            // Descrição livre; `tipo` só existe em cálculo salvo no formato antigo.
            $descricao = trim($c['descricao'] ?? '');
            if ($descricao === '' || (($c['tipo'] ?? null) !== null && $c['tipo'] !== 'outra')) {
                $descricao = self::TIPOS_CUSTAS[$c['tipo'] ?? ''] ?? ($descricao !== '' ? $descricao : 'Custas e despesas processuais');
            }
            $lancamento = [
                'tipo' => 'custas',
                'descricao' => $descricao,
                'valor_cents' => (int) $c['valor_cents'],
                'data' => $c['data'],
                'data_inicio_juros' => null,
            ];
            if ($juros === 'pagamento' || ($juros === 'data' && $aPartir)) {
                $lancamento['rende_juros'] = true;
                $lancamento['data_inicio_juros'] = $juros === 'data'
                    ? max(Carbon::parse($aPartir)->toDateString(), Carbon::parse($c['data'])->toDateString())
                    : $c['data'];
            }

            return $lancamento;
        }, array_values($r['custas'] ?? []));
    }

    /** @return array<int,array<string,mixed>> */
    private static function fasesSentenca(string $reu, array $r): array
    {
        if (! ($r['sentenca_fixou'] ?? false)) {
            return PresetSentenca::fases($reu);
        }

        $primeira = [
            'data_inicio' => null,
            'indice' => $r['indice'] ?? 'ipca',
            'juros_taxa_mensal' => (float) ($r['juros_taxa_mensal'] ?? 0),
            'juros_composto' => false,
            'juros_indice' => null,
            'rotulo' => 'Índice e juros fixados na sentença',
        ];

        if (! ($r['virada_legal'] ?? true)) {
            return [$primeira];
        }

        // A virada legal é a 2ª fase do próprio preset — datas e índices vêm de PresetSentenca,
        // nunca repetidos aqui. Particular: Lei 14.905 (última fase). Fazenda: EC 113 (última fase).
        $preset = PresetSentenca::fases($reu);

        return [$primeira, end($preset)];
    }

    /** @return array<string,mixed> */
    private static function atualizacao(array $r): array
    {
        $comJuros = ($r['juros'] ?? 'nao') === 'mensal';

        $lancamentos = [[
            'tipo' => 'debito', 'descricao' => 'Valor',
            'valor_cents' => (int) $r['valor_cents'], 'data' => $r['data_base'],
            'data_inicio_juros' => $comJuros ? ($r['data_juros'] ?? null) : null,
        ]];
        if (($r['pagamento'] ?? 'unico') === 'parcelado') {
            $quantidade = (int) $r['quantidade_parcelas'];
            $valor = (int) $r['valor_cents'];
            $personalizados = (bool) ($r['personalizar_vencimentos'] ?? false);
            $primeiro = $personalizados ? null : Carbon::parse($r['primeiro_vencimento']);
            $lancamentos = [];
            for ($i = 0; $i < $quantidade; $i++) {
                // Sempre a partir do primeiro vencimento: 31/jan, 28/fev, 31/mar.
                $vencimento = $personalizados
                    ? Carbon::parse($r['vencimentos'][$i])
                    : $primeiro->copy()->addMonthsNoOverflow($i);
                $lancamentos[] = [
                    'tipo' => 'debito',
                    'descricao' => 'Parcela '.($i + 1).'/'.$quantidade.' — vencimento '.$vencimento->format('d/m/Y'),
                    'valor_cents' => intdiv($valor, $quantidade) + ($i < $valor % $quantidade ? 1 : 0),
                    'data' => $r['data_base'],
                    'data_inicio_juros' => $comJuros ? ($r['data_juros'] ?? null) : null,
                    'data_fim' => $vencimento->toDateString(),
                ];
            }
            $r['data_calculo'] = $vencimento->toDateString();
        }

        return self::base($r) + [
            'fases' => [[
                'data_inicio' => null,
                'indice' => $r['indice'] ?? 'ipca',
                'juros_taxa_mensal' => $comJuros ? (float) ($r['juros_taxa_mensal'] ?? 0) : 0.0,
                'juros_composto' => false,
                'juros_indice' => null,
                'rotulo' => null,
            ]],
            'lancamentos' => $lancamentos,
            'custas_na_base_523' => false,
            'multa_pct' => 0.0,
            'multa_sobre_juros' => true,
            'pct_cumprimento' => 0.0,
            'tipo_sucumbenciais' => 'percentual',
            'pct_sucumbenciais' => 0.0,
            'sucumbenciais_fixo_cents' => 0,
        ];
    }

    /** Campos fixos dos dois fluxos. @return array<string,mixed> */
    private static function base(array $r): array
    {
        return [
            'regime' => 'personalizado',
            'indice_correcao' => null,
            'juros_taxa_mensal' => null,
            'juros_composto' => false,
            'valor_causa_base_cents' => 0,
            'data_correcao' => Carbon::parse($r['data_calculo'])->toDateString(),
            'honorarios_sobre_multa' => false,
            'tipo_contratados' => 'percentual',
            'pct_contratados' => 0.0,
            'contratados_fixo_cents' => 0,
        ];
    }
}
