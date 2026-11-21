<?php

namespace App\Services\Api;

use App\Models\ConsultaLote;
use App\Models\SaldoTransacao;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * O que a conta consumiu PELA API — o extrato que um integrador precisa ver.
 *
 * 🔴 **Só lote de `origem = api`.** Misturar com o que foi feito na tela responderia outra pergunta:
 * quem abre esta aba quer saber quanto a INTEGRAÇÃO dele está gastando, para conferir contra a
 * própria contabilidade. O consumo geral da conta já tem a sua tela, em "Consumo e benefícios".
 *
 * 🔴 **O gasto é LÍQUIDO.** `consulta_lotes.creditos_cobrados` é o que foi debitado na aceitação, e
 * fonte que falha é estornada depois, no fechamento — mostrar só o débito faria o total desta tela
 * ficar acima do extrato de saldo, e o cliente estaria certo ao reclamar. O estorno é lido do
 * ledger, que é onde ele existe de verdade.
 */
class ConsumoApiService
{
    /** Janela padrão. Mês corrido, não "mês civil": o integrador compara com a fatura dele. */
    private const DIAS = 30;

    /**
     * @return array{
     *   consultas: int, gasto_bruto: float, estornado: float, gasto_liquido: float,
     *   por_api: list<array{slug: ?string, nome: string, consultas: int, gasto: float}>,
     *   recentes: list<array{protocolo: string, nome: string, estado: string, preco: float, em: ?string}>,
     *   dias: int, tem_uso: bool
     * }
     */
    public function resumo(User $dono, CatalogoApisProprias $catalogo): array
    {
        $desde = now()->subDays(self::DIAS);

        $lotes = ConsultaLote::query()
            ->where('user_id', $dono->id)
            ->where('origem', ConsultaLote::ORIGEM_API)
            ->where('created_at', '>=', $desde)
            ->orderByDesc('id')
            ->get(['id', 'status', 'creditos_cobrados', 'fontes_selecionadas', 'resultado_resumo', 'created_at', 'processado_em']);

        // Nome da API por chave de fonte — o cliente comprou "Certidão de Inteiro Teor", não
        // `registradores_certidao`. Regra da casa: chave crua nunca vai à tela.
        // 🔴 A spec CANÔNICA da chave (ver `CatalogoApisProprias::canonicas()`): o lote guarda a
        // chave da fonte, e desde 10/11/2026 dezessete endpoints por UF dividem `cnd_estadual` com
        // a unificada. O laço anterior nomeava o consumo com a UF que calhasse de ser a última.
        $nomePorChave = [];
        $slugPorChave = [];
        foreach ($catalogo->canonicas() as $chave => $spec) {
            $nomePorChave[$chave] = $spec->nome();
            $slugPorChave[$chave] = $spec->slug();
        }

        $porApi = [];
        $recentes = [];
        $bruto = 0.0;

        foreach ($lotes as $lote) {
            $chave = (string) (((array) $lote->fontes_selecionadas)[0] ?? '');
            $nome = $nomePorChave[$chave] ?? 'Consulta';
            // Lote multi-fonte (busca nacional): a MARCA diz a API, não a primeira fonte.
            if (($multi = \App\Support\Api\ApiDoLote::multiFonte($lote)) !== null) {
                $chave = 'api:'.$multi->slug();
                $nome = $multi->nome();
                $slugPorChave[$chave] = $multi->slug();
            }
            $preco = (float) ($lote->creditos_cobrados ?? 0);
            $bruto += $preco;

            $porApi[$chave] ??= ['slug' => $slugPorChave[$chave] ?? null, 'nome' => $nome, 'consultas' => 0, 'gasto' => 0.0];
            $porApi[$chave]['consultas']++;
            $porApi[$chave]['gasto'] += $preco;

            if (count($recentes) < 10) {
                $recentes[] = [
                    'protocolo' => (string) $lote->id,
                    'nome' => $nome,
                    'estado' => (string) $lote->status,
                    'preco' => $preco,
                    'em' => $lote->created_at?->toIso8601String(),
                ];
            }
        }

        $estornado = $this->estornado($dono, $lotes->pluck('id')->all());

        uasort($porApi, fn ($a, $b) => $b['gasto'] <=> $a['gasto']);

        return [
            'consultas' => $lotes->count(),
            'gasto_bruto' => round($bruto, 2),
            'estornado' => round($estornado, 2),
            'gasto_liquido' => round($bruto - $estornado, 2),
            'por_api' => array_values($porApi),
            'recentes' => $recentes,
            'dias' => self::DIAS,
            'tem_uso' => $lotes->isNotEmpty(),
        ];
    }

    /**
     * Quanto voltou ao saldo por causa DESTES lotes.
     *
     * O ledger guarda o estorno com `source` apontando para o lote, então a soma é exata — e não
     * uma estimativa por status. Sem lote no período, não há o que somar (e um `whereIn` vazio
     * varreria a tabela inteira à toa).
     *
     * @param  list<int>  $loteIds
     */
    private function estornado(User $dono, array $loteIds): float
    {
        if ($loteIds === []) {
            return 0.0;
        }

        return (float) SaldoTransacao::query()
            ->where('user_id', $dono->id)
            ->where('source_type', ConsultaLote::class)
            ->whereIn('source_id', $loteIds)
            ->where('amount', '>', 0)
            ->sum(DB::raw('amount'));
    }
}
