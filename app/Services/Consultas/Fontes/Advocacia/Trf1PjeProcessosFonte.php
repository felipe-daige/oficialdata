<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Support\Egresso\Egresso;

/**
 * TRF1 pela consulta pública do PJe 1.x — Justiça Federal da 1ª Região (AC, AM, AP, BA, DF, GO,
 * MA, MT, PA, PI, RO, RR, TO), 1º e 2º grau, sem captcha. Medida em 2026-10-16.
 *
 * Card ÚNICO para os dois graus: a busca por CPF/CNPJ lê os dois e o grau vai POR PROCESSO (como no
 * TJMT); por número, o provider abre a ficha no grau em que o processo está. A origem (API JSON do
 * PJe 2.x desde 13/11/2026) mostra no máximo 300 processos por busca — o provider particiona por
 * data de autuação e declara em `periodos_pendentes` o que não coube. Sem teto declarado aqui: a
 * relação não é corte. `caderno()` é inerte. Contrato: docs/provedores/trf1/README.md.
 */
class Trf1PjeProcessosFonte extends EsajProcessosFonteBase
{
    public function chave(): string
    {
        return 'trf1_pje_processos';
    }

    public function provider(): string
    {
        return 'trf1_pje';
    }

    public function slug(): string
    {
        return 'trf1-pje/processos';
    }

    protected function tribunal(): string
    {
        return 'trf1';
    }

    /** Inerte — ver docblock da classe. */
    protected function caderno(): string
    {
        return 'primeiro-grau';
    }

    protected function estadoPorExtenso(): string
    {
        return 'da 1ª Região';
    }

    public function siglaCurta(): string
    {
        return 'TRF1';
    }

    public function origemPorExtenso(): string
    {
        return 'O Tribunal Regional Federal da 1ª Região (TRF1)';
    }

    public function tribunaisAtendidos(): array
    {
        return ['4.01'];
    }

    public function grausAtendidos(): array
    {
        return [1, 2];
    }

    /** Origem pública, sem captcha e sem proxy pago. */
    public function custoCreditos(): float
    {
        return 0.0;
    }

    /** O filtro OAB do PJe 1.x ainda não foi medido no TRF1 (no TJBA ele volta vazio). */
    public function aceitaBuscaPorOab(): bool
    {
        return false;
    }

    public function pronta(): bool
    {
        return (bool) config('consultas.providers.trf1_pje.habilitado', false)
            && Egresso::pronto($this->chave())
            && in_array($this->chave(), (array) config('advocacia.fontes_publicas_liberadas', []), true);
    }

    public function params(array $alvo): array
    {
        $p = parent::params($alvo);
        // Vigilância: só a autuação recente, para não refazer a partição inteira todo dia.
        if (empty($p['processo']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($alvo['autuacao_desde'] ?? ''))) {
            $p['autuacao_desde'] = $alvo['autuacao_desde'];
        }

        return $p;
    }

    /** Sem o desvio do e-SAJ cego para zero à esquerda: a origem é outra. */
    public function aplicavelPara(array $alvo): bool
    {
        $p = $this->params($alvo);

        return ! empty($p['processo']) || ! empty($p['documento']);
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return 'A consulta ao TRF1 precisa do número do processo ou do CPF/CNPJ da parte.';
    }

    /** Sem teto: o provider particiona por data de autuação e declara o que ficar pendente. */
    public function tetoDaRelacao(): ?int
    {
        return null;
    }

    /**
     * O grau é o do PROCESSO, nunca `grausAtendidos()[0]` — sem isto um agravo gravaria grau 1.
     *
     * @param  array<string, mixed>  $registro
     * @return array<string, mixed>
     */
    public function dadosProcessoDe(array $registro): array
    {
        $dados = parent::dadosProcessoDe($registro);
        unset($dados['grau']);
        if (in_array($registro['grau'] ?? null, [1, 2], true)) {
            $dados['grau'] = $registro['grau'];
        }

        return $dados;
    }

    protected function chavesExtras(): array
    {
        return array_merge(parent::chavesExtras(), ['sistema_origem', 'identidade_confirmada']);
    }

    public function movimentacoesDe(array $registro): array
    {
        $out = parent::movimentacoesDe($registro);
        usort($out, fn ($a, $b) => strcmp($b['data'], $a['data']));

        return $out;
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        $bloco = parent::normalizar($raw, $status);
        $linhas = $bloco[$this->chave()]['registros'] ?? null;
        if ($status !== 'sucesso' || ! is_array($linhas)) {
            return $bloco;
        }
        foreach (array_values($this->registrosDe($raw)) as $i => $registro) {
            if (isset($linhas[$i])) {
                $instancia = ($registro['grau'] ?? 1) === 2 ? '2º grau' : '1º grau';
                $linhas[$i] = array_slice($linhas[$i], 0, 1, true) + ['instancia' => $instancia] + $linhas[$i];
            }
        }
        $bloco[$this->chave()]['registros'] = $linhas;
        $pendentes = (array) ($raw['data'][0]['periodos_pendentes'] ?? []);
        if ($pendentes !== []) {
            $bloco[$this->chave()]['mensagem'] .= ' '.$this->avisoParcial($pendentes);
            // O aviso fica no fim do card, depois de toda a relação; o chip do topo vira "278+".
            $bloco[$this->chave()]['relacao_limitada'] = true;
        }

        return $bloco;
    }

    public function colunasComprovante(): array
    {
        return array_slice(parent::colunasComprovante(), 0, 1, true)
            + ['instancia' => 'Instância']
            + parent::colunasComprovante();
    }

    /**
     * Vírgula e "e", nunca `; ` nem ` · `: o card quebra o texto neles.
     *
     * @param  list<array{grau: int, de: string, ate: string}>  $pendentes
     */
    private function avisoParcial(array $pendentes): string
    {
        $data = fn (string $iso) => \DateTimeImmutable::createFromFormat('!Y-m-d', $iso)->format('d/m/Y');
        $trechos = array_map(fn (array $p) => sprintf('%s a %s no %dº grau', $data($p['de']), $data($p['ate']), $p['grau']), $pendentes);
        $lista = count($trechos) > 1 ? implode(', ', array_slice($trechos, 0, -1)).' e '.end($trechos) : $trechos[0];

        return 'Relação parcial: a consulta pública do TRF1 mostra no máximo 30 processos por busca, e as autuações de '
            .$lista.' não puderam ser verificadas. Os processos listados são reais.';
    }
}
