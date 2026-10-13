<?php

namespace App\Services\Consultas\Tjgo;

use App\Support\Egresso\Egresso;
use Illuminate\Support\Facades\Http;

final class ProadPublicoTjgoTransporte
{
    public function __construct(private readonly ProadPublicoTjgoParser $parser = new ProadPublicoTjgoParser) {}

    public function consultar(string $numero): array
    {
        if (! preg_match('/^\d{15}$/', $numero)) {
            throw new \InvalidArgumentException('Informe os 15 dígitos do número administrativo PROAD.');
        }
        $vazio = ['status' => 'inconclusivo', 'numero_proad' => $numero, 'andamentos' => [], 'originais_obtidos' => false, 'custo_provedor' => 0.0];
        $saida = Egresso::para('tjgo_proad_publico');
        if ($saida->recusa() || $saida->url() !== null) {
            return $vazio;
        }
        $url = 'https://proad-v2.tjgo.jus.br/proad/publico/detalhesProcessoCodigoNumero';
        $params = ['numeroProcesso' => $numero, 'codigoAcesso' => ''];
        try {
            $r = $saida->aplicar(Http::withOptions(['allow_redirects' => false]))->timeout(30)->get($url, $params);
            $prova = ['url' => $url, 'metodo' => 'GET', 'params' => $params, 'http' => $r->status(),
                'bytes' => strlen($r->body()), 'sha256' => hash('sha256', $r->body())];
            if (! $r->successful()) {
                return $vazio + ['evidencia' => $prova];
            }
            $html = mb_check_encoding($r->body(), 'UTF-8') ? $r->body()
                : mb_convert_encoding($r->body(), 'UTF-8', 'ISO-8859-1');

            return $this->parser->parse($html, $numero) + ['custo_provedor' => 0.0, 'evidencia' => $prova + ['html' => $html]];
        } catch (\Throwable) {
            return $vazio;
        }
    }
}
