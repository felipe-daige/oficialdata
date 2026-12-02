<?php

namespace App\Services\Api;

use App\Models\SubscriptionPlan;
use App\Services\Consultas\Cartorio\EmolumentosOnr;
use App\Support\Consultas\PrecoOnr;
use App\Support\DataBr;

/**
 * Preços do registro de imóveis na API, lidos pelo Guia das APIs ({@see GuiaApisPdf}): o comparativo
 * avulso × Integrador × Escritório e o "desde" por UF de cada documento. Nasceu dentro da proposta da
 * API em PDF (14/10/2026), que saiu em 28/11/2026 quando o guia virou a Parte 2 da proposta comercial
 * canônica; os planos agora são da `Comercial\PropostaComercialPdf`.
 *
 * 🔴 Nenhum número digitado: taxas de `PrecoOnr`/`planos.integradores`, emolumentos medidos de
 * `EmolumentosOnr`, mensalidade do Escritório do banco.
 */
final class PrecosCartorioApi
{
    /**
     * Avulso × Integrador × Escritório, e em quantos pedidos por mês a assinatura se paga.
     *
     * 🔴 Pedido do Felipe em 31/10/2026: a proposta mostrava "Desde R$ 24,93" — emolumento somado à
     * taxa — e o número ASSUSTAVA, porque o leitor não sabia que a maior parte dele é repasse ao
     * cartório fixado por lei. A ênfase passa para o que NÓS cobramos, e o emolumento fica dito à
     * parte. Esta seção existe para responder "por que assinar": a mesma taxa do Escritório (R$ 297)
     * pela mensalidade vigente, e o ponto em que a mensalidade se paga sozinha.
     *
     * O equilíbrio é `mensalidade / (taxa avulsa − taxa do plano)`, arredondado para cima: abaixo
     * dele o avulso é mais barato, e dizer o contrário seria vender mal. Derivado da config.
     *
     * @return array{mensal: float, escritorio_mensal: float, economia_mensal_escritorio: float, desconto_mensal_escritorio: int, desconto_minimo: int, desconto_maximo: int, linhas: list<array{chave: string, nome: string, avulso: float, plano: float, escritorio: float, desconto_percentual: int, equilibrio: ?int}>}
     */
    public function comparativo(): array
    {
        $mensal = (float) config('planos.integradores.integrador.mensal', 0) / 100;
        $nomes = [
            'pesquisa_previa_bens' => 'Pesquisa Prévia',
            'registradores_matricula' => 'Visualização de Matrícula',
            'registradores_certidao' => 'Certidão de Inteiro Teor',
        ];

        $linhas = [];
        foreach ($nomes as $chave => $nome) {
            $avulso = \App\Support\Consultas\PrecoOnr::taxaAvulsaApi($chave);
            $plano = (float) config("planos.integradores.integrador.taxas.{$chave}", 0);
            $economia = $avulso - $plano;
            $linhas[] = [
                'chave' => $chave,
                'nome' => $nome,
                'avulso' => $avulso,
                'plano' => $plano,
                'escritorio' => (float) config("planos.onr.taxas_por_degrau.escritorio.{$chave}", 0),
                'desconto_percentual' => $avulso > 0 ? (int) floor(max(0, $economia) / $avulso * 100) : 0,
                'equilibrio' => $economia > 0 && $mensal > 0 ? (int) ceil($mensal / $economia) : null,
            ];
        }

        // O preço do Escritório vem do BANCO, não da config: é lá que o admin ajusta plano
        // (`/app/admin/planos`), e a proposta não pode anunciar um valor que a vitrine desmente.
        $escritorio = (float) (SubscriptionPlan::where('codigo', 'escritorio')
            ->value('preco_mensal_centavos') ?? 0) / 100;

        $descontos = array_column($linhas, 'desconto_percentual');

        return [
            'mensal' => $mensal,
            'escritorio_mensal' => $escritorio,
            'economia_mensal_escritorio' => max(0, round($escritorio - $mensal, 2)),
            'desconto_mensal_escritorio' => $escritorio > 0 ? (int) floor(max(0, $escritorio - $mensal) / $escritorio * 100) : 0,
            'desconto_minimo' => min($descontos),
            'desconto_maximo' => max($descontos),
            'linhas' => $linhas,
        ];
    }

    /**
     * Visualização e inteiro teor: mínimo e máximo de emolumento medidos por UF e o preço "desde"
     * com a taxa da API — a mesma conta de `DocsController::precosPdf`.
     *
     * @return list<array{nome: string, slug: string, chave: string, medidoAte: ?string, referencias: array<string, array{minimo: ?float, maximo: ?float, desde: ?float}>}>
     */
    public function documentosOnr(float $execucao): array
    {
        $ufs = EmolumentosOnr::ufs();
        $datas = array_filter(array_column($ufs, 'medido_em'));
        $out = [];

        foreach ([
            'visualizacao' => ['Visualização de Matrícula', 'visualizacao-matricula', 'registradores_matricula'],
            'certidao' => ['Certidão de Inteiro Teor', 'certidao-inteiro-teor', 'registradores_certidao'],
        ] as $servico => [$nome, $slug, $chave]) {
            $referencias = [];
            foreach ($ufs as $uf => $dados) {
                $valores = array_filter(array_column($dados['municipios'] ?? [], $servico), fn ($v) => is_numeric($v) && $v > 0);
                $minimo = $valores === [] ? null : (float) min($valores);
                $referencias[$uf] = [
                    'minimo' => $minimo,
                    'maximo' => $valores === [] ? null : (float) max($valores),
                    'desde' => $minimo === null ? null : PrecoOnr::detalhar($chave, $minimo, $execucao, ['canal' => 'api'])['total'],
                ];
            }
            ksort($referencias);

            $out[] = [
                'nome' => $nome,
                'slug' => $slug,
                'chave' => $chave,
                'medidoAte' => $datas === [] ? null : DataBr::formatar(max($datas)),
                'referencias' => $referencias,
            ];
        }

        return $out;
    }
}
