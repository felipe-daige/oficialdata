<?php

namespace App\Services\ListasPublicas\Importadores;

/**
 * Lê o texto do PDF do Cadastro de Empregadores do MTE ("lista suja") saído de `pdftotext -layout`.
 *
 * O PDF é uma tabela em que nome e estabelecimento quebram em várias linhas, acima e abaixo da
 * linha que tem o ID e o documento. Medido em 07/12/2026 (505 linhas): 17 com ano, UF ou nome fora
 * da linha do documento, linhas vizinhas sem linha em branco entre elas e um "0" solto na margem
 * direita que gruda os blocos. Por isso:
 *
 * - a ÂNCORA é só "ID no começo + CPF/CNPJ formatado" na mesma linha;
 * - cada outra linha vai para a âncora MAIS PRÓXIMA (linha em branco no meio pesa mais), até 4
 *   linhas de distância, e o cabeçalho de página separa sempre;
 * - nome e estabelecimento saem das COLUNAS da âncora (à esquerda do documento e entre o documento
 *   e a contagem de trabalhadores), então o "0" da margem cai fora sozinho.
 *
 * A busca é pelo DOCUMENTO, que o cadastro publica completo. Nome e endereço são exibição: se a
 * quebra do PDF embaralhar um deles, o resultado continua certo sobre quem consta.
 */
final class TextoCadastroEmpregadores
{
    private const DOC = '/\d{2,3}\.\d{3}\.\d{3}\/\d{4}-\d{2}|\d{3}\.\d{3}\.\d{3}-\d{2}/';

    private const DATA = '/\d{2}\/\d{2}\/\d{4}/';

    private const CNAE = '/\d{4}-\d\/\d{2}/';

    private const SECAO = '/^\s*(I{1,3}|IV|V)\s*-\s*(.+?)\s*$/u';

    private const CABECALHO = '/Cadastro de Empregadores que tenham|\(Portaria Interministerial|Atualização periódica|Página \d+ de \d+|^\s*(I{1,3}|IV|V)\s*-|\bAno da\b|^\s*Trabalhadores\s*$|CNPJ\/CPF|^\s*envolvidos\s*$|procedência|^\s*\(\*\d\)/u';

    private const DISTANCIA_MAXIMA = 4;

    private const UFS = ['AC', 'AL', 'AM', 'AP', 'BA', 'CE', 'DF', 'ES', 'GO', 'MA', 'MG', 'MS', 'MT', 'PA', 'PB', 'PE', 'PI', 'PR', 'RJ', 'RN', 'RO', 'RR', 'RS', 'SC', 'SE', 'SP', 'TO'];

    /** Data de atualização impressa no cabeçalho ("Cadastro atualizado em 07/12/2026"), ISO. */
    public static function dataAtualizacao(string $texto): ?string
    {
        return preg_match('/Cadastro atualizado em (\d{2})\/(\d{2})\/(\d{4})/u', $texto, $m)
            ? "{$m[3]}-{$m[2]}-{$m[1]}" : null;
    }

    /** @return list<array{documento:string, dados:array<string,mixed>}> */
    public static function registros(string $texto): array
    {
        $atualizado = self::dataAtualizacao($texto);
        $notas = self::notas($texto);
        $registros = [];
        $secao = null;
        $segmento = [];
        $secaoDoSegmento = null;

        foreach (preg_split('/\R/u', $texto) as $linha) {
            if (preg_match(self::SECAO, $linha, $m)) {
                $secao = $m[1].' - '.$m[2];
            }

            if (preg_match(self::CABECALHO, $linha)) {
                array_push($registros, ...self::doSegmento($segmento, $secaoDoSegmento, $atualizado));
                $segmento = [];
                $secaoDoSegmento = $secao;

                continue;
            }

            $segmento[] = $linha;
        }

        array_push($registros, ...self::doSegmento($segmento, $secaoDoSegmento, $atualizado));

        // "(*1)" no nome: inclusão por ordem judicial, explicada na nota de rodapé do PDF.
        foreach ($registros as &$r) {
            if (isset($r['dados']['nome']) && preg_match('/\s*\(\*(\d+)\)\s*/', $r['dados']['nome'], $m)) {
                $r['dados']['nome'] = trim(str_replace($m[0], ' ', $r['dados']['nome']));
                if (isset($notas[$m[1]])) {
                    $r['dados']['observacao'] = $notas[$m[1]];
                }
            }
        }

        return $registros;
    }

    /** @return array<string,string> número da nota → texto ("(*2), (*3) Incluído ..." vale para as duas) */
    private static function notas(string $texto): array
    {
        $notas = [];
        preg_match_all('/^((?:\(\*\d+\)[,\s]*)+)(\S.*)$/mu', $texto, $m, PREG_SET_ORDER);

        foreach ($m as [, $marcas, $nota]) {
            preg_match_all('/\(\*(\d+)\)/', $marcas, $numeros);
            foreach ($numeros[1] as $n) {
                $notas[$n] = trim($nota);
            }
        }

        return $notas;
    }

