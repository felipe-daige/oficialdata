<?php

namespace App\Services\Api;

/**
 * CND Estadual de uma UF em que a execução NÃO é nossa — as dez autorizadas à revenda.
 *
 * 🔴 **Isto é uma EXCEÇÃO EXPLÍCITA a uma regra da casa, aberta pelo Felipe em 10/11/2026**
 * (*"permito ... as 10 UF sem caminho"*). A regra que cede é a do {@see CatalogoApisProprias}:
 * *"Fonte revendida não entra aqui… o cliente troca a nossa base URL pela do provedor e obtém o
 * mesmo resultado?"* Nestas dez UFs a resposta é SIM, e elas entram assim mesmo. A outra regra que
 * cede é a do `CaminhoDiretoResolver`: *"API própria nunca executa o provider de revenda herdado"*,
 * agora limitada por `api.cnd_estadual_revenda_ufs`.
 *
 * ⚠️ **A regra segue valendo para todo o resto**, e isto é o ponto: as 14 UFs cujo caminho nosso
 * existe e está com o gate fechado continuam recusando de graça (`602`), porque vender revenda onde
 * estamos construindo caminho próprio é decisão comercial, não efeito colateral. A lista é escrita,
 * não derivada de "não tem caminho próprio", exatamente para que essas 14 não entrem sozinhas.
 *
 * 🔴 **Preço: faixa de REVENDA, R$ 0,66 avulso / R$ 0,39 no Integrador** — o dobro das UFs de
 * caminho nosso, e não é margem: o custo declarado da chave é R$ 0,28 por chamada
 * (`advocacia.custo_provedor.cnd_estadual`), que nas nossas UFs não existe. Quem decide é
 * {@see \App\Support\Api\FaixaPrecoApi}, perguntando ao resolver qual fonte de fato roda no alvo
 * (`api.faixa_por_uf_chaves`) — não há lista de preço por UF escrita à mão em lugar nenhum.
 *
 * 🔴 **O texto ao cliente NÃO diz "revenda", e isso é deliberado.** A faixa é classificação interna
 * de custo (ver o docblock da `FaixaPrecoApi`): o cliente compra a operação, não o nosso contrato
 * com terceiro. O que esta base faz é o oposto de esconder — ela REMOVE as frases da irmã de
 * caminho próprio que afirmam *"emitida pela nossa própria credencial"* e *"quem entra no portal é
 * a NOSSA credencial"*, porque ali seriam falsas. Não se troca uma afirmação verdadeira por outra
 * mentirosa; apaga-se a que não se pode sustentar.
 *
 * O resto — UF fixada na rota, contrato de resposta, `canonicaDaFonte()`, derivação de
 * `integravel()` — é idêntico e vem de {@see EspecificacaoCndEstadualPorUfBase}.
 */
abstract class EspecificacaoCndEstadualRevendaPorUfBase extends EspecificacaoCndEstadualPorUfBase
{
    /**
     * Vendida se, e somente se, esta UF está AUTORIZADA à revenda — não se o provedor está de pé.
     *
     * 🔴 **Pelo mesmo princípio de MG: `integravel()` é afirmação COMERCIAL, `pronta()` é
     * OPERACIONAL.** O `pronta()` da revenda depende de `CONSULTAS_INFOSIMPLES_ATIVO` e do token do
     * provedor — que o `app-test` neutraliza de propósito, por não ter credencial paga. Derivar dele
     * faria estas UFs saírem do catálogo, do `/openapi.json` e da documentação em qualquer ambiente
     * sem credencial, e sumirem da vitrine no dia em que o token fosse rotacionado. O dinheiro
     * segue protegido pelo `pronta()`: sem ele a chamada morre em `602` **sem cobrar**.
     *
     * 🔴 **E é a LISTA, não um `true` fixo.** Três das dez autorizadas em 10/11/2026 não entraram em
     * venda porque a sondagem paga do mesmo dia as reprovou (ES `615`, provedor pausado; PR `609`;
     * PI `609` na chamada de uma etapa). Com um `true` escrito na base, tirá-las da lista as deixaria
     * com endpoint aberto devolvendo `602` para sempre — vender a recusa, que é o defeito que esta
     * frente inteira existiu para não cometer. Lendo a lista, tirar uma UF fecha o endpoint dela: o
     * cliente passa a receber 404 na hora (é `abertaPara()` quem decide) e a rota deixa de nascer no
     * próximo `route:cache`.
     */
    public function integravel(): bool
    {
        return in_array(
            static::UF,
            array_map('strtoupper', (array) config('api.cnd_estadual_revenda_ufs', [])),
            true,
        );
    }

    public function resumo(): string
    {
        return sprintf(
            'Certidão de débitos estaduais de %s para CPF ou CNPJ, com o PDF oficial do estado e o '
                .'veredito já lido.',
            static::ESTADO,
        );
    }

    public function descricao(): array
    {
        return [
            sprintf(
                'Emite a certidão de débitos da Fazenda de %s para pessoa física ou jurídica e devolve o '
                    .'veredito já lido, com o PDF oficial do estado quando você pede o documento.',
                static::ESTADO,
            ),
            'A UF é deste endpoint: não existe parâmetro de estado e não existe caminho para outra UF. '
                .'Para escolher a UF em tempo de chamada existe o endpoint unificado '
                .'`/v1/consultas/cnd-estadual`, que aceita `uf` como parâmetro e cobra o mesmo.',
            'Escopo, identidade, prazo e ressalvas são os do documento deste estado: uma negativa não '
                .'comprova cobertura integral, e "positiva com efeitos de negativa" não é negativa.',
        ];
    }

    /**
     * As notas da família, menos a que promete o nosso certificado, mais a do preço.
     *
     * ⚠️ **"Consultar é emitir" FICA.** Ela não é sobre quem executa: é sobre o alvo ganhar uma
     * certidão nova a cada chamada aceita, o que vale igual aqui — e é a nota que evita o cliente
     * usar a API como cache.
     */
    public function notas(): array
    {
        return array_merge(parent::notas(), [
            [
                'titulo' => 'Esta UF custa mais, e o preço diz por quê',
                'nivel' => 'info',
                'paragrafos' => [
                    'A consulta nesta UF tem preço próprio, acima do das demais: a operação aqui nos custa '
                        .'por chamada, e o preço cobre esse custo em vez de diluí-lo nas outras.',
                    sprintf(
                        'O valor está na tabela desta página e no `/v1/orcamento/%s`, que responde o preço '
                            .'exato do seu degrau antes de qualquer cobrança. Orçar não emite e não reserva.',
                        $this->slug(),
                    ),
                ],
            ],
        ]);
    }
}
