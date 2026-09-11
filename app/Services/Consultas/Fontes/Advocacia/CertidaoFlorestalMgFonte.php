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
 * Certidão de Regularidade Florestal do **IEF/MG** — atendimento ASSISTIDO.
 *
 * 🔴 **A origem não tem porta automática, e isso foi medido, não presumido** (2026-08-30, R$ 0):
 * a emissão é requerimento protocolado no **SEI** com análise humana, em até 30 dias contados do
 * pagamento do DAE (Portaria IEF 114/2017). O site do IEF pendura mesmo pelo proxy BR (WAF por
 * fingerprint) e o Portal EcoSistemas expõe 8 rotas, **todas atrás de login gov.br** — a mesma
 * parede que travou a JUCER. Não há endpoint para chamar, com ou sem proxy.
 * Reconhecimento completo: `docs/verticais/utam.md` §F6b.
 *
 * **Para o cliente, é uma fonte como qualquer outra** — mesma vitrine, mesmo carrinho, mesmo card
 * com previsão de entrega, mesmo aviso quando fica pronta. Decisão do dono do produto: o que se
 * vende aqui é a praticidade, e ela não pode depender de o cliente saber que alguém protocola à
 * mão. Quem sabe é a fila do operador.
 *
 * A etapa 1 vai ao `AtendimentoAssistidoProvider`, que aceita sem sair para a rede; a etapa 2 é a
 * trilha de E-MAIL já existente (o operador informa a caixa do pedido ao protocolar, e o
 * `CertidaoEmailIngestor` casa o PDF quando ele chega). Nenhuma máquina nova.
 *
 * **Três modalidades, e são as que o produto já fala** (art. 5º da portaria): Negativa · Positiva ·
 * **Positiva com efeitos de negativa** — esta última quando o débito não venceu, está em análise,
 * tem exigibilidade suspensa, penhora suficiente ou acerto administrativo em cumprimento.
 * Validade de **120 dias** (art. 13), que alimenta o alerta de vencimento sem código novo.
 */
class CertidaoFlorestalMgFonte extends FonteCertidaoInfoSimples implements FonteAtendimentoAssistido, FonteEntregaEmail, FontePrecoDinamico
{
    public function chave(): string
    {
        return 'certidao_florestal_mg';
    }

    public function provider(): string
    {
        return 'assistido';
    }

    /** Identifica o serviço na fila do operador — não é endpoint de origem. */
    public function slug(): string
    {
        return 'ief/mg/certidao-regularidade-florestal';
    }

    /**
     * Preço de TABELA (vitrine sem comprador conhecido). Quem cobra é `precoPara()` — este número
     * é o piso "a partir de", com a margem mais cara da escada.
     */
    public function custoCreditos(): float
    {
        return $this->precoComMargem(MargemOnrResolver::PADRAO_PCT) ?? 0.0;
    }

    /**
     * 💰 Preço = **DAE + margem do tier**, a MESMA escada do ONR (`MargemOnrResolver`): 5%
     * Corporativo · 10% Escritório · 15% Equipe · 25% demais. Decisão do dono em 2026-08-30 — um só
     * modelo de intermediação no produto inteiro, em vez de dois que divergiriam.
     *
     * A DAE é REPASSE: quem fica com ela é o estado. Descontar assinatura sobre ela sairia do nosso
     * caixa, e é por isso que a margem é eixo separado do `descontoPercentual()`.
     *
     * `null` quando a DAE não está configurada — e `null` NÃO vira preço de tabela: num produto de
     * repasse, cobrar tabela com custo desconhecido é apostar dinheiro nosso (o catálogo trata como
     * indisponível e a fonte não executa).
     */
    public function precoPara(array $alvo): ?float
    {
        return $this->precoComMargem(MargemOnrResolver::paraAlvo($alvo));
    }

    /** Piso honesto da vitrine: a DAE com a margem mais CARA, que é a que o visitante sem plano paga. */
    public function precoReferencia(): float
    {
        return $this->precoComMargem(MargemOnrResolver::PADRAO_PCT) ?? 0.0;
    }

