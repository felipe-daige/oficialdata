<?php

namespace App\Services\Leiloes;

use App\Services\VendasItbi\ValorPorVendas;
use Carbon\CarbonImmutable;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;

class ReferenciaLeilao
{
    private const VIEW = 'lista_itbi_sao_paulo';

    public function __construct(private readonly ValorPorVendas $vendas) {}

    public function calcular(array $imovel): ?array
    {
        $area = (float) ($imovel['area_total'] ?? 0);
        $privativa = (float) ($imovel['area_privativa'] ?? 0);
        // Muito anúncio repete a privativa como "área total". A construída do IPTU soma áreas comuns e é sempre maior.
        if ($area > $privativa * 1.05) {
            $privativa = 0.0;
        }
        if ($imovel['tipo'] !== 'apartamento' || ($area <= 0 && $privativa <= 0)
            || array_intersect($imovel['alertas'], ['parte_ideal', 'nua_propriedade', 'usufruto', 'direitos'])) {
            return null;
        }

        $db = DB::connection('rfb');
        if ($db->selectOne('select to_regclass(?) as r', [self::VIEW])->r === null) {
            return null;
        }

        $numero = ltrim(trim((string) ($imovel['numero'] ?? '')), '0');
        $cep = $imovel['cep'] ?? $this->cepUnico($db, $imovel['logradouro'] ?? '', $numero);
        if (! preg_match('/^\d{8}$/D', (string) $cep)) {
            return null;
        }

        if ($privativa > 0) {
            // O CEP do anúncio às vezes não é o que a prefeitura registra para o prédio.
            if (! $db->table(self::VIEW)->where('cep', $cep)->where('numero', $numero)->exists()) {
                $cep = $this->cepUnico($db, $imovel['logradouro'] ?? '', $numero) ?? $cep;
            }

            return $this->peloTamanho($db, $cep, $numero, $privativa);
        }

        if (ctype_digit($numero) && $db->table(self::VIEW)->where('cep', $cep)->where('numero', $numero)->exists()) {
            $predio = $this->vendas->calcular($cep, $numero, $area);
            if ($predio['encontrado'] && $predio['predio']['cidade'] === 'São Paulo' && $predio['dados_ate']) {
                return [
                    'nivel' => 'predio', 'valor_m2' => $predio['valor_m2'], 'valor' => $predio['valor'],
                    'minimo' => $predio['minimo'], 'maximo' => $predio['maximo'],
                    'vendas' => count($predio['vendas']), 'meses' => (int) config('vendas_itbi.meses'), 'dados_ate' => $predio['dados_ate'],
                ];
            }
            if ($predio = $this->predioEmMaisTempo($db, $cep, $numero, $area)) {
                return $predio;
            }
        }

        $hoje = CarbonImmutable::now('America/Sao_Paulo');
        $precos = $db->table(self::VIEW)->where('cep', $cep)
            ->whereBetween('area', [$area * 0.85, $area * 1.15])
            ->whereBetween('data', [$hoje->subMonthsNoOverflow(12)->toDateString(), $hoje->toDateString()])
            ->selectRaw('valor / area as m2')->pluck('m2');
        if ($precos->count() < max(5, (int) config('leiloes.rua.minimo', 5))) {
            return null;
        }
        $ate = $this->dadosAte($db);
        if (! $ate) {
            return null;
        }

        [$inferior, $superior] = config('leiloes.rua.faixa', [0.75, 1.33]);
        $m2 = (float) $precos->median();
        $valor = $m2 * $area;

        return [
            'nivel' => 'rua', 'valor_m2' => round($m2, 2), 'valor' => round($valor, -3),
            'minimo' => round($valor * $inferior, -3), 'maximo' => round($valor * $superior, -3),
            'vendas' => $precos->count(), 'meses' => 12, 'dados_ate' => $ate,
        ];
    }

