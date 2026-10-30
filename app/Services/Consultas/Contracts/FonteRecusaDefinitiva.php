<?php

namespace App\Services\Consultas\Contracts;

/**
 * Fonte que já SABE que este pedido não sai — e sabe o motivo exato, inteiro, pronto para o
 * cliente ler. Sem sair da máquina, sem gastar um centavo e sem depender de nada que ainda vá
 * acontecer: é decisão tomada, não estado que muda.
 *
 * 🔴 **Existe por causa da ORDEM em que a matriz julga, e a ordem é o ponto.** Até 29/10/2026 a
 * única maneira de a `AplicabilidadeMatriz` recusar uma célula antes da cotação era `FALTA_DADO`,
 * por `advocacia.requisitos_alvo`. Nas duas fontes do RI Digital isso passou a MENTIR: desde que o
 * endereçamento do imóvel virou quatro caminhos (CNS, CNM, cidade única, ou o trio de sempre), o
 * `imovel_cartorio` é um campo que a PLATAFORMA deriva — quando ela não consegue derivá-lo, dizer
 * "você esqueceu o cartório" culpa o cliente por um trabalho nosso, e ainda joga no lixo o motivo
 * preciso (CNS desconhecido, serventia sem número, município com oito serventias) junto com a
 * lista de candidatos que ele copiaria para acertar na próxima chamada.
 *
 * Por isso a matriz consulta este contrato **antes** de `requisitos_alvo`: quem tem a resposta
 * melhor fala primeiro. O desfecho de DINHEIRO é o mesmo nos dois caminhos — exclusão de célula
 * não roda e não cobra —, então a troca não move um centavo; move só a qualidade do que o cliente
 * recebe no lugar do documento.
 *
 * Irmão de `FonteCoberturaAlvo`, e a diferença é só a precedência: aquele responde "este alvo está
 * fora do meu mapa" DEPOIS de o alvo ter passado pela exigência de entrada; este responde quando a
 * própria exigência de entrada é a pergunta errada. Nenhum dos dois custa nada nem fala com
 * origem, e os dois valem em todos os modos da matriz.
 *
 * ⚠️ `null` é "não tenho recusa a declarar", nunca "não sei": a matriz segue julgando normalmente
 * depois dele. Fonte que não tem certeza não implementa este contrato — recusar por dúvida tira da
 * venda uma consulta que teria rodado.
 */
interface FonteRecusaDefinitiva
{
    /**
     * O motivo pelo qual este pedido não tem como sair, ou `null` quando não há recusa a declarar.
     *
     * O texto vai direto ao cliente (tela, e `errors[]` na API pública), então diz o que houve E o
     * que fazer agora. É a única coisa que sobrevive: o `ProcessarConsultaJob` persiste só o
     * motivo, e a resposta da API carrega essa mesma string — estrutura paralela de diagnóstico
     * seria descartada antes de alguém ler.
     *
     * @param  array<string, mixed>  $alvo
     */
    public function recusaDefinitiva(array $alvo): ?string;
}
