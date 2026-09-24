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

    private const INDICES = ['inpc', 'ipca', 'igpm', 'igpdi', 'inccdi', 'ipcae', 'selic', 'poupanca', 'tr', 'cdi', 'tjlp'];

    private const CASOS = [
        'dano_moral' => 'dano moral',
        'dano_material' => 'dano material',
        'outro' => 'valor da condenação',
    ];

    /** @return array<string,mixed> */
    public static function regras(): array
    {
        $r = 'respostas_assistente.respostas.';
        $sentenca = 'required_if:respostas_assistente.fluxo,sentenca';

        return [
            'respostas_assistente' => ['nullable', 'array'],
            'respostas_assistente.versao' => ['required_with:respostas_assistente', Rule::in([self::VERSAO])],
            'respostas_assistente.fluxo' => ['required_with:respostas_assistente', Rule::in(['sentenca', 'atualizacao'])],
            'respostas_assistente.etapa' => ['nullable', 'string', 'max:32'],
            'respostas_assistente.respostas' => ['required_with:respostas_assistente', 'array'],

            $r.'processo_id' => ['nullable', 'integer'],
            $r.'valor_cents' => ['required_with:respostas_assistente', 'integer', 'min:1'],
            $r.'data_base' => ['required_with:respostas_assistente', 'date'],
            $r.'data_calculo' => ['required_with:respostas_assistente', 'date', 'after:'.$r.'data_base'],

            $r.'reu' => [$sentenca, 'nullable', Rule::in(['particular', 'fazenda'])],
            $r.'caso' => [$sentenca, 'nullable', Rule::in(array_keys(self::CASOS))],
            $r.'juros_desde' => ['nullable', Rule::in(['citacao', 'evento', 'outra'])],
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
        ];
    }

    /** @return array<string,string> mensagens de uma linha, na língua de quem usa */
    public static function mensagens(): array
    {
        $r = 'respostas_assistente.respostas.';

        return [
            $r.'data_calculo.after' => 'A data do cálculo precisa ser depois da data do valor.',
            $r.'valor_cents.min' => 'Informe o valor.',
            $r.'valor_cents.required_with' => 'Informe o valor.',
            $r.'data_base.required_with' => 'Informe a data do valor.',
            $r.'reu.required_if' => 'Escolha contra quem é a condenação.',
            $r.'caso.required_if' => 'Escolha o tipo de condenação.',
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

    /** @return array<string,mixed> */
    private static function sentenca(array $r): array
    {
        $reu = $r['reu'];
        $intimado = (bool) ($r['intimado_523'] ?? false);
        $sucumbencia = $r['sucumbencia'] ?? 'nao';

        return self::base($r) + [
            'fases' => self::fasesSentenca($reu, $r),
            'lancamentos' => [[
                'tipo' => 'debito',
                'descricao' => 'Condenação — '.self::CASOS[$r['caso']],
                'valor_cents' => (int) $r['valor_cents'],
                'data' => $r['data_base'],
                'data_inicio_juros' => $r['data_juros'] ?? null,
            ]],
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

        return self::base($r) + [
            'fases' => [[
                'data_inicio' => null,
                'indice' => $r['indice'] ?? 'ipca',
                'juros_taxa_mensal' => $comJuros ? (float) ($r['juros_taxa_mensal'] ?? 0) : 0.0,
                'juros_composto' => false,
                'juros_indice' => null,
                'rotulo' => null,
            ]],
            'lancamentos' => [[
                'tipo' => 'debito',
                'descricao' => 'Valor',
                'valor_cents' => (int) $r['valor_cents'],
                'data' => $r['data_base'],
                'data_inicio_juros' => $comJuros ? ($r['data_juros'] ?? null) : null,
            ]],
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
