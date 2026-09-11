<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TJSP · **CERTIDÃO DE DISTRIBUIÇÃO CRIMINAL DE 1º GRAU NO EPROC** — linhas A52/A118 do Anexo III
 * do checklist de antecessores (`docs/verticais/imobiliaria/anexo-antecessores-sp.md` §eproc).
 *
 * É a irmã CRIMINAL do {@see TjspPedidoCertidaoFonte}: mesmo portal (`certidoes.tjsp.jus.br`),
 * mesma credencial, mesmo par pedido→obter. Só o slug da etapa 1 muda —
 * `tribunal/tjsp/pedido-criminal` no lugar de `pedido-civel` — e some o `instancia`.
 *
 * ✅ **PROVADA ponta a ponta em 2026-09-10, R$ 0,52** (pedido/certidão **2515707**, CNPJ da nossa
 * própria empresa). O PDF foi ABERTO e é ele que fecha as linhas A52/A118 — a resposta não estava
 * no payload, que não diz o sistema:
 *
 *   *"CERTIFICAMOS que, pesquisando os registros de distribuições de AÇÕES CRIMINAIS **no sistema
 *   eproc**, verificamos NADA CONSTAR"* · *"**Necessário complementar com a Certidão de
 *   Distribuição de Ações Criminais SAJ SGC.**"*
 *
 * 🔴 **Logo NÃO é duplicata da `certidao_tjsp_criminal`, e o tribunal escreve isso dentro do
 * documento.** Aquela sai da família `pedido-certidao` (`esaj.tjsp.jus.br/sco`, `modelo=6`) e
 * responde pelo **SAJ**; esta responde pelo **eproc**. É a mesma divisão do cível, onde confundir as
 * duas custou 6 semanas de vitrine. Os dois cards ficam lado a lado de propósito, e cada um aponta
 * para o outro em `catalogo_fontes`.
 *
 * ✅ **A etapa 2 ERA inferida e agora está exercida.** `obter-cert-1grau` colheu o pedido criminal
 * na PRIMEIRA conferência (`200`, R$ 0,24) — ele é o download do PORTAL, não do produto, como a
 * simetria sugeria. O slug continua saindo por `advocacia.tjsp.slug_obter_criminal`: a origem já
 * trocou de comportamento antes (o mesmo endpoint ficou `615` de 2026-08-01 a 2026-09-08).
 *
 * ✅ **Custo MEDIDO do ciclo: R$ 0,28 + R$ 0,24 = R$ 0,52** (ledger `provedor_custos` #978/#979).
 * ⚠️ O `pedido-criminal` custa **R$ 0,28**, não os R$ 0,26 do cível — a simetria teria escrito
 * R$ 0,06 a menos em `advocacia.custo_provedor_ciclo`, e o piso do Corporativo (R$ 0,40) já fica
 * abaixo dos dois.
 *
 * ⚠️ **O documento identifica a PJ por NOME + RAIZ do CNPJ** (*"Raiz do CNPJ: 63.112.970"*), nunca
 * pelo número completo — e a certidão é emitida POR NOME. Razão social velha no cadastro produz
 * certidão sobre uma empresa que não existe mais; por isso o smoke roda com `--com-cadastro`.
 *
 * ✅ **Não é gated por UF, e isso foi MEDIDO, não herdado:** o alvo do smoke tem sede em
 * DOURADOS/MS e a certidão saiu cobrindo *"todas as Comarcas/Foros Regionais e Distritais do Estado
 * de São Paulo"*.
 *
 * ⚠️ **`instancia` NÃO existe aqui** (§4.6, medido em 2026-09-08/09): o endpoint criminal não
 * publica o param, e é por isso que o criminal de 2º grau é uma fonte inteiramente diferente
 * ({@see TjspCriminalSegundoGrauFonte}, requerimento por e-mail ao DEPRO). Mandar a chave assim
 * mesmo arriscaria `607`, que é **billable** — o `null` de `instancia()` é o que a mantém fora do
 * corpo do pedido. A origem ECOA `tipo_certidao = "Comarcas e Turmas Recursais (Primeiro Grau) -
 * Criminal"`, que é o rótulo da família do eproc com a natureza trocada.
 *
 * 🔴 **Cada pedido é ato jurídico em nome do consultado.** A etapa 1 protocola de verdade, e pedido
 * órfão faz o tribunal recusar o próximo por duplicidade (`620` billable, medido no cível em
 * 2026-08-02). Smoke aqui não é teste inócuo: anote o `numero_pedido` antes de rodar.
 */
class TjspCriminalEprocFonte extends TjspPedidoCertidaoFonte
{
    public function chave(): string
    {
        return 'certidao_tjsp_criminal_eproc';
    }

    public function slug(): string
    {
        return 'tribunal/tjsp/pedido-criminal';
    }

    /** Ver o ⚠️ da etapa 2 no docblock: inferido, logo configurável. */
    public function slugObter(array $alvo): string
    {
        return (string) config('advocacia.tjsp.slug_obter_criminal', 'tribunal/tjsp/obter-cert-1grau');
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.certidao_tjsp_criminal_eproc', 2.00);
    }

    /**
     * `null` = o param não vai no pedido. Não é "usar o default da origem": o endpoint criminal
     * **não tem** `instancia`, e herdar o `1` da mãe mandaria uma chave que ela não publica.
     */
    protected function instancia(): ?string
    {
        return null;
    }
}
