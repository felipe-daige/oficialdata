<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Support\Egresso\Egresso;

/**
 * Pesquisa processual do TJGO (Projudi "de fábrica", não o fork SCMPP), por CPF/CNPJ/nome/número
 * — sem login, achado em 2026-09-22 sondando o link "Pública processual" da landing.
 *
 * 🔴 **A busca é ÚNICA para 1º e 2º grau** — a relação não marca instância por linha, então
 * `grausAtendidos()` declara os dois. O grau POR PROCESSO vem da FICHA, que o provider abre na
 * mesma sessão (`ProjudiTjgoResultadoParser::ficha()`): no TJGO o recurso corre dentro dos autos
 * de origem, com o mesmo número, e é a serventia que diz onde os autos estão. `caderno()` devolve
 * um valor fixo só porque a base o exige para montar `recebido_em`/`juiz`/`relator` — nenhum dos
 * três é populado aqui, então o ramo escolhido é inerte.
 *
 * Descoberta custa Turnstile/residencial; CNJ completo pode abrir ficha pública direta
 * sem esses custos (08/10/2026), com validação de identidade e sigilo. Ver `ProjudiTjgoProvider` e
 * docs/provedores/tjgo/projudi.md.
 */
class TjgoProjudiProcessosFonte extends EsajProcessosFonteBase
{
    public function chave(): string
    {
        return 'tjgo_projudi_processos';
    }

    public function provider(): string
    {
        return 'projudi_tjgo';
    }

    public function slug(): string
    {
        return 'projudi_tjgo/tjgo';
    }

    public function params(array $alvo): array
    {
        $params = parent::params($alvo);
        if (! empty($params['oab']) && ($alvo['carteira_oab'] ?? false)) {
            $params['carteira_oab'] = true;
        }
        if (($status = trim((string) ($alvo['status_processo'] ?? ''))) !== '') {
            $params['status_processo'] = $status;
        }
        if (($numero = trim((string) ($alvo['processo'] ?? ''))) !== '') {
            $params['processo'] = $numero;
        }
        if (empty($params['processo']) && empty($params['documento']) && empty($params['oab'])) {
            $params['nome_parte'] = trim((string) ($alvo['nome_parte'] ?? $alvo['nome'] ?? $alvo['razao_social'] ?? ''));
        }

        return array_filter($params, fn ($valor) => $valor !== '' && $valor !== null);
    }

    public function aplicavelPara(array $alvo): bool
    {
        $params = $this->params($alvo);

        return ! empty($params['processo']) || ! empty($params['documento'])
            || ! empty($params['nome_parte']) || ! empty($params['oab']);
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return 'Informe o número do processo, CPF/CNPJ, nome da parte ou OAB com UF.';
    }

    public function aceitaBuscaPorOab(): bool
    {
        return true;
    }

    protected function tribunal(): string
    {
        return 'tjgo';
    }

    /** Inerte — ver docblock da classe. */
    protected function caderno(): string
    {
        return 'primeiro-grau';
    }

    protected function estadoPorExtenso(): string
    {
        return 'de Goiás';
    }

    public function siglaCurta(): string
    {
        return 'TJGO';
    }

    public function tribunaisAtendidos(): array
    {
        return ['8.09'];
    }

    public function grausAtendidos(): array
    {
        return [1, 2];
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.providers.projudi_tjgo.custo_captcha', 0.03);
    }

    /**
     * Pronta quando o gate está ligado, liberada E a saída residencial está ligada — mesmo
     * princípio do Projudi do TJPR: fonte "coberta" que devolve Turnstile recusado a 100% é pior
     * que fonte descoberta.
     */
    public function pronta(): bool
    {
        if (! (bool) config('consultas.providers.projudi_tjgo.habilitado', false)) {
            return false;
        }

        if (! Egresso::pronto($this->chave())) {
            return false;
        }

        return in_array($this->chave(), (array) config('advocacia.fontes_publicas_liberadas', []), true);
    }

    /**
     * O grau é o que a FICHA declarou, nunca `grausAtendidos()[0]`: o trait gravava 1 em todo
     * processo do TJGO, inclusive no que estava na Câmara. Linha sem ficha não leva grau.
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

    /** Os sinais de instância da ficha vão para `extras` — `grau` sozinho não diz "já passou pelo TJ". */
    protected function chavesExtras(): array
    {
        return array_merge(parent::chavesExtras(), [
            'julgado_segundo_grau', 'recursos', 'fase_processual', 'busca_nominal', 'identidade_confirmada',
            // Só no 2º grau: onde a ação nasceu, quando o recurso subiu, e a classe da ação (a
            // `classe` do registro passa a ser a do recurso enquanto ele corre).
            'serventia_origem', 'recurso_autuado_em', 'classe_origem',
        ]);
    }

