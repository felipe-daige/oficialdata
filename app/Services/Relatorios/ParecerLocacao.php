<?php

namespace App\Services\Relatorios;

use App\Models\RelatorioPedido;

/**
 * O parecer de locação do R4 (§5 de docs/produtos/relatorios/r4-inquilino.md) — por REGRA, nunca
 * por IA. Puro: recebe os fatos já lidos e devolve cor, rótulo e os gatilhos que a acenderam.
 *
 * Diferente do semáforo do R1, aqui o bureau de crédito ACENDE a cor: score, negativação e CCF vêm
 * de base licenciada, com contrato, e são o que o mercado usa para aprovar inquilino (§3.1).
 *
 * 🔴 O score é obrigatório para o verde: sem resposta, indeterminado ou não consultado = amarelo.
 * Já CCF e restrições dos sócios fora do ar NO PEDIDO (`null`) não acendem nada — mesma regra do R1
 * para fonte indisponível; sem ela nenhum relatório sairia verde enquanto a Sollos não as entrega.
 *
 * Fatos (`$f`): tipo_pessoa, aluguel, cadastral_irregular (texto|null), credito {situacao, score,
 * faixa, negativacoes, valor_negativado}, ccf {situacao}|null, restricoes_socios {situacao}|null,
 * renda {situacao, valor}|null (PJ: null), locacao {reu, sem_polo}, outros_reu,
 * itens[] {chave, rotulo, grupo, situacao} (protesto, dívida, TJ, trabalhista e o que não respondeu),
 * papel ('pretendente' padrão, ou 'fiador': a mesma regra lida para a pessoa do fiador, sem sugestão).
 */
class ParecerLocacao
{
    public const SUGESTAO = 'Sugestão: aprovar com garantia, fiador, seguro-fiança ou caução. '
        .'Nenhum dado isolado de bureau justifica recusar o pretendente.';

    /** @return array{cor: string, rotulo: string, gatilhos: list<array{cor: string, texto: string}>, renda_multiplo: ?float, sugestao: ?string} */
    public function avaliar(array $f): array
    {
        $vermelho = [];
        $amarelo = [];
        $aluguel = max(0.0, (float) ($f['aluguel'] ?? 0));
        $papel = ($f['papel'] ?? 'pretendente') === 'fiador' ? 'fiador' : 'pretendente';

        if (filled($f['cadastral_irregular'] ?? null)) {
            $vermelho[] = 'Situação cadastral irregular: '.$f['cadastral_irregular'];
        }

        $loc = (array) ($f['locacao'] ?? []);
        if ((int) ($loc['reu'] ?? 0) > 0) {
            $vermelho[] = "Ação de despejo ou cobrança de aluguel contra o {$papel}: ".(int) $loc['reu'].' processo(s)';
        }
        if ((int) ($loc['sem_polo'] ?? 0) > 0) {
            $amarelo[] = 'Ação de locação em que a origem não informou o polo: '.(int) $loc['sem_polo']." processo(s): verificar se o {$papel} é réu";
        }
        if ((int) ($f['outros_reu'] ?? 0) > 0) {
            $amarelo[] = "Outro processo cível em que o {$papel} pode ser réu: ".(int) $f['outros_reu'];
        }

        if (($f['ccf']['situacao'] ?? null) === LeitorResultados::POSITIVA) {
            $vermelho[] = 'Cheque sem fundo (CCF) registrado';
        }
        if (($f['restricoes_socios']['situacao'] ?? null) === LeitorResultados::POSITIVA) {
            $amarelo[] = 'Restrição financeira na empresa ou nos sócios';
        }

        if (isset($f['credito_reunido'])) {
            $reunido = $f['credito_reunido'];
            foreach ($reunido['bases'] as $base) {
                if (! $base['respondeu']) {
                    $amarelo[] = $base['nome'].' não entregou uma resposta conclusiva de crédito';
                }
            }
            $creditos = array_column($reunido['bases'], 'quantidade');
            $this->credito([
                'situacao' => LeitorResultados::POSITIVA,
                'score' => $reunido['bases'][0]['score']['valor'] ?? null,
                'faixa' => $reunido['bases'][0]['score']['faixa'] ?? null,
                'negativacoes' => max($reunido['quantidade'], ...$creditos),
                'valor_negativado' => $reunido['parcial'] ? null : $reunido['total'],
            ], $aluguel, $vermelho, $amarelo);
        } else {
            $this->credito((array) ($f['credito'] ?? []), $aluguel, $vermelho, $amarelo);
        }

        $multiplo = null;
        if (($f['tipo_pessoa'] ?? 'PF') === 'PF') {
            $renda = (array) ($f['renda'] ?? []);
            $valor = isset($renda['valor']) ? (float) $renda['valor'] : null;
            $minimo = (float) config('relatorios.inquilino.renda_minima_multiplo', 3);
            if ($valor !== null && $valor > 0 && $aluguel > 0) {
                $multiplo = round($valor / $aluguel, 2);
                if ($multiplo < $minimo) {
                    $amarelo[] = 'Renda presumida de '.number_format($multiplo, 1, ',', '.').'× o aluguel (mínimo '.number_format($minimo, 0).'×)';
                }
            } else {
                $amarelo[] = "A base não estimou a renda do {$papel}: peça comprovante de renda";
            }
        }

        foreach ((array) ($f['itens'] ?? []) as $item) {
            $situacao = (string) ($item['situacao'] ?? '');
            $rotulo = (string) ($item['rotulo'] ?? $item['chave'] ?? '');
            $grupo = (string) ($item['grupo'] ?? '');
            if ($situacao === LeitorResultados::NAO_RESPONDEU) {
                $amarelo[] = "{$rotulo}: a fonte não respondeu";

                continue;
            }
            if ($situacao !== LeitorResultados::POSITIVA) {
                continue;
            }
            match ($grupo) {
                'tj_falencia' => $vermelho[] = "Falência ou recuperação judicial: {$rotulo}",
                'protesto' => $amarelo[] = "Protesto em cartório: {$rotulo}",
                'divida' => $amarelo[] = "Dívida ativa: {$rotulo}",
                'tj_civel' => $amarelo[] = "Certidão cível positiva: {$rotulo}",
                'trabalhista' => $amarelo[] = "Débito trabalhista: {$rotulo}",
                default => null,
            };
        }

        $gatilhos = array_merge(
            array_map(fn ($t) => ['cor' => RelatorioPedido::SEMAFORO_VERMELHO, 'texto' => $t], $vermelho),
            array_map(fn ($t) => ['cor' => RelatorioPedido::SEMAFORO_AMARELO, 'texto' => $t], $amarelo),
        );
        $cor = $vermelho !== [] ? RelatorioPedido::SEMAFORO_VERMELHO
            : ($amarelo !== [] ? RelatorioPedido::SEMAFORO_AMARELO : RelatorioPedido::SEMAFORO_VERDE);

        return [
            'cor' => $cor,
            'rotulo' => self::rotulo($cor),
            'gatilhos' => $gatilhos,
            'renda_multiplo' => $multiplo,
            'sugestao' => $cor === RelatorioPedido::SEMAFORO_AMARELO && $papel === 'pretendente' ? self::SUGESTAO : null,
        ];
    }

