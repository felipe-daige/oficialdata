<?php

namespace App\Services\Consultas\CnjImprobidade;

use App\Services\Consultas\Dto\ImprobidadeClasse;

/**
 * Corpo sajax de `pesquisarRequeridoGetTabela` (CNJ improbidade), já convertido para UTF-8, →
 * veredito + registros.
 *
 * 🔴 **A entrada NÃO é o HTML de `consultar_requerido.php?validar=form`.** É o corpo cru do
 * endpoint sajax, no envelope `+:var res = '<table ...>'; res;` — o valor é um literal JS de
 * string com `\'`, `\"` e `\n` escapados. `analisar()` recorta o envelope, desescapa e só então
 * lê a `<table>`. Contrato medido em 2026-09-03: `docs/plataforma/rpa/cnj-improbidade.md`.
 *
 * 🔴 **Sem `<table>` reconhecida (ex.: o corpo é o objeto de erro `+:var res = { 0: ... }`) =
 * INDETERMINADO.** A origem que respondeu com erro/aviso NUNCA vira "negativa" por omissão — é o
 * bug do `certidao_tcu` espelhado.
 *
 * ## Shape da relação (medido)
 *
 * - **Nada consta:** a tabela traz `Nenhum Requerido encontrado` (`td.msgmErro`) → NEGATIVA, total 0.
 * - **Positivo:** um `<tr>` por condenação (fora o cabeçalho `tr.fundoTr` e o rodapé de paginação).
 *   - `nome` = texto do `a[href*="visualizar_condenacao.php"]`
 *   - `processo` = texto do `a[href*="visualizar_processo.php"]`
 *   - `cpf_cnpj` = `<td>` nu entre as duas âncoras — **só na busca por documento**; ausente na
 *     busca por nome (linha com 2 `<td>` em vez de 3) → `null`. Guardado só com dígitos.
 *   - `condenacao` = sempre `null` — a lista não carrega o teor (vive atrás de
 *     `visualizar_condenacao.php?seq_condenacao=N`, fora do escopo).
 * - **total** = `Número de registros:\s*(\d+)` do rodapé; sem rodapé, `count($registros)`.
 *
 * Sem `symfony/dom-crawler` no vendor (e proibido adicionar dependência) — usa `DOMDocument` +
 * `DOMXPath` da stdlib, no mesmo espírito regex-first do `Esaj\ProcessoParser`.
 */
class CnjResultadoParser
{
    private const MARCADOR_NADA_CONSTA = 'Nenhum Requerido encontrado';

    /**
     * @return array{
     *     classe: ImprobidadeClasse,
     *     total: int,
     *     registros: list<array{cpf_cnpj: ?string, nome: ?string, processo: ?string, condenacao: ?string}>,
     *     mensagem: string
     * }
     */
    public function analisar(string $htmlUtf8): array
    {
        $tabela = $this->extrairTabela($htmlUtf8);

        if ($tabela === null) {
            return $this->indeterminado(
                'A origem não devolveu a relação em `<table>` (corpo sajax fora do envelope esperado ou objeto de erro).'
            );
        }

        // Extrai as linhas ANTES do marcador: uma condenação cujo nome contenha literalmente
        // "Nenhum Requerido encontrado" não pode virar NEGATIVA. O marcador só decide quando
        // não há nenhuma linha com âncora de condenação/processo.
        $registros = $this->extrairRegistros($tabela);

        if ($registros === []) {
            if (str_contains($tabela, self::MARCADOR_NADA_CONSTA)) {
                return [
                    'classe' => ImprobidadeClasse::NEGATIVA,
                    'total' => 0,
                    'registros' => [],
                    'mensagem' => 'Nada consta: nenhum requerido encontrado para o alvo.',
                ];
            }

            return $this->indeterminado(
                'Tabela sem linhas de condenação e sem o marcador de "nada consta" — não conclui.'
            );
        }

        $total = $this->extrairTotal($tabela) ?? count($registros);

        return [
            'classe' => ImprobidadeClasse::POSITIVA,
            'total' => $total,
            'registros' => $registros,
            'mensagem' => 'Constam '.count($registros).' registro(s) de condenação nesta página; total no acervo: '.$total.'.',
        ];
    }

