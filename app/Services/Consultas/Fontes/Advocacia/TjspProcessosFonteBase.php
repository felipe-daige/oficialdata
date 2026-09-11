<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteAutoDescrita;
use App\Services\Consultas\Contracts\FontePaginada;
use App\Services\Consultas\Contracts\FonteProcessual;
use App\Services\Consultas\Fontes\Concerns\ProcessosDeRelacaoSimples;
use App\Services\Consultas\Fontes\Concerns\RelacaoProcessualCompleta;
use App\Services\Consultas\Fontes\FonteListaInfoSimples;
use App\Support\DataBr;

/**
 * Base das consultas PROCESSUAIS do TJSP (e-SAJ) — relação de processos em que o CPF/CNPJ figura
 * como parte. Família diferente da CERTIDÃO do TJSP (`pedido-civel` → `obter-cert-1grau`), que é
 * 2 etapas e exige GOV.BR/cert A1: estas aqui são chamada única, sem credencial.
 *
 * O que a torna diferente das demais processuais (TRF2/TRF5/TSE, que devolvem a relação inteira):
 * **o TJSP PAGINA em 25 resultados por página**. O MVP consulta apenas a página 1 — buscar as
 * demais seria 1 chamada paga cada, sem o usuário pedir. Consequência direta no contrato interno:
 *
 * - `total_registros` conta apenas o que veio NESTA página (nunca inventa o total do acervo);
 * - `tem_mais_paginas` liga o aviso do `ResultadoDetalhePresenter` ("existem páginas adicionais;
 *   não são consultadas automaticamente para evitar novas cobranças");
 * - a `mensagem` diz "pelo menos N" quando há continuação, para não afirmar um total que não temos.
 *
 * O teto de `RelacaoProcessualCompleta` (200) continua valendo por baixo, mas com página de 25 ele
 * nunca morde — está aqui para não regredir ao default 20 caso a origem passe a devolver mais.
 */
abstract class TjspProcessosFonteBase extends FonteListaInfoSimples implements FonteAutoDescrita, FontePaginada, FonteProcessual
{
    use ProcessosDeRelacaoSimples;
    use RelacaoProcessualCompleta;

    /**
     * Pesquisa processual — relação de processos por parte, sem número e sem fé pública. É o
     * grupo que carrega o chip "Não é certidão".
     */
    public function grupoDaVitrine(): string
    {
        return 'processual';
    }

    /**
     * `TJSP-1` / `TJSP-2`. Deriva da PRÓPRIA chave — os dois acervos do e-SAJ são distintos, e a
     * strip de progresso mostra só a sigla quando o lote traz uma dúzia de tribunais.
     */
    public function siglaCurta(): string
    {
        return str_contains($this->chave(), 'segundo') ? 'TJSP-2' : 'TJSP-1';
    }

    public function origemPorExtenso(): string
    {
        return 'O Tribunal de Justiça de São Paulo (TJSP)';
    }

    /** Chave do data[0] com o TOTAL de páginas (varia entre os endpoints do próprio TJSP). */
    abstract protected function chaveTotalPaginas(): string;

    /** Segmento `J.TR` do CNJ para a Justiça Estadual de São Paulo. */
    public function tribunaisAtendidos(): array
    {
        return ['8.26'];
    }

    /**
     * Provado por smoke pago em 2026-07-31: `{"processo": "...", "pagina": 1}` sem cpf/cnpj
     * devolve `200`, 1 processo, `paginas: 1`, R$ 0,20.
     */
    public function aceitaNumeroProcesso(): bool
    {
        return true;
    }

    /** O e-SAJ indexa por parte — é a chave de busca do lote e o que torna a varredura barata. */
    public function aceitaBuscaPorDocumento(): bool
    {
        return true;
    }

    public function chaveNumeroNoRegistro(): string
    {
        return 'processo';
    }

    // `registrosDe()` e `dadosProcessoDe()` vêm do trait ProcessosDeRelacaoSimples: o e-SAJ é o
    // caso comum (relação = lista de objetos no data[0]) e o TJSP não precisa de nada especial.

