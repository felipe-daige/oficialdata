<?php

namespace App\Services\Consultas\Saude;

use App\Services\Consultas\Saude\Contracts\PendenciaHandler;

/**
 * Handlers de pendência por tipo. Feature nova pluga registrando o seu no AppServiceProvider —
 * o motor de reteste não conhece nenhuma feature em particular.
 */
class PendenciaHandlerRegistry
{
    /** @var array<string, PendenciaHandler> */
    private array $handlers = [];

    /** @param PendenciaHandler[] $handlers */
    public function __construct(array $handlers = [])
    {
        foreach ($handlers as $handler) {
            $this->handlers[$handler->tipo()] = $handler;
        }
    }

    public function get(string $tipo): ?PendenciaHandler
    {
        return $this->handlers[$tipo] ?? null;
    }

    /** @return array<string, PendenciaHandler> */
    public function todos(): array
    {
        return $this->handlers;
    }
}
