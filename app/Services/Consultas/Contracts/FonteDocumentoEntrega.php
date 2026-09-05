<?php

namespace App\Services\Consultas\Contracts;

/**
 * Fonte cujo arquivo é a ENTREGA comprada, e não o comprovante de uma consulta.
 *
 * A distinção é comercial, não técnica, e os dois casos vivem no mesmo diretório
 * (`comprovantes/{user}/`) com o mesmo nome de campo (`comprovante_arquivo`). Só que:
 *
 *  - **Comprovante** é o recibo de que a consulta aconteceu. Perder é chato; refazer é possível.
 *  - **Documento de entrega** é o produto. Matrícula, certidão de inteiro teor, pesquisa prévia —
 *    o cliente pagou emolumento de cartório por ESTE PDF, e a origem só emite outro cobrando de
 *    novo. Não há estorno de ato registral.
 *
 * 🔴 O contrato nasceu de um bug em produção (lote 355, 2026-08-22). O `ComprovanteArquivador`
 * tinha teto único de 10 MB; a visualização de matrícula voltou com 47.585.908 bytes — matrícula
 * antiga, digitalizada página a página, sem camada de texto — e o arquivamento a RECUSOU. O card
 * caiu na URL assinada da InfoSimples, que expira em 7 dias: passada a semana, o cliente teria
 * pago R$ 44,00 por um link morto.
 *
 * 🔴 E nasceu como INTERFACE, não como lista de chaves dentro do arquivador, porque a lista é a
 * mesma armadilha com outro nome: fonte de cartório nova nasceria com teto de comprovante e o bug
 * voltaria calado, sem ninguém lembrar de editar um array em outro arquivo. Aqui a própria fonte
 * declara o que ela entrega, ao lado do código que faz o pedido.
 *
 * Marcadora de propósito — não tem método. O que muda por causa dela hoje:
 *
 *  1. teto de bytes do arquivamento ({@see \App\Services\Consultas\ComprovanteArquivador::tamanhoMaximoDe()});
 *  2. a confirmação de exclusão em `/app/arquivos`, que trava o botão até o cliente ter uma cópia;
 *  3. o rótulo do botão no card do resultado ("Ver matrícula (PDF)" + "Baixar", não "Ver comprovante").
 *
 * Regra de produto que acompanha o contrato: **cota é limite de PLANO, documento é COMPRA.** A
 * entrega grava sempre, mesmo estourando o armazenamento da conta — limite de plano não destrói o
 * que o cliente comprou.
 */
interface FonteDocumentoEntrega {}
