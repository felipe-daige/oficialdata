<?php

namespace App\Services\Consultas\Contracts;

/**
 * Fonte de 2 etapas cuja ORIGEM promete o prazo em horas ÚTEIS, não em horas de relógio.
 *
 * Quem implementa isto muda duas coisas:
 *
 * 1. **Agendamento.** `CertidaoPedidoService` passa a somar minutos de EXPEDIENTE — nenhuma
 *    conferência é agendada de madrugada, fim de semana ou feriado. Cada conferência é uma chamada
 *    paga (R$ 0,20 no `certid/download`) e consome uma das `maxVerificacoes()`: gastar as duas
 *    coisas com o cartório fechado é gastar por nada. Exceção explícita:
 *    {@see FonteConferenciaEmSegundos} agenda a leitura em segundos corridos, mantendo
 *    a promessa de emissão e o limite de acompanhamento em horas úteis.
 * 2. **Promessa na tela.** `prazoEntregaMinutos()` é o prazo publicado pela origem, em minutos
 *    úteis, e vira a previsão de entrega que o cliente vê. Sem ela o card só sabe dizer "em até 4
 *    horas úteis" — texto que, pedido às 18h de sexta, o cliente lê como "hoje à noite".
 *
 * NÃO implementar por analogia: as outras fontes assíncronas (TJSP, TJRJ, TJSC, TJMS, TRF, TRF3 e a
 * visualização de matrícula) têm prazos e expedientes próprios, alguns em dias corridos. Ver
 * `docs/verticais/advocacia/backlog-fontes-assincronas.md`.
 */
interface FonteEntregaEmHorasUteis
{
    /**
     * Janela de expediente da origem.
     *
     * @return array{timezone?: string, inicio?: string, fim?: string, dias?: array<int, int>, feriados?: array<int, string>}
     */
    public function expediente(): array;

    /** Prazo PUBLICADO pela origem, em minutos úteis. É promessa dela, não nossa. */
    public function prazoEntregaMinutos(): int;

    /**
     * Congela o prazo do pedido que está em mãos, quando a origem publica prazo POR CARTÓRIO e POR
     * TIPO — o RI Digital publica os dois na mesma tabela de onde já sai o preço.
     *
     * 🔴 Chamar SEMPRE antes de ler `prazoEntregaMinutos()`, inclusive com `null` (que volta ao
     * publicado em config). As fontes são instância única no `FonteRegistry`, compartilhada pelo
     * processo do worker: sem gravar, a leitura pega o prazo do pedido anterior — a previsão de um
     * cliente aparecendo na tela de outro.
     */
    public function usarPrazoEntregaMinutos(?int $minutos): void;
}
