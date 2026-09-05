<?php

namespace App\Services\Consultas\Contracts;

/**
 * Fonte que ACEITA o pedido na hora e responde em MINUTOS DE RELÓGIO — nem síncrona, nem das que
 * esperam horas úteis de expediente.
 *
 * As duas esperas que já existiam não servem para ela:
 *
 * - a **síncrona** devolve tudo dentro da chamada, e a tela de processamento morre junto com ela;
 * - a **assíncrona de cartório** (`FonteEntregaEmHorasUteis`) mede o prazo em hora ÚTIL, fecha o
 *   lote na hora e entrega horas depois, por e-mail e painel de acompanhamento.
 *
 * A Pesquisa Prévia do ONR fica no meio: protocola, paga e a varredura estadual costuma responder
 * em cerca de um minuto — o portal atende de madrugada, então expediente aqui não significa nada.
 * Fechar o lote de imediato manda o cliente para um card vazio quando faltavam 40 segundos; segurar
 * a tela para sempre trava um worker do motor por causa de uma origem que pode ter engasgado.
 *
 * O contrato resolve isso com um TETO: até `esperaMaximaSegundos()` o cliente fica na tela de
 * processamento e vê o resultado sair; passou disso, o card vira acompanhamento com protocolo e
 * previsão, e a entrega segue sozinha. Quem escolhe o teto é o produto, não a origem.
 *
 * 🔴 O teto só pode ser gasto DEPOIS que a origem confirmou o pedido. Segurar a tela enquanto o
 * pedido ainda está na fila interna é vender espera por nada — se nada foi protocolado, o desfecho
 * certo é falhar e devolver o dinheiro, não esperar mais.
 */
interface FonteEsperaCurta
{
    /**
     * Quanto tempo a tela de processamento segura o cliente antes de degradar para acompanhamento.
     *
     * Teto de verdade: o SSE do progresso vive 5 min e o worker do motor fica preso o tempo todo.
     */
    public function esperaMaximaSegundos(): int;

    /**
     * De quanto em quanto tempo o motor repergunta durante a espera.
     *
     * Não é só afinação: cada volta emite um evento de progresso, e é ele que faz a tela dizer que
     * a espera está viva. Intervalo grande demais devolve a leitura de "travou" que a espera existe
     * para evitar.
     */
    public function esperaIntervaloSegundos(): int;

    /** Prazo típico da origem em minutos de RELÓGIO — vira a previsão exibida no acompanhamento. */
    public function prazoEntregaMinutos(): int;

    /** Frase mostrada na barra de progresso enquanto a espera corre. Explica de quem é a demora. */
    public function mensagemEspera(): string;
}