    /**
     * @param  list<string>  $linhas
     * @return list<array{documento:string, dados:array<string,mixed>}>
     */
    private static function doSegmento(array $linhas, ?string $secao, ?string $atualizado): array
    {
        $ancoras = [];
        foreach ($linhas as $i => $linha) {
            if (preg_match('/^\s*\d{1,4}\s/', $linha) && preg_match(self::DOC, $linha)) {
                $ancoras[] = $i;
            }
        }

        // 1ª passada: cada linha vai para a âncora mais perto (linha em branco no meio pesa 10).
        $continuacoes = array_fill_keys($ancoras, []);
        $empates = [];
        foreach ($linhas as $i => $linha) {
            if (trim($linha) === '' || in_array($i, $ancoras, true)) {
                continue;
            }

            $custos = [];
            foreach ($ancoras as $a) {
                $distancia = abs($i - $a);
                if ($distancia > self::DISTANCIA_MAXIMA) {
                    continue;
                }
                $brancas = 0;
                for ($k = min($i, $a) + 1; $k < max($i, $a); $k++) {
                    $brancas += trim($linhas[$k]) === '' ? 1 : 0;
                }
                $custos[$a] = $distancia + 10 * $brancas;
            }

            if ($custos === []) {
                continue;
            }

            asort($custos);
            $melhores = array_keys($custos, reset($custos), true);

            if (count($melhores) === 1) {
                $continuacoes[$melhores[0]][$i] = $linha;
            } else {
                $empates[$i] = [min($melhores), max($melhores)];
            }
        }

        // 2ª passada, empates (linha colada às duas âncoras, à mesma distância): a célula do PDF é
        // centrada na vertical, então a linha vai para a âncora que está MAIS desequilibrada para o
        // lado dela. Medido em 07/12/2026: "a de cima sempre" e "a de baixo sempre" erram, cada uma,
        // em linhas diferentes (inclusões em períodos, endereços longos, a nota (*4)).
        foreach ($empates as $i => [$cima, $baixo]) {
            $contar = fn (int $a, bool $acima) => count(array_filter(array_keys($continuacoes[$a]), fn ($k) => $acima ? $k < $a : $k > $a));
            $faltaCima = $contar($cima, true) - $contar($cima, false);
            $faltaBaixo = $contar($baixo, false) - $contar($baixo, true);
            $continuacoes[$faltaBaixo > $faltaCima ? $baixo : $cima][$i] = $linhas[$i];
        }

        $saida = [];
        foreach ($ancoras as $a) {
            if (($r = self::registro($linhas[$a], $a, $continuacoes[$a], $secao, $atualizado)) !== null) {
                $saida[] = $r;
            }
        }

        return $saida;
    }

