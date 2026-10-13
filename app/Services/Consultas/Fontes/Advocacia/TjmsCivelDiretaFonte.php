<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TJMS · WEB - Ação Cível (modelo 91) pelo SAJ lido por nós — caminho de execução da
 * `certidao_tjms`, já liberada para PJ; PF permanece condicionada à homologação específica.
 *
 * Medido em 2026-09-11: `esaj.tjms.jus.br/sco` responde os MESMOS endpoints do TJSP, com chave de
 * captcha própria e os modelos 91 (cível), 92 (criminal), 93 (falências), 94 (crime militar) e
 * 95 (inventários). A revenda vende só o cível, e é o que este caminho cobre.
 *
 * PF depende da liberação específica após emissão real validada. A UF da sede não trava a
 * certidão estadual; ver `aplicavelPara()`.
 *
 * A natureza sai do PDF real (certidão 596652, 2026-09-11): o TJMS escreve *"os registros de
 * distribuições de feitos cíveis"* e certifica em 1ª pessoa (*"verifiquei"*), onde o TJSP diz
 * *"verificou"* — quem trata as duas grafias é o `CertidaoSajPdf`.
 */
class TjmsCivelDiretaFonte extends TjmsDistribuicaoFonteBase
{
    public function chave(): string
    {
        return 'certidao_tjms_direta';
    }

    protected function modelo(): string
    {
        return '91';
    }

    protected function natureza(): ?string
    {
        return '/^feitos c\S+veis/iu';
    }

    /**
     * Qualquer UF (2026-09-30): certidão ESTADUAL não se recusa pela sede — "a empresa de SP tem
     * ação cível em MS?" é pergunta legítima, e o SAJ emite a certidão de distribuição do estado
     * inteiro para qualquer CNPJ. Até aqui este override exigia MS, porque a base leria
     * `catalogo_fontes.certidao_tjms_direta`, que não existe; agora a regra é a mesma do TJAL e
     * do TJRS. A VENDIDA (`TjmsPedidoFonte`) segue MS-only: ela pede por comarca do alvo.
     */
    public function aplicavelPara(array $alvo): bool
    {
        return parent::aplicavelPara($alvo);
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return parent::motivoIndisponivel($alvo);
    }
}
