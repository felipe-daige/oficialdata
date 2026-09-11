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
 * Certidão de Auto de Multa e Extrato de Débitos — **UNAI/UNICAI**, Prefeitura de São Paulo.
 *
 * É a linha **A31** do Anexo I do checklist de imóvel urbano: *"Certidão de Multas Administrativas
 * e Extrato de Débitos (UNAI)"*. Atendimento ASSISTIDO, mesmo desenho da
 * {@see CertidaoAmbientalSvmaFonte} — e ela é o gêmeo próximo: mesmo portal, mesma chave de
 * entrada, mesmo tipo de espera.
 *
 * 🔴 **UNAI = "Unificação de Cadastramento de Infrações"**, e a certidão atesta a situação de
 * TODAS as multas lançadas contra o **Código de Contribuinte** do imóvel — muro, calçada, limpeza,
 * obra. É dívida que segue o bem, como o IPTU: quem compra herda. Contrato lido na carta de
 * serviços da Prefeitura em 2026-09-09, R$ 0.
 *
 * 🔴 **Não há porta automática, e não é falta de procurar:** o pedido entra pelo **Portal SP156**
 * (ou presencialmente), quem emite é a **Subprefeitura** da região do imóvel, e o prazo declarado é
 * de **30 dias corridos**. Não existe endpoint para chamar — é serviço, não API.
 *
 * ⚠️ **Exige o documento do IMÓVEL, não o do titular.** A certidão é emitida por número de
 * contribuinte (o que aparece na Notificação de Lançamento do IPTU), então `requisitos_alvo` inclui
 * o SQL. Sem ele o pedido não é protocolável e a fonte fica INDISPONÍVEL — sem cobrar.
 *
 * 🔴 **A TAXA É POR PÁGINA IMPRESSA**, segundo a tabela pública de preços — e é isso que a separa
 * da SVMA, que tem valor fixo em reais. Como não dá para saber o número de páginas antes de a
 * subprefeitura montar o documento, `advocacia.unai.taxa_reais` nasce **sem valor**, e sem valor a
 * fonte **não vende**. Não é cautela decorativa: vender repasse sem saber o custo é apostar dinheiro
 * nosso, e foi por isso que a florestal e a SVMA ganharam o mesmo gate. Quem configurar deve usar a
 * ESTIMATIVA da tabela para a certidão típica, e deixar escrito de onde tirou.
 *
 * ⚠️ **Existe também o EXTRATO**, com a mesma informação e sem fé pública, mais rápido. A planilha
 * do cliente pede os dois na mesma linha ("Certidão … e Extrato de Débitos"); esta fonte entrega a
 * CERTIDÃO, que é a que serve para instruir escritura. Se um dia o extrato virar produto próprio,
 * ele é outra chave — e mais barato.
 *
 * 💡 **Quem emite é a subprefeitura do imóvel, e nós saberíamos dizer qual:** a camada
 * `geoportal:subprefeitura` do WFS que a família GeoSampa já usa resolve SQL → subprefeitura de
 * graça. Não está ligado aqui porque o SP156 roteia o requerimento pelo endereço sozinho — se um
 * dia o operador precisar escolher o balcão, é daí que sai, sem chamada paga.
 */
class CertidaoMultasUnaiFonte extends FonteCertidaoInfoSimples implements FonteAtendimentoAssistido, FonteEntregaEmail, FontePrecoDinamico
{
    public function chave(): string
    {
        return 'pref_sp_multas_unai';
    }

    public function provider(): string
    {
        return 'assistido';
    }

    /** Identifica o serviço na fila do operador — não é endpoint de origem. */
    public function slug(): string
    {
        return 'pref/sp/unai/certidao-auto-multa';
    }

    /**
     * A certidão é do IMÓVEL, e o consulente pode ser qualquer um dos dois — comprador pessoa
     * física ou incorporadora.
     */
    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    public function custoCreditos(): float
    {
        return $this->precoComMargem(MargemOnrResolver::PADRAO_PCT) ?? 0.0;
    }

    /**
     * 💰 Taxa da prefeitura + margem do tier, na MESMA escada do ONR, da florestal e da SVMA — um
     * só modelo de intermediação no produto. A taxa é REPASSE: quem fica com ela é o município.
     */
    public function precoPara(array $alvo): ?float
    {
        return $this->precoComMargem(MargemOnrResolver::paraAlvo($alvo));
    }

    public function precoReferencia(): float
    {
        return $this->precoComMargem(MargemOnrResolver::PADRAO_PCT) ?? 0.0;
    }

    private function precoComMargem(float $margemPct): ?float
    {
        $taxa = $this->taxaReais();

        if ($taxa === null) {
            return null;
        }

        $margem = max($taxa * ($margemPct / 100), (float) config('advocacia.unai.margem_piso_reais', 0));

        return round($taxa + $margem, 2);
    }

