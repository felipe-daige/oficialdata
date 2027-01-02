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
        if ($imovel['tipo'] !== 'apartamento' || $area <= 0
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

        if (ctype_digit($numero) && $db->table(self::VIEW)->where('cep', $cep)->where('numero', $numero)->exists()) {
            $predio = $this->vendas->calcular($cep, $numero, $area);
            if ($predio['encontrado'] && $predio['predio']['cidade'] === 'São Paulo' && $predio['dados_ate']) {
                return [
                    'nivel' => 'predio', 'valor_m2' => $predio['valor_m2'], 'valor' => $predio['valor'],
                    'minimo' => $predio['minimo'], 'maximo' => $predio['maximo'],
                    'vendas' => count($predio['vendas']), 'dados_ate' => $predio['dados_ate'],
                ];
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
        $ate = $db->table('lista_publica_carga')->where('lista', 'itbi_sao_paulo')
            ->whereNotNull('terminada_em')->whereNull('erro')->orderByDesc('id')->value('versao');
        if (! $ate) {
            return null;
        }

        [$inferior, $superior] = config('leiloes.rua.faixa', [0.75, 1.33]);
        $m2 = (float) $precos->median();
        $valor = $m2 * $area;

        return [
            'nivel' => 'rua', 'valor_m2' => round($m2, 2), 'valor' => round($valor, -3),
            'minimo' => round($valor * $inferior, -3), 'maximo' => round($valor * $superior, -3),
            'vendas' => $precos->count(), 'dados_ate' => $ate,
        ];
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
