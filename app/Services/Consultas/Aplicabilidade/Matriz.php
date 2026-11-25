<?php

namespace App\Services\Consultas\Aplicabilidade;

/**
 * Resultado imutável do cruzamento FONTE × ALVO de um lote.
 *
 * Por que existe: o carrinho da consulta é uma matriz (N fontes escolhidas × M alvos
 * selecionados) e cada célula é aplicável ou não — CPF não entra em fonte PJ-only, matrícula de
 * imóvel só roda no alvo que informou o cartório, cotação que falhou não pode ser vendida. Até
 * 2026-08-17 o sistema colapsava essa matriz num único sim/não global, e colapsava de três
 * jeitos incompatíveis entre si:
 *
 *  1. o front (`consulta-fontes.js`) fazia INTERSEÇÃO — fonte que não servia a todos os alvos era
 *     desmarcada em silêncio, e o aviso mandava o usuário "separar os alvos" na mão;
 *  2. o `executarFontes` devolvia 422 ALL-OR-NOTHING — um CPF no meio de dez CNPJs matava o lote;
 *  3. a reconsulta (`reconsultaTudoPorFontes`) fazia interseção de novo, mas registrando motivo.
 *
 * O efeito comercial do (1) e do (3) é o que mais custa: uma fonte PF-only (antecedentes, título
 * eleitoral) ficava INALCANÇÁVEL enquanto houvesse um CNPJ no carrinho — receita que sumia sem
 * erro nenhum na tela.
 *
 * A unidade aqui é a CÉLULA. Quem não é aplicável não roda e **não é cobrado**, exatamente como
 * uma fonte INDISPONÍVEL já se comporta no motor — nenhum conceito novo é inventado; o que muda é
 * o escopo da decisão, que deixa de ser o lote e passa a ser o par.
 */
final class Matriz
{
    /** Célula que roda e é cobrada. */
    public const APLICAVEL = 'aplicavel';

    /** Fonte saiu do catálogo, está pausada por env ou foi derrubada pelo breaker. */
    public const INDISPONIVEL = 'indisponivel';

    /** A fonte não atende o tipo de documento deste alvo (CPF em fonte PJ-only e vice-versa). */
    public const INCOMPATIVEL_TIPO = 'incompativel_tipo';

    /** Falta entrada obrigatória NESTE alvo (matrícula, CAR, nascimento, RG…). */
    public const FALTA_DADO = 'falta_dado';

    /** Preço real não pôde ser cotado para este alvo — vender pelo piso é cobrar um chute. */
    public const SEM_PRECO = 'sem_preco';

    /** A origem já tem pedido vigente deste documento e recusaria com `620` FATURADO. */
    public const VENDA_BLOQUEADA = 'venda_bloqueada';

    /**
     * A fonte não atende ESTE alvo — é mapa, não estado: o município fica fora da cobertura, e
     * nenhuma espera muda isso. Separado de `INDISPONIVEL` (que volta) e de `FALTA_DADO` (que o
     * usuário resolve digitando) porque o conselho ao comprador é outro: aqui não há o que
     * aguardar nem o que preencher. Ver `Contracts\FonteCoberturaAlvo`.
     *
     * ⚠️ Desde 29/10/2026 também é o código da recusa de `Contracts\FonteRecusaDefinitiva` (a
     * serventia que o pedido registral não conseguiu endereçar), e nesse caso existe sim o que
     * fazer: o remédio viaja no MOTIVO — qual CNS mandar, ou qual par cartório/município copiar.
     * O que continua valendo é o resto da definição: decisão local, de graça, que esperar não muda.
     */
    public const FORA_DE_COBERTURA = 'fora_de_cobertura';

    /**
     * Outro estabelecimento da mesma empresa, neste pedido, já compra esta fonte, que vale para a raiz
     * inteira ({@see \App\Support\Consultas\FontesDaRaiz}). Não roda e não cobra de novo.
     */
    public const COBERTA_PELA_RAIZ = 'coberta_pela_raiz';

