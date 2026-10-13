<?php

namespace App\Services\Consultas\Tjgo;

use App\Support\Egresso\Egresso;
use Illuminate\Support\Facades\Http;

/** Coleta técnica de publicações por CNJ, exclusivamente pelo GET gratuito medido. */
final class PublicacoesTjgoTransporte
{
    public function __construct(private readonly PublicacoesTjgoParser $parser = new PublicacoesTjgoParser) {}

    public function consultar(string $numero, int $pagina = 1): array
    {
        $digitos = preg_replace('/\D/', '', $numero);
        if (! preg_match('/^[\d.\s-]+$/', $numero) || strlen($digitos) !== 20 || substr($digitos, 13, 3) !== '809' || $pagina < 1) {
            throw new \InvalidArgumentException('Informe CNJ completo do TJGO e página positiva.');
        }
        $numero = preg_replace('/^(\d{7})(\d{2})(\d{4})(\d)(\d{2})(\d{4})$/', '$1-$2.$3.$4.$5.$6', $digitos);
        $vazio = ['status' => 'inconclusivo', 'publicacoes' => [], 'pagina_atual' => $pagina,
            'paginas' => null, 'custo_provedor' => 0.0];
        $saida = Egresso::para('tjgo_publicacoes_cnj');
        if ($saida->recusa() || $saida->url() !== null) {
            return $vazio;
        }
        $url = rtrim((string) config('consultas.providers.projudi_tjgo.url'), '/').'/ConsultaPublicacao';
        $params = ['PaginaAtual' => '2', 'PosicaoPaginaAtual' => (string) ($pagina - 1),
            'tipoConsulta' => 'campo', 'ProcessoNumero' => $numero, 'Localizar' => 'Consultar'];
        try {
            $r = $saida->aplicar(Http::withOptions(['allow_redirects' => false]))
                ->timeout((int) config('consultas.providers.projudi_tjgo.timeout', 60))
                ->withHeaders(['User-Agent' => (string) config('consultas.providers.projudi_tjgo.user_agent')])
                ->get($url, $params);
            $evidencia = ['url' => $url, 'metodo' => 'GET', 'params' => $params, 'http' => $r->status(),
                'bytes' => strlen($r->body()), 'sha256' => hash('sha256', $r->body())];
            if (! $r->successful()) {
                return $vazio + ['evidencia' => $evidencia];
            }
            $html = mb_check_encoding($r->body(), 'UTF-8')
                ? $r->body() : mb_convert_encoding($r->body(), 'UTF-8', 'ISO-8859-1');

            return $this->parser->parse($html, $numero, $pagina)
                + ['custo_provedor' => 0.0, 'evidencia' => $evidencia + ['html' => $html]];
        } catch (\Throwable) {
            return $vazio;
        }
    }
}
