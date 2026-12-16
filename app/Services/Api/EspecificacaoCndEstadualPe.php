<?php

namespace App\Services\Api;

use App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaPeFonte;

/** Certidão de débitos de Pernambuco, com Regularidade Fiscal própria condicionada ao gate. */
class EspecificacaoCndEstadualPe extends EspecificacaoCndEstadualRevendaPorUfBase
{
    public const UF = 'PE';

    protected const ORGAO = 'SEFAZ-PE';

    protected const ESTADO = 'Pernambuco';

    public function integravel(): bool
    {
        return (new CndEstadualDiretaPeFonte)->liberada() || parent::integravel();
    }

    public function resumo(): string
    {
        return (new CndEstadualDiretaPeFonte)->liberada()
            ? 'Certidão de Regularidade Fiscal da SEFAZ-PE para CPF ou CNPJ, com o PDF oficial.'
            : parent::resumo();
    }

    public function descricao(): array
    {
        if (! (new CndEstadualDiretaPeFonte)->liberada()) {
            return parent::descricao();
        }

        return [
            'Solicita a Certidão de Regularidade Fiscal da SEFAZ-PE pelo nosso acesso ao portal. A situação, a validade e as ressalvas vêm do PDF oficial.',
            'Para escolher outra UF, use o endpoint unificado /v1/consultas/cnd-estadual.',
        ];
    }

    public function notas(): array
    {
        if (! (new CndEstadualDiretaPeFonte)->liberada()) {
            return parent::notas();
        }

        return [['titulo' => 'Emissão e acompanhamento', 'nivel' => 'info', 'paragrafos' => [
            'A requisição aceita dá início à emissão. Consulte o protocolo para acompanhar o pedido e baixar o PDF.',
        ]]];
    }
}
