<?php

namespace App\Support\Kyc;

use App\Models\Account;
use App\Models\AccountMember;
use App\Models\ConsultaLote;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\VolumeMensal;
use App\Support\Consultas\CustoFonte;
use App\Support\Planos\EscadaPlanos;
use Illuminate\Support\Facades\DB;

/**
 * Preço do KYC de empresa, por CNPJ e fora da cota do plano. As quatro partes pagas são o pacote, com
 * faixa marginal pelos pacotes (CNPJs) que a conta já fez no mês de São Paulo; seleção parcial é a
 * soma das partes, sem passar do pacote da faixa da conta.
 *
 * Piso, em toda faixa: nenhuma parte sai abaixo do custo das fontes dela + R$ 0,10, com impostos. A
 * diferença sai dos processos e, se não couber, das outras partes acima do piso; quando os pisos somam
 * mais que a faixa, o preço é a soma dos pisos.
 *
 * 🔴 **Contrato da contagem.** Pacotes feitos = soma de `resultado_resumo.kyc.pacotes` dos lotes
 * (`consulta_lotes`, qualquer canal) do dono e da equipe da conta, criados no mês, fora os que deram
 * erro e os estornados por inteiro. Quem cria o lote grava `kyc.partes` (as partes pagas pedidas, por
 * extenso) e `kyc.pacotes` (quantos CNPJs levaram o pacote inteiro, {@see self::precificar()}). A chave
 * `kyc` precisa sobreviver a `FecharLoteService::fechar()`, que reescreve o resumo e só mantém as
 * chaves que lista.
 */
final class PrecoKyc
{
    /** Décimos de milésimo de real: o centavo não divide os processos por tribunal. */
    private const UNIDADES = 10000;

    /**
     * Preço do próximo CNPJ, com todas as fontes no ar.
     *
     * @param  list<string>  $partes  vazio = todas
     */
    public function cotar(Account $conta, array $partes = []): float
    {
        return $this->precificar($conta, $partes, [ComposicaoKycEmpresa::fontes($partes)])[0]['total'];
    }

    /**
     * Preço de cada CNPJ do pedido, na ordem e fonte a fonte: o débito, a cotação e o `precosVenda` do
     * job, que é também o que o estorno devolve. Fonte fora da linha do CNPJ (fora do ar no aceite) não
     * é cobrada nem passa o peso às outras, e as que ficam somam exatamente o total do CNPJ em centavos:
     * o estorno de tudo devolve o cobrado, nem mais nem menos.
     *
     * No pacote, a faixa avança dentro do próprio lote, mas só pelos CNPJs que levam o pacote inteiro
     * (as quatro partes com alguma fonte na linha). Pacote com parte fora do ar e seleção parcial não
     * contam no volume: saem pela faixa em que a conta está.
     *
     * @param  list<string>  $partes  vazio = todas
     * @param  list<list<string>>  $fontesPorAlvo  as fontes que rodam em cada CNPJ (a linha da matriz)
     * @return list<array{precos: array<string, float>, total: float, pacote: bool}>
     */
    public function precificar(Account $conta, array $partes, array $fontesPorAlvo): array
    {
        $fontes = ComposicaoKycEmpresa::fontes($partes);
        $pisos = $this->pisos($partes, $fontes);
        $feitos = $this->feitosNoMes($conta);
        $rateios = [];
        $saida = [];

        foreach ($fontesPorAlvo as $daLinha) {
            $faixa = $this->pacote($feitos);
            $rateio = $rateios[(string) $faixa] ??= ComposicaoKycEmpresa::ratearBlocos(
                $this->valoresPorParte($partes, $pisos, $faixa),
                $fontes,
            );
            $unidades = $this->fecharNoCentavo(array_map(
                fn (float $valor) => (int) round($valor * self::UNIDADES),
                array_intersect_key($rateio, array_flip($daLinha)),
            ), $pisos['processos'] ?? 0);
            $pacote = $this->ehPacote($partes) && array_diff(
                ComposicaoKycEmpresa::PARTES_PAGAS,
                array_map(ComposicaoKycEmpresa::blocoDe(...), array_keys($unidades)),
            ) === [];

            $saida[] = [
                'precos' => array_map(self::emReais(...), $unidades),
                'total' => self::emReais(array_sum($unidades)),
                'pacote' => $pacote,
            ];
            $feitos += (int) $pacote;
        }

        return $saida;
    }

    /** @param  list<string>  $partes */
    private function ehPacote(array $partes): bool
    {
        return $partes === [] || array_diff(ComposicaoKycEmpresa::PARTES_PAGAS, $partes) === [];
    }

