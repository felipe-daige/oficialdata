<?php

namespace App\Services\Consultas\Geo;

/** Prazo e chamadas compartilhados por todas as páginas e amostras do mesmo mapa. */
final class OrcamentoGeo
{
    private readonly float $inicio;

    private int $chamadas = 0;

    public function __construct(private readonly int $maxChamadas, private readonly float $maxSegundos)
    {
        $this->inicio = hrtime(true) / 1e9;
    }

    public function segundos(): float
    {
        return hrtime(true) / 1e9 - $this->inicio;
    }

    public function verificarPrazo(): void
    {
        if ($this->segundos() >= $this->maxSegundos) {
            throw new LimiteGeoAtingido('limite de tempo atingido');
        }
    }

    public function iniciarChamada(): float
    {
        $this->verificarPrazo();
        if ($this->chamadas >= $this->maxChamadas) {
            throw new LimiteGeoAtingido('limite de chamadas atingido');
        }
        $this->chamadas++;

        return max(0.001, $this->maxSegundos - $this->segundos());
    }

    public function medicao(): array
    {
        return ['chamadas' => $this->chamadas, 'segundos' => round($this->segundos(), 3)];
    }
}
