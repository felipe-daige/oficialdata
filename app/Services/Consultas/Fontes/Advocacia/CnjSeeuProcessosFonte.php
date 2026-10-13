<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteProcessual;
use App\Services\Consultas\Fontes\Concerns\ProcessosDeRelacaoSimples;
use App\Services\Consultas\Fontes\Concerns\RelacaoProcessualCompleta;
use App\Services\Consultas\Fontes\FonteListaInfoSimples;

/**
 * Processos de execução penal na consulta pública do SEEU/CNJ.
 *
 * 🔴 **Alimenta o ACERVO** (`FonteProcessual`): sem a interface, `ProcessarConsultaJob` roda, cobra
 * e o processo NÃO entra em `processos` — sem erro nenhum, só o acervo sem a linha.
 *
 * ⚠️ **E não entra no ROTEAMENTO** — ver `tribunaisAtendidos()`. As duas coisas são gateadas por
 * portões diferentes, e é de propósito.
 *
 * ⚠️ **A relação não traz movimentações** (só o `primeiro_processo` traz), então o processo entra no
 * acervo com a trilha vazia. É estrutural desta origem, não falha de captura. Declarar a janela
 * como o eproc faz NÃO serve: lá o campo liga a oferta da chave do eproc, que aqui não compra nada.
 */
class CnjSeeuProcessosFonte extends FonteListaInfoSimples implements FonteProcessual
{
    // `registrosDe()` e `dadosProcessoDe()` vêm do trait: a relação do SEEU é lista de OBJETOS em
    // `data[0].processos_encontrados`, que é exatamente o caso comum que ele cobre. Medido no smoke
    // de 2026-09-10: `classe_processual`, `data_distribuicao` e `partes` já são chaves que o trait
    // reconhece, então não sobra tradução manual para divergir.
    use ProcessosDeRelacaoSimples {
        registrosDe as private registrosDaRelacao;
    }
    use RelacaoProcessualCompleta;

    public function chave(): string
    {
        return 'cnj_seeu_processos';
    }

    public function slug(): string
    {
        return 'cnj/seeu/processos';
    }

