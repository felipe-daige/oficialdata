<?php

// Família real medida, identidade PF substituída por dados sintéticos.
// O PDF original da PF permanece exclusivamente nas evidências privadas do smoke.
function tjgoCertPdfPfSintetico(string $tipo = 'civel', int $grau = 2): string
{
    $pdf = file_get_contents(base_path('tests/Fixtures/TjgoCertidoes/civel_2g_pj.pdf'));
    $texto = \App\Services\Consultas\Pdf\TextoPdf::identityH($pdf, winAnsi: true);
    $texto = preg_replace('/Requerente : .*? CNPJ : [\d.\/-]+/',
        'Requerente : JOÃO SINTÉTICO Nome da Mãe : MÃE SINTÉTICA Data de Nascimento : 01/01/1980 CPF : 529.982.247-25', $texto);
    if ($tipo === 'criminal') {
        $texto = str_replace(['AÇÕES CIVEIS', 'NATUREZA CIVEL',
            'Esta certidão não abrange os processos do Sistema Eletrônico de Execução Unificado - SEEU.',
            'do Tribunal de Justiça do Estado de Goiás,'],
            ['AÇÕES CRIMINAIS', 'NATUREZA CRIMINAL', '',
                'do Tribunal de Justiça do Estado de Goiás e no Sistema Eletrônico de Execução Unificado - SEEU,'], $texto);
    }
    if ($grau === 1) {
        // Contrato público com identidade inteiramente sintética, sem copiar PDF privado.
        $texto = 'TRIBUNAL DE JUSTIÇA DO ESTADO DE GOIÁS CERTIDÃO NEGATIVA DE AÇÕES '.($tipo === 'civel' ? 'CIVEIS' : 'CRIMINAIS')
            .' TODAS AS COMARCAS dos bancos de dados informatizados dos Sistemas de Primeiro Grau '
            .'a presente certidão foi expedida gratuitamente através da internet '
            .'esta certidão refere-se ao período de 05/1996 até a presente data. ';
        $texto .= $tipo === 'civel'
            ? 'NADA CONSTA contra : execuções fiscais, falências, concordatas, recuperação judicial e insolvência, em andamento '
                .'não positivam a certidão as ações que correm em segredo de justiça e as ações que versam sobre processos de jurisdição voluntária; '
                .'Esta certidão não abrange os processos do Sistema Eletrônico de Execução Unificado - SEEU. '
            : 'AÇÃO PENAL e/ou EXECUÇÃO PENAL, em andamento NADA CONSTA em desfavor de: '
                .'somente positivam ações penais e execuções penais; '
                .'Vara da Auditoria Militar, nos Juizados Especiais Criminais e no Sistema Eletrônico de Execução Unificado - SEEU; ';
        $texto .= 'Documento Publicado Digitalmente em 08/10/2026 - 02:22:05 Localizar pelo código: 102989303109, '
            .'Nº : 102989303109 Requerente : JOÃO SINTÉTICO Nome da Mãe : MÃE SINTÉTICA Data de Nascimento : 01/01/1980 '
            .'CPF : 529.982.247-25 CÓDIGO DE AUTENTICAÇÃO : 102989303109';
    }
    $bytes = mb_convert_encoding($texto, 'Windows-1252', 'UTF-8');
    $stream = 'BT /F1 12 Tf ('.str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $bytes).') Tj ET';

    return "%PDF-1.4\n1 0 obj <</Type/Font/Subtype/Type1/BaseFont/Helvetica/Encoding/WinAnsiEncoding>> endobj\n"
        ."2 0 obj <</Font<</F1 1 0 R>>>> endobj\n3 0 obj <</Length ".strlen($stream).">>\nstream\n".$stream."\nendstream\nendobj\n%%EOF";
}
