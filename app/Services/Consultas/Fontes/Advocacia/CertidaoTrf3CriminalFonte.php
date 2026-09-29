<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * Certidão CRIMINAL da Justiça Federal da 3ª Região (SP e MS) — robô próprio, sem revenda.
 *
 * Não tem gêmea paga: nasce direto no formulário do TRF3 (a revenda só tinha a cível, e pausada).
 * Mesmo robô e mesma leitura da cível ({@see CertidaoTrf3DiretaFonte}); só o `tipo` muda. Provada
 * em 2026-09-29 com o CNPJ da casa (certidão 2026/000006733344, negativa, 25 s). Vale para PF e PJ:
 * é certidão de DISTRIBUIÇÃO, e pessoa jurídica figura em ação penal ambiental.
 */
class CertidaoTrf3CriminalFonte extends CertidaoTrf3DiretaFonte
{
    public function chave(): string
    {
        return 'certidao_trf3_criminal';
    }

    protected function tipo(): string
    {
        return 'CRIMINAL';
    }

    /** Sem vendida: o preço é o da própria chave. */
    protected function chaveVendida(): string
    {
        return 'certidao_trf3_criminal';
    }
}
