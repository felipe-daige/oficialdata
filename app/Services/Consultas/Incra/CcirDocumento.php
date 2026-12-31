<?php

namespace App\Services\Consultas\Incra;

/**
 * Lê o PDF oficial do CCIR (texto de `pdftotext -layout`, feito no rpa-1) e devolve o `data[0]` no MESMO
 * formato que a revenda entregava, para a {@see \App\Services\Consultas\Fontes\Advocacia\SncrCcirFonte}
 * mapear sem saber por onde veio. Medido em 25/12/2026 sobre um CCIR real de 2 páginas (exercício 2026).
 *
 * O layout é de colunas: cada cabeçalho tem os valores na linha seguinte, separados por 2+ espaços. As
 * matrículas vêm uma por linha (`MS/SONORA  17/11/2022  61606  4971  -  2  6,5355`) e vão em `_registros`
 * já separadas: a revenda juntava as colunas por espaço, o que quebra cartório com nome composto.
 *
 * O que a página da tela diz (`situacao_ccir`, `situacao_pagamento`) vem em `$tela`, lido pelo robô; o
 * PDF só diz "*** QUITADO ***" quando está quitado.
 */
final class CcirDocumento
{
    /** @param  array<string, string>  $tela  pares lidos da página `opcoesCcir` */
    public static function ler(string $texto, array $tela = []): array
    {
        $linhas = preg_split('/\R/u', str_replace("\f", "\n", $texto)) ?: [];

        [$codigo, $denominacao] = array_pad(self::colunas(self::depois($linhas, '/^CÓDIGO DO IMÓVEL RURAL\s+DENOMINAÇÃO/u')), 2, null);
        $area = self::areaTotal(self::depois($linhas, '/^ÁREA TOTAL \(ha\)\s+CLASSIFICAÇÃO/u'));
        $local = self::colunas(self::depois($linhas, '/^INDICAÇÕES PARA LOCALIZAÇÃO/u'));
        $uf = $local !== [] && preg_match('/^[A-Z]{2}$/', (string) end($local)) === 1 ? array_pop($local) : null;
        $municipio = array_pop($local);
        $modulos = self::numeros(self::depois($linhas, '/^MÓDULO RURAL \(ha\)/u'));
        $areas = self::numeros(self::depois($linhas, '/^REGISTRADA\s+POSSE A JUSTO/u'));
        $declarante = self::depois($linhas, '/^NOME\s+CPF\/CNPJ\s*$/u');
        $nacionalidade = self::depois($linhas, '/^NACIONALIDADE\s+TOTAL DE PESSOAS/u');
        $controle = self::depois($linhas, '/^DATA DE LANÇAMENTO\s+NÚMERO DO CCIR/u');
        $taxa = self::depois($linhas, '/^DÉBITOS ANTERIORES\s+TAXA DE SERVIÇOS/u');
        $taxas = self::numeros($taxa);
        $quitado = $taxa !== null && str_contains($taxa, 'QUITADO');

        preg_match('/^(.+?)\s{2,}([\d.\/-]{11,18})\s*$/u', trim((string) $declarante), $dec);
        preg_match('/^(\S.*?)\s{2,}(\d+)\s*$/u', trim((string) $nacionalidade), $nac);
        preg_match('/(\d{2}\/\d{2}\/\d{4})\s+(\d+)\s+(\d{2}\/\d{2}\/\d{4})(?:\s+DATA DE VENCIMENTO:\s*(\S+))?/u', (string) $controle, $ctl);
        preg_match('/EMISSÃO EXERCÍCIO\s+(\d{4})/u', $texto, $exercicio);
        preg_match('/\b(\d{5}\.\d{5}\.\d{5}\.\d{5})\b/', $texto, $autenticidade);

        $situacaoPagamento = trim((string) ($tela['situacao_pagamento'] ?? '')) ?: ($quitado ? 'Quitado' : null);
        // Sem texto do PDF (pdftotext falhou), a página da tela ainda diz o essencial.
        $codigo ??= trim((string) ($tela['codigo_imovel'] ?? '')) ?: null;
        $denominacao ??= trim((string) ($tela['denominacao'] ?? '')) ?: null;
        $municipio ??= trim((string) ($tela['municipio_sede'] ?? '')) ?: null;

        return array_filter([
            'codigo_imovel' => $codigo,
            'exercicio' => $exercicio[1] ?? null,
            'dados_imovel_rural' => array_filter([
                'codigo_imovel' => $codigo,
                'denominacao_imovel' => $denominacao,
                'area_total' => $area['total'],
                'classificacao_fundiaria' => $area['classificacao'],
                'data_processamento_ultima_declaracao' => $area['ultima_declaracao'],
                'area_certificada' => $area['certificada'],
                'indicacoes_localizacao_imovel' => $local !== [] ? implode(' ', $local) : null,
                'municipio_sede' => $municipio,
                'uf' => $uf,
                'modulo_rural' => $modulos[0] ?? null,
                'numero_modulos_rurais' => $modulos[1] ?? null,
                'modulo_fiscal' => $modulos[2] ?? null,
                'numero_modulos_fiscais' => $modulos[3] ?? null,
                // Grafia da revenda ("pacelamento"): é a chave que o mapeamento da fonte lê.
                'fracao_minima_pacelamento' => $modulos[4] ?? null,
                'area_registrada' => $areas[0] ?? null,
                'area_posse_justo_titulo' => $areas[1] ?? null,
                'area_posse_simples_ocupacao' => $areas[2] ?? null,
                'area_medida' => $areas[3] ?? null,
            ], fn ($v) => $v !== null && $v !== ''),
            '_registros' => self::registros($linhas),
            'vinculacoes' => self::vinculacoes(self::depois($linhas, '/^CIB\s+CAR\s*$/u')),
            'dados_declarante' => array_filter([
                'nome' => $dec[1] ?? null,
                'cpf_cnpj' => $dec[2] ?? null,
                'nacionalidade' => $nac[1] ?? null,
                'total_pessoas_relacionadas_imovel' => $nac[2] ?? null,
            ]),
            'dados_controle' => array_filter([
                'data_lancamento' => $ctl[1] ?? null,
                'numero_ccir' => $ctl[2] ?? ($tela['numero_ccir'] ?? null),
                'data_geracao_ccir' => $ctl[3] ?? null,
                'data_vencimento' => self::data($ctl[4] ?? ($tela['data_vencimento'] ?? null)),
            ]),
            'taxa_servicos_cadastrais' => array_filter([
                'debitos_anteriores' => $taxas[0] ?? null,
                'taxa_servicos_cadastrais' => $taxas[1] ?? null,
                'valor_cobrado' => $taxas[2] ?? null,
                'multa' => $taxas[3] ?? null,
                'juros' => $taxas[4] ?? null,
                'valor_total' => $taxas[5] ?? self::reais($tela['valor_total'] ?? null),
            ], fn ($v) => $v !== null && $v !== ''),
            'situacao_ccir' => trim((string) ($tela['situacao_ccir'] ?? '')) ?: ($quitado ? 'CCIR Quitado' : null),
            'situacao_pagamento' => $situacaoPagamento,
            'numero_autenticidade' => $autenticidade[1] ?? null,
            'dados_titulares' => self::titulares($linhas),
            'observacoes' => self::observacoes($linhas),
        ], fn ($v) => $v !== null && $v !== '' && $v !== []);
    }

