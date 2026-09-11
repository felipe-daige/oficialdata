<?php

/*
 * Dois canais de contato, e a diferença NÃO é cosmética: um toca o celular pessoal do suporte
 * técnico, o outro é o número da empresa.
 *
 * `whatsapp_url`  → suporte TÉCNICO da plataforma. Falha de sistema, consulta que quebrou,
 *                   importação que travou, erro crítico. Só quem já está dentro do produto e
 *                   esbarrou num defeito NOSSO chega aqui.
 * `comercial_*`   → tudo o mais: landing, textos legais, LGPD, /agendar, venda, cobrança,
 *                   conta suspensa, treinamento e pedido em atendimento.
 *
 * Regra ao plugar um ponto novo: pergunte "isso é um DEFEITO da plataforma?". Se não for
 * — se for preço, acesso, saldo, dúvida ou treinamento — é `comercial_whatsapp_url`.
 * Antes desta separação existia uma chave só, e todo contato público caía no celular pessoal.
 */

return [
    'whatsapp_url' => env('SUPPORT_WHATSAPP_URL', 'https://wa.me/5567999844366'),
    'telefone' => env('SUPPORT_TELEFONE', '(67) 99984-4366'),
    'contact_label' => env('SUPPORT_CONTACT_LABEL', 'Falar com o suporte'),

    'comercial_whatsapp_url' => env('SUPPORT_COMERCIAL_WHATSAPP_URL', 'https://wa.me/551151042175'),
    'comercial_telefone' => env('SUPPORT_COMERCIAL_TELEFONE', '(11) 5104-2175'),
    'comercial_label' => env('SUPPORT_COMERCIAL_LABEL', 'Falar com a OficialData'),
];
