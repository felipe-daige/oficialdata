<?php

namespace App\Services\Consultas\Tjmt;

use Illuminate\Support\Str;

/** Estado de uma leitura do TJMT. Vínculos e checkpoint são gravados juntos pelo chamador. */
class ColetaPaginada
{
    public const PAGINAS_POR_LOTE = 4;

    public static function iniciar(string $alvo): array
    {
        return ['id' => (string) Str::uuid(), 'alvo' => hash('sha256', $alvo), 'iniciada_em' => now()->toIso8601String(),
            'proxima_pagina' => 1, 'paginas_lidas' => 0, 'concluida' => false, 'limitada' => false,
            'instavel' => false, 'restritos' => 0, 'nao_confirmados' => 0, 'vistos' => []];
    }

    public static function corresponde(array $estado, string $alvo): bool
    {
        return ($estado['alvo'] ?? '') === hash('sha256', $alvo);
    }

    public static function avancar(array $estado, array $dados, int $teto): array
    {
        $pagina = $estado['proxima_pagina'];
        $itens = $dados['processos'] ?? null;
        if (! is_array($itens) || ! array_is_list($itens) || ($dados['pagina_atual'] ?? null) !== $pagina
            || ! is_int($dados['paginas'] ?? null) || $dados['paginas'] < 1
            || ! is_int($dados['total_encontrado'] ?? null) || $dados['total_encontrado'] < 0) {
            throw new \RuntimeException('O TJMT não confirmou a página e os totais da coleta; retomada preservada.');
        }
        $chaves = [];
        foreach ($itens as $item) {
            $numero = is_array($item) ? preg_replace('/\D/', '', (string) ($item['processo'] ?? '')) : '';
            if (strlen($numero) !== 20 || substr($numero, 13, 3) !== '811') {
                throw new \RuntimeException('O TJMT devolveu número incompatível com a coleta.');
            }
            $chaves[] = $numero.'/'.($item['codigo_processo'] ?? $item['grau'] ?? '');
        }
        if ($chaves === [] && $dados['total_encontrado'] > 0 && $pagina <= $dados['paginas']
            && (int) ($dados['resultados_restritos'] ?? 0) === 0
            && (int) ($dados['oab_descartados_outra_uf'] ?? 0) === 0) {
            throw new \RuntimeException('O TJMT declarou resultados sem entregar os itens desta página.');
        }
        $estado['instavel'] = $estado['instavel'] || (isset($estado['total']) && $estado['total'] !== $dados['total_encontrado'])
            || ($pagina > 1 && array_intersect($chaves, $estado['vistos']) !== []);
        $estado['vistos'] = array_values(array_unique([...$estado['vistos'], ...$chaves]));
        $estado['total'] = $dados['total_encontrado'];
        $estado['paginas'] = $dados['paginas'];
        $estado['restritos'] += (int) ($dados['resultados_restritos'] ?? 0);
        $estado['nao_confirmados'] += (int) ($dados['oab_nao_confirmadas'] ?? 0);
        $estado['limitada'] = $estado['limitada'] || $dados['paginas'] > $teto;
        $estado['paginas_lidas']++;
        $estado['proxima_pagina'] = $pagina + 1;
        $estado['concluida'] = $pagina >= min($dados['paginas'], $teto);
        if ($estado['concluida'] && ! $estado['limitada']
            && count($estado['vistos']) + $estado['restritos'] < $estado['total']) {
            $estado['instavel'] = true;
        }
        if ($estado['concluida']) {
            $estado['finalizada_em'] = now()->toIso8601String();
        }

        return $estado;
    }
}
