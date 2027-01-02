<?php

namespace App\Services\Leiloes;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class LeiloesAbertos
{
    public function saoPaulo(): array
    {
        $db = DB::connection('rfb');
        $agora = CarbonImmutable::now();
        $fontes = $leiloes = [];
        foreach (array_keys(config('leiloes.fontes', [])) as $chave) {
            $view = SincronizacaoLeiloes::view($chave);
            if ($db->selectOne('select to_regclass(?) as r', [$view])->r === null) {
                continue;
            }

            // A versão vem da mesma leitura dos anúncios, inclusive quando todos já venceram.
            $linhas = $db->table($view)->orderBy('ultima_data')->orderBy('codigo')
                ->selectRaw("atualizado_em, dados->>'leiloeiro' as nome, posicao,
                    case when ultima_data >= ? then dados end as anuncio", [$agora->toIso8601String()])
                ->get();
            $total = 0;
            foreach ($linhas as $linha) {
                if ($linha->anuncio === null) {
                    continue;
                }
                $dados = json_decode($linha->anuncio, true, flags: JSON_THROW_ON_ERROR);
                $dados['datas'] = array_values(array_filter($dados['datas'],
                    fn ($data) => CarbonImmutable::parse($data['data'])->gte($agora)));
                if (! $dados['datas']) {
                    continue;
                }
                $leiloes[] = $dados + ($linha->posicao ? json_decode($linha->posicao, true) : ['lat' => null, 'lon' => null, 'posicao' => null]);
                $total++;
            }
            if ($linhas->isNotEmpty()) {
                $fontes[] = ['chave' => $chave, 'nome' => $linhas->first()->nome, 'total' => $total,
                    'atualizado_em' => $linhas->first()->atualizado_em];
            }
        }

        return [
            'cidade' => 'São Paulo', 'uf' => 'SP', 'atualizado_em' => collect($fontes)->max('atualizado_em'),
            'fontes' => $fontes, 'leiloes' => $leiloes,
        ];
    }
}
