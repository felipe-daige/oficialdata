<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * Caminho direto da `certidao_tjsp_civel_2grau` — **2ª instância**, a 2ª prioridade do Brasil
 * Salomão.
 *
 * Provado em 2026-09-18 contra o PDF real do pedido **2488753**.
 *
 * 🔴 **O 2º grau escreve o veredito com OUTRA fórmula, e ela não menciona "distribuições":**
 * *"CERTIFICA… que revendo os dados constantes nos sistemas informatizados de andamento processual
 * de 2ª Instância…, veriﬁcou-se que NÃO CONSTA processo em andamento neste Tribunal em nome de"*.
 * Quem separa este produto do 1º grau é o CABEÇALHO (*"Tribunal de Justiça (Segundo Grau)"*), e por
 * isso {@see self::natureza()} fica nulo: o documento não nomeia natureza, descreve as Seções. Uma
 * frase inventada aqui faria toda certidão de 2ª instância voltar INDETERMINADA.
 *
 * 🟢 Este é o único dos três que abrange **SAJ e eproc ao mesmo tempo** — está escrito nele:
 * *"São apontados os feitos em tramitação nos sistemas informatizados SAJ e eproc"*. No 2º grau não
 * existe a divisão de acervo que parte o 1º grau em dois produtos.
 */
class TjspCivelSegundoGrauEprocDiretaFonte extends EprocCertidaoDiretaFonteBase
{
    public function chave(): string
    {
        return 'certidao_tjsp_civel_2grau_direta';
    }

    protected function instanciaEsperada(): string
    {
        return 'Segundo Grau';
    }
}
