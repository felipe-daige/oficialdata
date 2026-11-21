<?php

namespace App\Services\Api;

/**
 * Certidão CRIMINAL do TJMG, 1ª instância, por comarca.
 *
 * 🔴 **Fonte sensível.** Certidão criminal sobre terceiro é dado pessoal sensível pela leitura
 * corrente da LGPD, e a decisão de produto de 2026-08-27 (§7.3 do SDD) fixou isso junto com a
 * escolha de a OficialData assinar o pedido perante o tribunal. A cível **não** é sensível.
 *
 * ⚠️ **A natureza criminal não foi medida em produção.** O pedido real de 2026-08-27 foi cível. O
 * formulário aceita `CRIMINAL` no mesmo `tipoNaturezaCertidao` (medido), e o resto do fluxo é
 * idêntico, mas o TÍTULO do PDF criminal — de onde sai o veredito — ainda não foi visto. É o
 * motivo de o card nascer em construção mesmo com o RPA pronto.
 */
class EspecificacaoCertidaoTjmgCriminal extends EspecificacaoCertidaoTjmg
{
    public function slug(): string
    {
        return 'certidao-tjmg-criminal';
    }

    public function chaveFonte(): ?string
    {
        return 'certidao_tjmg_criminal';
    }

    /**
     * ✅ **ABERTA a cliente em 2026-11-09**, com ato real autorizado no alvo próprio (CPF do dono),
     * comarca de Belo Horizonte.
     *
     * 🔴 **O que este smoke provou é o que faltava desde 2026-08-27: o TÍTULO do PDF criminal.** O
     * pedido real daquele dia foi cível, e o veredito desta fonte sai do título — sem ver um, abrir
     * a porta seria vender um parser nunca exercitado. O documento emitido veio como **"CERTIDÃO
     * CRIMINAL E DE EXECUÇÃO PENAL NEGATIVA"** (solicitação 202611090036457575, liberada em
     * 09/11/2026, válida até 07/02/2027), e `CertidaoTjmgFonte::normalizar()` leu `Negativa` com
     * `nada_consta`, código de autenticidade, validade e comarca. Repare na ementa: a certidão
     * criminal do TJMG cobre **execução penal** no mesmo documento — escopo maior que o da cível.
     *
     * Medições do ato: **475 s de ponta a ponta** (solicitação, confirmação e liberação são três
     * etapas no portal) e **R$ 0,00 de origem** — o RUPE não cobra e não houve captcha. É o custo
     * que sustenta a decisão de preço de hoje: faixa própria (R$ 0,33 avulso / R$ 0,19 assinante)
     * em vez do piso de fonte sensível, via `api.faixa_vence_piso_sensivel`.
     *
     * ⚠️ Sensível ela continua, e isso não é preço: segue em `advocacia.fontes_sensiveis`, com
     * trilha. O que mudou é só o número.
     */
    public function integravel(): bool
    {
        return true;
    }

    public function nome(): string
    {
        return 'Certidão Criminal — TJMG';
    }

    public function resumo(): string
    {
        return 'Certidão de feitos criminais em andamento na 1ª instância do TJMG, por comarca, com PDF oficial.';
    }

    protected function natureza(): string
    {
        return 'criminal';
    }

    /**
     * 🔴 **A entrada da criminal é IDÊNTICA à da cível desde 2026-11-09.**
     *
     * Até aquele dia esta classe sobrescrevia `parametros()` só para acrescentar `finalidade`: a
     * certidão criminal sobre terceiro é dado sensível (`advocacia.fontes_sensiveis`, LGPD art. 11)
     * e o `ExecutarConsultaController` recusava a chamada sem declaração de propósito. O campo foi
     * retirado da API inteira por decisão do Felipe, então o override virou duplicata da base — e
     * um override que só repete o pai é o tipo de código que divergir dele depois.
     *
     * O que diferencia as duas naturezas segue existindo e é de SAÍDA, não de entrada: a liberação
     * por conta (`FonteSensivel::liberadaPara`) e as notas abaixo.
     */
    public function notas(): array
    {
        return array_merge([$this->notaSensivel(), [
            'titulo' => 'Veredito criminal ainda não medido',
            'nivel' => 'critico',
            'paragrafos' => [
                'O fluxo é o mesmo da cível e a origem aceita a natureza criminal — isso foi medido. O que '
                    .'não foi visto é o título do PDF criminal, que é de onde `status` e `nada_consta` são '
                    .'lidos.',
                'Até o primeiro pedido criminal real, trate `status` como não verificado e leia o PDF. É '
                    .'exatamente por isso que esta API está publicada como "em construção".',
            ],
        ]], parent::notas());
    }

    public function exemploResposta(): array
    {
        return [
            'status' => 'Negativa',
            'nada_consta' => true,
            'numero_solicitacao' => '202608270035507110',
            'certidao_codigo' => 'A1B2-C3D4-E5F6',
            'comarca' => 'Belo Horizonte',
            'emissao_data' => '2026-08-27',
            'data_validade' => '2026-11-25',
            'mensagem' => 'Certidão criminal negativa emitida pela comarca de Belo Horizonte.',
        ];
    }
}