    public function pronta(): bool
    {
        // Execução penal expõe dado pessoal sensível. Exige os dois gates independentes:
        // contrato/smoke público e liberação LGPD específica após DPIA, retenção e acesso.
        return parent::pronta()
            && $this->validadaParaPublico()
            && (bool) config('advocacia.fontes_sensiveis.cnj_seeu_processos', false);
    }

    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.cnj_seeu_processos', 1.00);
    }

    protected function chavesLista(): array
    {
        return ['processos_encontrados'];
    }

    /**
     * 🔴 VAZIO, e é a verdade MEDIDA — não um TODO.
     *
     * O SEEU é índice NACIONAL de execução penal, não porta de um tribunal: no smoke de 2026-09-10
     * os 7 processos de um único CNPJ vieram de **três** tribunais na MESMA resposta (`4.01`,
     * `4.03`, `4.04`). `TribunalRouter` varre o registry atrás de `FonteProcessual` e casa por esta
     * lista; declarar aqueles três faria o roteador eleger o SEEU para monitorar um processo do
     * TRF1 — e ele só enxerga execução penal, uma fatia estreita, não o acervo do tribunal. O
     * usuário pagaria vigilância que não cobre o feito.
     *
     * Lista vazia nunca casa (`in_array($x, [])`), então a fonte alimenta o acervo sem entrar no
     * roteamento. Mesma situação do `datajud_historico`, quando ele for para a vitrine.
     */
    public function tribunaisAtendidos(): array
    {
        return [];
    }

    /** Execução penal corre em 1º grau — é o grau dos números medidos no smoke. */
    public function grausAtendidos(): array
    {
        return [1];
    }

    /**
     * O painel lista `numero_processo` entre os modos de busca, mas o fluxo preparado aqui manda
     * exatamente cpf ou cnpj. `false` até haver smoke que prove o contrário — mesma postura do
     * `TjrjProcessosFonte`, e pelo mesmo motivo: prometer endereçamento por número e falhar custa
     * uma chamada paga e um destino que a tela ofereceu.
     */
    public function aceitaNumeroProcesso(): bool
    {
        return false;
    }

    /** MEDIDO: o smoke de 2026-09-10 buscou por CNPJ e voltou `200` com 7 processos. */
    public function aceitaBuscaPorDocumento(): bool
    {
        return true;
    }

    public function chaveParamProcesso(): string
    {
        return 'numero_processo';
    }

    /**
     * 🔴 `numero_processo`, não `processo` — medido. Chave errada aqui grava processo SEM número, e
     * registro sem número não casa com nada no acervo (nem com a próxima varredura).
     */
    public function chaveNumeroNoRegistro(): string
    {
        return 'numero_processo';
    }

    /**
     * A relação do SEEU não carrega movimentação — ver o aviso no topo da classe. Devolver lista
     * vazia aqui é o que a origem dá; o que NÃO se pode é traduzir isso em "o processo não teve
     * atos", e por isso nada é gravado em vez de gravar zero.
     */
    public function movimentacoesDe(array $registro): array
    {
        return [];
    }

    public function registrosDe(array $raw): array
    {
        $data = $raw['data'][0] ?? null;

        return is_array($data) && $this->respostaValida($data)
            ? $this->registrosDaRelacao($raw) : [];
    }

    private function respostaValida(array $data): bool
    {
        $lista = $data['processos_encontrados'] ?? [];
        $detalhe = $data['primeiro_processo'] ?? [];
        if (! is_array($lista) || ! array_is_list($lista) || ! is_array($detalhe)) {
            return false;
        }
        foreach ($lista as $processo) {
            if (! is_array($processo) || ! is_string($processo['numero_processo'] ?? null)
                || trim($processo['numero_processo']) === '') {
                return false;
            }
        }
        if ($detalhe !== []) {
            $campos = array_intersect_key($detalhe, array_flip(['movimentacoes', 'informacoes_gerais', 'partes']));
            if ($campos === [] || array_filter($campos, fn ($campo) => ! is_array($campo)) !== []
                || array_filter($campos, fn ($campo) => $campo !== []) === []) {
                return false;
            }
        }

        // null ou detalhe vazio sem lista não confirmam uma relação negativa.
        return is_array($data['processos_encontrados'] ?? null) || $detalhe !== [];
    }

    /**
     * Contrato do painel InfoSimples, recebido em 2026-07-26 (sem chamada externa):
     * - origem: consulta pública do SEEU/PJe-CNJ;
     * - modos: nome_parte, nome_mae, numero_processo, cnpj ou cpf;
     * - fluxo preparado: exatamente cpf ou cnpj do alvo; nomes/número exigem input próprio;
     * - 200: processos_encontrados[] e primeiro_processo{} em data[0];
     * - o detalhe preserva movimentacoes[], informacoes_gerais{} e partes por polo;
     * - 611: origem incompleta; 612: nenhum registro; ambos billable no exemplo;
     * - comprovante: data[0].site_receipt e/ou site_receipts[].
     *
     * O preço "0.24" é exemplo histórico do painel, não custo vigente confirmado; a cobrança
     * interna continua no stub de R$ 1,00. A fonte permanece duplamente gated por tratar execução
     * penal: não liberar antes de decisão de finalidade, acesso, retenção e transparência LGPD.
     */
    protected function camposResumo(): array
    {
        return ['numero_processo', 'partes', 'data_distribuicao', 'classe_processual'];
    }

    protected function mapearSucesso(array $data): array
    {
        // Relação AUSENTE não é relação vazia — ver FonteListaInfoSimples::relacaoAusente().
        if (($ausente = $this->relacaoAusente($data, 'processos_encontrados', ['primeiro_processo'])) !== null) {
            return $ausente;
        }

        if (! $this->respostaValida($data)) {
            return [
                'status' => 'INDETERMINADO',
                'mensagem' => 'O SEEU respondeu com uma relação ou ficha incompleta. Não é possível afirmar que nada consta.',
            ];
        }

        $processos = array_values(array_filter(
            (array) ($data['processos_encontrados'] ?? []),
            fn ($processo) => is_array($processo),
        ));
        $detalhe = is_array($data['primeiro_processo'] ?? null) ? $data['primeiro_processo'] : [];
        $temProcesso = $processos !== [] || $detalhe !== [];
        $total = $processos !== [] ? count($processos) : ($detalhe !== [] ? 1 : 0);
        $truncados = count($processos) > $this->maxRegistros();

        return [
            'status' => $temProcesso ? 'Positiva' : 'Negativa',
            'nada_consta' => ! $temProcesso,
            'total_registros' => $total,
            'registros_truncados' => $truncados,
            'registros' => array_map(
                fn (array $processo) => array_intersect_key($processo, array_flip($this->camposResumo())),
                array_slice($processos, 0, $this->maxRegistros()),
            ),
            'primeiro_processo' => $detalhe === [] ? null : array_intersect_key(
                $detalhe,
                array_flip(['movimentacoes', 'informacoes_gerais', 'partes']),
            ),
            'mensagem' => $temProcesso
                ? "Constam {$total} ".($total === 1 ? 'processo' : 'processos').' de execução penal no SEEU.'
                    .($truncados ? ' Exibidos os primeiros '.$this->maxRegistros().' registros recebidos.' : '')
                : 'Nada consta na consulta pública de processos do SEEU.',
        ];
    }

    protected function maxRegistros(): int
    {
        return max(1, (int) config('consultas.lista_max_registros_processual', 200));
    }
}