    private function feitosNoMes(Account $conta): int
    {
        // A conta inteira, como o volume da API: na tela o lote fica com quem pediu.
        $equipe = AccountMember::where('account_id', $conta->id)->pluck('user_id')
            ->push($conta->owner_user_id)->unique()->values()->all();

        return (int) ConsultaLote::query()
            ->whereIn('user_id', $equipe)
            ->where('created_at', '>=', VolumeMensal::inicioDoMes())
            ->whereNotNull('resultado_resumo->kyc->pacotes')
            ->where('status', '!=', ConsultaLote::STATUS_ERRO)
            // Estornado por inteiro: nenhuma parte respondeu, não houve KYC.
            ->whereRaw('(coalesce(creditos_cobrados, 0) = 0 or creditos_cobrados > (select coalesce(sum(t.amount), 0)'
                .' from credit_transactions t where t.type = ? and t.source_type = ? and t.source_id = consulta_lotes.id))',
                ['consulta_refund', ConsultaLote::class])
            ->sum(DB::raw("coalesce((resultado_resumo->'kyc'->>'pacotes')::int, 0)"));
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
     * @return array<string, int> parte paga pedida => custo das fontes dela + R$ 0,10, com impostos, em unidades
     */
    private function pisos(array $partes, array $fontes): array
    {
        $pisos = [];
        foreach (array_intersect(ComposicaoKycEmpresa::PARTES_PAGAS, $partes ?: ComposicaoKycEmpresa::PARTES_PAGAS) as $parte) {
            $custo = array_sum(array_map(
                fn (string $c) => CustoFonte::de($c) ?? (float) app(FonteRegistry::class)->get($c)->custoCreditos(),
                array_filter($fontes, fn (string $c) => ComposicaoKycEmpresa::blocoDe($c) === $parte),
            ));
            $pisos[$parte] = (int) round(EscadaPlanos::comImpostos($custo + 0.10) * self::UNIDADES);
        }

        return $pisos;
    }

    /**
     * Valor de cada parte paga pedida, já com o piso. No pacote, a faixa pelos pesos de
     * {@see ComposicaoKycEmpresa::BLOCOS}; na seleção parcial, o preço avulso de cada parte, todas
     * reduzidas na mesma proporção quando a soma passa do pacote da faixa.
     *
     * @param  list<string>  $partes
     * @param  array<string, int>  $pisos
     * @return array<string, float> parte => R$
     */
    private function valoresPorParte(array $partes, array $pisos, float $faixa): array
    {
        $teto = (int) round($faixa * self::UNIDADES);
        $valores = [];
        foreach ($pisos as $parte => $piso) {
            $valores[$parte] = $this->ehPacote($partes)
                ? (int) round($teto * ComposicaoKycEmpresa::BLOCOS[$parte])
                : max((int) round((float) config("api.kyc_empresa.partes.{$parte}") * self::UNIDADES), $piso);
        }
        if ($this->ehPacote($partes)) {
            $valores['processos'] += $teto - array_sum($valores);
        } elseif (($soma = array_sum($valores)) > $teto) {
            $valores = array_map(fn (int $v) => intdiv($v * $teto, $soma), $valores);
            $valores[array_search(max($valores), $valores, true)] += $teto - array_sum($valores);
        }

        // Parte abaixo do piso sobe; a diferença sai dos processos, depois de quem tem mais folga.
        $falta = 0;
        foreach ($valores as $parte => $valor) {
            $falta += max(0, $pisos[$parte] - $valor);
            $valores[$parte] = max($valor, $pisos[$parte]);
        }
        $ordem = array_keys($valores);
        usort($ordem, fn (string $a, string $b) => [$b === 'processos', $valores[$b] - $pisos[$b]]
            <=> [$a === 'processos', $valores[$a] - $pisos[$a]]);
        foreach ($ordem as $parte) {
            $tira = min($falta, $valores[$parte] - $pisos[$parte]);
            $valores[$parte] -= $tira;
            $falta -= $tira;
        }

        // A falta que sobrou fica no preço: os pisos passam da faixa, e ele é a soma deles.
        return array_map(self::emReais(...), $valores);
    }

    /** `float` sempre: 20000 / 10000 sairia `int` 2. */
    private static function emReais(int $unidades): float
    {
        return $unidades / self::UNIDADES;
    }

    /**
     * Total do CNPJ arredondado ao centavo, e as fontes somando exatamente ele. A diferença, menos de
     * meio centavo, sai da maior fonte de um tribunal quando é para baixo (os processos absorvem, sem
     * passar do piso deles) e vai para a maior fonte quando é para cima.
     *
     * @param  array<string, int>  $unidades  fonte => unidades
     * @return array<string, int>
     */
    private function fecharNoCentavo(array $unidades, int $pisoProcessos): array
    {
        if ($unidades === []) {
            return [];
        }

        $soma = array_sum($unidades);
        $diferenca = intdiv($soma + 50, 100) * 100 - $soma;
        if ($diferenca < 0) {
            $tribunais = array_filter($unidades, fn (string $c) => ComposicaoKycEmpresa::blocoDe($c) === 'processos', ARRAY_FILTER_USE_KEY);
            if ($tribunais !== [] && array_sum($tribunais) + $diferenca >= $pisoProcessos) {
                $unidades[array_search(max($tribunais), $tribunais, true)] += $diferenca;

                return $unidades;
            }
            // Sem folga nos processos, o centavo sobe.
            $diferenca += 100;
        }
        $unidades[array_search(max($unidades), $unidades, true)] += $diferenca;

        return $unidades;
    }
}
