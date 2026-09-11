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
 * Certidão Ambiental da **SVMA** (Secretaria Municipal do Verde e do Meio Ambiente de São Paulo) —
 * atendimento ASSISTIDO, mesmo desenho da `certidao_florestal_mg`.
 *
 * Atesta se existem **multas e denúncias ambientais** para o imóvel e seu titular. É o item que o
 * checklist de due diligence paulista chama de "Certidão de Autos de Infração e Denúncias (SVMA)".
 *
 * 🔴 **Não há porta automática, e isso foi medido (2026-09-09, R$ 0):** o pedido entra pelo Portal
 * SP156, gera boleto, e só depois do pagamento vai a análise humana em três setores — DGAI (multas),
 * DPCFA (denúncias) e CFA, que aprova ou recusa. Não existe endpoint para chamar.
 *
 * ⚠️ **Exige documento do IMÓVEL, não só o do titular.** O portal pede IPTU ou matrícula, e é por
 * ele que o endereço é identificado. Por isso `requisitos_alvo` inclui o SQL: sem o imóvel, o
 * pedido não é protocolável e a fonte fica indisponível — sem cobrar.
 *
 * ⚠️ **Consequência de produto que o vendedor precisa saber:** a certidão é do IMÓVEL somado ao
 * titular, então ela responde "este imóvel tem multa ambiental?", e não "esta pessoa tem multa em
 * qualquer lugar de São Paulo". Na lista de antecessores ela vale para o imóvel investigado.
 */
class CertidaoAmbientalSvmaFonte extends FonteCertidaoInfoSimples implements FonteAtendimentoAssistido, FonteEntregaEmail, FontePrecoDinamico
{
    public function chave(): string
    {
        return 'svma_certidao_ambiental';
    }

    public function provider(): string
    {
        return 'assistido';
    }

    /** Identifica o serviço na fila do operador — não é endpoint de origem. */
    public function slug(): string
    {
        return 'pref/sp/svma/certidao-ambiental';
    }

    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    public function custoCreditos(): float
    {
        return $this->precoComMargem(MargemOnrResolver::PADRAO_PCT) ?? 0.0;
    }

    /**
     * 💰 Taxa da prefeitura + margem do tier, na MESMA escada do ONR e da florestal — um só modelo
     * de intermediação no produto. A taxa é REPASSE: quem fica com ela é o município.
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
     * ⚠️ Aqui a taxa fica em REAIS, ao contrário da florestal — e a diferença tem motivo: São Paulo
     * fixa este preço em reais na tabela do serviço, não em unidade indexada. O risco muda de lugar:
     * lá o número envelhecia sozinho todo janeiro, aqui ele envelhece quando a prefeitura reajusta
     * e ninguém percebe. Por isso sai de env, e o valor medido no portal fica escrito no config.
     */
    private function precoComMargem(float $margemPct): ?float
    {
        $taxa = $this->taxaReais();
        if ($taxa === null) {
            return null;
        }

        $margem = max($taxa * ($margemPct / 100), (float) config('advocacia.svma.margem_piso_reais', 0));

        return round($taxa + $margem, 2);
    }

    /** Taxa da prefeitura em reais. `null` = não configurada → a fonte não vende. */
    private function taxaReais(): ?float
    {
        $taxa = (float) config('advocacia.svma.taxa_reais', 0);

        return $taxa > 0 ? round($taxa, 2) : null;
    }

    /**
     * Gate TRIPLO: liberação pública, taxa configurada e o imóvel no alvo.
     *
     * O da taxa é o mesmo da florestal — vender repasse sem saber o custo é apostar dinheiro nosso.
     * O do imóvel é próprio desta fonte: o SP156 recusa o requerimento sem IPTU ou matrícula, e um
     * pedido recusado depois de cobrado é estorno, tempo do operador e cliente irritado.
     */
    public function pronta(): bool
    {
        return $this->validadaParaPublico() && $this->taxaReais() !== null;
    }

    public function aplicavelPara(array $alvo): bool
    {
        return $this->taxaReais() !== null && $this->sqlDe($alvo) !== '';
    }

