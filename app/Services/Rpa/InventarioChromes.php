<?php

namespace App\Services\Rpa;

use Illuminate\Support\Facades\Storage;

/**
 * Lê o inventário dos Chromes do `rpa-1` e o batimento do religador, gravados pelo timer do host
 * (`scripts/rpa/rpa-religador.sh` → `docker/rpa/ferramentas/inventario-chromes.mjs`).
 *
 * Inventário velho não quer dizer Chrome morto: quer dizer que o timer do host parou. A tela diz
 * "inventário atrasado" nesse caso, nunca "sem Chrome".
 */
class InventarioChromes
{
    public const ARQUIVO = 'rpa/inventario/chromes.json';

    public const RELIGADOR = 'rpa/religador/status.json';

    /** O timer roda a cada 2 min; 5 sem inventário novo = timer parado. */
    public const ATRASO_MINUTOS = 5;

    /** @return array{gerado_em: ?string, atrasado: bool, chromes: list<array>, vnc: list<array>, xvfb: list<array>} */
    public function ler(): array
    {
        $dados = $this->json(self::ARQUIVO);
        $gerado = is_string($dados['gerado_em'] ?? null) ? $dados['gerado_em'] : null;

        return [
            'gerado_em' => $gerado,
            'atrasado' => $gerado === null || now()->timestamp - (strtotime($gerado) ?: 0) > self::ATRASO_MINUTOS * 60,
            'chromes' => array_values((array) ($dados['chromes'] ?? [])),
            'vnc' => array_values((array) ($dados['vnc'] ?? [])),
            'xvfb' => array_values((array) ($dados['xvfb'] ?? [])),
        ];
    }

    /** @return array{ts: ?string, atendentes: array<string, array>}|null */
    public function religador(): ?array
    {
        $dados = $this->json(self::RELIGADOR);

        return $dados === [] ? null : ['ts' => $dados['ts'] ?? null, 'atendentes' => (array) ($dados['atendentes'] ?? [])];
    }

    private function json(string $arquivo): array
    {
        try {
            $disco = Storage::disk('local');
            $dados = $disco->exists($arquivo) ? json_decode($disco->get($arquivo), true) : null;

            return is_array($dados) ? $dados : [];
        } catch (\Throwable) {
            return [];
        }
    }
}
