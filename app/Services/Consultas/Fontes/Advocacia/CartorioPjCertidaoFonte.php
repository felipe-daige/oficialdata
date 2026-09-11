<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteAtendimentoAssistido;
use App\Services\Consultas\Contracts\FonteEntregaEmail;
use App\Services\Consultas\Contracts\FontePrecoDinamico;
use App\Services\Consultas\Fontes\FonteCertidaoInfoSimples;
use App\Support\CertidaoBadge;
use App\Support\Consultas\MargemOnrResolver;
use App\Support\Documento;

/**
 * **Certidão do Cartório de Registro Civil de Pessoa Jurídica (RCPJ)** — atendimento ASSISTIDO,
 * pela Central ONRTDPJ (`rtdbrasil.org.br`).
 *
 * É o item A10/A75 do Anexo III: a "Certidão de Participação Societária (Cartório Civil de Pessoa
 * Jurídica)". Vale para o que a JUCESP **não** registra — sociedades simples, associações,
 * fundações, partidos e organizações religiosas —, e é por isso que ela não é substituível pela
 * `jucesp_simplificada`: são dois REGISTROS diferentes, não duas versões do mesmo.
 *
 * 🔴 **Por que assistido e não robô, com as três portas MEDIDAS em 2026-09-09:**
 *
 *   usuário + senha  → **descontinuado**. O suporte da central confirmou por escrito: *"O acesso
 *                      com senha na plataforma não está sendo mais realizado"*
 *   GOV.BR           → hCaptcha INVISÍVEL no `sso.acesso.gov.br` (medido no fluxo da JUCESP no
 *                      mesmo dia), e o token comprado de farm é recusado ([[project-jucer-hcaptcha-solucionador]])
 *   certificado      → exige **e-CPF**, e o nosso A1 de sistema é **e-CNPJ**
 *
 * Sobra a pessoa: humano passa por hCaptcha com um clique, e o custo de um e-CPF só se justifica
 * com volume que hoje não existe. Mesma decisão da CETESB e da SVMA — origem sem API vira SERVIÇO,
 * não "não temos" ([[project-atendimento-assistido]]).
 *
 * ✅ **Quem pode pedir:** qualquer um. A central publica que *"qualquer pessoa pode requerer, em
 * seu próprio nome, certidão de qualquer pessoa jurídica registrada"* — sem procuração, sem
 * vínculo com a PJ. É o que torna o serviço vendável a terceiro, ao contrário do CADIN Federal
 * (A20/A86), que só o próprio contribuinte consulta.
 *
 * ⚠️ **A certidão é do CARTÓRIO onde a PJ está registrada**, e o emolumento é da tabela do
 * ESTADO daquele cartório — não do estado do cliente. É a mesma pegada do ONR, onde a matrícula
 * custa de R$ 9,79 em BH a R$ 52,18 no Rio. Por isso o preço é dinâmico e o emolumento é REPASSE.
 *
 * 💰 **Nasce SEM PREÇO, e isso é de propósito.** `taxaReais()` devolve `null` até alguém entrar na
 * central e ler o emolumento — que não é público (medido: as páginas abertas não o publicam). Sem
 * custo conhecido não há `pronta()`, e a fonte não aparece para venda. Vender repasse sem saber o
 * custo é apostar dinheiro nosso, e foi a regra que a CETESB já estabeleceu.
 *
 * ✅ A **verificação de autenticidade é pública** (`/CertidaoRegistro/Index`), então o validador
 * do comprovante sai de graça quando alguém for construí-lo — como na CETESB.
 */
class CartorioPjCertidaoFonte extends FonteCertidaoInfoSimples implements FonteAtendimentoAssistido, FonteEntregaEmail, FontePrecoDinamico
{
    public function chave(): string
    {
        return 'cartorio_pj_certidao';
    }

    public function provider(): string
    {
        return 'assistido';
    }

    /** Identifica o serviço na fila do operador — não é endpoint de origem. */
    public function slug(): string
    {
        return 'onrtdpj/certidao-rcpj';
    }

    /**
     * 🔴 **PJ apenas.** O RCPJ registra PESSOA JURÍDICA; não existe certidão de RCPJ sobre CPF. Um
     * CPF aqui não devolveria "nada consta" — devolveria um pedido impossível, pago.
     */
    public function aceitaPessoa(): array
    {
        return ['PJ'];
    }

