<?php

/*
 * Nota fiscal de serviço (NFS-e) emitida pelo console admin, sob pedido, pelo Asaas.
 *
 * Spec: docs/produtos/admin/notas-fiscais.md. Os valores abaixo foram decididos em 08/12/2026, na
 * emissão da nota nº 1, e valem para a empresa inteira (F. D. D. Servicos LTDA, Dourados/MS, fora do
 * Simples). Mudou o regime ou o enquadramento do serviço? Muda aqui, não no código.
 *
 * - Código 01.05.01: único item que bate com o CNAE principal (6203-1/00). O 17.01.02 descreveria
 *   melhor "fornecer dados", mas a empresa não tem CNAE para ele e a NFS-e Nacional confere a dupla.
 * - ISS 5%: parâmetro do Sistema Nacional para Dourados, igual em 1.03, 1.05, 1.07 e 17.01.
 * - PIS 0,65% e COFINS 3%: licenciamento de software segue no regime cumulativo inclusive no Lucro
 *   Real (Lei 10.833, art. 10, XXV), então a nota sai igual no Presumido e no Real.
 * - Retenções zeradas: até R$ 215,05 a retenção federal é dispensada.
 * - IBS/CBS (Reforma, obrigatório desde 01/10/2026): CST 000 / cClassTrib 000001 (tributação
 *   integral) e cIndOp 100301 (serviço oneroso, adquirente no Brasil).
 */
return [
    'servico' => [
        'codigo' => '01.05.01',
        'codigo_federal' => '010501',
        'nome' => 'Licenciamento ou cessão de direito de uso de programas de computação',
        'nbs' => '1.1506.21.00',
    ],

    // Vai inteiro no `taxes` do POST /v3/invoices.
    'tributos' => [
        'retainIss' => false,
        'iss' => 5,
        'pis' => 0,
        'cofins' => 0,
        'csll' => 0,
        'inss' => 0,
        'ir' => 0,
        'pisCofinsTaxStatus' => 'STANDARD_TAXABLE_OPERATION',
        'operationPis' => 0.65,
        'operationCofins' => 3,
        'nbsCode' => '1.1506.21.00',
        'federalServiceTaxCode' => '010501',
        'taxSituationCode' => '000',
        'taxClassificationCode' => '000001',
        'operationIndicatorCode' => '100301',
    ],

    // Último dia em que `tributos` vale. A Receita (comunicado conjunto RFB/CGIBS de 24/12/2026) manteve PIS e COFINS até
    // 28/02/2027; em 01/03/2027 a CBS toma o lugar deles. Depois desta data o emissor recusa. Para liberar: conferir no
    // Asaas o que enviar em `pisCofinsTaxStatus`, `operationPis` e `operationCofins`, trocar acima e mudar a data.
    'tributos_ate' => '2027-02-28',

    'descricao_padrao' => 'Licenciamento de uso da plataforma OficialData (software como serviço) '
        .'para consultas a fontes oficiais pela plataforma e pela API. Crédito pré-pago.',
];
