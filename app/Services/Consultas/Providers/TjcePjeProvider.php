<?php

namespace App\Services\Consultas\Providers;

/**
 * TJCE pela consulta pública do PJe 1.x — SÓ por número, 1º e 2º grau. Medido em 2026-10-23.
 *
 * O TJCE roda e-SAJ e PJe. O PJe numera `3…` (1º e 2º grau) e recebe do e-SAJ o `0…` migrado com o
 * mesmo número ("Migrado para o PJe"); o e-SAJ não enxerga o `3…`. Caso que abriu a frente:
 * `3036376-49.2024.8.06.0001`, monitorado desde 21/09 e "não localizado" no e-SAJ, com 89 atos no PJe
 * do 1º grau e a apelação no 2º (mesmo número).
 *
 * Núcleo e regras comuns: {@see PjeLegadoPorNumeroProvider}. Contrato: docs/provedores/tjce/pje.md.
 */
class TjcePjeProvider extends PjeLegadoPorNumeroProvider
{
    public function nome(): string
    {
        return 'tjce_pje';
    }

    protected function instancias(): array
    {
        return [
            'tjce-pje/primeiro-grau' => ['grau' => 1, 'contexto' => '/pje1grau', 'ponto' => 'tjce_pje_primeiro_grau'],
            'tjce-pje/segundo-grau' => ['grau' => 2, 'contexto' => '/pje2grau', 'ponto' => 'tjce_pje_segundo_grau'],
        ];
    }

    protected function chaveConfig(): string
    {
        return 'tjce_pje';
    }

    protected function segmento(): string
    {
        return '806';
    }

    protected function sigla(): string
    {
        return 'TJCE';
    }

    protected function urlPadrao(): string
    {
        return 'https://pje-consulta.tjce.jus.br';
    }
}
