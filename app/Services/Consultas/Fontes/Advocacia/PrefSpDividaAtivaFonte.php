<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Fontes\FonteListaInfoSimples;

/** Dívida ativa municipal de São Paulo por placa de veículo ou SQL do imóvel. */
class PrefSpDividaAtivaFonte extends FonteListaInfoSimples
{
    public function chave(): string
    {
        return 'pref_sp_divida_ativa';
    }

    public function slug(): string
    {
        return 'pref/sp/sao-paulo/divida-ativa';
    }

    public function pronta(): bool
    {
        // O produto atual executa fontes por CPF/CNPJ. Esta origem exige um identificador próprio;
        // manter hard-gated até existir fluxo dedicado para placa/SQL, mesmo se entrar na allowlist.
        return false;
    }

    public function aceitaPessoa(): array
    {
        return [];
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.pref_sp_divida_ativa', 1.00);
    }

    protected function chavesLista(): array
    {
        return ['dividas'];
    }

    /**
     * Contrato do painel InfoSimples, recebido em 2026-07-26 (sem chamada externa):
     * - alvo: `placa` de veículo OU `sql` (Setor Quadra Lote) do imóvel;
     * - 200: dividas[] e totais em data[0];
     * - 611: origem incompleta; 612: nenhum registro; ambos billable no exemplo;
     * - comprovante: data[0].site_receipt e/ou site_receipts[].
     *
     * Três tentativas autorizadas com a placa fictícia do exemplo retornaram code 600,
     * billable=false. Isso não valida custo nem comportamento para um identificador real; não
     * testar placa/SQL aleatório. A cobrança interna segue no stub configurável de R$ 1,00.
     */
    public function params(array $alvo): array
    {
        $params = [];
        $placa = trim((string) ($alvo['placa'] ?? ''));
        $sql = trim((string) ($alvo['sql'] ?? ''));

        if ($placa !== '') {
            $params['placa'] = $placa;
        }
        if ($sql !== '') {
            $params['sql'] = $sql;
        }

        return $params;
    }

    public function aplicavelPara(array $alvo): bool
    {
        // Evita uma chamada faturável ambígua ou sem parâmetro: deve haver exatamente uma chave.
        return count($this->params($alvo)) === 1;
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return 'Informe exatamente uma placa de veículo ou um número SQL do imóvel.';
    }

    protected function camposResumo(): array
    {
        return [
            'notificacao',
            'situacao',
            'exercicio',
            'tipo_debito',
            'valor_multa',
            'encargos',
            'posicao',
            'data_infracao',
            'nr_divida',
        ];
    }

    protected function mapearSucesso(array $data): array
    {
        // Relação AUSENTE não é relação vazia — ver FonteListaInfoSimples::relacaoAusente().
        if (($ausente = $this->relacaoAusente($data, 'dividas', ['valor_total', 'valor_dividas', 'nr_doc'])) !== null) {
            return $ausente;
        }

        $dividas = array_values(array_filter(
            (array) ($data['dividas'] ?? []),
            fn ($divida) => is_array($divida),
        ));
        $temDivida = $dividas !== []
            || ((is_int($data['valor_total'] ?? null) || is_float($data['valor_total'] ?? null))
                && $data['valor_total'] > 0);

        return [
            'status' => $temDivida ? 'Positiva' : 'Negativa',
            'nada_consta' => ! $temDivida,
            'total_registros' => count($dividas),
            'registros' => array_map(
                fn (array $divida) => array_intersect_key($divida, array_flip($this->camposResumo())),
                array_slice($dividas, 0, $this->maxRegistros()),
            ),
            'numero_documento' => $data['nr_doc'] ?? null,
            'placa' => $data['placa'] ?? null,
            'valor_ajuizado' => $data['valor_ajuizado'] ?? null,
            'valor_dividas' => $data['valor_dividas'] ?? null,
            'valor_encargos' => $data['valor_encargos'] ?? null,
            'valor_total' => $data['valor_total'] ?? null,
            'mensagem' => $temDivida
                ? 'Constam débitos inscritos na Dívida Ativa do Município de São Paulo.'
                : 'Nada consta na Dívida Ativa do Município de São Paulo.',
        ];
    }
}
