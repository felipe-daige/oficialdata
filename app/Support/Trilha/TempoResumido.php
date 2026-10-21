<?php

namespace App\Support\Trilha;

use App\Support\Duracao;
use App\Support\HoraBr;
use Carbon\CarbonImmutable;

/**
 * O tempo de uma fonte (e de um pedido) na trilha admin como UM número — redesenho de 21/10/2026,
 * docs/produtos/admin/trilha-redesenho.md.
 *
 * Antes a linha do pedido empilhava, para cada fonte assíncrona, "Início / Pedido / Resultado: não
 * medido / Repasse: não medido" com os horários. Agora: `texto` (do início ao último horário
 * conhecido), `legenda` (as etapas numa linha, até a primeira que não tem medida) e `completa`
 * (a sequência inteira, para o `title`).
 *
 * Consome os itens de `TrilhaConsultasService::temposAssincronos()`: `inicio` e `etapas` com
 * `rotulo` (Pedido/Resultado/Repasse), `fim`, `ms` e `em_andamento`.
 */
final class TempoResumido
{
    /** Nome da etapa na legenda e a forma de dizer que ela não tem medida. */
    private const NOMES = [
        'Pedido' => ['pedido', 'não medido'],
        'Resultado' => ['resultado', 'não medido'],
        'Repasse' => ['entrega', 'não medida'],
    ];

    /** O marco que fecha cada etapa, na sequência completa. */
    private const MARCOS = ['Pedido' => 'pedido', 'Resultado' => 'resultado', 'Repasse' => 'entregue'];

    /**
     * `correndo_ms` só existe com uma etapa em andamento: é o decorrido que o contador ao vivo da
     * tela (`data-trilha-decorrido-ms`) faz andar a partir daqui.
     *
     * @return object{texto: string, legenda: ?string, completa: ?string, ms: ?int, correndo_ms: ?int}
     */
    public static function daFonte(?int $tempoMs, ?object $assincrono): object
    {
        if ($assincrono === null) {
            return (object) ['texto' => Duracao::humana($tempoMs), 'legenda' => null, 'completa' => null, 'ms' => $tempoMs, 'correndo_ms' => null];
        }

        $etapas = collect($assincrono->etapas);
        $inicio = $assincrono->inicio;

        $partes = [];
        foreach ($etapas as $etapa) {
            [$nome, $semMedida] = self::NOMES[$etapa->rotulo] ?? [mb_strtolower($etapa->rotulo), 'não medido'];
            if ($etapa->em_andamento) {
                $partes[] = $nome.' em andamento';
                break;
            }
            if ($etapa->ms === null) {
                $partes[] = $nome.' '.$semMedida;
                break;
            }
            $partes[] = $nome.' '.($etapa->ms === 0 ? '< 1 s' : Duracao::humana($etapa->ms));
        }

        $correndo = $etapas->contains(fn ($e) => $e->em_andamento);
        $ultimo = $correndo ? CarbonImmutable::now('UTC') : $etapas->pluck('fim')->filter()->max();
        $ms = $inicio !== null && $ultimo !== null ? (int) $inicio->diffInMilliseconds($ultimo) : null;

        $completa = 'Início '.($inicio !== null ? HoraBr::de($inicio, 'd/m H:i:s') : 'não registrado');
        foreach ($etapas as $etapa) {
            $completa .= ' → '.(self::MARCOS[$etapa->rotulo] ?? mb_strtolower($etapa->rotulo)).' '
                .($etapa->fim !== null ? HoraBr::de($etapa->fim, 'H:i:s') : ($etapa->em_andamento ? 'em andamento' : 'não medido'));
        }

        return (object) [
            'texto' => $ms === null ? '—' : ($correndo ? 'em andamento · ' : '').Duracao::humana($ms),
            'legenda' => $partes === [] ? null : implode(' · ', $partes),
            'completa' => $completa,
            'ms' => $ms,
            'correndo_ms' => $correndo ? $ms : null,
        ];
    }

    /**
     * O tempo do pedido: a fonte assíncrona mais demorada, quando há (a espera da origem é o que
     * pesa); senão a duração do lote, do início ao fechamento.
     *
     * @param  iterable<object>  $assincronos
     * @return object{texto: string, legenda: ?string, correndo_ms: ?int}
     */
    public static function doPedido(?int $duracaoMs, iterable $assincronos): object
    {
        $maisLonga = collect($assincronos)->map(fn (object $a) => self::daFonte(null, $a))
            ->filter(fn (object $t) => $t->ms !== null)->sortByDesc('ms')->first();

        if ($maisLonga === null) {
            return (object) ['texto' => Duracao::humana($duracaoMs), 'legenda' => null, 'correndo_ms' => null];
        }

        return (object) ['texto' => $maisLonga->texto, 'legenda' => 'inclui a espera da origem', 'correndo_ms' => $maisLonga->correndo_ms];
    }
}