    /**
     * @param  array<int,string>  $continuacoes  linhas desta âncora, chave = posição no segmento
     * @return array{documento:string, dados:array<string,mixed>}|null
     */
    private static function registro(string $ancora, int $posAncora, array $continuacoes, ?string $secao, ?string $atualizado): ?array
    {
        if (! preg_match(self::DOC, $ancora, $doc, PREG_OFFSET_CAPTURE)) {
            return null;
        }

        [$docTexto, $ini] = $doc[0];
        $fim = $ini + strlen($docTexto);
        $direita = substr($ancora, $fim);

        preg_match('/^\s*(\d{1,4})\s+(.*)$/s', substr($ancora, 0, $ini), $m);
        $id = (int) ($m[1] ?? 0);
        [$ano, $uf, $nome] = self::anoUfResto($m[2] ?? '');

        // Na direita da âncora: estabelecimento, trabalhadores, CNAE e as datas (quando estão nela).
        $trabalhadores = null;
        $cnae = null;
        $corte = strlen($direita);
        if (preg_match('/\s(\d{1,5})\s+(\d{4}-\d\/\d{2})/', $direita, $t, PREG_OFFSET_CAPTURE)) {
            $trabalhadores = (int) $t[1][0];
            $cnae = $t[2][0];
            $corte = $t[1][1];
        } elseif (preg_match('/\s(\d{1,5})(?=\s|$)/', $direita, $t, PREG_OFFSET_CAPTURE)) {
            $trabalhadores = (int) $t[1][0];
            $corte = $t[1][1];
        }
        if (preg_match(self::DATA, $direita, $d, PREG_OFFSET_CAPTURE)) {
            $corte = min($corte, $d[0][1]);
        }
        $estabelecimento = trim(substr($direita, 0, $corte));

        // As linhas de continuação são cortadas por COLUNA de caractere: o pdftotext alinha por
        // caractere, e um "Ã" à esquerda empurraria um corte por byte para dentro da coluna vizinha.
        $iniC = mb_strlen(substr($ancora, 0, $ini));
        $fimC = $iniC + mb_strlen($docTexto);
        $larguraEstab = mb_strlen(substr($direita, 0, $corte)) + 2;

        foreach ($continuacoes as $linha) {
            [$anoC, $ufC] = self::anoUfResto(trim(mb_substr($linha, 0, $iniC)));
            $ano ??= $anoC;
            $uf ??= $ufC;
        }

        $nome = self::juntar($continuacoes, $posAncora, $nome, fn (string $l) => self::anoUfResto(trim(mb_substr($l, 0, $iniC)))[2]);
        $estabelecimento = self::juntar($continuacoes, $posAncora, $estabelecimento, fn (string $l) => trim(mb_substr($l, $fimC, $larguraEstab)));

        $bloco = implode("\n", $continuacoes)."\n".$direita;
        if ($cnae === null && preg_match(self::CNAE, $bloco, $c)) {
            $cnae = $c[0];
        }
        preg_match_all(self::DATA, $direita, $datas);
        $datas = $datas[0];
        if ($datas === []) {
            preg_match_all(self::DATA, $bloco, $todas);
            $datas = $todas[0];
        }
        // Com uma data só (inclusão por sentença, sem decisão administrativa), ela é a inclusão:
        // é a última coluna da tabela.
        [$decisao, $inclusao] = count($datas) >= 2 ? [$datas[0], $datas[1]] : [null, $datas[0] ?? null];

        // A inclusão pode ser uma série de períodos em várias linhas ("05/04/2024 a 10/05/2024,
        // 09/04/2025"): junta a coluna inteira a partir de onde a data começa na âncora.
        if ($decisao !== null && preg_match_all(self::DATA, $direita, $pos, PREG_OFFSET_CAPTURE) >= 2) {
            $coluna = $fimC + mb_strlen(substr($direita, 0, $pos[0][1][1])) - 2;
            $inclusao = self::juntar($continuacoes, $posAncora, trim(substr($direita, $pos[0][1][1])), fn (string $l) => preg_match(self::DATA, mb_substr($l, $coluna)) ? trim(mb_substr($l, $coluna)) : '', aceitaData: true);
        }

        $digitos = (string) preg_replace('/\D/', '', $docTexto);

        return [
            'documento' => $digitos,
            'dados' => array_filter([
                'id' => $id,
                'ano_acao' => $ano,
                'uf' => $uf,
                'nome' => $nome !== '' ? $nome : null,
                strlen($digitos) === 14 ? 'cnpj' : 'cpf' => $docTexto,
                'estabelecimento' => $estabelecimento !== '' ? $estabelecimento : null,
                'trabalhadores_envolvidos' => $trabalhadores,
                'cnae' => $cnae,
                'decisao_data' => $decisao,
                'inclusao_data' => $inclusao,
                'lista_data' => $atualizado,
                'secao' => $secao,
            ], fn ($v) => $v !== null),
        ];
    }

    /** @return array{0:?string, 1:?string, 2:string} ano, UF e o resto do texto */
    private static function anoUfResto(string $texto): array
    {
        $texto = trim($texto);
        $ano = null;
        $uf = null;

        if (preg_match('/^(20\d{2})(?:\s+(.*))?$/s', $texto, $m)) {
            $ano = $m[1];
            $texto = $m[2] ?? '';
        }

        if (preg_match('/^([A-Z]{2})(?:\s+(.*))?$/s', $texto, $m) && in_array($m[1], self::UFS, true)) {
            $uf = $m[1];
            $texto = $m[2] ?? '';
        }

        return [$ano, $uf, trim($texto)];
    }

    /**
     * Pedaço da coluna nas linhas de cima, o da âncora e o das de baixo, nessa ordem.
     *
     * @param  array<int,string>  $continuacoes
     * @param  callable(string):string  $coluna
     */
    private static function juntar(array $continuacoes, int $posAncora, string $daAncora, callable $coluna, bool $aceitaData = false): string
    {
        $partes = [];
        foreach ($continuacoes as $k => $linha) {
            $pedaco = $coluna($linha);
            // Número solto, CNAE ou data na faixa da coluna é vazamento de outra coluna.
            if ($pedaco !== '' && ($aceitaData || ! preg_match('/^(\d+|\d{4}-\d\/\d{2}|\d{2}\/\d{2}\/\d{4})$/', $pedaco))) {
                $partes[$k] = $pedaco;
            }
        }
        if ($daAncora !== '') {
            $partes[$posAncora] = $daAncora;
        }
        ksort($partes);

        return trim((string) preg_replace('/\s+/', ' ', implode(' ', $partes)));
    }
}