    /**
     * A base monta a linha do card; aqui entra a coluna `instancia`, que só o TJGO precisa (nos
     * outros tribunais a fonte já é de um grau só). A ordem das linhas é a de `registrosDe()`.
     */
    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        $bloco = parent::normalizar($raw, $status);
        $linhas = $bloco[$this->chave()]['registros'] ?? null;

        if ($status !== 'sucesso' || ! is_array($linhas)) {
            return $bloco;
        }

        foreach (array_values($this->registrosDe($raw)) as $i => $registro) {
            if (! isset($linhas[$i])) {
                continue;
            }

            if (($instancia = $this->instancia($registro)) !== '') {
                $linhas[$i] = array_slice($linhas[$i], 0, 1, true) + ['instancia' => $instancia] + $linhas[$i];
            }

            // A base só mostra `relator` quando a FONTE é de 2º grau (`caderno()`); aqui o grau é
            // por processo, e o relator vem de "Responsáveis pelo Processo".
            if (($relator = trim((string) ($registro['relator'] ?? ''))) !== '') {
                $linhas[$i]['relator'] = $relator;
            }
        }

        $bloco[$this->chave()]['registros'] = $linhas;

        // 🔴 "15 processo(s) localizado(s)" numa relação de 1.946 páginas (lote 729, BB) fazia o
        // cliente concluir que a parte tinha 15 processos no TJGO. A origem não diz o total, só o
        // número de páginas — e é isso que se diz.
        $dados = $raw['data'][0] ?? [];
        $paginas = (int) ($dados['paginas'] ?? 1);
        if ($paginas > (int) ($dados['pagina_atual'] ?? 1)) {
            $bloco[$this->chave()]['mensagem'] = sprintf(
                '%d processo(s) nesta página. O tribunal tem %s páginas de resultados (até %d cada) — as demais podem ser carregadas.',
                count($linhas),
                number_format($paginas, 0, ',', '.'),
                $this->paginasPorChamada(),
            );
        }

        $restritos = (int) ($dados['resultados_restritos'] ?? 0);
        if ($restritos > 0) {
            $bloco[$this->chave()]['resultados_restritos'] = $restritos;
            $bloco[$this->chave()]['nada_consta'] = false;
            if ($linhas === []) {
                $bloco[$this->chave()]['status'] = 'Indeterminado';
            }
            $bloco[$this->chave()]['mensagem'] .= " {$restritos} resultado(s) em segredo de justiça nesta página não puderam ser detalhados pela consulta pública.";
        }

        return $bloco;
    }

    /** O Projudi do TJGO entrega 15 processos por página (medido 2026-09-22), não os 25 do e-SAJ. */
    public function paginasPorChamada(): int
    {
        return 15;
    }

    public function colunasComprovante(): array
    {
        return array_slice(parent::colunasComprovante(), 0, 1, true)
            + ['instancia' => 'Instância']
            + parent::colunasComprovante()
            + ['juiz' => 'Juiz', 'relator' => 'Relator'];
    }

    /** @param  array<string, mixed>  $registro */
    private function instancia(array $registro): string
    {
        $grau = $registro['grau'] ?? null;

        if ($grau === 2) {
            $orgao = trim((string) ($registro['vara'] ?? ''));

            return $orgao === '' ? '2º grau' : "2º grau — {$orgao}";
        }

        if ($grau !== 1) {
            return '';
        }

        if (($registro['julgado_segundo_grau'] ?? false) === true) {
            return '1º grau · já julgado no 2º grau';
        }

        // Recurso distribuído sem "Julgado 2º Grau": pode estar pendente. Dizemos o que a trilha
        // mostra — distribuição, órgão e data — e não "em tramitação", que ela não prova.
        $recurso = ((array) ($registro['recursos'] ?? []))[0] ?? null;
        if (is_array($recurso) && ($recurso['orgao'] ?? '') !== '') {
            $classe = ($recurso['classe'] ?? '') !== '' ? " ({$recurso['classe']})" : '';
            $data = ($recurso['distribuido_em'] ?? '') !== '' ? " em {$recurso['distribuido_em']}" : '';

            // Sem "à"/"ao": o órgão pode ser Câmara, Gabinete ou Órgão Especial.
            return "1º grau · recurso{$classe} distribuído{$data} — {$recurso['orgao']}";
        }

        return '1º grau';
    }
}
