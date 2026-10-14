<?php

namespace App\Services\Consultas\Aplicabilidade;

/**
 * Quanto a matriz pode exigir de um alvo — e a que custo.
 *
 * Os três chamadores fazem a MESMA pergunta ("esta fonte roda neste alvo?") em momentos com
 * informação e orçamento diferentes. Sem nomear isso, cada um voltaria a inventar a própria regra,
 * que é exatamente o defeito que a matriz veio consertar.
 *
 * Ver docs/plataforma/camada-consultas/aplicabilidade-por-alvo.md.
 */
enum Modo
{
    /**
     * O dinheiro sai agora (`executarFontes`). Julga tudo, inclusive os dois gates que SAEM PARA A
     * REDE: cotação de emolumento no portal do ONR e pedido vigente na origem. É caro e é o único
     * lugar onde vale a pena — errar aqui vira cobrança indevida.
     */
    case EXECUCAO;

    /**
     * Preço enquanto o usuário digita (`calcularCustoFontes`, a cada clique de checkbox). Recorta
     * só por TIPO de documento. Matrícula pela metade ainda não é recusa de venda: é pergunta em
     * aberto, e a resposta certa é o piso declarado ("a partir de"), não a fonte sumir da conta.
     */
    case PREVIEW;

    /**
     * Oferta montada em RENDER (hoje o `LoteRelatorio`; até 2026-10-14 também o "Consultar
     * novamente" do lote, que passou a abrir a tela de consulta — `ReconsultaPelaTela`). Julga
     * entrada faltando — oferecer uma fonte que voltaria INDISPONÍVEL é prometer o que não se
     * entrega — mas não sai para a rede: abrir uma página não pode disparar cotação em terceiro.
     * A rede é cobrada depois, no `EXECUCAO`, quando o usuário confirma.
     */
    case OFERTA;

    /** Reprovar a célula por `requisitos_alvo`/`requisitos_pf` faltando neste alvo. */
    public function avaliaEntrada(): bool
    {
        return $this !== self::PREVIEW;
    }

    /** Consultar cotação real e venda bloqueada — chamadas externas, uma por alvo. */
    public function consultaRede(): bool
    {
        return $this === self::EXECUCAO;
    }
}
