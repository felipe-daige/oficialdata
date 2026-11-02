<?php

namespace App\Services\Consultas\Fontes;

/** Recusa defensiva: API própria nunca executa o provider de revenda herdado. */
class CndEstadualApiIndisponivelFonte extends CndEstadualFonte
{
    public function pronta(): bool
    {
        return false;
    }

    public function aplicavelPara(array $alvo): bool
    {
        return false;
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return ($alvo['uf'] ?? '') === 'PE'
            ? 'PE aguarda equivalência com a certidão vendida. O documento próprio cobre dívida ativa e é inválido para licitação pública.'
            : 'CND estadual própria indisponível para a UF informada. Informe uma UF homologada e liberada; não há fallback pago.';
    }
}
