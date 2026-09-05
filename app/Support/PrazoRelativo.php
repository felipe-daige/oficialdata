<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/**
 * A distância até um prazo, dita em português — **fonte única** do vocabulário.
 *
 * Três superfícies mostram o MESMO prazo: o bloco "Prazos em aberto" do painel, a linha do acervo
 * (`_linha-processo`, que também aparece dentro do painel) e a agenda. Antes cada uma inventava a
 * própria gramática: o painel dizia "Prazo em curso" e a linha logo abaixo dizia
 * "PRAZO DESDE 03/08/2026" — o mesmo fato, na mesma tela, em duas línguas. Duas cópias de regra
 * divergem sempre (memory feedback-fonte-unica-entre-features); aqui divergiram na primeira tela
 * que as pôs lado a lado.
 *
 * **Por que a distância e não a data:** a data sozinha é constante decorativa — "PRAZO DESDE" se
 * repetia idêntico em toda linha e o vermelho repetido treina o olho a ignorar o alarme. Num prazo
 * comum de 5 a 15 dias, "há 2 dias" e "há 9 dias" pedem coisas opostas do advogado. A data continua
 * ao lado, porque é o que ele confere e conta.
 *
 * ⚠️ **Não é vencimento.** `prazo_inicio_em` é quando o prazo COMEÇA a correr; contar o fim exige
 * regra por tipo de ato e por rito. O vocabulário aqui mede distância até o INÍCIO, e nenhuma
 * palavra dele pode sugerir vencimento — seria erro material com consequência real.
 */
class PrazoRelativo
{
    /** Corre contra você agora. Mesmo vermelho da trava e do badge crítico. */
    public const COR_EM_CURSO = '#b91c1c';

    /** Ainda vai começar: preparação, não emergência. Âmbar de atenção do design system. */
    public const COR_A_COMECAR = '#b45309';

    /**
     * @return array{em_curso: bool, dias: int, rotulo: string, cor: string}
     */
    public static function de(Carbon $data, ?Carbon $hoje = null): array
    {
        $hoje = ($hoje ?? Carbon::now())->copy()->startOfDay();
        $dia = $data->copy()->startOfDay();

        // Comparação por dia inteiro, e `abs` explícito: `diffInDays` do Carbon 3 devolve **float
        // com sinal**, e um prazo iniciado às 23h de ontem viraria "há 0 dias" num cast ingênuo.
        $emCurso = $dia->lessThanOrEqualTo($hoje);
        $dias = (int) abs($dia->diffInDays($hoje));

        return [
            'em_curso' => $emCurso,
            'dias' => $dias,
            'rotulo' => match (true) {
                $emCurso && $dias === 0 => 'começou hoje',
                $emCurso && $dias === 1 => 'há 1 dia',
                $emCurso => 'há '.$dias.' dias',
                $dias === 1 => 'amanhã',
                default => 'em '.$dias.' dias',
            },
            'cor' => $emCurso ? self::COR_EM_CURSO : self::COR_A_COMECAR,
        ];
    }
}
