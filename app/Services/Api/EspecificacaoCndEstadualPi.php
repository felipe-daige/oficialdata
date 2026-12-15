<?php

namespace App\Services\Api;

/** CND estadual do Piauí pelo portal público do SIAT. A abertura comercial segue o gate próprio. */
class EspecificacaoCndEstadualPi extends EspecificacaoCndEstadualPorUfBase
{
    public const UF = 'PI';

    protected const ORGAO = 'SEFAZ-PI';

    protected const ESTADO = 'Piauí';

    public function resumo(): string
    {
        return 'Certidão de débitos estaduais do Piauí pelo portal público da SEFAZ-PI, com o PDF oficial.';
    }

    public function descricao(): array
    {
        return [
            'Solicita a certidão estadual do Piauí no SIAT e entrega o PDF oficial quando a SEFAZ-PI aprova a emissão automática.',
            'O serviço usa o portal público, sem credencial do contribuinte. Para escolher outra UF, use o endpoint unificado /v1/consultas/cnd-estadual.',
        ];
    }
}
