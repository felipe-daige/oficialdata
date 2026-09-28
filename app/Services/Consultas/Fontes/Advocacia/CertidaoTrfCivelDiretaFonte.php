<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * Caminho direto da `certidao_trf` — Certidão Unificada CÍVEL (CJF, `tipo=CIV`).
 *
 * Provada em 2026-09-27 no CNPJ próprio (pedidos 4404996 e 4405014/2026): PDF com TRF1, TRF3 e
 * TRF5 "NÃO CONSTAM, … PROCESSOS de classes CÍVEIS"; TRF2 e TRF4 "não foi possível gerar" nas duas
 * vezes, inclusive no repedido só delas. Sai INDETERMINADO, com as regiões nomeadas — ver o
 * docblock da base para o porquê de não repetir o "Negativa" da revenda.
 */
class CertidaoTrfCivelDiretaFonte extends CertidaoTrfDiretaFonteBase
{
    public function chave(): string
    {
        return 'certidao_trf_direta';
    }

    protected function chaveVendida(): string
    {
        return 'certidao_trf';
    }

    protected function tipo(): string
    {
        return 'CIV';
    }

    protected function classeNoPdf(): string
    {
        return 'CERTIDÃO JUDICIAL CÍVEL';
    }
}
