<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * JUCESP — Ficha cadastral simplificada (`jucesponline.sp.gov.br`). Quadro societário com
 * participação de cada sócio: é o que abre a árvore de alvos numa diligência (sócio pessoa física
 * vira alvo PF, sócio PJ vira alvo PJ).
 *
 * Contrato, credencial, allowlist LGPD e o tratamento de "empresa sem ficha emitida" vivem em
 * `JucespFonteBase` — compartilhados com `junta-comercial/sp/completa`. O que é desta fonte:
 * - `200` em `data[0]`: `nome`, `nire`, `objeto_social`, `capital{}`, `empresa{}`, `endereco{}`,
 *   `participantes[]`, `ficha_emitida`, `autenticidade` + `autenticidade_datahora` (+normalizado);
 * - preço real R$ 0,26 (o `"0.00001"` do painel era placeholder — smoke 2026-07-29);
 * - **é a ficha do quadro ATUAL.** Histórico de atos (quem entrou, quem saiu, quando) é a
 *   `jucesp_completa`, endpoint diferente.
 */
class JucespFichaFonte extends JucespFonteBase
{
    public function chave(): string
    {
        return 'jucesp_ficha';
    }

    public function slug(): string
    {
        return 'junta-comercial/sp/ficha';
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.jucesp_ficha', 1.00);
    }

    protected function mapearSucesso(array $data): array
    {
        return $this->mapearFicha($data);
    }
}
