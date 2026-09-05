<?php

namespace App\Services\Consultas\Contracts;

/**
 * Fonte cujo comprovante é uma FICHA, não uma tabela.
 *
 * 🔴 O comprovante sintético nasceu com uma forma só — `registros[] × colunas[]` —, e ela está
 * certa para a origem que devolve N linhas iguais: CETESB, SIAM, protestos. Não serve o que veio
 * depois. O titular de um telefone é UM registro com endereço; a ficha investigativa de um CPF é um
 * dossiê de seções heterogêneas (identidade, contatos, parentes, sociedades); a consulta por placa
 * é uma ficha mais uma lista de restrições.
 *
 * Achatar isso numa tabela destrói exatamente a estrutura que carrega o valor: uma linha de catorze
 * colunas põe "cor" e "combustível" com o mesmo peso de "alienação fiduciária", e é a restrição que
 * decide se existe o que penhorar. A hierarquia do documento tem de ser a hierarquia da decisão.
 *
 * Quem sabe essa hierarquia é a Fonte — ela é a única que conhece o shape do próprio bloco. Por
 * isso a ficha é montada aqui e não no arquivador, pelo mesmo motivo que `colunasComprovante()`
 * mora na Fonte.
 *
 * Implementar isto NÃO dispensa `FonteSemComprovanteDaOrigem`: aquele contrato é o que faz o job
 * gerar o PDF; este só decide a forma do corpo. Uma fonte pode ter os dois, e as duas formas
 * convivem no mesmo documento (ficha em cima, tabela embaixo) quando fizer sentido.
 */
interface FonteComprovanteFicha
{
    /**
     * Seções do comprovante, a partir do bloco JÁ normalizado.
     *
     * Cada seção: `['titulo' => string, 'meta' => ?string, 'itens' => [['rotulo','valor','nota'?,'mono'?]], 'listas' => [['titulo','linhas'[]]]]`.
     *
     * Item com valor vazio e lista sem linhas somem sozinhos na blade — a ficha sai do tamanho do
     * que a origem respondeu, não do tamanho do mapa declarado aqui.
     *
     * `nota` fica COLADA no valor, e é onde vai a ressalva que o número não carrega sozinho (a data
     * do CRV é teto da posse, não data da venda). Ressalva impressa três parágrafos abaixo já não é
     * lida junto com o dado que ela ressalva.
     *
     * @param  array<string,mixed>  $bloco
     * @return list<array<string,mixed>>
     */
    public function fichasComprovante(array $bloco): array;
}