    /**
     * O e-SAJ devolve `ultimas_movimentacoes` como `[{data: "dd/mm/aaaa", movimento: "texto"}]`,
     * já da mais nova para a mais antiga, com **teto fixo de 5** (medido em 147 processos: todos
     * vieram com 5). O texto carrega o teor do ato, não só o rótulo.
     */
    public function movimentacoesDe(array $registro): array
    {
        $movs = $registro['ultimas_movimentacoes'] ?? [];

        if (! is_array($movs)) {
            return [];
        }

        $saida = [];
        foreach ($movs as $mov) {
            if (! is_array($mov)) {
                continue;
            }

            $texto = trim((string) ($mov['movimento'] ?? ''));
            // `DataBr::parse` e não `Carbon::parse`: a origem manda dd/mm/aaaa e o Carbon lê
            // 03/08/2026 como 8 de março — data errada vira movimentação "nova" no diff.
            $bruta = $mov['data'] ?? null;
            $data = is_string($bruta) ? DataBr::parse($bruta) : null;

            if ($texto === '' || $data === null) {
                continue;
            }

            $saida[] = ['data' => $data->toDateString(), 'texto' => $texto];
        }

        return $saida;
    }

    /**
     * Campos extras do data[0] que a fonte queira preservar além da relação (ex.: o drill do
     * primeiro processo, que o 2º grau devolve junto). Vazio por padrão.
     *
     * @param  array<string,mixed>  $data
     * @return array<string,mixed>
     */
    protected function extras(array $data): array
    {
        return [];
    }

    public function pronta(): bool
    {
        return parent::pronta() && $this->validadaParaPublico();
    }

    public function aceitaPessoa(): array
    {
        return $this->tiposPessoaComPfValidado();
    }

    /**
     * `pagina` default 1: o e-SAJ devolve 25 por página e cada página adicional é uma chamada
     * cobrada, então o lote normal nunca vai além da primeira. Páginas 2..N só chegam aqui pelo
     * fluxo de expansão sob demanda (`ExpansaoPaginasService`), que injeta `pagina` no alvo
     * depois do aceite explícito do usuário — ver docs/plataforma/camada-consultas/paginacao-sob-demanda.md.
     */
    public function params(array $alvo): array
    {
        $pagina = is_numeric($alvo['pagina'] ?? null) ? max(1, (int) $alvo['pagina']) : 1;

        $params = parent::params($alvo) + ['pagina' => $pagina];

        // Endereçamento por NÚMERO do processo. O lote normal nunca manda isto (a chave é o
        // documento da parte); serve ao monitoramento de movimentações, que precisa reconsultar
        // UM processo — seja para a checagem profunda quando as 5 últimas movimentações vieram
        // todas inéditas (suspeita de lacuna), seja para carteira grande demais para varrer.
        // O 1º e o 2º grau nomeiam o param diferente — ver chaveParamProcesso().
        $processo = preg_replace('/\D/', '', (string) ($alvo['processo'] ?? ''));
        if ($processo !== '') {
            $params[$this->chaveParamProcesso()] = $processo;
        }

        return $params;
    }

    /**
     * Grafia do param de número de processo no endpoint. O 1º grau usa `processo`; o 2º grau
     * renomeia para `numero_processo` (mesma divergência de `parte`/`nome_parte`).
     */
    public function chaveParamProcesso(): string
    {
        return 'processo';
    }

    public function paginasPorChamada(): int
    {
        return 25;
    }

    public function itemPaginadoSingular(): string
    {
        return 'processo';
    }

    public function itemPaginadoPlural(): string
    {
        return 'processos';
    }

    public function paginaMaximaConsultavel(): ?int
    {
        return null;
    }