    /**
     * Recorta o envelope `+:var res = '<valor>'; res;` e desescapa o literal JS. Devolve o HTML da
     * tabela, ou `null` se o corpo não casar (envelope ausente, ou `<valor>` é objeto de erro / não
     * contém `<table>`).
     */
    private function extrairTabela(string $corpoSajax): ?string
    {
        $corpo = trim($corpoSajax);

        if (! preg_match("/^\\+:var res = '(.*)';\\s*res;\\s*\$/s", $corpo, $m)) {
            return null;
        }

        $conteudo = strtr($m[1], [
            "\\'" => "'",
            '\\"' => '"',
            '\\n' => "\n",
        ]);

        if (! str_contains($conteudo, '<table')) {
            return null;
        }

        return $conteudo;
    }

    /**
     * @return list<array{cpf_cnpj: ?string, nome: ?string, processo: ?string, condenacao: ?string}>
     */
    private function extrairRegistros(string $tabelaHtml): array
    {
        $doc = new \DOMDocument;
        $anterior = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8">'.$tabelaHtml, LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($anterior);

        $xpath = new \DOMXPath($doc);
        $registros = [];

        foreach ($xpath->query('//tr') as $tr) {
            $nomeNo = $xpath->query('.//a[contains(@href, "visualizar_condenacao.php")]', $tr)->item(0);
            $processoNo = $xpath->query('.//a[contains(@href, "visualizar_processo.php")]', $tr)->item(0);

            if ($nomeNo === null && $processoNo === null) {
                // cabeçalho (tr.fundoTr), rodapé de paginação ou linha "Nenhum Requerido encontrado".
                continue;
            }

            $registros[] = [
                'cpf_cnpj' => $this->cpfCnpjDaLinha($xpath, $tr),
                'nome' => $this->textoOuNull($nomeNo),
                'processo' => $this->textoOuNull($processoNo),
                'condenacao' => null,
            ];
        }

        return $registros;
    }

    /**
     * CPF/CNPJ é o primeiro `<td>` sem âncora e não vazio da linha (fica entre a coluna da
     * condenação e a do processo) — só existe na busca por documento. A origem pode devolvê-lo
     * formatado (`123.456.789-00`) ou cru (`08403652178`, como nos smokes da Fase 0), então
     * reduz-se a dígitos e só se aceita se sobrarem 11 (CPF) ou 14 (CNPJ). Nas linhas de 2
     * colunas (busca por nome) não há `<td>` nu → `null`.
     */
    private function cpfCnpjDaLinha(\DOMXPath $xpath, \DOMNode $tr): ?string
    {
        foreach ($xpath->query('.//td[not(.//a)]', $tr) as $td) {
            $texto = trim($td->textContent);

            if ($texto === '') {
                continue;
            }

            $digitos = preg_replace('/\D/', '', $texto);

            return in_array(strlen($digitos), [11, 14], true) ? $digitos : null;
        }

        return null;
    }

    private function extrairTotal(string $tabelaHtml): ?int
    {
        if (preg_match('/N[uú]mero de registros:\s*(\d+)/iu', $tabelaHtml, $m)) {
            return (int) $m[1];
        }

        return null;
    }

    private function textoOuNull(?\DOMNode $no): ?string
    {
        if ($no === null) {
            return null;
        }

        $texto = trim($no->textContent);

        return $texto === '' ? null : $texto;
    }

    /**
     * @return array{classe: ImprobidadeClasse, total: int, registros: list<array{cpf_cnpj: ?string, nome: ?string, processo: ?string, condenacao: ?string}>, mensagem: string}
     */
    private function indeterminado(string $mensagem): array
    {
        return [
            'classe' => ImprobidadeClasse::INDETERMINADO,
            'total' => 0,
            'registros' => [],
            'mensagem' => $mensagem,
        ];
    }
}
