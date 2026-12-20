<?php

namespace App\Services\Arquivos;

use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class AgrupadorConsultas
{
    public function __construct(private ArquivoUsuarioService $arquivos) {}

    /** A lista já vem em ordem de modificação, com os relatórios montados. */
    public function agrupar(Collection $itens): Collection
    {
        $grupos = [];
        foreach ($itens as $indice => $item) {
            $lote = $item['origem_lote_id'] ?? null;
            if ($item['origem'] !== 'comprovante' || ! $lote) {
                $grupos["avulso-$indice"] = $item;

                continue;
            }

            $ref = "Consulta #$lote";
            $item['servico'] = Str::after($item['origem_ref'] ?? '', $ref.' · ') ?: $item['nome'];
            if (! empty($item['tipo_comprovante'])) {
                $item['servico'] = Str::beforeLast($item['servico'], ' (');
            }
            $grupos[$lote] ??= [
                'origem' => 'comprovante',
                'origem_ref' => $ref,
                'origem_lote_id' => $lote,
                'modificado_em' => $item['modificado_em'],
                'tamanho_bytes' => 0,
                'comprovantes' => [],
            ];
            $grupos[$lote]['comprovantes'][] = $item;
            $grupos[$lote]['tamanho_bytes'] += $item['tamanho_bytes'];
        }

        return collect($grupos)->values()->map(function (array $grupo) {
            if (isset($grupo['comprovantes'])) {
                $grupo['tamanho_formatado'] = $this->arquivos->formatarBytes($grupo['tamanho_bytes']);
                $grupo['servicos'] = array_values(array_unique(array_column($grupo['comprovantes'], 'servico')));
                $grupo['nome'] = count($grupo['comprovantes']) === 1
                    ? $grupo['servicos'][0]
                    : $grupo['origem_ref'];
            }

            return $grupo;
        });
    }
}
