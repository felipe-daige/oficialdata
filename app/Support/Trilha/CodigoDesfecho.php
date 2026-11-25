<?php

namespace App\Support\Trilha;

/**
 * O código que a trilha admin mostra para uma chamada.
 *
 * 🔴 O `200` de uma chamada que FALHOU é o HTTP do transporte, não o resultado. Os robôs próprios
 * (eproc, PJe, Projudi, e-SAJ) gravam 200 também quando a página veio e a pesquisa não fechou: em
 * 23/11/2026 eram 1.374 chamadas `retry` com 200. No lote 1170 a trilha escreveu
 * "200 → 200 → 200 → 200 → 200 → 200" ao lado de R$ 8,96 de captcha, e não dava para saber se o
 * TJBA tinha respondido ou falhado.
 *
 * Aqui o 2xx de desfecho com falha vira `falha` (o HTTP segue à vista, como apoio). Nenhum número é
 * inventado: código de erro que a origem de fato devolveu (503, 607, 615) aparece como veio.
 */
final class CodigoDesfecho
{
    /** Desfechos em que a chamada não entregou resposta nenhuma. */
    public const FALHAS = ['retry', 'fatal'];

    public const FALHA = 'falha';

    public const RECUSA = 'recusa';

    public static function de(?int $codigo, ?string $status): string
    {
        $dois = $codigo !== null && $codigo >= 200 && $codigo < 300;

        return match (true) {
            $dois && in_array($status, self::FALHAS, true) => self::FALHA,
            $dois && $status === 'erro_participante' => self::RECUSA,
            // 0 = nem houve resposta HTTP (timeout, recusa nossa antes da chamada).
            $codigo === 0 && in_array($status, self::FALHAS, true) => 'sem resposta',
            $codigo === null => '-',
            default => (string) $codigo,
        };
    }

    /** O rótulo esconde o HTTP gravado? Então a tela o mostra embaixo, como apoio. */
    public static function escondeHttp(?int $codigo, ?string $status): bool
    {
        return $codigo !== null && $codigo > 0 && self::de($codigo, $status) !== (string) $codigo;
    }

    /**
     * Uma chamada por item, na ordem do relógio, com as repetidas em sequência somadas
     * (`falha ×6`, `607 → 200`).
     *
     * @param  list<array{code: ?int, status: ?string}>  $chamadas
     * @return list<string>
     */
    public static function sequencia(array $chamadas): array
    {
        $grupos = [];
        foreach ($chamadas as $chamada) {
            $rotulo = self::de($chamada['code'], $chamada['status']);
            $ultimo = array_key_last($grupos);
            if ($ultimo !== null && $grupos[$ultimo][0] === $rotulo) {
                $grupos[$ultimo][1]++;
            } else {
                $grupos[] = [$rotulo, 1];
            }
        }

        return array_map(fn (array $g) => $g[1] > 1 ? $g[0].' ×'.$g[1] : $g[0], $grupos);
    }
}
