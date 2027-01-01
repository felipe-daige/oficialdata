<?php

namespace App\Services\VendasItbi;

use Carbon\CarbonImmutable;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;

/**
 * Quanto vale um apartamento pelas vendas recentes do próprio prédio: mediana do preço por metro quadrado vezes a
 * área. Sem vendas suficientes não há número, só o motivo. Medição em docs/produtos/quanto-vale.md.
 */
class ValorPorVendas
{
    /** @return array{encontrado: bool, motivo?: string, predio?: array<string, mixed>} */
    public function calcular(string $cep, string $numero, float $area): array
    {
        $cep = (string) preg_replace('/\D/', '', $cep);
        $numero = ltrim((string) preg_replace('/\D/', '', $numero), '0');
        if (strlen($cep) !== 8 || $numero === '' || $area <= 0) {
            return ['encontrado' => false, 'motivo' => 'Informe o CEP, o número do prédio e a área do apartamento.'];
        }
        $cidades = (array) config('vendas_itbi.cidades');
        $carregadas = 0;
        foreach ($cidades as $chave => $cidade) {
            $view = SincronizacaoVendasItbi::view($chave);
            if ($this->db()->selectOne('select to_regclass(?) as r', [$view])->r === null) {
                continue;
            }
            $carregadas++;
            $hoje = CarbonImmutable::now('America/Sao_Paulo')->startOfDay();
            $vendas = $this->db()->table($view)->where('cep', $cep)->where('numero', $numero)
                ->whereBetween('data', [$hoje->subMonths((int) config('vendas_itbi.meses'))->toDateString(), $hoje->toDateString()])
                ->orderByDesc('data')->orderByDesc('id')->get();
            if ($vendas->isNotEmpty()) {
                return $this->estimar($chave, $cidade, $vendas, $area);
            }
        }
        if ($carregadas === 0) {
            return ['encontrado' => false, 'motivo' => 'A base de vendas está sendo atualizada. Tente de novo mais tarde.'];
        }

        return ['encontrado' => false, 'motivo' => 'Não achamos venda de apartamento neste endereço nos últimos 12 meses. Confira o CEP e o número. Por enquanto atendemos '
            .collect($cidades)->pluck('nome')->join(', ', ' e ').'.'];
    }

    /** @param \Illuminate\Support\Collection<int, object> $vendas */
    private function estimar(string $chave, array $cidade, $vendas, float $area): array
    {
        $n = fn (float $v) => rtrim(rtrim(number_format($v, 2, ',', '.'), '0'), ',');
        $predio = ['logradouro' => $vendas[0]->logradouro, 'numero' => $vendas[0]->numero, 'bairro' => $vendas[0]->bairro, 'cidade' => $cidade['nome'], 'uf' => $cidade['uf'],
            'vendas' => $vendas->count(), 'area_minima' => (float) $vendas->min('area'), 'area_maxima' => (float) $vendas->max('area'), 'area_rotulo' => $cidade['area']];
        $tolerancia = (float) config('vendas_itbi.tolerancia_area');
        $parecidas = $vendas->filter(fn ($v) => (float) $v->area >= $area * (1 - $tolerancia) && (float) $v->area <= $area / (1 - $tolerancia))
            ->take((int) config('vendas_itbi.maximo_vendas'))->values();
        if ($parecidas->isEmpty()) {
            $tamanhos = $predio['area_minima'] === $predio['area_maxima'] ? 'com '.$n($predio['area_minima']) : 'de '.$n($predio['area_minima']).' a '.$n($predio['area_maxima']);

            return ['encontrado' => false, 'predio' => $predio, 'motivo' => "Neste prédio, os apartamentos vendidos têm área {$tamanhos} m². Confira a sua: aqui vale a {$cidade['area']}."];
        }
        if ($parecidas->count() < (int) config('vendas_itbi.minimo_vendas')) {
            return ['encontrado' => false, 'predio' => $predio, 'motivo' => 'Este prédio tem poucas vendas de apartamentos deste tamanho nos últimos 12 meses. Com menos de '
                .config('vendas_itbi.minimo_vendas').', o preço não seria confiável.'];
        }
        $m2 = (float) $parecidas->map(fn ($v) => (float) $v->valor / (float) $v->area)->median();
        $mil = fn (float $v) => (float) round($v, -3);

        return ['encontrado' => true, 'predio' => $predio, 'area' => $area, 'valor_m2' => round($m2, 2), 'valor' => $mil($m2 * $area),
            'minimo' => $mil($m2 * $area * $cidade['faixa'][0]), 'maximo' => $mil($m2 * $area * $cidade['faixa'][1]),
            'vendas' => $parecidas->map(fn ($v) => ['data' => (string) $v->data, 'area' => (float) $v->area, 'valor' => (float) $v->valor,
                'valor_m2' => round((float) $v->valor / (float) $v->area, 2)])->all(),
            'valor_rotulo' => $cidade['valor'], 'origem' => $cidade['origem'], 'orgao' => 'Prefeitura de '.$cidade['nome'],
            'dados_ate' => $this->db()->table('lista_publica_carga')->where('lista', 'itbi_'.$chave)->whereNotNull('terminada_em')->whereNull('erro')->orderByDesc('id')->value('versao')];
    }

    private function db(): Connection
    {
        return DB::connection('rfb');
    }
}
