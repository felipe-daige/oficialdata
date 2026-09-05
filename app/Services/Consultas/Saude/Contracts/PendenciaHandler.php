<?php

namespace App\Services\Consultas\Saude\Contracts;

use App\Models\ConsultaPendencia;

/**
 * Contrato que uma feature implementa para ter suas consultas PENDURADAS e reprocessadas
 * automaticamente. Spec: docs/plataforma/camada-consultas/saude-fontes.md.
 *
 * A detecção de indisponibilidade é plugável de graça (mora no provider, ver `FonteSaudeService`).
 * A pendura NÃO é: re-rodar uma consulta CNPJ não é a mesma coisa que re-rodar uma varredura de
 * processos — cada feature sabe redisparar o próprio job e descrever o que o usuário vai receber.
 *
 * Feature nova pluga implementando esta interface e registrando no `PendenciaHandlerRegistry`.
 */
interface PendenciaHandler
{
    /** Valor gravado em `consulta_pendencias.tipo` (ex.: 'consulta_cnpj'). */
    public function tipo(): string;

    /**
     * Redispara o trabalho da feature para esta pendência.
     * Deve ser IDEMPOTENTE: a mesma pendência pode ser reprocessada mais de uma vez.
     *
     * `$sonda` = esta pendência é a SONDA do ciclo (uma por fonte com breaker aberto, escolhida
     * por `PendenciaService::sondas()`). O handler deve então chamar a origem mesmo com a fonte
     * marcada `fora` — é o único contato que a origem morta recebe, e sem ele o breaker nunca
     * reabre. Default `false` mantém o handler antigo compilando e sem sondar.
     */
    public function reprocessar(ConsultaPendencia $pendencia, bool $sonda = false): void;

    /** Frase curta para e-mail e banner (ex.: "CND Federal do CNPJ 12.345.678/0001-90"). */
    public function descrever(ConsultaPendencia $pendencia): string;
}
