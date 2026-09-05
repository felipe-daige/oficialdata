<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * Certidão CRIMINAL do TJMG, 1ª instância, por comarca.
 *
 * 🔴 **Nasce como fonte SENSÍVEL.** Certidão criminal sobre terceiro é dado pessoal sensível pela
 * leitura corrente da LGPD, e a decisão de produto de 2026-08-27 (§7.3 do SDD) fixou isso junto com
 * a escolha de a OficialData assinar o pedido: `certidao_tjmg_criminal` entra em
 * `advocacia.fontes_sensiveis`, que exige finalidade declarada (≥10 caracteres) e grava trilha.
 * A cível **não** é sensível.
 *
 * ⚠️ **Não medida em produção.** O pedido real de 2026-08-27 foi cível. O formulário aceita
 * `CRIMINAL` no mesmo `tipoNaturezaCertidao` (medido) e o resto do fluxo é idêntico, mas o título
 * do PDF criminal — de onde sai o veredito — ainda não foi visto. Antes de vender, protocolar uma.
 */
class CertidaoTjmgCriminalFonte extends CertidaoTjmgFonte
{
    public const CHAVE = 'certidao_tjmg_criminal';

    public function chave(): string
    {
        return self::CHAVE;
    }

    public function natureza(): string
    {
        return 'CRIMINAL';
    }
}