    /**
     * DAE (em UFEMG × valor do exercício) mais a margem — respeitando o PISO em reais.
     *
     * 🔴 O piso existe porque percentual sozinho não paga trabalho HUMANO: no ONR o custo marginal
     * é ~zero (RPA), aqui cada pedido é alguém abrindo o SEI. Sobre uma taxa pequena, 5% viram
     * centavos. Quando o percentual supera o piso, o piso some — é rede, não pedágio.
     */
    private function precoComMargem(float $margemPct): ?float
    {
        $dae = $this->daeReais();
        if ($dae === null) {
            return null;
        }

        $margem = max($dae * ($margemPct / 100), (float) config('advocacia.florestal_mg.margem_piso_reais', 0));

        return round($dae + $margem, 2);
    }

    /** A DAE em reais: quantidade de UFEMG × valor do exercício. `null` = não configurada. */
    private function daeReais(): ?float
    {
        $ufemg = (float) config('advocacia.florestal_mg.dae_ufemg', 0);
        $valor = (float) config('advocacia.florestal_mg.ufemg_valor', 0);

        return $ufemg > 0 && $valor > 0 ? round($ufemg * $valor, 2) : null;
    }

    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    /**
     * Gate DUPLO, e o segundo é de propósito: além da liberação pública, exige a **DAE configurada**.
     * Sem ela o preço é `null` — e vender repasse com custo desconhecido é apostar dinheiro nosso.
     */
    public function pronta(): bool
    {
        return $this->validadaParaPublico() && $this->daeReais() !== null;
    }

    /**
     * 🔴 NÃO gateia pela UF do alvo, e isso é decisão de produto (2026-08-31), não descuido.
     *
     * A obrigação da Portaria IEF 114/2017 não é do CNPJ mineiro: é de quem **explora, transporta
     * ou consome produto florestal em Minas Gerais**. Empresa paulista com carvoaria, serraria ou
     * consumo de madeira no estado tem registro no IEF e precisa desta certidão — e a UF que o
     * gate lia é a da SEDE, que não é o que a lei olha. Barrar por domicílio escondia a venda de
     * quem tinha a obrigação de verdade.
     *
     * Quem avisa é a vitrine, antes do pagamento (`uf_escopo` + `uf_escopo_aviso` no catálogo):
     * o alvo de fora vê a frase e decide. O único gate que sobra é o do dinheiro — sem DAE
     * configurada não há preço, e sem preço não se vende repasse.
     */
    public function aplicavelPara(array $alvo): bool
    {
        return $this->daeReais() !== null;
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return 'A Certidão de Regularidade Florestal do IEF está temporariamente indisponível: o '
            .'valor da taxa estadual (DAE) não está configurado, e não vendemos repasse sem saber '
            .'o custo.';
    }

    /** O que o operador precisa ver na fila para protocolar. Nunca credencial. */
    public function params(array $alvo): array
    {
        return parent::params($alvo) + array_filter([
            'nome' => trim((string) ($alvo['nome'] ?? $alvo['razao_social'] ?? '')),
            'uf' => strtoupper(trim((string) ($alvo['uf'] ?? ''))),
            'municipio' => trim((string) ($alvo['municipio'] ?? '')),
        ], fn ($v) => $v !== '');
    }

