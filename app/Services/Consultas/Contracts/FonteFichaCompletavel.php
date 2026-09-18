<?php

namespace App\Services\Consultas\Contracts;

/**
 * Fonte cuja busca por documento devolve uma LISTA rasa e guarda, em cada linha, o endereço da
 * ficha — que pode ser aberto depois, de graça e sem captcha.
 *
 * 🔴 Existe por medição, 2026-09-16, no e2e da CEMIG no TJMG: 1.827 processos encontrados e 50
 * com conteúdo. A relação do eproc publica número, autor e réu — `Assunto` e `Último Evento` vêm
 * vazios da origem — e classe, vara e movimentações moram na ficha de cada processo. A busca abre
 * as primeiras `max_fichas` (25 por grau, teto que protege a origem de uma rajada de mil
 * requisições); as demais nasciam com "0 movimentações" e nada mais, indistinguíveis de um
 * processo que de fato não tem andamento.
 *
 * O que torna a completação possível é o `hash` da linha: ele abre a ficha FORA da sessão da busca
 * (hash de dois dias antes, sem cookie nenhum: `200` com a capa inteira, 0,7 s). Ou seja, custo de
 * provedor ZERO — o preço é tempo e requisições ao tribunal, e é por isso que quem completa é um
 * job em ritmo lento (`CompletarFichasProcessuaisJob`) e não a busca do usuário.
 *
 * ⚠️ O endereço vive em `processos.extras['ficha_url']` porque é DADO DA LINHA, colhido junto com
 * autor e réu na mesma resposta. Guardá-lo não custa chamada nenhuma; não guardá-lo obrigaria a
 * refazer a busca inteira (com captcha pago) só para reencontrar o link.
 */
interface FonteFichaCompletavel
{
    /**
     * O endereço da ficha guardado no acervo, ou `null` quando esta leitura não trouxe nenhum.
     *
     * @param  array<string, mixed>  $extras  o `processos.extras` do processo
     */
    public function enderecoDaFicha(array $extras): ?string;
}
