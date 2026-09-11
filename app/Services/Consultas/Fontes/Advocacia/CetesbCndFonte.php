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
 * **Certidão Negativa de Débitos Financeiros da CETESB** — atendimento ASSISTIDO.
 *
 * É o item que o checklist de due diligence paulista chama de "Certidão Negativa (CETESB/SP)"
 * (A28/A94 do Anexo III). Atesta **multa ambiental estadual em aberto** contra o CPF/CNPJ.
 *
 * 🔴 **Não confundir com as duas fontes CETESB que já existem, e a diferença é de natureza:**
 * `cetesb_licenciamento` e `cetesb_areas_contaminadas` são fontes de **DADO** (espelham consulta
 * pública, sem código de autenticidade, sem validade, sem veredito). Esta é **CERTIDÃO**, com
 * autenticidade verificável e emolumento pago. Uma não substitui a outra: o checklist pede o
 * documento, e nenhuma consulta pública o produz.
 *
 * 🔴 **Não há porta automática, e isso foi MEDIDO (2026-09-09, R$ 0).** A emissão sai do SIGAM
 * (`sigam.ambiente.sp.gov.br/sigam3/Default.aspx?idPagina=16623`), exige **cadastro de usuário** e
 * o pagamento do emolumento. A própria origem escreve a trava que decide o desenho:
 * *"As solicitações de CND devem ser efetuadas exclusivamente por pessoa física (não serão aceitas
 * solicitações efetuadas por usuário pessoa jurídica)"* — o requerente é sempre uma PESSOA, o que
 * é exatamente a fila do operador, e nunca uma conta de sistema PJ.
 *
 * ⚠️ **A busca é pelo CNPJ BASE** e o positivo traz matriz e filiais juntas — a origem diz que
 * *"todas as multas da matriz e de suas filiais aparecerão no documento, independentemente de qual
 * filial seja solicitada"*. Mesma pegada de raiz do `ceat_trt_digital`, e vai declarada na vitrine:
 * um positivo pode ser de outra unidade do grupo.
 *
 * ⚠️ **Ressalva da própria origem, que precisa chegar ao cliente:** a certidão *"não considera
 * possíveis incorporações e/ou cisões, eventuais passivos ambientais preexistentes"* nem multas de
 * fontes móveis de poluição. Ela responde por débito financeiro do documento, não por histórico
 * ambiental do imóvel — quem responde por imóvel é a `geosampa_areas_contaminadas`.
 *
 * 💰 **Emolumento em UFESP, não em reais** — e a diferença já pegou este serviço. O SIGAM cobra
 * **4 UFESP**; a carta de serviço do estado exibe **R$ 138,00**, que é 4 × a UFESP de 2023
 * (R$ 34,26 = R$ 137,04) e envelheceu calada. Guardar reais aqui seria herdar esse erro todo 1º de
 * janeiro. Mesmo motivo da `certidao_florestal_mg`, que fica em UFEMG.
 *
 * ✅ **A verificação de autenticidade é PÚBLICA** (`idPagina=16628`, campo `numCertidao`, sem
 * cadastro): o validador do comprovante sai de graça quando alguém for construí-lo.
 */
class CetesbCndFonte extends FonteCertidaoInfoSimples implements FonteAtendimentoAssistido, FonteEntregaEmail, FontePrecoDinamico
{
    public function chave(): string
    {
        return 'cetesb_cnd';
    }

    public function provider(): string
    {
        return 'assistido';
    }

    /** Identifica o serviço na fila do operador — não é endpoint de origem. */
    public function slug(): string
    {
        return 'cetesb/sp/cnd-debitos-financeiros';
    }

    /** A certidão é emitida sobre CPF **ou** CNPJ; quem precisa ser PF é o REQUERENTE, não o alvo. */
    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    /**
     * Preço de TABELA (vitrine sem comprador conhecido): o emolumento com a margem mais CARA da
     * escada, que é a que o visitante sem plano paga. Quem cobra de fato é `precoPara()`.
     */
    public function custoCreditos(): float
    {
        return $this->precoComMargem(MargemOnrResolver::PADRAO_PCT) ?? 0.0;
    }

    /**
     * 💰 Preço = **emolumento + margem do tier**, a MESMA escada do ONR, da florestal e da SVMA —
     * um só modelo de intermediação no produto. O emolumento é REPASSE: quem fica com ele é a
     * CETESB, e por isso ele não entra no desconto de assinatura.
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
     * HUMANO, e aqui cada pedido é alguém entrando no SIGAM, pagando e baixando o PDF.
     */
    private function precoComMargem(float $margemPct): ?float
    {
        $taxa = $this->taxaReais();
        if ($taxa === null) {
            return null;
        }

        $margem = max($taxa * ($margemPct / 100), (float) config('advocacia.cetesb_cnd.margem_piso_reais', 0));

        return round($taxa + $margem, 2);
    }

    /**
     * Emolumento em reais: quantidade de UFESP × valor do exercício. `null` = não configurado, e
     * `null` **não vira preço de tabela** — num produto de repasse, cobrar sem saber o custo é
     * apostar dinheiro nosso, então o catálogo trata como indisponível.
     */
    private function taxaReais(): ?float
    {
        $ufesp = (float) config('advocacia.cetesb_cnd.taxa_ufesp', 0);
        $valor = (float) config('advocacia.cetesb_cnd.ufesp_valor', 0);

        return $ufesp > 0 && $valor > 0 ? round($ufesp * $valor, 2) : null;
    }