    /**
     * @param  list<string>  $fontesSelecionadas  o que o usuário escolheu (a INTENÇÃO)
     * @param  array<string, array{alvo: array<string, mixed>, aplicaveis: list<string>, exclusoes: array<string, array{motivo: string, detalhe: string, campos: list<string>}>}>  $linhas
     * @param  list<string>  $ordemAlvos
     */
    public function __construct(
        private array $fontesSelecionadas,
        private array $linhas,
        private array $ordemAlvos,
    ) {}

    /**
     * Identidade do alvo dentro do lote. Mesma convenção já usada pelo `_alvo_contexto` e pelo
     * `dados_pf` do POST (`participante:31`), para que os três falem a mesma chave.
     *
     * @param  array<string, mixed>  $alvo
     */
    public static function chaveDe(array $alvo): string
    {
        return ($alvo['tipo'] ?? 'participante').':'.($alvo['id'] ?? 0);
    }

    /** @return list<string> */
    public function fontesSelecionadas(): array
    {
        return $this->fontesSelecionadas;
    }

    /**
     * As fontes que ESTE alvo executa. É o que vai em `ProcessarConsultaJob::$somenteFontes` —
     * o canal por alvo já existia no motor (foi construído para o retry escopado), então a
     * execução por célula não precisou de estrutura nova.
     *
     * @param  array<string, mixed>|string  $alvo
     * @return list<string>
     */
    public function fontesDe(array|string $alvo): array
    {
        return $this->linhas[$this->chave($alvo)]['aplicaveis'] ?? [];
    }

    /**
     * O que ficou de fora deste alvo, com motivo. Vai persistido em
     * `consulta_resultados.resultado_dados._fontes_excluidas` e viaja na resposta do POST para a
     * revisão poder mostrar antes de cobrar.
     *
     * @param  array<string, mixed>|string  $alvo
     * @return array<string, array{motivo: string, detalhe: string, campos: list<string>}>
     */
    public function exclusoesDe(array|string $alvo): array
    {
        return $this->linhas[$this->chave($alvo)]['exclusoes'] ?? [];
    }

    /**
     * Alvos com pelo menos uma célula aplicável — os únicos que viram job e os únicos cobrados.
     *
     * @return list<array<string, mixed>>
     */
    public function alvosComFonte(): array
    {
        return $this->alvosOnde(fn (array $linha) => $linha['aplicaveis'] !== []);
    }

    /**
     * Alvos que não executam nada. Não são erro do lote: o lote roda sem eles, e a tela precisa
     * nomeá-los para o usuário não achar que consultou quem não consultou.
     *
     * @return list<array<string, mixed>>
     */
    public function alvosSemFonte(): array
    {
        return $this->alvosOnde(fn (array $linha) => $linha['aplicaveis'] === []);
    }

    /** Nenhuma célula aplicável no lote inteiro — aí sim não há o que vender. */
    public function vazia(): bool
    {
        return $this->alvosComFonte() === [];
    }

    /** União das fontes que alguém executa. Base das etapas do SSE e do `consultasIncluidas`. */
    public function fontesAplicaveis(): array
    {
        $chaves = [];
        foreach ($this->linhas as $linha) {
            foreach ($linha['aplicaveis'] as $chave) {
                $chaves[$chave] = true;
            }
        }

        // Preserva a ordem em que o usuário selecionou, não a ordem de iteração dos alvos.
        return array_values(array_filter(
            $this->fontesSelecionadas,
            fn (string $chave) => isset($chaves[$chave]),
        ));
    }

