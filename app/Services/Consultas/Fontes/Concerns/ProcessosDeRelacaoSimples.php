<?php

namespace App\Services\Consultas\Fontes\Concerns;

use App\Support\DataBr;

/**
 * Implementação padrão de `registrosDe()` e `dadosProcessoDe()` do contrato `FonteProcessual`,
 * para o caso comum: a relação de processos é uma lista de OBJETOS dentro do `data[0]`.
 *
 * Existe para que uma fonte de tribunal novo precise declarar apenas o que é ESPECÍFICO dele
 * (`chavesLista()`, `chaveNumeroNoRegistro()`, `movimentacoesDe()`) e ganhe a captura do acervo
 * de graça. Sem isto, cada tribunal reescreveria a mesma varredura de chaves candidatas — e a
 * chance de divergirem em silêncio é alta.
 *
 * Fonte cujo formato fuja disto (relação como lista de escalares, drill em nível separado) deve
 * sobrescrever os dois métodos. Ver docs/produtos/monitoramento-processos/expansao-tribunais.md.
 *
 * @phpstan-require-implements \App\Services\Consultas\Contracts\FonteProcessual
 */
trait ProcessosDeRelacaoSimples
{
    /** Campos do registro que viram `polos` — o rótulo varia com a classe processual. */
    protected function chavesPolo(): array
    {
        return [
            'autor', 'reu', 'reqte', 'reqdo', 'exectdo', 'exeqte', 'embargte', 'embargdo',
            'fiadterc', 'indiciado', 'advogado', 'partes', 'polo_ativo', 'polo_passivo',
        ];
    }

    /** Coleções aninhadas preservadas em `extras` — dado já pago que o resumo descarta. */
    protected function chavesExtras(): array
    {
        return [
            'peticoes_diversas', 'audiencias', 'historico_classes', 'apensos', 'incidentes',
            'outros_numeros', 'controle', 'area', 'apensado', 'julgamentos', 'protocolos',
        ];
    }

    /** Candidatas ao campo de valor da causa, em ordem de preferência (numérico primeiro). */
    protected function chavesValorAcao(): array
    {
        return ['normalizado_valor_acao', 'valor_acao', 'valor_causa'];
    }

    /** Candidatas ao campo de distribuição/autuação. */
    protected function chavesDistribuicao(): array
    {
        return ['distribuicao', 'data_distribuicao', 'datahora_distribuicao', 'autuacao'];
    }

    public function registrosDe(array $raw): array
    {
        $data = $raw['data'][0] ?? null;

        if (! is_array($data)) {
            return [];
        }

        foreach ($this->chavesLista() as $chave) {
            $lista = $data[$chave] ?? null;

            // Só lista de OBJETOS vira acervo. Lista de escalares (números soltos, como no TJSP
            // 2º grau) não carrega dados do processo — tratá-la aqui produziria registros vazios,
            // que é o bug já pago naquela fonte.
            if (is_array($lista) && $lista !== [] && array_is_list($lista) && is_array($lista[0])) {
                return $lista;
            }
        }

        return [];
    }

    public function dadosProcessoDe(array $registro): array
    {
        $filtrar = fn (array $chaves) => array_filter(
            array_intersect_key($registro, array_flip($chaves)),
            fn ($v) => $v !== null && $v !== '' && $v !== [],
        );

        return array_filter([
            'classe' => $registro['classe'] ?? $registro['classe_processual'] ?? null,
            'assunto' => $registro['assunto'] ?? $registro['assunto_principal'] ?? null,
            'foro' => $registro['foro'] ?? $registro['comarca'] ?? null,
            'vara' => $registro['vara'] ?? $registro['orgao_julgador'] ?? null,
            'juiz' => $registro['juiz'] ?? $registro['relator'] ?? null,
            'valor_acao' => $this->primeiroNumerico($registro, $this->chavesValorAcao()),
            'distribuicao_em' => $this->primeiraData($registro, $this->chavesDistribuicao()),
            'grau' => $this->grausAtendidos()[0] ?? null,
            'polos' => $filtrar($this->chavesPolo()) ?: null,
            'extras' => $filtrar($this->chavesExtras()) ?: null,
        ], fn ($v) => $v !== null);
    }

    /**
     * Primeiro campo numérico entre os candidatos. A origem costuma mandar o valor formatado
     * ("R$ 8.612.137,00") ao lado do numérico — só o segundo serve, e converter o formatado na
     * marra erraria a escala em milhar/decimal brasileiro.
     */
    private function primeiroNumerico(array $registro, array $chaves): ?float
    {
        foreach ($chaves as $chave) {
            if (is_numeric($registro[$chave] ?? null)) {
                return (float) $registro[$chave];
            }
        }

        return null;
    }

    /**
     * Primeira data reconhecível entre os candidatos, em `Y-m-d H:i:s`.
     *
     * O campo vem sujo: o e-SAJ manda "24/09/2025 às 01:39 - Direcionada" (data + hora + motivo).
     * Extrai-se dd/mm/aaaa e a hora quando houver — sempre por `DataBr::parse`, porque
     * `Carbon::parse('03/08/2026')` leria 8 de março.
     */
    private function primeiraData(array $registro, array $chaves): ?string
    {
        foreach ($chaves as $chave) {
            $bruto = $registro[$chave] ?? null;

            if (! is_string($bruto) || ! preg_match('/(\d{2}\/\d{2}\/\d{4})(?:\D+(\d{2}:\d{2}))?/u', $bruto, $m)) {
                continue;
            }

            if (($data = DataBr::parse($m[1])) !== null) {
                return $data->setTimeFromTimeString($m[2] ?? '00:00')->toDateTimeString();
            }
        }

        return null;
    }
}
