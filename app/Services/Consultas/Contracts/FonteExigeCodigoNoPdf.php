<?php

namespace App\Services\Consultas\Contracts;

/**
 * Fonte cujo PDF só É a entrega quando traz o código de autenticidade ({@see FonteCodigoNoPdf}).
 *
 * Sem o código, o `CertidaoPedidoService` não conclui: o arquivo sai da pasta do cliente, o pedido
 * segue em emissão e a equipe é avisada. Nada de card "concluído", e-mail, WhatsApp, registro de
 * vencimento ou webhook da API por um papel que não é o documento vendido.
 *
 * 🔴 Nasceu do pedido #85 (2026-10-08, 1º RI de Dourados/MS). 31 min depois do protocolo o cartório
 * anexou ao pedido no ONR o próprio recibo ("Pedido de Certidão", 1 página), e o `certid/download`
 * passou de `612 Em Aberto` para `200` com esse recibo no `site_receipt`. Até então a regra era
 * "sem código, entrega assim mesmo — o documento vale por si", e o recibo saiu como certidão paga.
 *
 * O trade-off é consciente: uma certidão verdadeira cujo código o extrator não ache fica RETIDA em
 * vez de entregue. É o erro que se corrige (a equipe recebe o aviso no primeiro retido, e o pedido
 * segue conferindo até o fim da janela); entregar papel errado como documento com fé pública não se
 * desfaz — o cliente já leu, encaminhou, juntou no processo.
 */
interface FonteExigeCodigoNoPdf extends FonteCodigoNoPdf {}
