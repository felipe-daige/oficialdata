<?php

namespace App\Services\Consultas\Contracts;

use App\Services\Consultas\Manifesto\ManifestoFonte;

/**
 * Fonte que nasceu VENDÁVEL (playbook Fase 9 · `docs/plataforma/rpa/contrato-fonte-comercial.md`).
 *
 * Uma declaração por fonte, de onde saem — sem duplicação e sem divergir do código em silêncio —
 * página de doc, schema OpenAPI, catálogo da vitrine, tabela de erros e SLA.
 *
 * 🔴 O que uma `FonteComercial` promete além do `Fonte`:
 *  - a saída é um DTO tipado e VERSIONADO (`…ResultadoV1`), não `array` cru;
 *  - os códigos que ESTA fonte devolve vêm com a regra de dinheiro (estorna? retenta?);
 *  - a borda é declarada, não descoberta — a AUSÊNCIA de um marcador é promessa (ex.: não
 *    implementar {@see FonteNaoIdempotente} declara que reteste automático é permitido).
 *
 * Piloto: {@see \App\Services\Consultas\Fontes\CndtFonte}. As demais fontes migram uma a uma.
 */
interface FonteComercial extends Fonte
{
    public function manifesto(): ManifestoFonte;
}
