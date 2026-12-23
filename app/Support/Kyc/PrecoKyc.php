<?php

namespace App\Support\Kyc;

use App\Models\Account;
use App\Models\ConsultaLote;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\VolumeMensal;
use App\Support\Consultas\CustoFonte;
use App\Support\Planos\EscadaPlanos;

/**
 * Preço do KYC de empresa, por CNPJ e fora da cota do plano. As quatro partes pagas são o pacote, com
 * faixa marginal pelos pacotes (CNPJs) que a conta já fez no mês de São Paulo; seleção parcial é a
 * soma das partes, sem passar do pacote da faixa da conta. Nenhuma parte nasce abaixo do custo +
 * R$ 0,10 com impostos.
 *
 * 🔴 **Contrato da contagem.** Pacotes feitos = soma de `total_participantes` dos lotes
 * (`consulta_lotes`, qualquer canal) do dono da conta, criados no mês, com as quatro
 * {@see ComposicaoKycEmpresa::PARTES_PAGAS} em `resultado_resumo.kyc.partes`. Quem cria o lote grava
 * `resultado_resumo = ['kyc' => ['partes' => [...]]]` com as partes pagas pedidas, por extenso
 * (pedido sem partes grava as quatro). A chave `kyc` precisa sobreviver a `FecharLoteService::fechar()`,
 * que reescreve o resumo e só mantém as chaves que lista.
 */
final class PrecoKyc
{
    /**
     * Preço do próximo CNPJ.
     *
     * @param  list<string>  $partes  vazio = todas
     */
    public function cotar(Account $conta, array $partes = []): float
    {
        return $this->cotarQuantidade($conta, $partes, 1)[0];
    }

    /**
     * Preço de cada um dos próximos CNPJs: no pacote, a faixa avança dentro do próprio lote. Seleção
     * parcial não conta no volume, então todos saem pela faixa em que a conta está.
     *
     * @param  list<string>  $partes  vazio = todas
     * @return list<float>
     */
    public function cotarQuantidade(Account $conta, array $partes, int $quantidade): array
    {
        $fontes = ComposicaoKycEmpresa::fontes($partes);
        $feitos = $this->feitosNoMes($conta);

        if ($this->ehPacote($partes)) {
            return array_map(fn (int $i) => $this->pacote($feitos + $i), range(0, $quantidade - 1));
        }

        $preco = min(round(array_sum($this->partes($partes, $fontes)), 2), $this->pacote($feitos));

        return array_fill(0, $quantidade, $preco);
    }

    /**
     * O `precosVenda` do job de um CNPJ, que é também o que o estorno devolve: no pacote, o preço pelos
     * pesos; na seleção parcial, o preço de cada parte entre as fontes dela (reduzidos na mesma
     * proporção quando a soma passa do pacote).
     *
     * @param  list<string>  $partes  vazio = todas
     * @param  float|null  $preco  o que este CNPJ paga, de {@see self::cotarQuantidade()}; `null` = o próximo
     * @return array<string, float>
     */
    public function precosPorFonte(Account $conta, array $partes = [], ?float $preco = null): array
    {
        $fontes = ComposicaoKycEmpresa::fontes($partes);
        $preco ??= $this->cotar($conta, $partes);

        if ($this->ehPacote($partes)) {
            return ComposicaoKycEmpresa::ratear($preco, $fontes);
        }

        $valores = $this->partes($partes, $fontes);
        $soma = array_sum($valores);
        $precos = array_fill_keys($fontes, 0.0);
        $resta = $preco;
        // Da menor para a maior: a última leva o que falta e a soma fecha exata.
        asort($valores);
        foreach ($valores as $parte => $valor) {
            $daParte = array_values(array_filter($fontes, fn (string $c) => ComposicaoKycEmpresa::blocoDe($c) === $parte));
            $cobrado = $parte === array_key_last($valores) ? round($resta, 4) : round($valor * $preco / $soma, 4);
            $resta -= $cobrado;
            $precos = array_replace($precos, ComposicaoKycEmpresa::ratearBlocos([$parte => $cobrado], $daParte));
        }

        return $precos;
    }

    /** @param  list<string>  $partes */
    private function ehPacote(array $partes): bool
    {
        return $partes === [] || array_diff(ComposicaoKycEmpresa::PARTES_PAGAS, $partes) === [];
    }

    private function feitosNoMes(Account $conta): int
    {
        return (int) ConsultaLote::query()
            ->where('user_id', $conta->owner_user_id)
            ->where('created_at', '>=', VolumeMensal::inicioDoMes())
            ->whereJsonContains('resultado_resumo->kyc->partes', ComposicaoKycEmpresa::PARTES_PAGAS)
            ->sum('total_participantes');
    }

    /** Preço do pacote para quem já fez `$feitos` no mês. */
    private function pacote(int $feitos): float
    {
        $preco = (float) config('api.kyc_empresa.preco');
        foreach ((array) config('api.kyc_empresa.faixas') as [$apos, $daFaixa]) {
            if ($feitos >= $apos) {
                $preco = (float) $daFaixa;
            }
        }

        return $preco;
    }

    /**
     * @param  list<string>  $partes
     * @param  list<string>  $fontes
     * @return array<string, float> parte paga pedida => preço avulso com o piso
     */
    private function partes(array $partes, array $fontes): array
    {
        $valores = [];
        foreach (array_intersect(ComposicaoKycEmpresa::PARTES_PAGAS, $partes) as $parte) {
            $valores[$parte] = $this->parte($parte, array_values(array_filter(
                $fontes,
                fn (string $c) => ComposicaoKycEmpresa::blocoDe($c) === $parte,
            )));
        }

        return $valores;
    }

    private function parte(string $parte, array $fontes): float
    {
        $custo = array_sum(array_map(
            fn (string $c) => CustoFonte::de($c) ?? (float) app(FonteRegistry::class)->get($c)->custoCreditos(),
            $fontes,
        ));

        return max((float) config("api.kyc_empresa.partes.{$parte}"), EscadaPlanos::comImpostos($custo + 0.10));
    }
}
