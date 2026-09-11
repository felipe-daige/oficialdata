<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * Certidão CÍVEL da Justiça Federal unificada (CJF) — `tipo=1`.
 *
 * É a certidão de regularidade que uma due diligence de PJ pede: ações cíveis, execuções fiscais e
 * o que mais corra no cível das regiões 1 a 5. Par comercial da `certidao_trf_criminal`; o porquê
 * de serem duas fontes e não um toggle está em {@see CertidaoTrfFonteBase}.
 *
 * 🔴 **A chave `certidao_trf` NÃO muda.** Ela é citada por kits, `precos_por_plano`, presenter,
 * `config/orgaos.php` e pela blade da vitrine (`CertidaoTrfFonte::coberturaPorRegiao()`, que segue
 * resolvendo por herança). Renomear para `certidao_trf_civel` na extração da base teria zerado a
 * fonte para todo cliente que já a comprou.
 */
class CertidaoTrfFonte extends CertidaoTrfFonteBase
{
    public function chave(): string
    {
        return 'certidao_trf';
    }

    protected function tipo(): string
    {
        return '1';
    }
}
