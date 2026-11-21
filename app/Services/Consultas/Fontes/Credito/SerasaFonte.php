<?php

namespace App\Services\Consultas\Fontes\Credito;

use App\Services\Consultas\Fontes\FonteAppConsultaAiBase;
use App\Support\Consultas\ExigeDeposito;

/**
 * Serasa Premium v3 (AppConsultaAi `credito/serasa-premium-v3`, entrada por DOCUMENTO, PF e PJ):
 * score, restrições por natureza, titular e vínculos societários. Lê `data.organizado`.
 *
 * Fonte sensível (`advocacia.fontes_sensiveis`) e atrás do primeiro depósito, como `cadastro_quod`.
 * Fora de `fontes_publicas_liberadas`: não está à venda. Chave ausente fica `null` (a origem não
 * disse nada), nunca `false`. Veredito: `resumo.tem_restricao` verdadeiro = `Positiva`; falso =
 * `Negativa`; sem o dado = `INDETERMINADO`.
 */
class SerasaFonte extends FonteAppConsultaAiBase
{
    private const MAX_REGISTROS = 30;

    private const MAX_SOCIOS = 30;

    public function chave(): string
    {
        return 'serasa';
    }

    public function slug(): string
    {
        return 'credito/serasa-premium-v3';
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.serasa', 4.00);
    }

    protected function lerOrganizado(): bool
    {
        return true;
    }

    public function aplicavelPara(array $alvo): bool
    {
        return parent::aplicavelPara($alvo)
            && ! ExigeDeposito::bloqueada($this->chave(), isset($alvo['user_id']) ? (int) $alvo['user_id'] : null);
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return ExigeDeposito::bloqueada($this->chave(), isset($alvo['user_id']) ? (int) $alvo['user_id'] : null)
            ? ExigeDeposito::MOTIVO
            : parent::motivoIndisponivel($alvo);
    }

    public function colunasComprovante(): array
    {
        return [
            'categoria' => 'Tipo',
            'credor' => 'Credor',
            'data' => 'Data',
            'valor' => 'Valor',
        ];
    }

    protected function mapearSucesso(array $o): array
    {
        $resumo = is_array($o['resumo'] ?? null) ? $o['resumo'] : null;
        $score = is_array($o['score'] ?? null) ? $o['score'] : null;
        $restricoes = is_array($o['restricoes'] ?? null) ? $o['restricoes'] : null;

        $tipos = [
            'pefin' => $this->categoria($restricoes, 'pefin'),
            'refin' => $this->categoria($restricoes, 'refin'),
            'protestos' => $this->categoria($restricoes, 'protestos'),
            'acoes_judiciais' => $this->categoria($restricoes, 'acoes_judiciais'),
            'cheques' => $this->categoria($restricoes, 'cheques_sem_fundo', 'bounced_check'),
            'dividas_vencidas' => $this->categoria($restricoes, 'dividas_vencidas'),
        ];

        $temRestricao = $resumo['tem_restricao'] ?? null;
        if (! is_bool($temRestricao)) {
            $consta = array_filter(array_column(array_filter($tipos), 'consta'), fn ($c) => $c !== null);
            $temRestricao = $consta === [] ? null : in_array(true, $consta, true);
        }

        if ($temRestricao === null && $score === null) {
            return ['status' => 'INDETERMINADO', 'mensagem' => 'A origem respondeu sem score nem resumo de restrições.'];
        }

        $titular = is_array($o['titular'] ?? null) ? $o['titular'] : null;
        $consulta = is_array($o['consulta'] ?? null) ? $o['consulta'] : null;
        $socios = $this->socios($o['socios'] ?? null);
        $registros = $this->registros($tipos);
        $apont = $this->inteiro($resumo['total_ocorrencias'] ?? null);

        $bloco = [
            'status' => $temRestricao === null ? 'INDETERMINADO' : ($temRestricao ? 'Positiva' : 'Negativa'),
            'nada_consta' => $temRestricao === null ? null : ! $temRestricao,
            'score' => $score === null ? null : [
                'valor' => $this->inteiro($score['valor'] ?? null),
                'faixa' => $this->texto($score['nivel_risco'] ?? null),
                'escala' => ['minimo' => $this->inteiro($score['minimo'] ?? null), 'maximo' => $this->inteiro($score['maximo'] ?? null)],
                'probabilidade' => $this->texto($score['probabilidade_inadimplencia'] ?? null),
            ],
            'resumo' => $resumo === null && $temRestricao === null ? null : [
                'tem_restricao' => $temRestricao,
                'total_dividas' => $this->inteiro($resumo['valor_total_cents'] ?? null),
                'apontamentos' => $apont,
                'protestos' => $tipos['protestos']['quantidade'] ?? null,
                'mais_recente' => $this->texto($resumo['mais_recente'] ?? null),
            ],
            'restricoes' => $restricoes === null ? null : $tipos,
            'titular' => $titular === null && $consulta === null ? null : [
                'nome' => $this->texto($titular['nome'] ?? $consulta['nome'] ?? null),
                'documento' => $this->texto($titular['documento'] ?? $consulta['documento'] ?? null),
                'nascimento' => $this->texto($titular['nascimento'] ?? null),
                'situacao_cadastral' => $this->texto($consulta['situacao_cadastral'] ?? null),
            ],
            'consultas_ao_documento' => is_array($o['consultas_ao_documento'] ?? null) ? $o['consultas_ao_documento'] : null,
            'socios' => $socios,
            'total_socios' => $this->inteiro($o['socios_resumo']['total'] ?? null) ?? ($socios === null ? null : count($socios)),
            'total_registros' => count($registros),
            'registros' => $registros,
            'mensagem' => match ($temRestricao) {
                true => 'Restrições encontradas no bureau'.($apont !== null ? ": {$apont} apontamento(s)." : '.'),
                false => 'Nada consta de restrição no bureau para este documento.',
                default => 'Score obtido, sem o resumo de restrições.',
            },
        ];

        return $bloco;
    }

