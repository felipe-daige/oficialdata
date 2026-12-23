<?php

namespace App\Support\Kyc;

use App\Models\Account;
use App\Models\ConsultaLote;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\VolumeMensal;
use App\Support\Consultas\CustoFonte;
use App\Support\Planos\EscadaPlanos;

/**
 * Preço do KYC de empresa, fora da cota do plano. As quatro partes pagas são o pacote, com faixa
 * marginal pelos pacotes que a conta já fez no mês de São Paulo; seleção parcial é a soma das partes,
 * sem faixa. Nenhuma parte sai abaixo do custo + R$ 0,10 com impostos.
 *
 * 🔴 **Contrato da contagem.** Pacote feito = um lote (`consulta_lotes`, qualquer canal) do dono da
 * conta, criado no mês, com as quatro {@see ComposicaoKycEmpresa::PARTES_PAGAS} em
 * `resultado_resumo.kyc.partes`. Quem cria o lote grava `resultado_resumo = ['kyc' => ['partes' =>
 * [...]]]` com as partes pagas pedidas, por extenso (pedido sem partes grava as quatro). A chave
 * `kyc` precisa sobreviver a `FecharLoteService::fechar()`, que reescreve o resumo e só mantém as
 * chaves que lista.
 */
final class PrecoKyc
{
    /** @param  list<string>  $partes  vazio = todas */
    public function cotar(Account $conta, array $partes = []): float
    {
        return round(array_sum($this->precosPorFonte($conta, $partes)), 2);
    }

    /**
     * O `precosVenda` do job, que é também o que o estorno devolve: no pacote, o total pelos pesos;
     * na seleção parcial, o preço de cada parte entre as fontes dela.
     *
     * @param  list<string>  $partes  vazio = todas
     * @return array<string, float>
     */
    public function precosPorFonte(Account $conta, array $partes = []): array
    {
        $fontes = ComposicaoKycEmpresa::fontes($partes);

        if ($partes === [] || array_diff(ComposicaoKycEmpresa::PARTES_PAGAS, $partes) === []) {
            return ComposicaoKycEmpresa::ratear($this->pacote($conta), $fontes);
        }

        $precos = array_fill_keys($fontes, 0.0);
        foreach (array_intersect(ComposicaoKycEmpresa::PARTES_PAGAS, $partes) as $parte) {
            $daParte = array_values(array_filter($fontes, fn (string $c) => ComposicaoKycEmpresa::blocoDe($c) === $parte));
            $precos = array_replace($precos, ComposicaoKycEmpresa::ratearBlocos([$parte => $this->parte($parte, $daParte)], $daParte));
        }

        return $precos;
    }

    private function pacote(Account $conta): float
    {
        $feitos = ConsultaLote::query()
            ->where('user_id', $conta->owner_user_id)
            ->where('created_at', '>=', VolumeMensal::inicioDoMes())
            ->whereJsonContains('resultado_resumo->kyc->partes', ComposicaoKycEmpresa::PARTES_PAGAS)
            ->count();

        $preco = (float) config('api.kyc_empresa.preco');
        foreach ((array) config('api.kyc_empresa.faixas') as [$apos, $daFaixa]) {
            if ($feitos >= $apos) {
                $preco = (float) $daFaixa;
            }
        }

        return $preco;
    }

    /** @param  list<string>  $fontes */
    private function parte(string $parte, array $fontes): float
    {
        $custo = array_sum(array_map(
            fn (string $c) => CustoFonte::de($c) ?? (float) app(FonteRegistry::class)->get($c)->custoCreditos(),
            $fontes,
        ));

        return max((float) config("api.kyc_empresa.partes.{$parte}"), EscadaPlanos::comImpostos($custo + 0.10));
    }
}