    /** Pedido aceito para atendimento — ainda não emitido. Bloco pendente âmbar, como as de 2 etapas. */
    protected function mapearSucesso(array $data): array
    {
        return [
            'status' => CertidaoBadge::STATUS_EM_ANDAMENTO,
            // 🔴 `EM_EMISSAO` é o que faz a TELA saber que há documento pago em fila, e sem ele
            // duas coisas quebravam calado: o card não ganhava o painel de acompanhamento (contador,
            // barra e datas — o gate de `blocos()` é este campo) e o lote se carimbava "Sucesso"
            // verde sobre uma certidão que só existe daqui a 30 dias, mandando o cliente procurar
            // um download que não está lá. O `status` da linha segue `sucesso`: a etapa 1 foi
            // aceita e cobrada, e é isso que a cobrança e o estorno leem.
            'status_consulta' => 'EM_EMISSAO',
            'certidao_codigo' => null,
            'emissao_data' => null,
            'data_validade' => null,
            // O prazo é o da PORTARIA, não uma promessa nossa — e conta do pagamento do DAE, que é
            // o primeiro ato do protocolo. Dizer menos para parecer melhor seria prometer pelo IEF.
            // 🔴 Sem repetir o prazo em NÚMERO DE DIAS: desde 2026-08-31 o card traz o painel de
            // acompanhamento, com a DATA em que o prazo termina, quanto já correu e o marco do
            // estorno. "Em até 30 dias" ao lado de "termina em 23d 23h" é a mesma informação duas
            // vezes, e a pior das duas — quem espera quer a data, não a régua.
            'mensagem' => 'Pedido recebido e na fila do IEF. Avisamos assim que a certidão sair, e '
                .'ela fica guardada em Meus Arquivos.',
        ];
    }

    /**
     * O e-mail do IEF chega sem protocolo previsível, então a correlação é o serviço + o documento
     * do alvo — o mesmo desenho do CJF. O endereço único por pedido
     * (`App\Support\EmailPedidoCertidao`) é o que de fato desambigua, e ele é gravado aqui.
     *
     * 🔴 `email_envio` é o que o operador DIGITA no requerimento do SEI como e-mail de contato, e é
     * por ele que o `CertidaoEmailIngestor` reconhece o dono da mensagem sem depender de o órgão
     * citar protocolo ou documento no corpo. Sem gravá-lo, a fila do admin não tinha endereço
     * nenhum para mostrar (o bloco da tela é condicional) e o ingestor caía sempre no casamento
     * fraco por texto — com dois pedidos do MESMO alvo, escolhe pela recência, que é chute.
     * Gerado uma vez, no nascimento do pedido, e nunca recalculado: com requerimento em voo, o
     * órgão responde no endereço que consta dele.
     */
    public function correlacaoEmail(array $alvo, array $bloco): array
    {
        $doc = Documento::normalizar((string) ($alvo['documento'] ?? $alvo['cpf'] ?? $alvo['cnpj'] ?? ''));
        if ($doc === '') {
            return [];
        }

        return array_filter([
            'orgao' => 'ief_mg',
            'documento' => $doc,
            'protocolo' => (string) ($bloco['protocolo_interno'] ?? ''),
            'email_envio' => \App\Support\EmailPedidoCertidao::gerar(),
        ], fn ($v) => $v !== '');
    }

    /** Prazo legal do art. 12 da portaria — 30 dias. Depois disso o pedido falha e estorna. */
    public function prazoEmailDias(): int
    {
        return (int) config('advocacia.florestal_mg.prazo_dias', 30);
    }

    // ── O que a fila do operador mostra. Ver `FonteAtendimentoAssistido`.

    public function portalOperador(): string
    {
        return 'https://ecosistemas.meioambiente.mg.gov.br/';
    }

    public function balcaoOperador(): string
    {
        return 'IEF/MG · requerimento protocolado no SEI, via Portal EcoSistemas (login gov.br)';
    }

    /** @return list<string> */
    public function passosOperador(): array
    {
        return [
            'Entrar no Portal EcoSistemas com a credencial gov.br do operador.',
            'Abrir o requerimento de Certidão de Regularidade Florestal para o CPF/CNPJ abaixo.',
            'Gerar a DAE e pagar. ⚠️ O prazo da Portaria IEF 114/2017 conta do PAGAMENTO, não do protocolo.',
            'Registrar o número do processo SEI aqui na fila, no campo abaixo.',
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
            'nome' => 'Nome/Razão social do requerente',
            'uf' => 'UF',
        ];
    }
}
