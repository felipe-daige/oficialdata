<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteAtendimentoAssistido;
use App\Services\Consultas\Contracts\FonteEntregaEmail;
use App\Services\Consultas\Contracts\FontePrecoDinamico;
use App\Services\Consultas\Fontes\FonteCertidaoInfoSimples;
use App\Support\CertidaoBadge;
use App\Support\Consultas\EmolumentoCrc;
use App\Support\Consultas\MargemOnrResolver;
use App\Support\Documento;

/**
 * **Certidão de óbito** (CRC / ON-RCPN) — atendimento ASSISTIDO.
 *
 * 🔴 **É a ÚNICA fonte de óbito do sistema desde 2026-09-02.** `obito` (R$ 0,36 de custo) e
 * `obito_parentescos` (R$ 1,44) foram descontinuadas por decisão do dono do produto: respondiam
 * *morreu, e quando* a partir de base revendida da Direct Data — sem fé pública, sem comprovante da
 * origem. As classes seguem registradas para que lote antigo continue abrindo, mas saíram do
 * catálogo e da tela do canvas.
 *
 * Quem abre inventário, habilita seguro, encerra CNPJ de sócio falecido ou impugna contrato
 * assinado por quem já havia morrido precisa do **documento do cartório** — e ele não existe em
 * nenhum dos dois provedores do catálogo.
 *
 * 🔴 **Por que a etapa 1 é humana, e não um robô** (medido em 2026-09-01, custo R$ 0,00): a camada
 * de serviço do portal (`api-rc.registrocivil.org.br`) responde a HTTP e nem exige sessão para
 * preço e referência — tecnicamente seria a integração mais fácil do catálogo. O que impede é o
 * **termo de uso**, que veda "acessá-los por um método diferente da interface e das instruções que
 * fornecemos" e obriga a EMPRESA a indenizar em caso de violação. E não seria scraping anônimo:
 * `busca/obito` exige `usuario_id` + `usuario_cpfcnpj` no corpo, ou seja, toda chamada carrega o
 * nosso CNPJ. O caminho legítimo e imediato é o operador usando a interface — que é exatamente o
 * método que o termo manda usar. Recon completo: `docs/plataforma/rpa/crc-registro-civil/`.
 *
 * ⚖️ **Não é preciso convênio para esta fonte.** Lei 6.015/73, art. 17: *"Qualquer pessoa pode
 * requerer certidão do registro sem informar ao oficial ou ao funcionário o motivo ou interesse do
 * pedido."* O convênio com a CRC gateia a **busca na base nacional por nome**, não a certidão —
 * distinção que destravou o produto e está registrada no README do alvo.
 *
 * **Para o cliente é uma fonte como qualquer outra**: mesma vitrine, mesmo carrinho, mesmo card com
 * previsão, mesmo aviso quando o documento sai. Quem sabe do humano é a fila do operador — a mesma
 * decisão de produto da `CertidaoFlorestalMgFonte`.
 *
 * A etapa 1 vai ao `AtendimentoAssistidoProvider` (aceita sem sair para a rede); a etapa 2 é a
 * trilha de E-MAIL já existente. Nenhuma máquina nova.
 */
class CertidaoObitoFonte extends FonteCertidaoInfoSimples implements FonteAtendimentoAssistido, FonteEntregaEmail, FontePrecoDinamico
{
    public const CHAVE = 'certidao_obito';

    public function chave(): string
    {
        return self::CHAVE;
    }

    public function provider(): string
    {
        return 'assistido';
    }

    /** Identifica o serviço na fila do operador — não é endpoint de origem. */
    public function slug(): string
    {
        return 'crc/certidao-obito';
    }

    /**
     * 🔴 **PF apenas, e não é acabamento.** Óbito é ato do registro civil das PESSOAS NATURAIS.
     * Declarar PJ faria o checkbox aparecer no dossiê de um CNPJ e a fila receber um pedido que o
     * operador não tem como protocolar — falha depois de cobrado, que é a pior hora de falhar.
     */
    public function aceitaPessoa(): array
    {
        return ['PF'];
    }

    /**
     * Gate DUPLO: liberação pública **e** a chave operacional própria. A segunda existe porque esta
     * fonte depende de gente — sem conta PJ ativa no portal e sem operador na fila, vender é
     * prometer o que ninguém protocola. O código pode estar em produção com a venda fechada.
     */
    public function pronta(): bool
    {
        return $this->validadaParaPublico()
            && (bool) config('crc.habilitado', false)
            && EmolumentoCrc::ufsDisponiveis() !== [];
    }

