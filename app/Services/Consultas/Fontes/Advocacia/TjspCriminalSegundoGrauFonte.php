<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteEntregaEmail;
use App\Services\Consultas\Fontes\FonteCertidaoInfoSimples;
use App\Support\CertidaoBadge;
use App\Support\Documento;
use App\Support\EmailPedidoCertidao;

/**
 * TJSP · **CERTIDÃO DE DISTRIBUIÇÃO CRIMINAL DE SEGUNDA INSTÂNCIA** — linhas A50/A116 do Anexo III
 * do checklist de antecessores (`docs/verticais/imobiliaria/anexo-antecessores-sp.md` §eproc).
 *
 * 🔴 **Não é portal e não é InfoSimples.** O TJSP não expõe esta certidão em nenhum dos dois
 * caminhos que as irmãs usam: nem a família `pedido-certidao` (que é 1º grau, modelos 1/4/6/7) nem
 * o `pedido-civel` do eproc (que tem `instancia`, mas só no cível). O caminho é **requerimento
 * enviado por e-mail** ao Departamento de Processamento de Segunda Instância (DEPRO) —
 * `certidao2instancia@tjsp.jus.br` —, **5 dias úteis**, **sem custas**.
 *
 * 🟢 **Medido em 2026-09-10, R$ 0,00.** Os dois modelos publicados pelo tribunal respondem `200`
 * (`application/msword`, ~176 KB) em
 * `www.tjsp.jus.br/Download/Portal/Certidoes/Certidoes/CertidoesSegundaInstancia/`:
 * `Req-Certidao-Criminal-SegundaInstancia-PF.doc` e `-PJ.doc`. **Existe modelo PJ próprio** — é o
 * que autoriza `aceitaPessoa()` a declarar os dois, e não uma presunção (foi assim que a
 * `certidao_tjsp_criminal` ficou anos dizendo `['PF']` sem medição).
 *
 * O corpo do requerimento, lido do `.doc`, é o contrato desta fonte:
 *   *"Eu, ___, ao final assinado, venho ... requerer a expedição de CERTIDÃO CRIMINAL de forma
 *   gratuita, conforme ... Normas de Serviço da CGJ, TOMO I, Cap. V, Seção V, art. 935 e Provimento
 *   nº 2356/2016 do CSM, em nome de:"* · `Nome da Empresa (sem abreviaturas)` · `Contato` ·
 *   **`E-mail para entrega da certidão`** · `Finalidade do pedido de certidão` · `Assinatura do
 *   Interessado`. Prazo: *"5 dias, contados a partir do primeiro dia útil do recebimento do e-mail
 *   com o requerimento"*.
 *
 * 🔴 **O campo "E-mail para entrega" é a chave de correlação, e ele é impresso no documento.** Por
 * isso o endereço único do pedido ({@see EmailPedidoCertidao}) nasce no `params()` e é MEMOIZADO
 * por documento: `EmailPedidoCertidao::gerar()` sorteia a cada chamada, e um sorteio novo entre o
 * requerimento e a gravação de `correlacao.email_envio` faria a certidão chegar num endereço que o
 * {@see \App\Services\Consultas\Inbox\CertidaoEmailIngestor} não conhece — pedido expirado e
 * cliente estornado, com a certidão parada na caixa. Mesma trava do
 * {@see TjspDistribuicaoFonteBase::$emailPorDocumento}.
 *
 * 🔴 **NÃO declara `FonteAtendimentoAssistido`, e a tentação de declarar já cobrou uma vez.** Em
 * 2026-09-10 ela nasceu com a interface, como "rede de segurança" para o caso de o DEPRO recusar o
 * PDF. Minutos depois do primeiro e2e o dono da conta recebeu o alerta da FILA DE OPERADOR sobre um
 * pedido que o robô **já havia protocolado** — e agir naquele alerta mandaria um SEGUNDO
 * requerimento ao tribunal. A interface significa *"a etapa 1 é HUMANA"*; aqui ela não é.
 * ⚠️ Pior, o alarme era invisível na tela: a fila filtra por `provider() === 'assistido'`
 * ({@see \App\Http\Controllers\Dashboard\AdminAtendimentoAssistidoController::chavesAssistidas})
 * e o alerta por `instanceof FonteAtendimentoAssistido`
 * ({@see \App\Services\Consultas\CertidaoPedidoService::avisarEquipeAssistida}) — esta fonte
 * satisfazia só o segundo, então avisava sobre trabalho que nunca aparecia em lugar nenhum.
 * Se um dia o DEPRO recusar o PDF, o caminho é trocar o `provider()` por `assistido` (aí a fila
 * e o alerta concordam), não declarar as duas coisas ao mesmo tempo.
 *
 * ⚠️ **O requerente somos nós, e isso sai impresso.** *"O solicitante se responsabiliza pela
 * veracidade das informações prestadas"* — a certidão é pública e gratuita por norma da CGJ, então
 * pedir sobre terceiro é regular; o que o cliente recebe traz o nome do nosso solicitante, como já
 * acontece na `certidao_tjsp_civel_2grau` por conta da credencial de sistema.
 */
