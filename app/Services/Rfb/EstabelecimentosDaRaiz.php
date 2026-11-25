<?php

namespace App\Services\Rfb;

use Illuminate\Support\Facades\DB;

/**
 * Estabelecimentos (matriz e filiais) de uma raiz de CNPJ, pela projeção mensal da Receita.
 *
 * ⚠️ A projeção só guarda quem tem telefone ou e-mail: cerca de 11% das ordens faltam (medido em
 * 24/11/2026). Quem completa é `LocalizarFiliais`. docs/produtos/consulta-cnpj/filiais.md
 *
 * A faixa usa o índice único de `cnpj`; `ZZZZZZ` cobre a ordem alfanumérica.
 */
class EstabelecimentosDaRaiz
{
    /** Quantos a base conhece; `null` = base fora do ar (≠ zero). */
    public function total(string $raiz): ?int
    {
        try {
            return $this->faixa($raiz)->count();
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    /** @return list<string> CNPJs em ordem, a matriz (0001) primeiro */
    public function listar(string $raiz, int $limite, int $pular = 0): array
    {
        try {
            return $this->faixa($raiz)->orderBy('cnpj')->offset($pular)->limit($limite)
                ->pluck('cnpj')->map(static fn ($c) => trim((string) $c))->all();
        } catch (\Throwable $e) {
            report($e);

            return [];
        }
    }

    private function faixa(string $raiz): \Illuminate\Database\Query\Builder
    {
        return DB::connection('rfb')->table('estabelecimentos_contatos')
            ->whereBetween('cnpj', [$raiz.'000000', $raiz.'ZZZZZZ']);
    }
}