    /**
     * Preço de TABELA (vitrine sem comprador conhecido): emolumento com a margem mais CARA da
     * escada, que é a que o visitante sem plano paga. Quem cobra de fato é `precoPara()`.
     */
    public function custoCreditos(): float
    {
        return $this->precoComMargem(MargemOnrResolver::PADRAO_PCT) ?? 0.0;
    }

    /**
     * 💰 Preço = **emolumento + margem do tier**, a MESMA escada do ONR, da CETESB, da florestal e
     * da SVMA — um só modelo de intermediação no produto. O emolumento é REPASSE: quem fica com ele
     * é o cartório, e por isso ele não entra no desconto de assinatura.
     */
    public function precoPara(array $alvo): ?float
    {
        return $this->precoComMargem(MargemOnrResolver::paraAlvo($alvo));
    }

    public function precoReferencia(): float
    {
        return $this->precoComMargem(MargemOnrResolver::PADRAO_PCT) ?? 0.0;
    }

    /**
     * Emolumento mais a margem, respeitando o PISO em reais — percentual sozinho não paga trabalho
     * HUMANO, e aqui cada pedido é alguém entrando na central, pagando e baixando o PDF.
     */
    private function precoComMargem(float $margemPct): ?float
    {
        $taxa = $this->taxaReais();

        if ($taxa === null) {
            return null;
        }

        $margem = max($taxa * ($margemPct / 100), (float) config('advocacia.cartorio_pj_certidao.margem_piso_reais', 0));

        return round($taxa + $margem, 2);
    }

    /**
     * Emolumento em reais. `null` = não medido ainda, e `null` **não vira preço de tabela**: num
     * produto de repasse, cobrar sem saber o custo é apostar dinheiro nosso.
     *
     * ⚠️ Guardado em REAIS, ao contrário da CETESB (UFESP) e da florestal de MG (UFEMG), porque a
     * tabela de emolumentos de cartório é publicada em reais e revista por ato do tribunal — não há
     * unidade indexada para acompanhar. Em compensação ela envelhece: revisar a cada virada de ano.
     */
    private function taxaReais(): ?float
    {
        $taxa = (float) config('advocacia.cartorio_pj_certidao.taxa_reais', 0);

        return $taxa > 0 ? round($taxa, 2) : null;
    }

    /**
     * Gate DUPLO: liberação pública e emolumento configurado — o mesmo da CETESB, da florestal e da
     * SVMA. Sem custo conhecido não há preço, e sem preço não se vende repasse.
     */
    public function pronta(): bool
    {
        return $this->validadaParaPublico() && $this->taxaReais() !== null;
    }

    /**
     * 🔴 NÃO gateia por UF: a central atende os cartórios de RTD e RCPJ do país inteiro, e a
     * certidão sai do cartório onde a PJ está registrada — que pode não ser o da sede informada no
     * cadastro. Gatear por UF recusaria pedido legítimo. Quem avisa do escopo é a vitrine, antes do
     * pagamento.
     */
    public function aplicavelPara(array $alvo): bool
    {
        return $this->taxaReais() !== null
            && Documento::ehCnpj((string) ($alvo['documento'] ?? $alvo['cnpj'] ?? ''));
    }

    public function motivoIndisponivel(array $alvo): string
    {
        if ($this->taxaReais() === null) {
            return 'A Certidão do Cartório de Registro Civil de Pessoa Jurídica está temporariamente '
                .'indisponível: o emolumento do cartório não está configurado, e não vendemos '
                .'repasse sem saber o custo.';
        }

        return 'A Certidão do RCPJ é emitida sobre uma pessoa jurídica — informe o CNPJ do '
            .'consultado. Nada foi cobrado.';
    }

    /** O que o operador precisa ver na fila para requerer na central. Nunca credencial. */
    public function params(array $alvo): array
    {
        return parent::params($alvo) + array_filter([
            'razao_social' => trim((string) ($alvo['razao_social'] ?? $alvo['nome'] ?? '')),
            'uf' => strtoupper(trim((string) ($alvo['uf'] ?? ''))),
            'municipio' => trim((string) ($alvo['municipio'] ?? '')),
        ], fn ($v) => $v !== '');
    }