    /** A primeira linha com texto depois do cabeçalho (a 1ª ocorrência: a página 2 repete o cabeçalho). */
    private static function depois(array $linhas, string $cabecalho): ?string
    {
        foreach ($linhas as $i => $linha) {
            if (preg_match($cabecalho, trim($linha)) !== 1) {
                continue;
            }
            for ($j = $i + 1; $j < count($linhas); $j++) {
                if (trim($linhas[$j]) !== '') {
                    return rtrim($linhas[$j]);
                }
            }
        }

        return null;
    }

    /** @return list<string> */
    private static function colunas(?string $linha): array
    {
        return $linha === null || trim($linha) === '' ? [] : array_values(preg_split('/\s{2,}/u', trim($linha)) ?: []);
    }

    /** @return list<string> números no formato da origem ("15.979,5893") */
    private static function numeros(?string $linha): array
    {
        preg_match_all('/(?<![\w\/])\d{1,3}(?:\.\d{3})*,\d+(?![\w\/])/u', (string) $linha, $m);

        return $m[0];
    }

    /** "15.979,5893 Grande Propriedade Produtiva   06/06/2024   0,0000": a classificação cola na área. */
    private static function areaTotal(?string $linha): array
    {
        $saida = ['total' => null, 'classificacao' => null, 'ultima_declaracao' => null, 'certificada' => null];
        if (preg_match('/^\s*([\d.]+,\d+)\s+(.*)$/u', (string) $linha, $m) !== 1) {
            return $saida;
        }
        $saida['total'] = $m[1];
        $resto = self::colunas($m[2]);
        $saida['classificacao'] = array_shift($resto);
        foreach ($resto as $valor) {
            if (preg_match('/^\d{2}\/\d{2}\/\d{4}$/', $valor) === 1) {
                $saida['ultima_declaracao'] = $valor;
            } elseif (preg_match('/^[\d.]+,\d+$/', $valor) === 1) {
                $saida['certificada'] = $valor;
            }
        }

        return $saida;
    }