    /**
     * A UF do ÓBITO decide o preço, e por isso ela é requisito de fato: sem UF não há emolumento, e
     * sem emolumento não há preço. O campo é o "UF da consulta" que a tela já desenha
     * (`EscopoConsulta::CAMPO_UF`), com fallback no cadastro do alvo — quem morre costuma morrer no
     * estado onde morava, e quando não morreu o usuário troca a UF antes de comprar.
     */
    public function aplicavelPara(array $alvo): bool
    {
        return EmolumentoCrc::custoOrigem($this->ufDoObito($alvo)) !== null;
    }

    public function motivoIndisponivel(array $alvo): string
    {
        if (EmolumentoCrc::normalizar($this->ufDoObito($alvo)) === null) {
            return 'Informe a UF em que o óbito foi registrado: o emolumento do cartório varia por '
                .'estado (de R$ 18,60 a R$ 182,65), e não vendemos repasse sem saber o custo.';
        }

        return 'A certidão de óbito está temporariamente indisponível para esta UF: o emolumento do '
            .'estado não está na tabela.';
    }

    /**
     * 💰 Preço = (emolumento da UF + busca) + margem do tier — a MESMA escada do ONR
     * (`MargemOnrResolver`), porque a natureza é a mesma: repasse de cartório com intermediação
     * nossa. Um só modelo de intermediação no produto inteiro.
     *
     * O emolumento é REPASSE: quem fica com ele é o cartório. Por isso o desconto de assinatura
     * (`descontoPercentual()`) não incide aqui — descontar repasse sai do nosso caixa.
     *
     * `null` quando não há UF resolvível: o catálogo trata como indisponível e a fonte não executa.
     */
    public function precoPara(array $alvo): ?float
    {
        return $this->precoComMargem(
            EmolumentoCrc::custoOrigem($this->ufDoObito($alvo)),
            MargemOnrResolver::paraAlvo($alvo),
        );
    }

    /** Piso honesto do "a partir de": a UF mais barata, com a margem mais CARA (quem não tem plano). */
    public function precoReferencia(): float
    {
        return $this->precoComMargem(
            EmolumentoCrc::menorCustoOrigem(),
            MargemOnrResolver::PADRAO_PCT,
        ) ?? 0.0;
    }

    /** Preço de TABELA da vitrine sem comprador conhecido. Quem cobra é `precoPara()`. */
    public function custoCreditos(): float
    {
        return $this->precoReferencia();
    }

    /**
     * Custo da origem mais a margem, respeitando o PISO em reais.
     *
     * 🔴 O piso existe porque percentual sozinho não paga trabalho HUMANO. Em Alagoas o custo de
     * origem é R$ 23,60; os 5% do tier Corporativo dariam R$ 1,18, menos que o custo do operador
     * no pedido. Quando o percentual supera o piso, o piso some — é rede, não pedágio.
     */
    private function precoComMargem(?float $custoOrigem, float $margemPct): ?float
    {
        if ($custoOrigem === null) {
            return null;
        }

        $margem = max(
            $custoOrigem * ($margemPct / 100),
            (float) config('crc.margem_piso_reais', 0),
        );

        return round($custoOrigem + $margem, 2);
    }

    /**
     * O que o operador precisa ver na fila para protocolar. Nunca credencial.
     *
     * 🔴 `data_obito` é OPCIONAL e vale ouro quando existe: a busca do portal pede uma JANELA de
     * data de registro, e sem ela o operador varre anos à toa — cada varredura é R$ 5,00 pagos.
     * Vinha de graça enquanto `obito` existia; hoje vem do que o cliente souber. `nome` é o do
     * titular do CPF, que é como o assento indexa: a base **não** casa por CPF.
     */
    public function params(array $alvo): array
    {
        return parent::params($alvo) + array_filter([
            'nome' => trim((string) ($alvo['nome'] ?? '')),
            'uf' => (string) EmolumentoCrc::normalizar($this->ufDoObito($alvo)),
            'municipio' => trim((string) ($alvo['municipio'] ?? '')),
            'data_obito' => trim((string) ($alvo['data_obito'] ?? '')),
            'nome_mae' => trim((string) ($alvo['nome_mae'] ?? '')),
        ], fn ($v) => $v !== '');
    }