    /** Pedido aceito para atendimento — ainda não emitido. Mesmo bloco pendente das de 2 etapas. */
    protected function mapearSucesso(array $data): array
    {
        return [
            'status' => CertidaoBadge::STATUS_EM_ANDAMENTO,
            // `EM_EMISSAO` é o que faz a TELA saber que há documento pago em fila: sem ele o card
            // perde o painel de acompanhamento e o lote se carimba "Sucesso" sobre uma certidão
            // que ainda não existe.
            'status_consulta' => 'EM_EMISSAO',
            'certidao_codigo' => null,
            'emissao_data' => null,
            'data_validade' => null,
            'mensagem' => 'Pedido recebido e na fila do cartório de registro civil de pessoa '
                .'jurídica. Avisamos assim que a certidão sair, e ela fica guardada em Meus Arquivos.',
        ];
    }

    /**
     * Correlação da trilha de e-mail — mesmo desenho do IEF, da SVMA, da CETESB e do CJF. O
     * endereço único do pedido (`EmailPedidoCertidao`) é o que desambigua dois pedidos do MESMO
     * alvo, e é ele que o operador digita como contato ao requerer.
     */
    public function correlacaoEmail(array $alvo, array $bloco): array
    {
        $doc = Documento::normalizar((string) ($alvo['documento'] ?? $alvo['cnpj'] ?? ''));

        if ($doc === '') {
            return [];
        }

        return array_filter([
            'orgao' => 'onrtdpj',
            'documento' => $doc,
            'protocolo' => (string) ($bloco['protocolo_interno'] ?? ''),
            'email_envio' => \App\Support\EmailPedidoCertidao::gerar(),
        ], fn ($v) => $v !== '');
    }

    /**
     * Folga de propósito, como na CETESB. O cartório emite rápido depois de pago, mas entre o
     * pedido e a emissão há um pagamento a compensar e um cartório com expediente próprio — e
     * encurtar faz o pedido FALHAR e ESTORNAR enquanto a certidão ainda está a caminho.
     */
    public function prazoEmailDias(): int
    {
        return (int) config('advocacia.cartorio_pj_certidao.prazo_dias', 10);
    }

    // ── O que a fila do operador mostra. Ver `FonteAtendimentoAssistido`.
    //
    // ⚠️ Roteiro escrito a partir do que ESTA classe já documenta (Central ONRTDPJ, as três portas
    // medidas em 2026-09-09). Quem construiu a fonte deve conferir os passos contra a tela real na
    // primeira execução — o resto do contrato está medido, isto é a única parte inferida.

    public function portalOperador(): string
    {
        return 'https://www.rtdbrasil.org.br/';
    }

    public function balcaoOperador(): string
    {
        return 'Central ONRTDPJ · certidão do Cartório de RCPJ onde a PJ está registrada';
    }

    /** @return list<string> */
    public function passosOperador(): array
    {
        return [
            'Entrar na Central ONRTDPJ com a conta do operador. 🔴 Usuário e senha foram '
                .'DESCONTINUADOS pela central — o acesso hoje é por GOV.BR (o hCaptcha invisível '
                .'passa com um clique humano) ou por e-CPF.',
            'Pedir a certidão da pessoa jurídica abaixo. Qualquer pessoa pode requerer em nome '
                .'próprio: não é preciso procuração nem vínculo com a PJ.',
            '⚠️ Conferir o CARTÓRIO e o ESTADO do registro: o emolumento é da tabela daquele '
                .'estado, não do estado do cliente.',
            'Pagar e registrar o protocolo aqui na fila.',
            'Quando a certidão sair, anexá-la por aqui; se vier no e-mail do pedido, o robô faz '
                .'sozinho.',
        ];
    }

    /**
     * ⚠️ Rótulos da ORIGEM, não os nossos.
     *
     * @return array<string, string>
     */
    public function camposOperador(): array
    {
        return [
            'razao_social' => 'Razão social da pessoa jurídica',
            'municipio' => 'Município do registro',
            'uf' => 'UF do registro',
        ];
    }
}
