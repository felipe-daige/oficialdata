<?php

namespace App\Services\Consultas\Contracts;

/**
 * Fonte cuja COBERTURA depende de um dado que o alvo já carrega — e que por isso sabe dizer, sem
 * sair da máquina e sem gastar um centavo, que este alvo específico está fora do mapa dela.
 *
 * 🔴 Nasceu do lote 517: a Victoria comprou `cnd_municipal` para um CNPJ de Maceió/AL. Nada quebrou
 * e nada foi cobrado — `aplicavelPara()` recusou dentro do job, INDISPONÍVEL —, mas ela só
 * descobriu isso DEPOIS, na tela do resultado, olhando uma célula vazia num lote pelo qual esperou.
 * O motivo já existia escrito (`motivoIndisponivel`); só não chegava a tempo de mudar a decisão.
 *
 * Os três predicados de "esta fonte roda neste alvo?" respondem em momentos diferentes e por isso
 * convivem:
 *
 * - `aplicavelPara()`  : dentro do `ProcessarConsultaJob`, com o alvo **enriquecido** (a CND
 *                        Municipal só ganha a inscrição municipal lá). Autoridade final; tarde
 *                        demais para a tela.
 * - `FonteVendaBloqueada` : a ORIGEM recusaria agora (pedido vigente na conta). Estado de fora,
 *                        muda sozinho, e por isso é verificado só quando o dinheiro vai sair.
 * - **este**           : a fonte NUNCA atende este alvo, e dá para saber já — é mapa, não estado.
 *                        Roda em todos os modos da matriz, inclusive no preview a cada clique,
 *                        justamente porque não custa nada.
 *
 * ⚠️ Devolve `null` quando NÃO DÁ para saber (município ainda desconhecido, alvo sintético do
 * preview). "Não sei" nunca vira aviso: alarme falso na etapa 3 tira da venda uma consulta que
 * teria rodado, que é um estrago maior que o silêncio que este contrato veio consertar.
 */
interface FonteCoberturaAlvo
{
    /**
     * Por que esta fonte não cobre este alvo, ou `null` quando cobre — ou quando ainda não dá para
     * afirmar. O texto vai direto ao usuário na etapa 3, ANTES do débito: diz o que falta e o que
     * ele pode fazer, não só que a resposta é não.
     *
     * @param  array<string, mixed>  $alvo
     */
    public function foraDeCobertura(array $alvo): ?string;
}
