<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Support\Egresso\Egresso;

/**
 * Pesquisa processual do TJMT pela Consulta Processual unificada — PJe (1º e 2º grau), Apolo e
 * Projudi numa só busca, sem login e sem captcha. Medida em 2026-10-15.
 *
 * Card ÚNICO para os dois graus (a origem é uma só); o grau POR PROCESSO vem do item
 * (`idGrauJurisdicao`), como no TJGO. `caderno()` é inerte. 60 por página e até 166 páginas
 * (`Skip + Take ≤ ~10.000`): é ALCANCE da origem com páginas reais e compráveis — por isso
 * `paginaMaximaConsultavel()`, e não `tetoDaRelacao()`, que desligaria a venda de páginas.
 * Contrato: docs/provedores/tjmt/consulta-processual.md.
 */
class TjmtProcessosFonte extends EsajProcessosFonteBase
{
    public function chave(): string
    {
        return 'tjmt_processos';
    }

    public function provider(): string
    {
        return 'tjmt_consulta';
    }

    public function slug(): string
    {
        return 'tjmt/consulta-processual';
    }

    /** Sem o desvio do e-SAJ cego para zero à esquerda: a origem é outra. */
    public function aplicavelPara(array $alvo): bool
    {
        $params = $this->params($alvo);

        return ! empty($params['processo']) || ! empty($params['documento']) || ! empty($params['oab']);
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return 'A consulta ao TJMT precisa do número do processo ou do CPF/CNPJ da parte.';
    }

    /** A origem não recebe a UF da OAB: liga só depois da prova com OAB/MT de controle. */
    public function aceitaBuscaPorOab(): bool
    {
        return (bool) config('consultas.providers.tjmt_consulta.busca_por_oab', false);
    }

    protected function tribunal(): string
    {
        return 'tjmt';
    }

    /** Inerte — ver docblock da classe. */
    protected function caderno(): string
    {
        return 'primeiro-grau';
    }

    protected function estadoPorExtenso(): string
    {
        return 'de Mato Grosso';
    }

    public function siglaCurta(): string
    {
        return 'TJMT';
    }

    public function tribunaisAtendidos(): array
    {
        return ['8.11'];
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

    public function pronta(): bool
    {
        return (bool) config('consultas.providers.tjmt_consulta.habilitado', true)
            && Egresso::pronto($this->chave())
            && in_array($this->chave(), (array) config('advocacia.fontes_publicas_liberadas', []), true);
    }

    /**
     * O grau é o do PROCESSO, nunca `grausAtendidos()[0]` — sem isto um agravo de instrumento
     * gravaria grau 1.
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
        return array_merge(parent::chavesExtras(), [
            'sistema_origem', 'codigo_processo', 'identidade_confirmada', 'ficha_restrita', 'oab_nao_confirmada',
        ]);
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
                $linhas[$i] = array_slice($linhas[$i], 0, 1, true) + ['instancia' => $this->instancia($registro)] + $linhas[$i];
            }
        }

        $bloco[$this->chave()]['registros'] = $linhas;

        $dados = $raw['data'][0] ?? [];
        $total = (int) ($dados['total_encontrado'] ?? 0);
        $alcance = (int) $this->paginaMaximaConsultavel() * $this->paginasPorChamada();

        if ($total > $alcance) {
            $bloco[$this->chave()]['mensagem'] .= sprintf(
                ' O TJMT declara %s processos para esta consulta; a consulta pública alcança os %s com movimentação mais recente.',
                number_format($total, 0, ',', '.'),
                number_format($alcance, 0, ',', '.'),
            );
        }

        $restritos = (int) ($dados['resultados_restritos'] ?? 0);

        if ($restritos > 0) {
            $bloco[$this->chave()]['resultados_restritos'] = $restritos;
            $bloco[$this->chave()]['nada_consta'] = false;

            if ($linhas === []) {
                $bloco[$this->chave()]['status'] = 'Indeterminado';
            }

            $bloco[$this->chave()]['mensagem'] .= " {$restritos} processo(s) em segredo de justiça nesta página não podem ser detalhados pela consulta pública.";
        }

        return $bloco;
    }

    /** A Consulta Processual do TJMT aceita até 60 por chamada (`Take`), medido em 2026-10-15. */
    public function paginasPorChamada(): int
    {
        return 60;
    }

    public function paginaMaximaConsultavel(): ?int
    {
        return max(1, (int) config('consultas.providers.tjmt_consulta.paginas_maximas', 166));
    }

    public function colunasComprovante(): array
    {
        return array_slice(parent::colunasComprovante(), 0, 1, true)
            + ['instancia' => 'Instância']
            + parent::colunasComprovante();
    }

    /**
     * `2º grau — PJe`, `1º grau — Apolo`. Travessão e não ` · `: o card
     * (`_registro-estruturado.blade.php`) quebra a linha em ` · ` e `; ` — com o ponto, o sistema
     * virava um campo sem rótulo acima do número (visto no lote #956, 2026-10-15).
     */
    private function instancia(array $registro): string
    {
        $grau = ($registro['grau'] ?? 1) === 2 ? '2º grau' : '1º grau';
        $sistema = trim((string) ($registro['sistema_origem'] ?? ''));

        return $sistema === '' ? $grau : "{$grau} — {$sistema}";
    }
}
