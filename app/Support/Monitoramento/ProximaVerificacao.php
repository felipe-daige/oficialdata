<?php

namespace App\Support\Monitoramento;

/**
 * Quando cai a próxima varredura, dito em português — **fonte única** do vocabulário.
 *
 * Nasceu como closure `$emDias` dentro de `painel.blade.php`, onde bastava: só a ficha lia o
 * número. Desde que `alterarFrequencia` passou a repintar a linha sem recarregar a página, o
 * MESMO rótulo passa a ser escrito também pelo JSON do endpoint — e rótulo com duas casas diverge
 * (memory `feedback-fonte-unica-entre-features`). Fica em PHP dos dois lados: o JS só escreve a
 * string que recebe.
 *
 * ⚠️ **Não usa `PrazoRelativo`.** Aquele mede distância até o INÍCIO de um prazo processual, com
 * vocabulário que não pode sugerir vencimento ("começou hoje"); aqui a data é um agendamento
 * nosso, e "Atrasada" é exatamente o que precisa ser dito quando o sweep ainda não passou.
 */
final class ProximaVerificacao
{
    /**
     * @param  int|null  $dias  negativo = venceu e ainda não rodou; 0 = hoje
     */
    public static function rotulo(?int $dias): ?string
    {
        if ($dias === null) {
            return null;
        }

        // Atraso não vira "Em -3 dias" nem se transforma numa data futura: a assinatura está na
        // fila do sweep e o que o usuário precisa ler é que ela deveria ter rodado.
        if ($dias < 0) {
            return 'Atrasada';
        }

        return match (true) {
            $dias === 0 => 'Hoje',
            $dias === 1 => 'Amanhã',
            default => "Em {$dias} dias",
        };
    }
}
