<?php

namespace App\Services\Consultas\Rffp;

/**
 * Lê o relatório "Representações Fiscais para Fins Penais encaminhadas ao Ministério Público
 * Federal" da Receita (o PDF do serviço RFFP), já passado pelo `pdftotext -layout`.
 *
 * O PDF repete um bloco por representação:
 *
 *     Contribuinte:                    NOME
 *     CPF/CNPJ/Identidade/Passaporte:  11.222.333/0001-01
 *     Processo de Representação Fiscal   Área   Unidade da Receita Federal
 *     10530.111111/2023-53   FISCALIZAÇÃO   05.1.02.00    DRF-FEIRA DE SANTANA
 *     Encaminhamento da Receita Federal   Data do Encaminhamento
 *     Encaminhado ao MPF   06/08/2025
 *     Responsável   Cargo/Vinculação   CPF/Identidade/Passaporte
 *     FULANO   DIRETOR   xxx.109.897-xx          (uma linha por responsável)
 *     Tipificação do Ilícito
 *     ARTIGO EM CAIXA ALTA                         (um ou mais pares artigo + descrição)
 *     Descrição em caixa mista, em uma ou várias linhas.
 *
 * 🔴 As colunas se separam por DOIS ou mais espaços, e a largura muda de página para página
 * (medido no PDF da Petrobras, 22/12/2026: a última página encolhe as colunas). Nunca ler por
 * posição de caractere. A quebra de página (`\f`) pode cair no meio de um bloco.
 *
 * Regra pura, sem I/O. Contrato: docs/provedores/receita-federal/rffp.md.
 */
class RelatorioRffp
{
    /**
     * @return array{
     *     pesquisa: ?string,
     *     periodo: ?string,
     *     emitido_em: ?string,
     *     registros: list<array<string, mixed>>
     * }
     */
    public static function ler(string $texto): array
    {
        $texto = str_replace(["\r\n", "\r", "\f"], ["\n", "\n", "\n"], $texto);

        $pesquisa = preg_match('/PESQUISA POR\s+(.+?)\s*$/mu', $texto, $m) === 1 ? trim($m[1]) : null;
        $periodo = preg_match('/Período:\s*(\d{2}\/\d{2}\/\d{4})\s+a\s+(\d{2}\/\d{2}\/\d{4})/u', $texto, $m) === 1
            ? "{$m[1]} a {$m[2]}" : null;
        $emitido = preg_match('/Data e hora de emissão:\s*(\d{2}\/\d{2}\/\d{4}\s+\d{2}:\d{2}(?::\d{2})?)/u', $texto, $m) === 1
            ? $m[1] : null;

        $registros = [];
        $atual = null;
        $secao = null;

        foreach (explode("\n", $texto) as $linha) {
            $linha = trim($linha);

            if ($linha === '' || str_starts_with($linha, 'Data e hora de emissão')) {
                continue;
            }

            if (preg_match('/^Contribuinte:\s*(.*)$/u', $linha, $m) === 1) {
                if ($atual !== null) {
                    $registros[] = self::fechar($atual);
                }
                $atual = self::novo(trim($m[1]));
                $secao = null;

                continue;
            }

            if ($atual === null) {
                continue; // cabeçalho do relatório
            }

            if (preg_match('/^CPF\/CNPJ\/Identidade\/Passaporte:\s*(.*)$/u', $linha, $m) === 1) {
                $atual['documento'] = trim($m[1]) ?: null;

                continue;
            }

            if (str_starts_with($linha, 'Processo de Representação Fiscal')) {
                $secao = 'processo';

                continue;
            }

            if (str_starts_with($linha, 'Encaminhamento da Receita Federal')) {
                $secao = 'encaminhamento';

                continue;
            }

            if (str_starts_with($linha, 'Responsável') && str_contains($linha, 'Cargo')) {
                $secao = 'responsaveis';

                continue;
            }

            if (str_starts_with($linha, 'Tipificação do Ilícito')) {
                $secao = 'tipificacao';

                continue;
            }

            $colunas = preg_split('/\s{2,}/u', $linha) ?: [$linha];

            switch ($secao) {
                case 'processo':
                    $atual['processo'] = $colunas[0];
                    $atual['area'] = $colunas[1] ?? null;
                    // "05.1.02.00    DRF-FEIRA DE SANTANA": o código da unidade e o nome vêm em colunas separadas.
                    $unidade = array_slice($colunas, 2);
                    if ($unidade !== [] && preg_match('/^[\d.]+$/', $unidade[0]) === 1) {
                        array_shift($unidade);
                    }
                    $atual['unidade_receita'] = $unidade !== [] ? implode(' ', $unidade) : null;
                    $secao = null;
                    break;

                case 'encaminhamento':
                    $ultima = end($colunas);
                    if (count($colunas) > 1 && preg_match('/^\d{2}\/\d{2}\/\d{4}$/', (string) $ultima) === 1) {
                        $atual['data_encaminhamento'] = $ultima;
                        array_pop($colunas);
                    }
                    $atual['encaminhamento'] = implode(' ', $colunas);
                    $secao = null;
                    break;

                case 'responsaveis':
                    $atual['_responsaveis'][] = array_filter([
                        'nome' => $colunas[0],
                        'cargo' => $colunas[1] ?? null,
                        'documento' => $colunas[2] ?? null,
                    ], fn ($v) => $v !== null && $v !== '');
                    break;

                case 'tipificacao':
                    // O artigo vem em caixa alta; a descrição dele, em caixa mista e às vezes em várias linhas.
                    // Minúscula por faixa explícita: `º` (de "LEI Nº") muda de categoria Unicode entre versões.
                    if (preg_match('/[a-zà-öø-ÿ]/u', $linha) !== 1) {
                        $atual['_tipificacoes'][] = ['artigo' => $linha, 'descricao' => ''];
                    } elseif ($atual['_tipificacoes'] !== []) {
                        $i = array_key_last($atual['_tipificacoes']);
                        $atual['_tipificacoes'][$i]['descricao'] = trim($atual['_tipificacoes'][$i]['descricao'].' '.$linha);
                    } else {
                        $atual['_tipificacoes'][] = ['artigo' => '', 'descricao' => $linha];
                    }
                    break;
            }
        }

        if ($atual !== null) {
            $registros[] = self::fechar($atual);
        }

        return ['pesquisa' => $pesquisa, 'periodo' => $periodo, 'emitido_em' => $emitido, 'registros' => $registros];
    }

