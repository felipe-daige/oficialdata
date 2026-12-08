<?php

namespace App\Services\Nfse;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use RuntimeException;

/** Emissão ou cancelamento de NFS-e recusado, com a frase que o admin lê na tela. */
class EmissaoRecusada extends RuntimeException
{
    /** Junta as `errors[].description` do Asaas: é o que diz o que corrigir. */
    public static function doAsaas(RequestException|ConnectionException $e): self
    {
        if ($e instanceof ConnectionException) {
            return new self('O Asaas não respondeu. Nada foi emitido; tente de novo em instantes.', 0, $e);
        }

        $motivos = collect((array) $e->response->json('errors'))
            ->pluck('description')
            ->filter()
            ->implode(' ');

        return new self($motivos !== ''
            ? 'O Asaas recusou: '.$motivos
            : 'O Asaas recusou a nota (HTTP '.$e->response->status().').', 0, $e);
    }
}
