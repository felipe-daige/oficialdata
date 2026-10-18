<?php

namespace App\Services\Consultas\Onr\Mapa;

use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;

final class AcessoVisitante
{
    private const CACHE = 'onr_mapa:visitante:v1';

    public function __construct(private HttpMapa $http) {}

    public function token(?string $recusado = null, ?float $prazo = null): string
    {
        if (($atual = $this->atual()) !== null && $atual !== $recusado) {
            return $atual;
        }
        try {
            return Cache::lock(self::CACHE.':lock', 20)->block(2, function () use ($recusado, $prazo) {
                if (($atual = $this->atual()) !== null && $atual !== $recusado) {
                    return $atual;
                }
                // Mesmo GET público já medido. Não chama o endpoint de renovação não homologado.
                $html = $this->http->pagina($prazo);
                if (! preg_match('/(?:const|let|var)\s+sTokenArcGis\s*=\s*[\'"]([A-Za-z0-9._~+\/=\-]{16,4096})[\'"]/', $html, $m)) {
                    throw new FalhaMapa('credencial_visitante_ausente', 200, true);
                }
                Cache::put(self::CACHE, Crypt::encryptString($m[1]), min(3600, max(30, (int) config('onr_mapa.token_segundos', 1200))));

                return $m[1];
            });
        } catch (LockTimeoutException) {
            throw new FalhaMapa('credencial_em_atualizacao', neutra: true);
        }
    }

    private function atual(): ?string
    {
        $valor = Cache::get(self::CACHE);
        if (! is_string($valor)) {
            return null;
        }
        try {
            return Crypt::decryptString($valor);
        } catch (DecryptException) {
            return null;
        }
    }
}