    /**
     * O documento pesquisado, como o cabeçalho o mostra, confere com o pedido? A Receita mascara
     * parte dos dígitos (`11.222.333/xxxx-xx`, `xxx.109.897-xx`): só se comparam os visíveis.
     * Sem cabeçalho legível não há como afirmar o contrário, e o relatório é aceito.
     */
    public static function documentoConfere(?string $pesquisa, string $pedido): bool
    {
        if ($pesquisa === null || ! str_contains($pesquisa, ':')) {
            return true;
        }

        $mostrado = strtolower((string) preg_replace('/[^0-9xX]/', '', substr($pesquisa, strrpos($pesquisa, ':') + 1)));
        $pedido = (string) preg_replace('/\D/', '', $pedido);

        if ($mostrado === '' || $pedido === '') {
            return true;
        }

        $n = min(strlen($mostrado), strlen($pedido));
        for ($i = 0; $i < $n; $i++) {
            if ($mostrado[$i] !== 'x' && $mostrado[$i] !== $pedido[$i]) {
                return false;
            }
        }

        return true;
    }

    /** @return array<string, mixed> */
    private static function novo(string $contribuinte): array
    {
        return [
            'contribuinte' => $contribuinte !== '' ? $contribuinte : null,
            'documento' => null,
            'processo' => null,
            'area' => null,
            'unidade_receita' => null,
            'encaminhamento' => null,
            'data_encaminhamento' => null,
            '_responsaveis' => [],
            '_tipificacoes' => [],
        ];
    }

    /**
     * Registro final: os responsáveis e as tipificações também em texto corrido, que é o que o
     * card de lista sabe mostrar (uma linha por registro, `Rótulo: valor`).
     *
     * @return array<string, mixed>
     */
    private static function fechar(array $r): array
    {
        $responsaveis = $r['_responsaveis'];
        $tipificacoes = $r['_tipificacoes'];
        unset($r['_responsaveis'], $r['_tipificacoes']);

        $r['responsaveis'] = $responsaveis === [] ? null : implode('; ', array_map(
            fn (array $p) => $p['nome'].(isset($p['cargo']) ? " ({$p['cargo']})" : ''),
            $responsaveis,
        ));
        $r['tipificacao'] = implode('; ', array_values(array_filter(array_column($tipificacoes, 'artigo')))) ?: null;
        $r['ilicito'] = implode(' ', array_values(array_filter(array_column($tipificacoes, 'descricao')))) ?: null;
        $r['responsaveis_lista'] = $responsaveis;
        $r['tipificacoes'] = $tipificacoes;

        return array_filter($r, fn ($v) => $v !== null && $v !== []);
    }
}