    public static function rotulo(?string $cor): string
    {
        return match ($cor) {
            RelatorioPedido::SEMAFORO_VERMELHO => 'Alto risco',
            RelatorioPedido::SEMAFORO_AMARELO => 'Aprovar com garantia',
            RelatorioPedido::SEMAFORO_VERDE => 'Aprovar',
            default => '-',
        };
    }

    /** `alto` | `intermediaria` | `ok` | null (sem score). Texto da origem prevalece sobre o número. */
    public static function faixaScore(?int $score, ?string $faixa): ?string
    {
        $cfg = (array) config('relatorios.inquilino.score', []);
        if ($faixa !== null && $faixa !== '') {
            if (in_array($faixa, (array) ($cfg['faixas_alto_risco'] ?? []), true)) {
                return 'alto';
            }
            if (in_array($faixa, (array) ($cfg['faixas_intermediarias'] ?? []), true)) {
                return 'intermediaria';
            }

            return 'ok';
        }
        if ($score === null) {
            return null;
        }

        return match (true) {
            $score <= (int) ($cfg['alto_risco_ate'] ?? 300) => 'alto',
            $score <= (int) ($cfg['intermediario_ate'] ?? 500) => 'intermediaria',
            default => 'ok',
        };
    }

    private function credito(array $c, float $aluguel, array &$vermelho, array &$amarelo): void
    {
        $situacao = (string) ($c['situacao'] ?? LeitorResultados::NAO_CONSULTADA);
        if (! in_array($situacao, [LeitorResultados::NEGATIVA, LeitorResultados::POSITIVA], true)) {
            $amarelo[] = 'A consulta de score e negativações (bureau de crédito) não trouxe resposta';

            return;
        }

        $score = isset($c['score']) && $c['score'] !== null ? (int) $c['score'] : null;
        $texto = 'Score '.($score ?? '-').(filled($c['faixa'] ?? null) ? ' ('.$c['faixa'].')' : '');
        match (self::faixaScore($score, $c['faixa'] ?? null)) {
            'alto' => $vermelho[] = $texto.', faixa de alto risco da origem',
            'intermediaria' => $amarelo[] = $texto.', faixa intermediária da origem',
            default => null,
        };

        $qtd = (int) ($c['negativacoes'] ?? 0);
        if ($qtd > 0) {
            $valor = isset($c['valor_negativado']) && $c['valor_negativado'] !== null ? (float) $c['valor_negativado'] : null;
            $brl = $valor !== null ? 'R$ '.number_format($valor, 2, ',', '.') : null;
            if ($valor === null) {
                $amarelo[] = "Negativação ativa em bureau: {$qtd} registro(s), valor não informado";
            } elseif ($aluguel > 0 && $valor >= $aluguel) {
                $vermelho[] = "Negativação ativa em bureau somando {$brl} (1 aluguel ou mais)";
            } else {
                $amarelo[] = "Negativação ativa em bureau somando {$brl} (menos de 1 aluguel)";
            }
        }
    }
}
