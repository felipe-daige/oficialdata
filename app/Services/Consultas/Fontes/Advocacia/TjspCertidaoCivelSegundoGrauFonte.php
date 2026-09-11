<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * Certidão de Distribuição CÍVEL de **2º GRAU** do TJSP — `instancia=2`.
 *
 * 🔴 **É o único produto que a família ANTIGA (`pedido-civel` → `obter-cert-1grau`) tem e a nova
 * não.** As 5 certidões de `TjspDistribuicaoFonteBase` cobrem só o 1º grau: o formulário público
 * (`sco/abrirCadastro.do`) oferece 6 modelos e nenhum deles tem campo de instância — conferido no
 * HTML em 2026-09-08. O 2º grau sai por outro caminho, e no provedor esse caminho é este param.
 *
 * ⚠️ **Só existe no CÍVEL.** `tribunal/tjsp/pedido-criminal` NÃO aceita `instancia` (§4.6): a
 * certidão criminal de 2º grau não é alcançável pelo provedor, e prometer as duas juntas seria
 * vender o que não sai.
 *
 * 🟢 **A etapa 2 voltou.** `obter-cert-1grau` ficou INDISPONÍVEL de 2026-08-01 a algum ponto antes
 * de 2026-09-08, quando a sonda mediu `608` (erro de negócio) no lugar do `615` de origem fora.
 * Foi esse buraco que desligou a `certidao_tjsp` — e ela **VOLTOU à vitrine em 2026-09-10**, no
 * mesmo dia em que caiu a segunda razão que a segurava: a de que duplicaria a família nova. Não
 * duplica, são bases diferentes (esta é eproc, aquela é SAJ), e o TJSP manda complementar uma com
 * a outra. Este docblock dizia o contrário até 2026-09-10; a lista viva é
 * `advocacia.fontes_publicas_liberadas`.
 *
 * ⚠️ **Herda a exigência de credencial do solicitante** (GOV.BR de sistema hoje, A1 do usuário
 * quando a custódia existir) e o fato de a **etapa 1 protocolar pedido REAL no tribunal** — o que
 * torna cada smoke um ato jurídico em nome do consultado, não um teste inócuo.
 */
class TjspCertidaoCivelSegundoGrauFonte extends TjspPedidoCertidaoFonte
{
    public function chave(): string
    {
        return 'certidao_tjsp_civel_2grau';
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.certidao_tjsp_civel_2grau', 2.00);
    }

    /**
     * O `instancia` da mãe vem de `advocacia.tjsp.instancia` (default `1`). Aqui ele é FIXO em `2`:
     * é a natureza do produto, não uma configuração — um env que mudasse isso faria o card de 2º
     * grau emitir certidão de 1º grau sem ninguém perceber, que é a mesma classe de falha do TJMG
     * entregando cível por criminal.
     *
     * ⚠️ Até 2026-09-10 isto era um `params()` que montava `['instancia' => '2'] + parent::params()`
     * — correto, e correto por um detalhe frágil: o `+` preserva a chave da ESQUERDA e descarta a da
     * direita em silêncio ([[feedback-array-mais-nao-sobrescreve]]), então inverter os operandos
     * teria feito o card de 2º grau emitir certidão de 1º grau sem erro nenhum aparecer. Declarar a
     * instância tira a ordem dos operandos do caminho.
     */
    protected function instancia(): ?string
    {
        return '2';
    }
}