    /** Primeira chave presente em `restricoes` ou em `restricoes.outras`. */
    private function categoria(?array $restricoes, string ...$chaves): ?array
    {
        foreach ($chaves as $chave) {
            $c = $restricoes[$chave] ?? $restricoes['outras'][$chave] ?? null;
            if (is_array($c)) {
                $regs = [];
                foreach (is_array($c['registros'] ?? null) ? $c['registros'] : [] as $r) {
                    if (is_array($r)) {
                        $regs[] = [
                            'credor' => $this->texto($r['credor'] ?? null),
                            'valor_centavos' => $this->inteiro($r['valor_cents'] ?? null),
                            'data' => $this->texto($r['data'] ?? null),
                            'situacao' => $this->texto($r['situacao'] ?? null),
                        ];
                    }
                }

                return [
                    'consta' => is_bool($c['consta'] ?? null) ? $c['consta'] : null,
                    'quantidade' => $this->inteiro($c['quantidade'] ?? null),
                    'valor_total_centavos' => $this->inteiro($c['valor_total_cents'] ?? null),
                    'registros' => $regs,
                ];
            }
        }

        return null;
    }

    /** @return list<array{categoria: string, credor: ?string, data: ?string, valor: ?string}> */
    private function registros(array $tipos): array
    {
        $linhas = [];
        foreach ($tipos as $nome => $t) {
            foreach ($t['registros'] ?? [] as $r) {
                if (count($linhas) >= self::MAX_REGISTROS) {
                    break 2;
                }
                $linhas[] = [
                    'categoria' => $nome,
                    'credor' => $r['credor'],
                    'data' => $r['data'],
                    'valor' => $r['valor_centavos'] === null ? null : 'R$ '.number_format($r['valor_centavos'] / 100, 2, ',', '.'),
                ];
            }
        }

        return $linhas;
    }

    private function socios(mixed $lista): ?array
    {
        if (! is_array($lista)) {
            return null;
        }
        $saida = [];
        foreach ($lista as $s) {
            if (is_array($s) && count($saida) < self::MAX_SOCIOS) {
                $saida[] = [
                    'nome' => $this->texto($s['nome'] ?? null),
                    'documento' => $this->texto($s['documento'] ?? null),
                    'participacao' => $this->texto($s['participacao'] ?? null),
                    'situacao' => $this->texto($s['situacao'] ?? null),
                    'uf' => $this->texto($s['uf'] ?? null),
                    'tem_restricao' => is_bool($s['tem_restricao'] ?? null) ? $s['tem_restricao'] : null,
                ];
            }
        }

        return $saida;
    }

    private function inteiro(mixed $v): ?int
    {
        return is_numeric($v) ? (int) $v : null;
    }
}
