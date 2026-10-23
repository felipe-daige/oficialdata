<?php

namespace App\Services\Consultas\Providers;

/**
 * TJMG pela consulta pública do PJe 1.x — SÓ por número, SÓ 1º grau. Medido em 2026-10-23.
 *
 * O TJMG está migrando o PJe para o eproc com o MESMO número (`5…`), comarca a comarca. Enquanto o
 * processo não migra, ele só existe aqui: o eproc responde `retry` por número e o monitoramento
 * mostrava "o tribunal não respondeu" para sempre (três processos da conta do Brasil Salomão, desde
 * 21/09). Quem decide entre os dois é o `TribunalRouter`, pelo número e por `extras.migrado_para`.
 *
 * Núcleo e regras comuns: {@see PjeLegadoPorNumeroProvider}. Contrato: docs/provedores/tjmg/pje.md.
 */
class TjmgPjeProvider extends PjeLegadoPorNumeroProvider
{
    public function nome(): string
    {
        return 'tjmg_pje';
    }

    protected function instancias(): array
    {
        return ['tjmg-pje/primeiro-grau' => ['grau' => 1, 'contexto' => '/pje', 'ponto' => 'tjmg_pje_processos']];
    }

    protected function chaveConfig(): string
    {
        return 'tjmg_pje';
    }

    protected function segmento(): string
    {
        return '813';
    }

    protected function sigla(): string
    {
        return 'TJMG';
    }

    protected function urlPadrao(): string
    {
        return 'https://pje-consulta-publica.tjmg.jus.br';
    }
}
