<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Pgfn\DevedoresPgfn;

/**
 * Dívida ativa da União pelos dados abertos TRIMESTRAIS da PGFN, carregados no banco `rfb`.
 *
 * Não sai da máquina (como o `rfb_dump`): `billable: false`, `price: 0.0` são literais. Entra no
 * `ProviderResolver` para herdar job, progresso, estorno, trilha e saúde.
 *
 * 🔴 **Devolve o MESMO envelope da InfoSimples** (`receita-federal/pgfn/devedores`):
 * `data[0].naturezas_debitos[{descricao, total, debitos[{inscricao, valor_divida}]}]`. É isso que
 * deixa `PgfnDevedoresFonte::mapearSucesso()` intacta e a comparação com a revenda lado a lado. Os
 * campos a mais de cada débito (situação, receita, ajuizado, tipo de devedor) só existem aqui.
 *
 * ⚠️ A `descricao` da natureza é DERIVADA (sistema + texto da receita), não vem da origem — ver
 * `natureza()`. A soma e as inscrições são da origem; o agrupamento é nosso.
 */
class PgfnDadosAbertosProvider implements ConsultaProvider
{
    public function __construct(private readonly DevedoresPgfn $devedores) {}

    public function nome(): string
    {
        return 'pgfn_dados_abertos';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $busca = $this->devedores->buscar(
            (string) ($params['documento'] ?? ''),
            isset($params['nome']) ? (string) $params['nome'] : null,
            isset($params['uf']) ? (string) $params['uf'] : null,
        );

        return match ($busca['status']) {
            'encontrado', 'nada_consta' => new RespostaProvider(
                'sucesso', 200, ['data' => [$this->envelope($busca)]], null, billable: false, price: 0.0,
            ),
            'base_indisponivel' => new RespostaProvider(
                'retry', 503, $busca, 'A base local da dívida ativa (dados abertos da PGFN) ainda não foi carregada.', billable: false, price: 0.0,
            ),
            'nome_obrigatorio' => new RespostaProvider(
                'erro_participante', 422, $busca, 'A consulta por CPF exige o nome completo do alvo: a PGFN publica o CPF mascarado.', billable: false, price: 0.0,
            ),
            // Sem cobrar e sem nomear as outras pessoas: os nomes empatados são de terceiros.
            'ambiguo' => new RespostaProvider(
                'erro_participante', 422, ['status' => 'ambiguo', 'ufs' => $busca['ufs'] ?? []],
                ($busca['ufs'] ?? []) !== []
                    ? 'Há mais de uma pessoa com este nome e este CPF parcial na base da PGFN (UFs: '
                        .implode(', ', $busca['ufs']).'). Informe a UF do alvo para desempatar.'
                    : 'O nome do cadastro é compatível com mais de uma pessoa deste CPF parcial na base '
                        .'da PGFN. Informe o nome completo do alvo, como consta na Receita.',
                billable: false, price: 0.0,
            ),
            default => new RespostaProvider(
                'erro_participante', 422, $busca, 'Documento inválido: informe CPF (11) ou CNPJ (14).', billable: false, price: 0.0,
            ),
        };
    }

