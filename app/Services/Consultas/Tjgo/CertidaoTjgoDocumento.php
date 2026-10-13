<?php

namespace App\Services\Consultas\Tjgo;

use App\Services\Consultas\Pdf\TextoPdf;
use App\Support\Documento;

/** Negativas PF de primeiro/segundo grau e PJ de segundo grau, medidas em 08/10/2026. */
final class CertidaoTjgoDocumento
{
    public static function de(string $pdf): ?array
    {
        if (! str_starts_with($pdf, '%PDF-') || strlen($pdf) > 10 * 1024 * 1024) {
            return null;
        }

        return self::texto(TextoPdf::identityH($pdf, winAnsi: true));
    }

    public static function texto(string $texto): ?array
    {
        $t = trim((string) preg_replace('/\s+/u', ' ', $texto));
        $tipo = str_contains($t, 'CERTIDÃO NEGATIVA DE AÇÕES CIVEIS') ? 'civel'
            : (str_contains($t, 'CERTIDÃO NEGATIVA DE AÇÕES CRIMINAIS') ? 'criminal' : null);
        if ($tipo === null || ! str_contains($t, 'TRIBUNAL DE JUSTIÇA DO ESTADO DE GOIÁS')
            || ! str_contains($t, 'a presente certidão foi expedida gratuitamente através da internet')
            || ! preg_match('/Nº : (\d{12}) Requerente : (.+?) (CPF|CNPJ) : ([\d.\/-]+) CÓDIGO DE AUTENTICAÇÃO : (\d{12})$/', $t, $alvo)
            || ! preg_match('/Documento Publicado Digitalmente em (\d{2}\/\d{2}\/\d{4}) (?:- )?(\d{2}:\d{2}:\d{2}) Localizar pelo código: (\d{12}),/', $t, $data)
            || $alvo[1] !== $alvo[5] || $data[3] !== $alvo[1]) {
            return null;
        }
        $pessoa = $alvo[3] === 'CPF' ? 'PF' : 'PJ';
        $escopo = self::escopo($t, $tipo, $pessoa);
        if ($escopo === null) {
            return null;
        }
        $nome = $alvo[2];
        $identidade = [];
        if ($pessoa === 'PF') {
            if (! preg_match('/^(.+?) Nome da Mãe : (.+?) Data de Nascimento : (\d{2}\/\d{2}\/\d{4})$/', $nome, $pf)) {
                return null;
            }
            $nascimento = \DateTimeImmutable::createFromFormat('!d/m/Y', $pf[3]);
            if (! $nascimento || $nascimento->format('d/m/Y') !== $pf[3]) {
                return null;
            }
            $nome = $pf[1];
            $identidade = ['nome_mae_certidao' => $pf[2], 'nascimento_certidao' => $pf[3]];
        }
        $documento = Documento::normalizar($alvo[4]);
        $dia = \DateTimeImmutable::createFromFormat('!d/m/Y', $data[1]);
        if (! $dia || $dia->format('d/m/Y') !== $data[1]
            || ! is_string($documento) || strlen($documento) !== ($pessoa === 'PF' ? 11 : 14) || ! Documento::valido($documento)) {
            return null;
        }

        return ['tribunal' => 'TJGO', 'tipo' => $tipo, 'tipo_pessoa' => $pessoa,
            'documento_certidao' => $documento, 'nome_certidao' => $nome, 'certidao_codigo' => $alvo[1],
            'emissao_data' => $data[1], 'emissao_hora' => $data[2], 'status' => 'Negativa', 'nada_consta' => true,
            'data_validade' => null, 'emissao_gratuita' => true] + $identidade + $escopo;
    }

    private static function escopo(string $t, string $tipo, string $pessoa): ?array
    {
        $exclui = str_contains($t, 'Esta certidão não abrange os processos do Sistema Eletrônico de Execução Unificado - SEEU.');
        if (str_contains($t, 'TODAS AS COMARCAS')) {
            if ($pessoa !== 'PF' || ! str_contains($t, 'dos bancos de dados informatizados dos Sistemas de Primeiro Grau')
                || ! str_contains($t, 'esta certidão refere-se ao período de 05/1996 até a presente data.')) {
                return null;
            }
            if ($tipo === 'civel') {
                if (! $exclui || ! str_contains($t, 'NADA CONSTA contra :')
                    || ! str_contains($t, 'execuções fiscais, falências, concordatas, recuperação judicial e insolvência, em andamento')
                    || ! str_contains($t, 'não positivam a certidão as ações que correm em segredo de justiça e as ações que versam sobre processos de jurisdição voluntária;')) {
                    return null;
                }
                $acervos = ['Sistemas informatizados de Primeiro Grau — todas as comarcas'];
                $exclusoes = ['SEEU', 'Segredo de justiça e jurisdição voluntária não positivam'];
            } else {
                if ($exclui || ! str_contains($t, 'AÇÃO PENAL e/ou EXECUÇÃO PENAL, em andamento')
                    || ! preg_match('/NADA CONSTA em desfavor de\s*:/', $t)
                    || ! str_contains($t, 'somente positivam ações penais e execuções penais;')
                    || ! str_contains($t, 'Vara da Auditoria Militar, nos Juizados Especiais Criminais e no Sistema Eletrônico de Execução Unificado - SEEU;')) {
                    return null;
                }
                $acervos = ['Sistemas informatizados de Primeiro Grau — todas as comarcas', 'Vara da Auditoria Militar', 'Juizados Especiais Criminais', 'SEEU'];
                $exclusoes = [];
            }

            return ['grau' => 1, 'acervos' => $acervos, 'exclusoes' => $exclusoes,
                'cobertura_inicio' => '1996-05', 'abrangencia' => 'Todas as comarcas de Goiás, bancos informatizados de 1º grau, desde 05/1996. '.($tipo === 'civel' ? 'Segredo de justiça e jurisdição voluntária não positivam; exclui SEEU.' : 'Somente ações penais e execuções penais; inclui Auditoria Militar, JECrim e SEEU.')];
        }
        $natureza = $tipo === 'civel' ? 'CIVEL' : 'CRIMINAL';
        $seeu = $pessoa === 'PF' && $tipo === 'criminal';
        $inclui = str_contains($t, 'do Tribunal de Justiça do Estado de Goiás e no Sistema Eletrônico de Execução Unificado - SEEU,');
        if (! str_contains($t, 'NADA CONSTA em tramitação contra :')
            || ! str_contains($t, 'NATUREZA '.$natureza.' no Sistema de Segundo Grau (SSG)')
            || ! str_contains($t, 'ESTA CERTIDÃO ABRANGE OS PROCESSOS DO SISTEMA DE SEGUNDO GRAU E SISTEMA DE PROCESSO DIGITAL')
            || ! str_contains($t, 'OS PROCESSOS DA JUSTIÇA MILITAR ESTADUAL DE COMPETÊNCIA DO 2º GRAU DE JURISDIÇÃO')
            || ($seeu && (! $inclui || $exclui)) || (! $seeu && (! $exclui || $inclui))) {
            return null;
        }

        return ['grau' => 2, 'acervos' => array_merge(['SSG', 'Processo Digital', 'Justiça Militar Estadual — 2º grau'], $seeu ? ['SEEU'] : []),
            'exclusoes' => $seeu ? [] : ['SEEU'], 'abrangencia' => ($tipo === 'civel' ? 'Cível' : 'Criminal').' de 2º grau; SSG, Processo Digital e competência militar de 2º grau. '.($seeu ? 'Inclui consulta SEEU conforme PDF.' : 'Exclui SEEU.')];
    }
}
