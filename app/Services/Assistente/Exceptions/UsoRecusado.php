<?php

namespace App\Services\Assistente\Exceptions;

use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Um freio da PoliticaUso recusou. É HttpException de propósito: o controller devolve status e
 * motivo sem catch, e o job (que já trata HttpException) mostra o mesmo motivo no canal do turno.
 */
class UsoRecusado extends HttpException
{
    public function __construct(string $motivo, int $status = 429)
    {
        parent::__construct($status, $motivo);
    }
}
