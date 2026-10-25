<?php

namespace App\Support\Monitoramento;

use App\Models\Processo;
use App\Services\Consultas\Contracts\FonteReconheceNumero;
use App\Services\Consultas\FonteRegistry;

/** Alternativa assistida quando a integração está indisponível; não promete monitoramento. */
class PortalProcessualOficial
{
    /** Origem da ficha salva; independe de gates, preço ou disponibilidade para nova consulta. */
    public static function localizacao(Processo $processo): array
    {
        $segmento = Processo::tribunalDoNumero($processo->numero_cnj) ?? $processo->tribunal ?? '';
        $sigla = TribunalCnj::sigla($segmento);
        $fonte = app(FonteRegistry::class)->get((string) $processo->fonte_chave);
        $provider = $fonte?->provider() ?? '';
        $sistema = $processo->extras['migrado_para'] ?? null;
        $sistema ??= $fonte instanceof FonteReconheceNumero ? $fonte->sistema() : null;
        $sistema ??= match (true) {
            str_contains($provider, 'pje') => 'pje',
            in_array($provider, ['eproc', 'esaj', 'projudi'], true) => $provider,
            default => $processo->extras['sistema_origem'] ?? null,
        };
        $rotulo = match ($sistema) {
            'pje' => 'PJe', 'eproc' => 'eproc', 'esaj' => 'e-SAJ', 'projudi' => 'Projudi',
            'seeu' => 'SEEU', 'dcp' => 'DCP', 'sproc' => 'SPROC',
            default => null,
        };
        $grau = $processo->grau === 2 ? 2 : 1;
        $tribunal = strtolower($sigla);
        $portal = null;

        if ($sistema === 'pje') {
            $portal = match ($sigla) {
                'TJMG' => rtrim((string) config('consultas.providers.tjmg_pje.url'), '/').'/pje/ConsultaPublica/listView.seam',
                'TJCE' => rtrim((string) config('consultas.providers.tjce_pje.url'), '/').'/pje'.$grau.'grau/ConsultaPublica/listView.seam',
                'TRF1' => rtrim((string) config('consultas.providers.trf1_pje.url_'.($grau === 2 ? 'segundo' : 'primeiro').'_grau'), '/').'/consultapublica/ConsultaPublica/listView.seam',
                default => null,
            };
        } elseif ($sistema === 'eproc') {
            $config = config('consultas.providers.eproc.portais.'.$tribunal.'.'.($grau === 2 ? 'segundo' : 'primeiro').'-grau');
            if (is_array($config) && ! empty($config['url']) && ! empty($config['app'])) {
                $portal = rtrim($config['url'], '/').'/'.trim($config['app'], '/').'/externo_controlador.php?acao=processo_consulta_publica';
            }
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