    /** @return array<string,mixed> */
    private function envelope(array $busca): array
    {
        $todas = collect($busca['inscricoes'] ?? [])->map(fn ($i) => self::comNumeroDoPortal($i));
        $principal = $todas->firstWhere('tipo_devedor', 'PRINCIPAL') ?? $todas->first();

        // A Lista de Devedores (e a revenda) só mostra o que está EM COBRANÇA: parcelada, garantida
        // ou suspensa não faz constar (medido: Brandão e Torres, 1 inscrição no SISPAR, Negativa na
        // InfoSimples). Elas não somem — vão em `outras_inscricoes`, informativas.
        [$inscricoes, $outras] = $todas->partition(
            fn ($i) => in_array($i['tipo_situacao'] ?? null, (array) config('pgfn.situacoes_que_constam', ['Em cobrança']), true),
        );

        $naturezas = $inscricoes
            ->groupBy(fn ($i) => self::natureza((string) $i['sistema'], (string) ($i['receita'] ?? '')))
            ->map(fn ($grupo, $descricao) => [
                'descricao' => $descricao,
                'total' => round((float) $grupo->sum('valor'), 2),
                'debitos' => $grupo->map(fn ($i) => [
                    'inscricao' => $i['inscricao'],
                    'inscricao_completa' => $i['inscricao_completa'],
                    'valor_divida' => $i['valor'],
                    'situacao' => $i['situacao'],
                    'tipo_situacao' => $i['tipo_situacao'],
                    'receita' => $i['receita'],
                    'data_inscricao' => $i['data_inscricao'],
                    'ajuizado' => $i['ajuizado'],
                    'tipo_devedor' => $i['tipo_devedor'],
                ])->values()->all(),
            ])
            ->values();

        $naoTributario = (float) $naturezas->whereIn('descricao', ['Não tributário', 'FGTS'])->sum('total');
        $total = round((float) $inscricoes->sum('valor'), 2);

        return [
            'nome' => $principal['nome'] ?? null,
            'uf' => $principal['uf'] ?? null,
            'municipio' => null,
            'naturezas_debitos' => $naturezas->all(),
            'total_divida' => $total,
            'total_tributario' => round($total - $naoTributario, 2),
            'total_nao_tributario' => round($naoTributario, 2),
            'outras_inscricoes' => $outras->map(fn ($i) => [
                'inscricao' => $i['inscricao'],
                'inscricao_completa' => $i['inscricao_completa'],
                'tipo_situacao' => $i['tipo_situacao'],
                'situacao' => $i['situacao'],
                'receita' => $i['receita'],
                'valor_divida' => $i['valor'],
            ])->values()->all(),
            'posicao' => $busca['posicao'] ?? null,
            'trimestre' => $busca['trimestre'] ?? null,
            'casamento' => $busca['casamento'] ?? null,
            'nome_origem' => $busca['nome_origem'] ?? null,
            'origem' => 'dados_abertos_pgfn',
        ];
    }

    /**
     * O SIDA publica a inscrição com 13 dígitos (`8022416573821`); o portal e a revenda mostram os
     * 11 primeiros (`80224165738`) — os 2 finais são dígito verificador. Medido em 2026-09-25:
     * FAGUNDES ALUMIBON, 32 de 32 inscrições iguais depois deste corte.
     *
     * @param  array<string,mixed>  $i
     * @return array<string,mixed>
     */
    private static function comNumeroDoPortal(array $i): array
    {
        $numero = (string) $i['inscricao'];
        $i['inscricao_completa'] = $numero;

        if (($i['sistema'] ?? null) === 'SIDA' && preg_match('/^\d{13}$/', $numero)) {
            $i['inscricao'] = substr($numero, 0, 11);
        }

        return $i;
    }

    /**
     * Rótulo da natureza no vocabulário da Lista de Devedores (o que a InfoSimples devolve).
     *
     * Heurística nossa: o sistema de origem decide PREV e FGTS; no SIDA o texto da receita separa
     * Simples, contribuição previdenciária (que hoje também é inscrita no SIDA) e o não tributário.
     */
    public static function natureza(string $sistema, string $receita): string
    {
        if ($sistema === 'FGTS') {
            return 'FGTS';
        }

        if ($sistema === 'PREV') {
            return 'Tributário - Previdenciário';
        }

        if (preg_match('/simples/iu', $receita)) {
            return 'Tributário - Simples Nacional';
        }

        // "R D Ativa - ..." é o vocabulário das contribuições sociais inscritas no SIDA depois da
        // unificação (empresa/empregador, segurados, terceiros, CIDE Sebrae/Apex/ABDI, RAT) — a
        // revenda chama TODAS de previdenciário (lote 770 × 772, 2026-09-25).
        if (preg_match('/^R D Ativa\b|contribui[cç][aã]o\s+(previdenci|terceiros|segurad)|risco ambiental/iu', $receita)) {
            return 'Tributário - Previdenciário';
        }

        // Custas judiciais NÃO entram aqui: a revenda as põe em "Demais débitos" (mesma medição).
        if (preg_match('/multa\s*-\s*clt|multa trabalhista|multa eleitoral|multa penal|cr[eé]dito rural|fies|n[aã]o tribut/iu', $receita)) {
            return 'Não tributário';
        }

        return 'Tributário - Demais débitos';
    }
}
