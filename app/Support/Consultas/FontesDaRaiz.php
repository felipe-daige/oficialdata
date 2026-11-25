<?php

namespace App\Support\Consultas;

/**
 * Fontes cujo resultado vale para a EMPRESA inteira (raiz do CNPJ), qualquer que seja o estabelecimento
 * pedido. Com matriz e filiais no mesmo pedido, rodam uma vez: consultar as irmãs compraria o mesmo documento.
 *
 * Só entra chave com prova de que a origem responde pela raiz; na dúvida, fica de fora (cobra e consulta).
 * - `cnd_federal`: só existe para a matriz (`CndFederalFonte::params`).
 * - `cndt`: abrange todos os estabelecimentos, agências e filiais (RA TST 1.470/2011).
 * - `ceat_trt_digital`: o parâmetro é `cnpj_raiz`.
 * - `cetesb_cnd`: CNPJ base, "independentemente de qual filial seja solicitada".
 * - `participacao_societaria`: o dump de sócios só traz a raiz.
 *
 * docs/produtos/consulta-cnpj/filiais.md
 */
final class FontesDaRaiz
{
    public const CHAVES = ['cnd_federal', 'cndt', 'ceat_trt_digital', 'cetesb_cnd', 'participacao_societaria'];
}