class TjspCriminalSegundoGrauFonte extends FonteCertidaoInfoSimples implements FonteEntregaEmail
{
    /** Onde o TJSP publica os dois modelos de requerimento. */
    public const PASTA_MODELOS = 'https://www.tjsp.jus.br/Download/Portal/Certidoes/Certidoes/CertidoesSegundaInstancia/';

    /** Caixa do DEPRO que recebe o requerimento e devolve a certidão. */
    public const CAIXA_DEPRO = 'certidao2instancia@tjsp.jus.br';

    /**
     * Endereço único do pedido, por documento do alvo. Ver o 🔴 do docblock da classe: o valor
     * impresso no requerimento e o gravado em `correlacao.email_envio` têm de ser o MESMO.
     *
     * @var array<string, string>
     */
    private array $emailPorDocumento = [];

    public function chave(): string
    {
        return 'certidao_tjsp_criminal_2grau';
    }

    public function provider(): string
    {
        return 'requerimento_email';
    }

    /** Identifica o serviço — não é endpoint de origem, porque origem com endpoint não existe. */
    public function slug(): string
    {
        return 'tribunal/tjsp/certidao-criminal-2grau-requerimento';
    }

    /** Os dois modelos existem e foram medidos (`200`); ver o 🟢 do docblock. */
    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    /**
     * 💰 **R$ 0,00 de origem — o TJSP não cobra custas, e não há chamada paga a provedor nenhum.**
     * O preço é o padrão da certidão de robô próprio (mesma conta da MPSP): o que se cobra é o
     * serviço de requerer, acompanhar por 5 dias úteis e arquivar o documento.
     *
     * 🔴 Não usar a escada de repasse (`MargemOnrResolver`) das assistidas: ela é emolumento +
     * margem, e aqui o emolumento é ZERO — margem sobre zero é zero, e a fonte não venderia.
     */
    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.certidao_tjsp_criminal_2grau', 1.00);
    }

    public function pronta(): bool
    {
        return $this->validadaParaPublico();
    }

    /** Só precisa do documento do alvo: a certidão é sobre CPF/CNPJ, sem recorte de UF. */
    public function aplicavelPara(array $alvo): bool
    {
        return $this->documentoDe($alvo) !== '';
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return 'A Certidão Criminal de 2º grau do TJSP é emitida sobre um CPF ou CNPJ — informe o '
            .'documento do consultado. Nada foi cobrado.';
    }

    /**
     * O que o requerimento precisa. `nome` é o *"em nome de"* do formulário e `finalidade` é campo
     * OBRIGATÓRIO do `.doc` — não é enfeite nosso.
     */
    public function params(array $alvo): array
    {
        $params = parent::params($alvo) + [
            'email_envio' => $this->emailDoPedido($alvo),
            'nome' => $this->nomeDe($alvo),
            'finalidade' => $this->finalidadeDe($alvo),
        ];

        return $this->ehPf($alvo) ? $params : $params + ['razao_social' => $this->nomeDe($alvo)];
    }

    /**
     * Requerimento enviado, certidão ainda não emitida — o mesmo bloco pendente das demais de 2
     * etapas. `status = Em andamento` é o gate que faz o `ProcessarConsultaJob` abrir o
     * `CertidaoPedido` de trilha e-mail.
     */
    protected function mapearSucesso(array $data): array
    {
        return [
            'status' => CertidaoBadge::STATUS_EM_ANDAMENTO,
            'status_consulta' => 'EM_EMISSAO',
            'certidao_codigo' => null,
            'emissao_data' => null,
            'data_validade' => null,
            // Volta no bloco para o job repassá-lo a `correlacaoEmail` — ver o 🔴 da classe.
            'email_envio' => trim((string) ($data['email_envio'] ?? '')) ?: null,
            'protocolo_interno' => trim((string) ($data['protocolo_interno'] ?? '')) ?: null,
            'mensagem' => 'Requerimento enviado ao Departamento de Processamento de Segunda '
                .'Instância do TJSP. O tribunal responde em até 5 dias úteis; avisamos assim que a '
                .'certidão sair, e ela fica guardada em Meus Arquivos.',
        ];
    }

    /**
     * Chaves que casam o e-mail do DEPRO com este pedido. O `email_envio` é a forte — o ingestor
     * busca por `correlacao->email_envio` antes de qualquer heurística.
     */
    public function correlacaoEmail(array $alvo, array $bloco): array
    {
        $doc = $this->documentoDe($alvo);
        if ($doc === '') {
            return [];
        }

        return array_filter([
            'orgao' => 'tjsp_depro_2g',
            'tribunal' => 'TJSP',
            'documento' => $doc,
            'protocolo' => (string) ($bloco['protocolo_interno'] ?? ''),
            // O eco da etapa 1 é a verdade; o memo é a rede de segurança para quando não ecoar.
            'email_envio' => (string) ($bloco['email_envio'] ?? '') ?: $this->emailDoPedido($alvo),
        ], fn ($v) => $v !== '');
    }

    /**
     * 🔴 **Os 5 dias do TJSP são ÚTEIS e só começam no primeiro dia útil APÓS o recebimento** — o
     * requerimento diz isso com todas as letras. Gravar 5 corridos faria o pedido falhar e estornar
     * com a certidão ainda em produção; um requerimento que entra numa sexta antes de feriado
     * consome 9 ou 10 dias de calendário sem nenhum atraso do tribunal. Prometer folga e entregar
     * antes é o erro barato — é a mesma conta do prazo da CETESB.
     */
    public function prazoEmailDias(): int
    {
        return (int) config('advocacia.certidao_tjsp_criminal_2grau.prazo_dias', 12);
    }

    // ── internos

    /** Endereço único do pedido, memoizado por documento. Ver o 🔴 do docblock da classe. */
    private function emailDoPedido(array $alvo): string
    {
        $doc = $this->documentoDe($alvo);

        return $this->emailPorDocumento[$doc] ??= EmailPedidoCertidao::gerar();
    }

    private function documentoDe(array $alvo): string
    {
        return Documento::normalizar((string) ($alvo['documento'] ?? $alvo['cpf'] ?? $alvo['cnpj'] ?? ''));
    }

    private function ehPf(array $alvo): bool
    {
        return strtoupper((string) ($alvo['tipo_pessoa'] ?? 'PJ')) === 'PF';
    }

    private function nomeDe(array $alvo): string
    {
        return trim((string) ($alvo['razao_social'] ?? $alvo['nome'] ?? ''));
    }

    /**
     * A finalidade declarada pelo consulente. O campo é obrigatório no requerimento do TJSP, então
     * um default honesto é melhor que mandar em branco e ter o pedido devolvido 5 dias depois.
     */
    private function finalidadeDe(array $alvo): string
    {
        return trim((string) ($alvo['finalidade'] ?? '')) ?: 'Due diligence — verificação de antecedentes para negócio jurídico.';
    }
}
