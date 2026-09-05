<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/**
 * Monta um calendário iCalendar (RFC 5545) a partir de compromissos do produto.
 *
 * Escrito à mão, sem dependência: o formato é meia dúzia de linhas e o que importa aqui não é
 * cobertura do RFC, é o dobramento de linha e o escape — que são exatamente onde as
 * implementações caseiras quebram e o Google descarta o feed inteiro em silêncio.
 *
 * Spec: docs/verticais/advocacia/feats/agenda-de-prazos.md
 */
final class IcsFeed
{
    /** CRLF é obrigatório pelo RFC 5545 §3.1 — LF sozinho faz parser estrito recusar o arquivo. */
    private const EOL = "\r\n";

    /**
     * @param  array<int, array{uid:string,data:Carbon,titulo:string,detalhe?:?string,url?:?string}>  $eventos
     */
    public static function montar(array $eventos, string $nomeCalendario, string $dominio, ?string $rodape = null): string
    {
        $linhas = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//OficialData//Agenda de Prazos//PT-BR',
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
            'X-WR-CALNAME:'.self::escapar($nomeCalendario),
            // Intervalo de atualização sugerido ao cliente. Sem ele, alguns buscam de hora em hora
            // um feed que muda no máximo uma vez por dia.
            'X-PUBLISHED-TTL:PT12H',
            'REFRESH-INTERVAL;VALUE=DURATION:PT12H',
        ];

        foreach ($eventos as $evento) {
            $linhas = array_merge($linhas, self::evento($evento, $dominio, $rodape));
        }

        $linhas[] = 'END:VCALENDAR';

        return implode(self::EOL, array_map(self::dobrar(...), $linhas)).self::EOL;
    }

    /**
     * @param  array{uid:string,data:Carbon,titulo:string,detalhe?:?string,url?:?string}  $evento
     * @return list<string>
     */
    private static function evento(array $evento, string $dominio, ?string $rodape): array
    {
        $descricao = trim(implode("\n\n", array_filter([$evento['detalhe'] ?? null, $rodape])));

        return array_values(array_filter([
            'BEGIN:VEVENT',
            // UID estável: é o que impede o calendário de duplicar o evento a cada sincronização.
            'UID:'.$evento['uid'].'@'.$dominio,
            'DTSTAMP:'.now()->utc()->format('Ymd\THis\Z'),
            // Evento de DIA INTEIRO: a fonte dá a data, nunca a hora. Inventar 09:00 seria fingir
            // precisão que o tribunal não publicou — e num compromisso de prazo isso é grave.
            // DTEND é exclusivo no RFC, por isso o dia seguinte.
            'DTSTART;VALUE=DATE:'.$evento['data']->format('Ymd'),
            'DTEND;VALUE=DATE:'.$evento['data']->copy()->addDay()->format('Ymd'),
            'SUMMARY:'.self::escapar($evento['titulo']),
            $descricao !== '' ? 'DESCRIPTION:'.self::escapar($descricao) : null,
            ! empty($evento['url']) ? 'URL:'.$evento['url'] : null,
            'TRANSP:TRANSPARENT',
            'END:VEVENT',
        ]));
    }

    /**
     * Escape do RFC 5545 §3.3.11: barra invertida, ponto-e-vírgula, vírgula e quebra de linha.
     *
     * A vírgula é a que morde: `SUMMARY` sem escapar vírgula vira lista de valores e o resto do
     * título some — no nosso caso, o número do processo.
     */
    private static function escapar(string $texto): string
    {
        $texto = str_replace("\r\n", "\n", $texto);

        return str_replace(
            ['\\', ';', ',', "\n"],
            ['\\\\', '\;', '\,', '\n'],
            $texto,
        );
    }

    /**
     * Dobra linha em 75 octetos (RFC 5545 §3.1), continuando com um espaço.
     *
     * Conta BYTES, não caracteres, e nunca parte no meio de um caractere multibyte — cortar um
     * acento ao meio produz UTF-8 inválido e o cliente descarta o calendário inteiro.
     */
    private static function dobrar(string $linha): string
    {
        if (strlen($linha) <= 75) {
            return $linha;
        }

        $partes = [];
        $atual = '';
        // Limite menor nas continuações: elas já gastam 1 octeto com o espaço de continuação.
        $limite = 75;

        foreach (mb_str_split($linha) as $char) {
            if (strlen($atual) + strlen($char) > $limite) {
                $partes[] = $atual;
                $atual = $char;
                $limite = 74;

                continue;
            }

            $atual .= $char;
        }

        if ($atual !== '') {
            $partes[] = $atual;
        }

        return implode(self::EOL.' ', $partes);
    }
}
