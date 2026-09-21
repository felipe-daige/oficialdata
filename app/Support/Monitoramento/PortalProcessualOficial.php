<?php

namespace App\Support\Monitoramento;

use App\Models\Processo;

/** Alternativa assistida quando a integração está indisponível; não promete monitoramento. */
class PortalProcessualOficial
{
    public static function url(string $numero, int $grau = 1): ?string
    {
        $grau = $grau === 2 ? 2 : 1;

        return match (Processo::tribunalDoNumero($numero)) {
            '8.16' => 'https://consulta.tjpr.jus.br/projudi_consulta/',
            '8.21' => "https://eproc{$grau}g.tjrs.jus.br/eproc/externo_controlador.php?acao=processo_consulta_publica",
            '8.24' => "https://eprocwebcon.tjsc.jus.br/consulta{$grau}g/externo_controlador.php?acao=processo_consulta_publica",
            default => null,
        };
    }
}