    /**
     * Resumo POR FONTE para a tela: `Certidão X · 8 de 11 alvos` mais o porquê dos 3 que ficaram.
     *
     * É este shape que substitui o desmarcar-em-silêncio do front: a fonte continua marcada e
     * conta a verdade, em vez de sumir e deixar o usuário concluir que saiu do produto.
     *
     * @return list<array{chave: string, nome: string, aplicaveis: int, total: int, motivos: array<string, int>, detalhes: list<string>}>
     */
    public function porFonte(): array
    {
        $total = count($this->linhas);
        $out = [];

        foreach ($this->fontesSelecionadas as $chave) {
            $aplicaveis = 0;
            $motivos = [];
            $detalhes = [];

            foreach ($this->linhas as $linha) {
                if (in_array($chave, $linha['aplicaveis'], true)) {
                    $aplicaveis++;

                    continue;
                }
                $exclusao = $linha['exclusoes'][$chave] ?? null;
                if ($exclusao === null) {
                    continue;
                }
                $motivos[$exclusao['motivo']] = ($motivos[$exclusao['motivo']] ?? 0) + 1;
                if (! in_array($exclusao['detalhe'], $detalhes, true)) {
                    $detalhes[] = $exclusao['detalhe'];
                }
            }

            $out[] = [
                'chave' => $chave,
                'nome' => \App\Support\NomeFonte::de($chave),
                'aplicaveis' => $aplicaveis,
                'total' => $total,
                'motivos' => $motivos,
                'detalhes' => $detalhes,
            ];
        }

        return $out;
    }

    /**
     * Uma frase por fonte totalmente excluída — o corpo do 422 quando a matriz é vazia. Sem isto
     * o erro seria "nada a consultar", que não diz ao usuário o que desmarcar ou preencher.
     *
     * @return list<string>
     */
    public function motivosDoBloqueio(): array
    {
        $frases = [];
        foreach ($this->porFonte() as $fonte) {
            if ($fonte['aplicaveis'] > 0) {
                continue;
            }
            // O `detalhe` já abre com o nome da fonte — prefixar de novo daria
            // "CNDT: CNDT não aceita CPF."
            foreach ($fonte['detalhes'] as $detalhe) {
                if (! in_array($detalhe, $frases, true)) {
                    $frases[] = $detalhe;
                }
            }
        }

        return $frases;
    }

    /**
     * Chaves excluídas por um motivo específico, em qualquer alvo. Mantém no corpo do erro os
     * campos que a tela já consumia antes de a decisão virar matricial (`fontes_sem_preco`,
     * `fontes_bloqueadas`) — quem só quer saber "quais fontes caíram por isto" não precisa
     * atravessar a matriz inteira.
     *
     * @return list<string>
     */
    public function chavesPorMotivo(string $motivo): array
    {
        $chaves = [];
        foreach ($this->linhas as $linha) {
            foreach ($linha['exclusoes'] as $chave => $exclusao) {
                if ($exclusao['motivo'] === $motivo) {
                    $chaves[$chave] = true;
                }
            }
        }

        return array_values(array_filter(
            $this->fontesSelecionadas,
            fn (string $chave) => isset($chaves[$chave]),
        ));
    }

    /**
     * Exclusões achatadas para persistir/transportar por alvo.
     *
     * @return array<string, array<string, array{motivo: string, detalhe: string, campos: list<string>}>>
     */
    public function exclusoesPorAlvo(): array
    {
        $out = [];
        foreach ($this->ordemAlvos as $chaveAlvo) {
            $exclusoes = $this->linhas[$chaveAlvo]['exclusoes'] ?? [];
            if ($exclusoes !== []) {
                $out[$chaveAlvo] = $exclusoes;
            }
        }

        return $out;
    }

    /**
     * @param  callable(array{alvo: array<string, mixed>, aplicaveis: list<string>, exclusoes: array<string, mixed>}): bool  $filtro
     * @return list<array<string, mixed>>
     */
    private function alvosOnde(callable $filtro): array
    {
        $out = [];
        foreach ($this->ordemAlvos as $chaveAlvo) {
            $linha = $this->linhas[$chaveAlvo] ?? null;
            if ($linha !== null && $filtro($linha)) {
                $out[] = $linha['alvo'];
            }
        }

        return $out;
    }

    /** @param  array<string, mixed>|string  $alvo */
    private function chave(array|string $alvo): string
    {
        return is_string($alvo) ? $alvo : self::chaveDe($alvo);
    }
}
