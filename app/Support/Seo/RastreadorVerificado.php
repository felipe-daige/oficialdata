<?php

namespace App\Support\Seo;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Distingue robô de buscador VERDADEIRO de quem só escreve "Googlebot" no User-Agent.
 *
 * O UA é texto livre — confiar nele deixaria qualquer um furar o limite por IP da consulta
 * pública só trocando um cabeçalho. A verificação é a que o Google e a Microsoft documentam:
 * DNS reverso do IP cai num domínio deles E o DNS direto desse nome volta ao mesmo IP. Resultado
 * guardado por IP por um dia, porque cada verificação são duas consultas de DNS.
 */
class RastreadorVerificado
{
    /** Domínios oficiais dos robôs que queremos deixar rastrear sem o limite por IP. */
    private const DOMINIOS = ['.googlebot.com', '.google.com', '.googleusercontent.com', '.search.msn.com'];

    private const UA_BUSCADOR = '/Googlebot|Google-InspectionTool|GoogleOther|Storebot-Google|bingbot/i';

    private const UA_ROBO = '/bot|crawl|spider|slurp|facebookexternalhit|preview/i';

    /** Qualquer coisa que se declare robô — verificado ou não. Só serve para escolher orçamento. */
    public function pareceRobo(Request $request): bool
    {
        return (bool) preg_match(self::UA_ROBO, (string) $request->userAgent());
    }

    public function verificado(Request $request): bool
    {
        $ip = (string) $request->ip();

        if ($ip === '' || ! preg_match(self::UA_BUSCADOR, (string) $request->userAgent())) {
            return false;
        }

        return Cache::remember('seo:rastreador-verificado:'.$ip, now()->addDay(), function () use ($ip) {
            $nome = strtolower(rtrim($this->reverso($ip), '.'));

            if ($nome === '' || $nome === $ip) {
                return false;
            }

            $doBuscador = array_filter(self::DOMINIOS, fn ($dominio) => str_ends_with($nome, $dominio));

            return $doBuscador !== [] && in_array($ip, $this->direto($nome), true);
        });
    }

    protected function reverso(string $ip): string
    {
        return (string) @gethostbyaddr($ip);
    }

    /** @return list<string> */
    protected function direto(string $nome): array
    {
        $ips = @gethostbynamel($nome) ?: [];

        foreach (@dns_get_record($nome, DNS_AAAA) ?: [] as $registro) {
            if (isset($registro['ipv6'])) {
                $ips[] = $registro['ipv6'];
            }
        }

        return $ips;
    }
}
