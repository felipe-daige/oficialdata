<?php

namespace App\Support\Api;

use App\Services\Consultas\CaminhoDiretoResolver;

/**
 * As chaves em que o resultado de UMA fonte vendida pode estar gravado, na ordem de leitura.
 *
 * 🔴 Quando o `CaminhoDiretoResolver` troca a instância pelo robô próprio, o motor grava bloco e
 * erro sob a chave da DIRETA (`registradores_matricula_direta`); a entrega final de duas etapas
 * (`CertidaoPedidoService::concluir`) grava sob a VENDIDA. Ler só a vendida fez a primeira matrícula
 * pela API (lotes 944/945, 2026-10-14) sair `612` "nada consta" faturado — com pedido protocolado no
 * cartório e com erro interno nosso.
 *
 * A vendida vem primeiro: é ela que a etapa 2 escreve, e a direta guarda só o aviso da etapa 1.
 */
final class ChavesDaFonte
{
    /** @return list<string> */
    public static function de(string $vendida): array
    {
        $direta = CaminhoDiretoResolver::CAMINHOS_DIRETOS[$vendida] ?? null;

        return is_string($direta) && $direta !== $vendida ? [$vendida, $direta] : [$vendida];
    }
}
