<?php

namespace App\Support;

/**
 * Vocabulário de frequência do monitoramento contínuo — fonte única do mapa chave → dias.
 *
 * Existe porque a mesma tabela vivia em três lugares (o `<select>` do modal, o
 * `frequenciaParaDias` do `MonitoramentoController` e o array do blade da vitrine), e desde
 * 2026-08-17 a contratação mora na etapa 3 de `/app/consultas` — um quarto. Mapa duplicado é
 * como "quinzenal" vira 15 num lugar e 14 noutro.
 *
 * `UMA_VEZ` é a opção que NÃO cria assinatura: é a consulta avulsa de sempre, e é o default da
 * tela. Ela existe aqui, e não como ausência de valor, porque a etapa 3 pergunta "com que
 * frequência" a todo mundo — quem só quer consultar precisa de uma resposta para marcar, não de
 * um campo em branco.
 */
final class FrequenciaMonitoramento
{
    /** Não cria assinatura: roda o lote e acabou. */
    public const UMA_VEZ = 'uma_vez';

    /** @var array<string, int> chave => dias entre ciclos */
    public const DIAS = [
        'diario' => 1,
        'semanal' => 7,
        'quinzenal' => 15,
        'mensal' => 30,
    ];

    /** @var array<string, string> */
    public const ROTULO = [
        self::UMA_VEZ => 'Apenas uma vez',
        'diario' => 'Diário',
        'semanal' => 'Semanal',
        'quinzenal' => 'Quinzenal',
        'mensal' => 'Mensal',
    ];

    /**
     * O mesmo vocabulário concordando com "Frequência" — é como a ficha do painel e a resposta
     * de `alterarFrequencia` nomeiam a cadência de um monitoramento já contratado.
     *
     * Existe separado do `ROTULO` porque lá a frase é "com que frequência: Diário", uma resposta
     * à pergunta da contratação, e aqui é o VALOR do campo "Frequência: Diária". Nasceu de um
     * `match` inline no `MonitoramentoController::painel` — sexto lugar a repetir a tabela.
     *
     * @var array<string, string>
     */
    public const ROTULO_CADENCIA = [
        'diario' => 'Diária',
        'semanal' => 'Semanal',
        'quinzenal' => 'Quinzenal',
        'mensal' => 'Mensal',
    ];

    /** Chaves aceitas no request, incluindo a que não assina nada. */
    public static function chaves(): array
    {
        return array_keys(self::ROTULO);
    }

    /** Rótulo da cadência de um contrato vivo ("Diária"), a partir da chave. */
    public static function rotuloCadencia(?string $frequencia): string
    {
        return self::ROTULO_CADENCIA[$frequencia] ?? 'Não informada';
    }

    /** Dias entre ciclos, ou `null` quando a escolha é não repetir. */
    public static function dias(string $frequencia): ?int
    {
        return self::DIAS[$frequencia] ?? null;
    }

    /** A escolha cria assinatura? */
    public static function repete(?string $frequencia): bool
    {
        return $frequencia !== null && isset(self::DIAS[$frequencia]);
    }

    /**
     * Quantos ciclos cabem em 30 dias — o multiplicador da projeção mensal que a revisão exibe.
     * "R$ 4,00 por ciclo" diário e mensal são a MESMA frase e custam 30× diferente.
     */
    public static function ciclosPorMes(int $dias): float
    {
        return $dias > 0 ? round(30 / $dias, 2) : 0.0;
    }
}