    private function predioEmMaisTempo(Connection $db, string $cep, string $numero, float $area): ?array
    {
        $regra = config('leiloes.predio');
        $hoje = CarbonImmutable::now('America/Sao_Paulo');
        $precos = $db->table(self::VIEW)->where('cep', $cep)->where('numero', $numero)
            ->whereBetween('area', [$area * (1 - $regra['tolerancia']), $area / (1 - $regra['tolerancia'])])
            ->whereBetween('data', [$hoje->subMonthsNoOverflow($regra['meses'])->toDateString(), $hoje->toDateString()])
            ->selectRaw('valor / area as m2')->pluck('m2');
        $ate = $this->dadosAte($db);
        if ($precos->count() < $regra['minimo'] || ! $ate) {
            return null;
        }
        $valor = (float) $precos->median() * $area;

        return [
            'nivel' => 'predio', 'valor_m2' => round((float) $precos->median(), 2), 'valor' => round($valor, -3),
            'minimo' => round($valor * $regra['faixa'][0], -3), 'maximo' => round($valor * $regra['faixa'][1], -3),
            'vendas' => $precos->count(), 'meses' => $regra['meses'], 'dados_ate' => $ate,
        ];
    }

    /** Só com a área privativa: o valor é a mediana do que foi pago pelos apartamentos do prédio de tamanho compatível. */
    private function peloTamanho(Connection $db, string $cep, string $numero, float $privativa): ?array
    {
        $regra = config('leiloes.area_estimada');
        if (! ctype_digit($numero) || $privativa < $regra['privativa'][0] || $privativa > $regra['privativa'][1]) {
            return null;
        }
        $hoje = CarbonImmutable::now('America/Sao_Paulo');
        $vendas = $db->table(self::VIEW)->where('cep', $cep)->where('numero', $numero)
            ->whereBetween('area', [$privativa * $regra['limites'][0], $privativa * $regra['limites'][1]])
            ->whereBetween('data', [$hoje->subMonthsNoOverflow($regra['meses'])->toDateString(), $hoje->toDateString()])
            ->orderBy('area')->get(['area', 'valor']);
        if ($vendas->isEmpty()) {
            return null;
        }
        // Parte do tamanho que existe no prédio e está mais perto do esperado, e compara só com ele.
        $distancia = fn ($venda, float $alvo) => abs(log((float) $venda->area / $alvo));
        $tamanho = (float) $vendas->sortBy(fn ($venda) => $distancia($venda, $privativa * $regra['proporcao']))->first()->area;
        $iguais = $vendas->filter(fn ($venda) => $distancia($venda, $tamanho) < $regra['tolerancia']);
        $ate = $this->dadosAte($db);
        if ($iguais->count() < $regra['minimo'] || ! $ate) {
            return null;
        }
        $valor = (float) $iguais->map(fn ($venda) => (float) $venda->valor)->median();

        return [
            'nivel' => 'predio_area_estimada', 'valor_m2' => round((float) $iguais->map(fn ($venda) => $venda->valor / $venda->area)->median(), 2),
            'valor' => round($valor, -3), 'minimo' => round($valor * $regra['faixa'][0], -3), 'maximo' => round($valor * $regra['faixa'][1], -3),
            'vendas' => $iguais->count(), 'meses' => $regra['meses'], 'dados_ate' => $ate,
        ];
    }

    private function dadosAte(Connection $db): ?string
    {
        return $db->table('lista_publica_carga')->where('lista', 'itbi_sao_paulo')
            ->whereNotNull('terminada_em')->whereNull('erro')->orderByDesc('id')->value('versao');
    }

    private function cepUnico(Connection $db, string $logradouro, string $numero): ?string
    {
        $rua = PosicaoGeoSampa::logradouro($logradouro);
        if ($rua === '' || ! ctype_digit($numero)) {
            return null;
        }
        $ceps = $db->table(self::VIEW)->where('numero', $numero)->distinct()->get(['cep', 'logradouro'])
            ->filter(fn ($venda) => PosicaoGeoSampa::logradouro($venda->logradouro) === $rua)
            ->pluck('cep')->unique();

        return $ceps->count() === 1 ? $ceps->first() : null;
    }
}