    /** @return list<array<string, string>> uma linha por matrícula que compõe o imóvel */
    private static function registros(array $linhas): array
    {
        $registros = [];
        foreach ($linhas as $linha) {
            if (preg_match('/^\s*([A-Z]{2}\/\S.*?)\s{2,}(\d{2}\/\d{2}\/\d{4})\s+(\S+)\s+(\S+)\s+(\S+)\s+(\S+)\s+([\d.]+,\d+)\s*$/u', $linha, $m) === 1) {
                $registros[] = [
                    'cartorio_uf_municipio' => $m[1],
                    'data_registro' => $m[2],
                    'cns_oficio' => $m[3],
                    'matricula' => $m[4],
                    'registro' => $m[5],
                    'livro_ficha' => $m[6],
                    'area' => $m[7],
                ];
            }
        }

        return $registros;
    }

    /** CIB (8 dígitos, o antigo NIRF) e CAR (`UF-IBGE-…`), pelo formato: a coluna no texto não é confiável. */
    private static function vinculacoes(?string $linha): array
    {
        $saida = [];
        foreach (self::colunas($linha) as $valor) {
            if (preg_match('/^(\d\.?\d{3}\.?\d{3}-?\d|\d{8})$/', $valor) === 1) {
                $saida['cib'] = $valor;
            } elseif (preg_match('/^[A-Z]{2}-\d{7}-[0-9A-F.]+$/i', $valor) === 1) {
                $saida['car'] = strtoupper($valor);
            }
        }

        return $saida;
    }

    /** @return list<array<string, string>> */
    private static function titulares(array $linhas): array
    {
        $titulares = [];
        $dentro = false;
        foreach ($linhas as $linha) {
            $t = trim($linha);
            if (preg_match('/^DADOS DOS TITULARES/u', $t) === 1) {
                $dentro = true;

                continue;
            }
            if (! $dentro || $t === '' || preg_match('/^CPF\/CNPJ\s+NOME/u', $t) === 1) {
                continue;
            }
            if (preg_match('/^([\d.\/*-]{11,18})\s+(.+?)\s{2,}(.+?)\s{2,}([\d.,]+)$/u', $t, $m) !== 1) {
                break;
            }
            $titulares[] = ['cpf_cnpj' => $m[1], 'nome' => $m[2], 'condicao' => $m[3], 'detencao_percentual' => $m[4]];
        }

        return $titulares;
    }

    /** @return list<string> as observações numeradas do certificado (ex.: "imóvel não possui dados geográficos") */
    private static function observacoes(array $linhas): array
    {
        $saida = [];
        $dentro = false;
        foreach ($linhas as $linha) {
            $t = trim($linha);
            if ($t === 'OBSERVAÇÕES') {
                $dentro = true;

                continue;
            }
            if (! $dentro) {
                continue;
            }
            if (preg_match('/^\d+\.\s+(.+)$/u', $t, $m) !== 1) {
                break;
            }
            $saida[] = $m[1];
        }

        return $saida;
    }

    private static function data(?string $valor): ?string
    {
        return preg_match('/^\d{2}\/\d{2}\/\d{4}$/', trim((string) $valor)) === 1 ? trim((string) $valor) : null;
    }

    private static function reais(?string $valor): ?string
    {
        return preg_match('/([\d.]+,\d{2})/', (string) $valor, $m) === 1 ? $m[1] : null;
    }
}