    /** Taxa da prefeitura em reais. `null` = não configurada → a fonte não vende. */
    private function taxaReais(): ?float
    {
        $taxa = (float) config('advocacia.unai.taxa_reais', 0);

        return $taxa > 0 ? round($taxa, 2) : null;
    }

    /**
     * Gate TRIPLO, idêntico ao da SVMA: liberação pública, taxa configurada e o imóvel no alvo.
     *
     * O da taxa é o que mantém a fonte fora da vitrine enquanto o valor por página não for medido.
     * O do imóvel evita pedido que o balcão recusaria depois de já cobrado.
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
            return 'A Certidão de Auto de Multa (UNAI) está temporariamente indisponível: a taxa da '
                .'prefeitura é cobrada por página impressa e ainda não está configurada. Não '
                .'vendemos repasse sem saber o custo.';
        }

        return 'A Certidão de Auto de Multa (UNAI) é emitida sobre um IMÓVEL, por Código de '
            .'Contribuinte: a prefeitura a expede a partir do número que consta na Notificação de '
            .'Lançamento do IPTU. Informe o SQL do imóvel para pedir esta certidão. Nada foi cobrado.';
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
            'mensagem' => 'Pedido recebido e na fila da subprefeitura. Avisamos assim que a certidão '
                .'sair, e ela fica guardada em Meus Arquivos.',
        ];
    }

    /**
     * Correlação da trilha de e-mail — mesmo desenho da SVMA, do IEF e do CJF: o endereço único do
     * pedido é o que casa o PDF quando ele chega.
     */
    public function correlacaoEmail(array $alvo, array $bloco): array
    {
        $doc = Documento::normalizar((string) ($alvo['documento'] ?? $alvo['cpf'] ?? $alvo['cnpj'] ?? ''));

        if ($doc === '') {
            return [];
        }

        return array_filter([
            'orgao' => 'unai_sp',
            'documento' => $doc,
            'protocolo' => (string) ($bloco['protocolo_interno'] ?? ''),
            'email_envio' => \App\Support\EmailPedidoCertidao::gerar(),
        ], fn ($v) => $v !== '');
    }

    /**
     * 🔴 A carta de serviços da Prefeitura declara **30 dias CORRIDOS** — e é diferente da SVMA, que
     * promete 30 dias ÚTEIS. Aqui a conversão não é necessária, mas a folga sim: o prazo corre da
     * confirmação do pagamento, e feriado municipal em São Paulo não é raro. 40 cobre sem fazer o
     * pedido falhar e ESTORNAR antes de a prefeitura estar atrasada.
     */
    public function prazoEmailDias(): int
    {
        return (int) config('advocacia.unai.prazo_dias', 40);
    }

    // ── O que a fila do operador mostra. Ver `FonteAtendimentoAssistido`.

    public function portalOperador(): string
    {
        return 'https://sp156.prefeitura.sp.gov.br/';
    }

    public function balcaoOperador(): string
    {
        return 'Subprefeitura da região do imóvel · serviço "Certidão de Auto de Multa" (UNAI/UNICAI)';
    }

    /** @return list<string> */
    public function passosOperador(): array
    {
        return [
            'Abrir o Portal SP156 e buscar o serviço "Certidão de Auto de Multa".',
            'Informar o Código de Contribuinte do imóvel (o SQL abaixo) — é por ele que a '
                .'prefeitura reúne TODOS os autos do imóvel.',
            'Conferir se a subprefeitura sugerida é a da região do imóvel; o portal costuma '
                .'roteá-la sozinho pelo endereço.',
            'Emitir a guia e pagar. ⚠️ O prazo de 30 dias corridos só começa a correr depois do '
                .'pagamento confirmado.',
            'Registrar o número do protocolo aqui na fila, no campo abaixo.',
            'Quando a certidão sair, anexá-la por aqui — se ela vier no e-mail do pedido, o robô '
                .'faz isso sozinho.',
        ];
    }

    /**
     * ⚠️ Rótulos da ORIGEM, não os nossos: o SP156 pede "Código de Contribuinte". Escrever "SQL"
     * aqui faria o operador procurar um campo que não existe no formulário.
     *
     * @return array<string, string>
     */
    public function camposOperador(): array
    {
        return [
            'sql' => 'Código de Contribuinte (IPTU)',
            'nome' => 'Nome/Razão social do requerente',
            'municipio' => 'Município',
            'uf' => 'UF',
        ];
    }

    private function sqlDe(array $alvo): string
    {
        return (string) preg_replace('/\D/', '', (string) ($alvo['sql'] ?? ''));
    }
}