    public function mesclarPagina(array $bloco, array $novo, int $pagina): array
    {
        $registros = (array) ($bloco['registros'] ?? []);
        $indice = [];
        foreach ($registros as $registro) {
            $identidade = $this->identidadePaginada((array) $registro);
            if ($identidade !== '') {
                $indice[$identidade] = true;
            }
        }

        foreach ((array) ($novo['registros'] ?? []) as $registro) {
            $identidade = $this->identidadePaginada((array) $registro);
            if ($identidade !== '' && isset($indice[$identidade])) {
                continue;
            }
            if ($identidade !== '') {
                $indice[$identidade] = true;
            }
            $registros[] = $registro;
        }

        $coletadas = array_values(array_unique(array_merge(
            array_map('intval', (array) ($bloco['paginas_coletadas'] ?? [])),
            [(int) ($bloco['pagina_atual'] ?? 1), $pagina],
        )));
        sort($coletadas);

        $totalPaginas = (int) ($bloco['total_paginas'] ?? 1);
        $total = count($registros);
        $completa = count($coletadas) >= $totalPaginas;

        $bloco['registros'] = $registros;
        $bloco['total_registros'] = $total;
        $bloco['paginas_coletadas'] = $coletadas;
        $bloco['tem_mais_paginas'] = ! $completa;
        $bloco['status'] = $total === 0 ? 'Negativa' : 'Positiva';
        $bloco['nada_consta'] = $total === 0;
        $bloco['mensagem'] = $completa
            ? "Constam {$total} ".($total === 1 ? 'processo' : 'processos').' para este documento (relação completa, '
                .count($coletadas).' '.(count($coletadas) === 1 ? 'página consultada' : 'páginas consultadas').').'
            : "Constam pelo menos {$total} ".($total === 1 ? 'processo' : 'processos').' para este documento; '
                .count($coletadas)." de {$totalPaginas} páginas consultadas.";

        return $bloco;
    }

    private function identidadePaginada(array $registro): string
    {
        foreach (['processo', 'numero_processo'] as $campo) {
            $valor = trim((string) ($registro[$campo] ?? ''));
            if ($valor !== '') {
                return preg_replace('/\D/', '', $valor) ?: $valor;
            }
        }

        return '';
    }

    protected function mapearSucesso(array $data): array
    {
        // Relação AUSENTE não é relação vazia — ver FonteListaInfoSimples::relacaoAusente().
        // No e-SAJ o "nada consta" chega como `612`, tratado antes daqui: um `200` sem a relação e
        // sem os campos de paginação é resposta truncada, não acervo limpo.
        $ausente = $this->relacaoAusente(
            $data,
            $this->chavesLista(),
            [$this->chaveTotalPaginas(), 'pagina_atual'],
        );
        if ($ausente !== null) {
            return $ausente;
        }

        $registros = [];
        foreach ($this->chavesLista() as $chave) {
            if (is_array($data[$chave] ?? null)) {
                $registros = $data[$chave];
                break;
            }
        }

        $totalPaginas = is_numeric($data[$this->chaveTotalPaginas()] ?? null)
            ? max(1, (int) $data[$this->chaveTotalPaginas()])
            : 1;
        $paginaAtual = is_numeric($data['pagina_atual'] ?? null)
            ? max(1, (int) $data['pagina_atual'])
            : 1;
        $temMais = $paginaAtual < $totalPaginas;

        $campos = $this->camposResumo();
        $resumo = array_map(
            function ($registro) use ($campos): array {
                // A relação nem sempre é lista de objetos: o 2º grau devolve os NÚMEROS soltos.
                // Sem este ramo, `(array) 'string'` vira [0 => 'string'] e o intersect zera o
                // registro — 24 objetos vazios no lugar de 24 processos (visto em smoke).
                if (! is_array($registro)) {
                    return ['processo' => (string) $registro];
                }

                $registro = $campos === [] ? $registro : array_intersect_key($registro, array_flip($campos));

                // O e-SAJ preenche o polo conforme a classe processual e devolve os demais nulos.
                // Persistir `autor: null, reqte: null, ...` em cada um dos 25 registros é ruído.
                return array_filter($registro, fn ($v) => $v !== null && $v !== '' && $v !== []);
            },
            array_slice($registros, 0, $this->maxRegistros()),
        );

        $total = count($registros);

        return [
            'status' => $total === 0 ? 'Negativa' : 'Positiva',
            'nada_consta' => $total === 0,
            // Contagem DESTA página. Com continuação, o total do acervo é desconhecido — dizer
            // "25 processos" para quem tem 300 seria pior que não dizer nada.
            'total_registros' => $total,
            'registros' => $resumo,
            'pagina_atual' => $paginaAtual,
            'total_paginas' => $totalPaginas,
            'tem_mais_paginas' => $temMais,
            'mensagem' => match (true) {
                $total === 0 => 'Nada consta para este documento.',
                $temMais => "Constam pelo menos {$total} ".($total === 1 ? 'processo' : 'processos').' para este documento; '
                    ."exibindo a página {$paginaAtual} de {$totalPaginas} (25 por página).",
                default => "Constam {$total} ".($total === 1 ? 'processo' : 'processos').' para este documento.',
            },
        ] + $this->extras($data);
    }
}
