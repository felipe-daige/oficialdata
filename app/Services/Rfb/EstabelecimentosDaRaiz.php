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

    /** A contagem dos cartões para aqui: acima disso a tela diz "999+" e a janela mostra o resto. */
    public const TETO_CONTAGEM = 1000;

    /**
     * Quantos estabelecimentos a base conhece de cada raiz, numa ida só (cartões da carteira, 25/11/2026).
     * Uma subconsulta por raiz, unidas: cada uma é varredura só de índice numa partição, com teto
     * (`TETO_CONTAGEM`). O `OR` de faixas numa consulta só media 279 ms para 50 raízes; assim, 15 ms.
     * Raiz ausente vem com 0. Como a projeção deixa de fora quem não tem contato, o número é um piso,
     * nunca "não tem filial".
     *
     * @param  list<string>  $raizes  8 caracteres, já em maiúsculas
     * @return array<string, int>|null raiz => total (no máximo `TETO_CONTAGEM`); `null` = base fora do ar (≠ zero)
     */
    public function totaisDe(array $raizes): ?array
    {
        if ($raizes === []) {
            return [];
        }

        $parte = '(select cast(? as text) as raiz, count(*) as total from (select 1 from estabelecimentos_contatos'
            .' where cnpj between ? and ? limit '.self::TETO_CONTAGEM.') s)';
        $valores = [];
        foreach ($raizes as $raiz) {
            array_push($valores, $raiz, $raiz.'000000', $raiz.'ZZZZZZ');
        }

        try {
            $linhas = DB::connection('rfb')->select(implode(' union all ', array_fill(0, count($raizes), $parte)), $valores);
        } catch (\Throwable $e) {
            report($e);

            return null;
        }

        $totais = array_fill_keys($raizes, 0);
        foreach ($linhas as $linha) {
            $totais[(string) $linha->raiz] = (int) $linha->total;
        }

        return $totais;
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