    /** Pedido aceito para atendimento — ainda não emitido. Bloco pendente âmbar, como as de 2 etapas. */
    protected function mapearSucesso(array $data): array
    {
        return [
            'status' => CertidaoBadge::STATUS_EM_ANDAMENTO,
            // `EM_EMISSAO` é o que faz a TELA saber que há documento pago em fila: sem ele o card
            // não ganha o painel de acompanhamento e o lote se carimba "Sucesso" verde sobre uma
            // certidão que ainda não existe, mandando o cliente procurar um download que não está lá.
            'status_consulta' => 'EM_EMISSAO',
            'certidao_codigo' => null,
            'emissao_data' => null,
            // 🔴 Certidão de óbito NÃO VENCE, e é por isso que `data_validade` fica nula e a chave
            // está FORA de `config/certidoes.php`. O fato registrado não muda com o tempo; carimbar
            // validade aqui encheria a Central de alertas de vencimento sobre um documento que
            // segue válido para sempre. Quem exige certidão recente é o destinatário (banco,
            // seguradora), não o registro — e isso é regra dele, não nossa.
            'data_validade' => null,
            'nada_consta' => null,
            'mensagem' => 'Pedido recebido e na fila do cartório de registro civil. Avisamos assim '
                .'que a certidão sair, e ela fica guardada em Meus Arquivos.',
        ];
    }

    /**
     * Correlação do e-mail que traz o documento. O endereço único por pedido
     * (`App\Support\EmailPedidoCertidao`) é o que de fato desambigua — o portal responde no e-mail
     * que consta do pedido, e é ele que o `CertidaoEmailIngestor` reconhece sem depender de o
     * remetente citar protocolo ou CPF no corpo.
     *
     * Gerado uma vez, no nascimento do pedido, e nunca recalculado: com pedido em voo, o cartório
     * responde no endereço que já recebeu.
     */
    public function correlacaoEmail(array $alvo, array $bloco): array
    {
        $doc = Documento::normalizar((string) ($alvo['documento'] ?? $alvo['cpf'] ?? ''));
        if ($doc === '') {
            return [];
        }

        return array_filter([
            'orgao' => 'crc_rcpn',
            'documento' => $doc,
            'protocolo' => (string) ($bloco['protocolo_interno'] ?? ''),
            'email_envio' => \App\Support\EmailPedidoCertidao::gerar(),
        ], fn ($v) => $v !== '');
    }

    /**
     * Prazo até desistir. A certidão eletrônica sai em dias úteis, mas acervo antigo — e só SP
     * (1940) e PE (1976) declaram piso de indexação — exige busca manual no cartório de origem.
     * Estourado o prazo, o pedido falha e estorna.
     */
    public function prazoEmailDias(): int
    {
        return (int) config('crc.prazo_dias', 15);
    }

    /**
     * UF em que o óbito foi REGISTRADO. Prioridade: a UF escolhida na consulta (campo de escopo,
     * que o usuário pode trocar) → a UF do cadastro do alvo.
     *
     * ⚠️ Não é a UF de nascimento nem a da sede: o assento fica no cartório do lugar do
     * falecimento (ou do domicílio, art. 77 da Lei 6.015/73), e quem sabe disso é quem pede.
     */
    private function ufDoObito(array $alvo): ?string
    {
        return EmolumentoCrc::normalizar((string) ($alvo['uf'] ?? $alvo['uf_domicilio'] ?? ''));
    }

    // ── O que a fila do operador mostra. Ver `FonteAtendimentoAssistido`.

    public function portalOperador(): string
    {
        return 'https://www.registrocivil.org.br/';
    }

    public function balcaoOperador(): string
    {
        return 'Cartório de Registro Civil de origem · pedido da certidão';
    }

    /** @return list<string> */
    public function passosOperador(): array
    {
        return [
            'Pedir a certidão ao cartório DE ORIGEM do assento (o que a busca de óbito identificou).',
            'Pagar o emolumento da UF e registrar o protocolo aqui na fila.',
            'Quando a certidão chegar, anexá-la por aqui; se vier no e-mail do pedido, o robô faz sozinho.',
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
            'nome' => 'Nome do falecido',
            'municipio' => 'Município do cartório',
            'uf' => 'UF',
        ];
    }
}
