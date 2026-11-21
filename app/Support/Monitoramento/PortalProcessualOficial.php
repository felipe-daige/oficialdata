<?php

namespace App\Support\Monitoramento;

use App\Models\Processo;

/** Alternativa assistida quando a integração está indisponível; não promete monitoramento. */
class PortalProcessualOficial
{
    /** Origem da ficha salva; independe de gates, preço ou disponibilidade para nova consulta. */
    public static function localizacao(Processo $processo): array
    {
        $segmento = Processo::tribunalDoNumero($processo->numero_cnj) ?? $processo->tribunal ?? '';
        $sigla = TribunalCnj::sigla($segmento);
        // Mesma regra da ficha e do modal de cobertura: sistema do tribunal, nunca o fornecedor.
        $sistema = SistemaProcessual::doProcesso($processo);
        $rotulo = SistemaProcessual::rotulo($sistema);
        $grau = $processo->grau === 2 ? 2 : 1;
        $tribunal = strtolower($sigla);
        $portal = null;

        if ($sistema === 'pje') {
            $portal = match ($sigla) {
                'TJMG' => rtrim((string) config('consultas.providers.tjmg_pje.url'), '/').'/pje/ConsultaPublica/listView.seam',
                'TJCE' => rtrim((string) config('consultas.providers.tjce_pje.url'), '/').'/pje'.$grau.'grau/ConsultaPublica/listView.seam',
                'TJAP', 'TJMA', 'TJRO', 'TJPE' => (function () use ($sigla, $grau) {
                    $g = config('consultas.providers.pje_legado.portais.'.strtolower($sigla).'.graus.'.($grau === 2 ? 'segundo' : 'primeiro').'-grau');

                    return is_array($g) ? rtrim((string) $g['url'], '/').$g['contexto'].'/ConsultaPublica/listView.seam' : null;
                })(),
                'TRF1' => rtrim((string) config('consultas.providers.trf1_pje.url_'.($grau === 2 ? 'segundo' : 'primeiro').'_grau'), '/').'/consultapublica/ConsultaPublica/listView.seam',
                default => null,
            };
        } elseif ($sistema === 'eproc') {
            $config = config('consultas.providers.eproc.portais.'.$tribunal.'.'.($grau === 2 ? 'segundo' : 'primeiro').'-grau');
            if (is_array($config) && ! empty($config['url']) && ! empty($config['app'])) {
                $portal = rtrim($config['url'], '/').'/'.trim($config['app'], '/').'/externo_controlador.php?acao=processo_consulta_publica';
            }
        } elseif ($sistema === 'projudi' && $sigla === 'TJRR') {
            $portal = 'https://consultaprojudi.tjrr.jus.br/';
        } elseif ($sistema === 'unificada' && $sigla === 'TJPA') {
            $portal = 'https://consulta-processual-unificada-prd.tjpa.jus.br/';
        } elseif ($sistema === 'esaj') {
            $config = config('consultas.providers.esaj.portais.'.$tribunal);
            $base = is_array($config) ? ($config['url'] ?? null) : $config;
            if ($base) {
                $portal = rtrim($base, '/').'/'.($grau === 2 ? 'cposg' : 'cpopg').'/open.do';
            }
        }

        return [
            'sigla' => $sigla,
            'descricao' => TribunalCnj::descricao($segmento),
            'sistema' => $rotulo,
            'sistema_codigo' => $sistema,
            'portal' => $portal ?? self::url($processo->numero_cnj, $grau),
        ];
    }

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
