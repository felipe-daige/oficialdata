<?php

/*
 * Recorte do `resultado_dados` do lote 997 (Transportes Bem Vindo, CNPJ 04.648.053/0001-74),
 * o caso que expôs o Score Fiscal antigo: saía 0 · Baixo Risco com 113 protestos, 13 negativações
 * em bureau, 79 processos, CEAT/MPF positivas e recuperação judicial na razão social.
 * Valores copiados do banco em 13/11/2026; listas de registros reduzidas ao mínimo.
 */

return [
    '_alvo_contexto' => ['documento' => '04648053000174', 'tipo_pessoa' => 'PJ', 'uf' => 'SC'],
    '_fontes_meta' => ['cndt' => [], 'protestos' => []],
    'razao_social' => 'TRANSPORTES BEM VINDO LTDA - EM RECUPERACAO JUDICIAL',
    'email' => 'contato@exemplo.com.br',
    'situacao_cadastral' => 'ATIVA',
    'cnd_federal' => [
        'status' => 'Positiva com efeitos de negativa',
        'situacao' => 'Válida',
        'emissao_data' => '18/10/2026',
    ],
    'cndt' => ['status' => 'Negativa', 'emissao_data' => '18/10/2026'],
    'sintegra' => ['situacao' => 'ATIVA', 'uf' => 'SC'],
    'ceat_trt_direta' => ['status' => 'Positiva', 'total_processos' => '1', 'emissao_data' => '18/10/2026'],
    'ceat_trt_digital_direta' => ['status' => 'Positiva', 'total_processos' => '1', 'emissao_data' => '18/10/2026'],
    'certidao_mpf_direta' => ['status' => 'Positiva', 'emissao_data' => '18/10/2026'],
    'certidao_mpt_direta' => ['status' => 'Negativa', 'emissao_data' => '18/10/2026'],
    'certidao_stj_direta' => ['status' => 'Negativa', 'emissao_data' => '18/10/2026'],
    'certidao_trf_direta' => ['status' => 'Negativa', 'nada_consta' => true],
    'certidao_trf_criminal_direta' => ['status' => 'Negativa', 'nada_consta' => true],
    'pgfn_devedores' => ['status' => 'Negativa', 'nada_consta' => true, 'total_registros' => 0],
    'cadin_nacional' => ['status' => 'Negativa', 'nada_consta' => true, 'total_registros' => 0],
    'mte_certidao_debitos_direta' => ['status' => 'Negativa', 'emissao_data' => '18/10/2026'],
    'ibama_regularidade' => ['status' => 'Regular'],
    'ibama_embargos' => ['status' => 'Negativa'],
    'ibama_debitos' => ['status' => 'Negativa'],
    'ibama_autuacoes' => ['status' => 'Negativa', 'nada_consta' => true, 'total_registros' => 0],
    'protestos' => [
        'status' => 'Positiva',
        'nada_consta' => false,
        'valor_total' => 'R$ 650.667,58',
        'total_titulos' => 113,
        'total_registros' => 113,
        'comprovante_arquivado_em' => '2026-10-19T01:04:06+00:00',
        'registros' => [['uf' => 'SC', 'valor_protestado' => 'R$ 4.573,62']],
    ],
    'credito_score_pj' => [
        'status' => 'Positiva',
        'nada_consta' => false,
        'score' => 310,
        'valor_total' => 'R$ 4.931.710,24',
        'total_registros' => 13,
        'comprovante_arquivado_em' => '2026-10-19T01:04:10+00:00',
    ],
    'bcb_valores_receber' => ['status' => 'Positiva', 'possui_valores_receber' => true, 'nada_consta' => false],
    'inpi_marcas_titular' => ['status' => 'Positiva', 'total_registros' => 2],
    'participacao_societaria' => ['status' => 'Negativa', 'total_registros' => 0],
    'tjsc_eproc_primeiro_grau' => [
        'status' => 'Positiva',
        'nada_consta' => false,
        'total_registros' => 65,
        'consultado_em' => '2026-10-19T01:05:00+00:00',
        'registros' => [[
            'classe' => 'Procedimento Comum Cível',
            'situacao' => 'BAIXADO',
            'parte_consultada' => 'Reu: TRANSPORTES BEM VINDO LTDA EM RECUPERACAO JUDICIAL',
        ]],
    ],
    'tjsc_eproc_segundo_grau' => ['status' => 'Positiva', 'nada_consta' => false, 'total_registros' => 11, 'registros' => []],
    'trf4_processos_primeiro_grau' => ['status' => 'Positiva', 'nada_consta' => false, 'total_registros' => 3, 'registros' => []],
    'trf4_processos_segundo_grau' => ['status' => 'Negativa', 'nada_consta' => true, 'total_registros' => 0],
];
