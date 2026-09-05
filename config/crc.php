<?php

/**
 * CRC / ON-RCPN — certidão de óbito por atendimento assistido.
 *
 * Recon e decisões: docs/plataforma/rpa/crc-registro-civil/ (README = Fase 0 medida, sdd.md = desenho).
 *
 * 🔴 Não existe token, não existe endpoint nosso aqui. A etapa 1 é HUMANA: o operador usa a conta
 * PJ no portal do Registro Civil, que é o método que o termo de uso manda usar. O que este arquivo
 * guarda é o DINHEIRO — o que a origem cobra, para o preço da fonte não ser chute.
 */
return [

    // 💰 Emolumento da CERTIDÃO, por UF, em reais. É REPASSE: quem fica com ele é o cartório.
    //
    // Medido em 2026-09-01 no endpoint público de preço do portal (`valores/certidao/uf`), sem
    // sessão e sem custo. Espalhamento de ~10× entre AL e PA — por isso a fonte é
    // `FontePrecoDinamico`: preço único por chave venderia o Pará no preço de Alagoas.
    //
    // 🔴 A tabela de custas de cada estado muda por resolução, tipicamente em 1º de janeiro.
    // Número velho aqui não dá erro: vende abaixo do custo, calado, e a diferença sai do nosso
    // caixa. `php artisan crc:emolumentos` compara esta tabela com a origem e diz o que mudou.
    'emolumentos_uf' => [
        'AC' => 26.80, 'AL' => 18.60, 'AM' => 97.00, 'AP' => 55.21, 'BA' => 43.86,
        'CE' => 68.26, 'DF' => 44.28, 'ES' => 43.20, 'GO' => 90.65, 'MA' => 53.58,
        'MG' => 63.83, 'MS' => 55.51, 'MT' => 29.40, 'PA' => 182.65, 'PB' => 62.39,
        'PE' => 68.41, 'PI' => 75.39, 'PR' => 58.89, 'RJ' => 170.36, 'RN' => 102.79,
        'RO' => 34.98, 'RR' => 22.13, 'RS' => 57.20, 'SC' => 49.06, 'SE' => 71.65,
        'SP' => 45.96, 'TO' => 56.97,
    ],

    // Data da medição acima. Vai no docblock e no aviso do comando — tabela de preço sem data é
    // afirmação sem prazo de validade.
    'emolumentos_medidos_em' => '2026-09-01',

    // 💰 A BUSCA na base, que precede o pedido: R$ 5,00, PLANA no país inteiro
    // (`valor_busca_crc`, medido nas 27 UFs em 2026-09-01). Entra no custo mesmo quando o cliente
    // informa o cartório — o operador confere o assento antes de pagar o emolumento, e é essa
    // conferência que evita pedir a certidão errada.
    'busca_reais' => (float) env('CRC_BUSCA_REAIS', 5.00),

    // 💰 Piso da margem em REAIS. Existe pela mesma razão do piso da florestal: percentual sozinho
    // não paga trabalho humano. Sobre Alagoas (R$ 18,60 + R$ 5,00), 5% do tier Corporativo daria
    // R$ 1,18 — menos que o custo do operador. O piso some quando o percentual o supera.
    'margem_piso_reais' => (float) env('CRC_MARGEM_PISO_REAIS', 3.00),

    // Dias até desistir de esperar o documento. O portal entrega certidão eletrônica em dias
    // úteis; acervo antigo, não digitalizado, exige busca no cartório de origem e demora mais.
    // Estourado o prazo, o pedido FALHA e estorna — ver a máquina de estados do sdd.md § 7.3.
    'prazo_dias' => (int) env('CRC_PRAZO_DIAS', 15),

    // Prazo da BUSCA, bem menor: ela é consulta de tela, não pedido em cartório. O que a alonga é
    // fila do operador e expediente — não a origem.
    'prazo_busca_dias' => (int) env('CRC_PRAZO_BUSCA_DIAS', 5),

    // Gate da fonte. Nasce DESLIGADO: sem conta PJ ativa no portal e sem operador na fila, vender
    // é prometer o que ninguém protocola.
    'habilitado' => (bool) env('CRC_CERTIDAO_OBITO_HABILITADO', false),

    // 🔴 Leitura do preço público da origem pelo nosso servidor — DESLIGADA por padrão, e é decisão
    // consciente, não excesso de zelo. O termo de uso do portal veda "acessar por método diferente
    // da interface", e essa vedação não distingue tabela de preço de consulta de dado. Ligar isto
    // é aceitar o risco por uma leitura de referência pública; enquanto está desligado, o comando
    // só imprime a tabela local e o operador confere a olho no portal, uma vez por ano.
    'consulta_preco_publico' => (bool) env('CRC_CONSULTA_PRECO_PUBLICO', false),

    // Base do portal, usada só pelo comando acima quando ligado.
    'api_base' => env('CRC_API_BASE', 'https://api-rc.registrocivil.org.br/api'),
];