    public function motivoIndisponivel(array $alvo): string
    {
        if ($this->taxaReais() === null) {
            return 'A Certidão Ambiental da SVMA está temporariamente indisponível: a taxa da '
                .'prefeitura não está configurada, e não vendemos repasse sem saber o custo.';
        }

        return 'A Certidão Ambiental da SVMA é emitida sobre um IMÓVEL: a prefeitura exige o IPTU ou '
            .'a matrícula no requerimento. Informe o SQL do imóvel para pedir esta certidão. '
            .'Nada foi cobrado.';
    }

    /** O que o operador precisa ver na fila para protocolar no SP156. Nunca credencial. */
    public function params(array $alvo): array
    {
        return parent::params($alvo) + array_filter([
            'nome' => trim((string) ($alvo['nome'] ?? $alvo['razao_social'] ?? '')),
            'sql' => $this->sqlDe($alvo),
            'municipio' => trim((string) ($alvo['municipio'] ?? '')),
            'uf' => strtoupper(trim((string) ($alvo['uf'] ?? ''))),
        ], fn ($v) => $v !== '');
    }

    /** Pedido aceito para atendimento — ainda não emitido. Mesmo bloco pendente das de 2 etapas. */
    protected function mapearSucesso(array $data): array
    {
        return [
            'status' => CertidaoBadge::STATUS_EM_ANDAMENTO,
            // Faz a TELA saber que há documento pago em fila: sem isto o card perde o painel de
            // acompanhamento e o lote se carimba "Sucesso" sobre certidão que ainda não existe.
            'status_consulta' => 'EM_EMISSAO',
            'certidao_codigo' => null,
            'emissao_data' => null,
            'data_validade' => null,
            'mensagem' => 'Pedido recebido e na fila da SVMA. Avisamos assim que a certidão sair, e '
                .'ela fica guardada em Meus Arquivos.',
        ];
    }

    /**
     * Correlação da trilha de e-mail. A SVMA entrega no portal restrito E por e-mail, então o
     * endereço único do pedido é o que casa o PDF quando ele chega — mesmo desenho do IEF e do CJF.
     */
    public function correlacaoEmail(array $alvo, array $bloco): array
    {
        $doc = Documento::normalizar((string) ($alvo['documento'] ?? $alvo['cpf'] ?? $alvo['cnpj'] ?? ''));
        if ($doc === '') {
            return [];
        }

        return array_filter([
            'orgao' => 'svma_sp',
            'documento' => $doc,
            'protocolo' => (string) ($bloco['protocolo_interno'] ?? ''),
            'email_envio' => \App\Support\EmailPedidoCertidao::gerar(),
        ], fn ($v) => $v !== '');
    }

    /**
     * 🔴 O portal promete **30 dias ÚTEIS** contados da confirmação do pagamento, e este método
     * devolve dias CORRIDOS — são coisas diferentes, e converter errado faz o pedido falhar e
     * estornar antes de a prefeitura estar atrasada. 30 úteis ≈ 42 corridos; o default é 45, com
     * folga para feriado municipal, que em São Paulo não é raro.
     */
    public function prazoEmailDias(): int
    {
        return (int) config('advocacia.svma.prazo_dias', 45);
    }

    private function sqlDe(array $alvo): string
    {
        return (string) preg_replace('/\D/', '', (string) ($alvo['sql'] ?? ''));
    }

    // ── O que a fila do operador mostra. Ver `FonteAtendimentoAssistido`.

    public function portalOperador(): string
    {
        return 'https://sp156.prefeitura.sp.gov.br/';
    }

    public function balcaoOperador(): string
    {
        return 'SVMA/CFA · serviço "Certidão Ambiental" no Portal SP156';
    }

    /** @return list<string> */
    public function passosOperador(): array
    {
        return [
            'Abrir o Portal SP156 e buscar o serviço "Certidão Ambiental" (SVMA).',
            'Informar o imóvel pelo IPTU (o SQL abaixo) ou pela matrícula — é por ele que o endereço é identificado.',
            'Emitir o boleto e pagar. ⚠️ O prazo só começa a correr depois do pagamento confirmado.',
            'Registrar o número do protocolo aqui na fila, no campo abaixo.',
            'A análise passa por três setores (DGAI, DPCFA e CFA) antes de aprovar — a espera é normal.',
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
            'sql' => 'IPTU do imóvel (Código de Contribuinte)',
            'nome' => 'Nome/Razão social do requerente',
            'municipio' => 'Município',
            'uf' => 'UF',
        ];
    }
}