    /**
     * Gate DUPLO: liberação pública e emolumento configurado. O segundo é o mesmo da florestal e
     * da SVMA — sem custo conhecido não há preço, e sem preço não se vende repasse.
     */
    public function pronta(): bool
    {
        return $this->validadaParaPublico() && $this->taxaReais() !== null;
    }

    /**
     * 🔴 NÃO gateia pela UF do alvo, pelo mesmo motivo da florestal: a multa da CETESB é de quem
     * causou o dano **em São Paulo**, não de quem tem sede aqui. Empresa de fora com operação no
     * estado é justamente o caso que a due diligence quer descobrir. Quem avisa do escopo é a
     * vitrine, antes do pagamento.
     */
    public function aplicavelPara(array $alvo): bool
    {
        return $this->taxaReais() !== null
            && Documento::normalizar((string) ($alvo['documento'] ?? $alvo['cpf'] ?? $alvo['cnpj'] ?? '')) !== '';
    }

    public function motivoIndisponivel(array $alvo): string
    {
        if ($this->taxaReais() === null) {
            return 'A Certidão Negativa de Débitos da CETESB está temporariamente indisponível: o '
                .'emolumento estadual não está configurado, e não vendemos repasse sem saber o custo.';
        }

        return 'A Certidão da CETESB é emitida sobre um CPF ou CNPJ — informe o documento do '
            .'consultado. Nada foi cobrado.';
    }

    /** O que o operador precisa ver na fila para requerer no SIGAM. Nunca credencial. */
    public function params(array $alvo): array
    {
        return parent::params($alvo) + array_filter([
            'nome' => trim((string) ($alvo['nome'] ?? $alvo['razao_social'] ?? '')),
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
            'mensagem' => 'Pedido recebido e na fila da CETESB. Avisamos assim que a certidão sair, '
                .'e ela fica guardada em Meus Arquivos.',
        ];
    }

    /**
     * Correlação da trilha de e-mail — mesmo desenho do IEF, da SVMA e do CJF. O endereço único do
     * pedido (`EmailPedidoCertidao`) é o que desambigua dois pedidos do MESMO alvo, e é ele que o
     * operador digita como contato ao requerer.
     */
    public function correlacaoEmail(array $alvo, array $bloco): array
    {
        $doc = Documento::normalizar((string) ($alvo['documento'] ?? $alvo['cpf'] ?? $alvo['cnpj'] ?? ''));
        if ($doc === '') {
            return [];
        }

        return array_filter([
            'orgao' => 'cetesb_sp',
            'documento' => $doc,
            'protocolo' => (string) ($bloco['protocolo_interno'] ?? ''),
            'email_envio' => \App\Support\EmailPedidoCertidao::gerar(),
        ], fn ($v) => $v !== '');
    }

    /**
     * 🔴 **O prazo aqui não é o da emissão — é o do PAGAMENTO, e são coisas diferentes.** A carta
     * de serviço do estado promete a certidão em *"até 10 minutos"*, e é verdade: depois de pago,
     * o SIGAM emite na hora. O que não é instantâneo é a compensação do emolumento, que é o único
     * trecho fora do nosso controle.
     *
     * Por isso o default tem folga (7 dias corridos) em vez dos "10 minutos" da origem: encurtar
     * faz o pedido FALHAR e ESTORNAR enquanto o pagamento ainda compensa, e o cliente perde uma
     * certidão que estava a caminho. Prometer pouco e entregar em minutos é o erro barato; o caro
     * é o inverso.
     */
    public function prazoEmailDias(): int
    {
        return (int) config('advocacia.cetesb_cnd.prazo_dias', 7);
    }

    // ── O que a fila do operador mostra. Ver `FonteAtendimentoAssistido`.

    public function portalOperador(): string
    {
        return 'https://sigam.ambiente.sp.gov.br/sigam3/Default.aspx?idPagina=16623';
    }

    public function balcaoOperador(): string
    {
        return 'CETESB · SIGAM (exige cadastro de usuário PESSOA FÍSICA)';
    }

    /** @return list<string> */
    public function passosOperador(): array
    {
        return [
            'Entrar no SIGAM com o cadastro do operador. 🔴 A origem NÃO aceita solicitação de usuário pessoa jurídica — o requerente é sempre uma pessoa.',
            'Abrir a solicitação de Certidão Negativa de Débitos Financeiros para o CPF/CNPJ abaixo.',
            'Pagar o emolumento e registrar o protocolo aqui na fila.',
            'Quando a certidão sair, anexá-la por aqui; se vier no e-mail do pedido, o robô faz sozinho.',
        ];
    }

    /**
     * ⚠️ Rótulos da ORIGEM, não os nossos — o operador procura o campo com o nome que o formulário
     * dela usa.
     *
     * @return array<string, string>
     */
    public function camposOperador(): array
    {
        return [
            'nome' => 'Nome/Razão social do interessado',
        ];
    }
}
