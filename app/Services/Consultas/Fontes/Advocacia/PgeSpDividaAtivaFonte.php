<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Fontes\Concerns\RelacaoProcessualCompleta;
use App\Services\Consultas\Fontes\FonteListaInfoSimples;

/** Dívida ativa estadual da Procuradoria Geral do Estado de São Paulo. */
class PgeSpDividaAtivaFonte extends FonteListaInfoSimples
{
    // `cdas_lista` vem inteira numa chamada (sem paginação): devedor contumaz de ICMS passa de 20.
    use RelacaoProcessualCompleta;

    public function chave(): string
    {
        return 'pge_sp_divida_ativa';
    }

    public function slug(): string
    {
        return 'pge/sp/divida-ativa';
    }

    /**
     * `infosimples` (a revenda) ou `pge_sp` (a consulta pública da PGE-SP, R$ 0 + reCAPTCHA), trocado
     * por `consultas.pge_sp_divida_ativa_provider`. As duas entregam o mesmo envelope.
     */
    public function provider(): string
    {
        return (string) config('consultas.pge_sp_divida_ativa_provider', 'infosimples');
    }

    /** No caminho próprio não há token de revenda a exigir — só a liberação ao público. */
    public function pronta(): bool
    {
        if ($this->provider() === 'pge_sp') {
            return $this->validadaParaPublico();
        }

        return parent::pronta() && $this->validadaParaPublico();
    }

    /**
     * A origem indexa CDA por CPF e por CNPJ, e `params()` já monta as duas. O smoke de 2026-07-27
     * foi só CNPJ; o CPF ficou atrás de `advocacia.fontes_pf_liberadas` para não vender um caminho
     * nunca observado.
     *
     * ✅ **PF VALIDADO em 2026-08-24** (smoke pago, CPF real): `612` billable, `price: "0.24"`,
     * `errors: ["Nenhum resultado com os critérios de consulta"]` → normaliza para **Negativa /
     * nada consta**, com `site_receipt` HTML gerado. A chave entrou em
     * `ADVOCACIA_FONTES_PF_LIBERADAS`, então `aceitaPessoa()` passa a devolver PF+PJ.
     */
    public function aceitaPessoa(): array
    {
        return $this->tiposPessoaComPfValidado();
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.pge_sp_divida_ativa', 1.00);
    }

    protected function chavesLista(): array
    {
        return ['cdas_lista'];
    }

    /**
     * Contrato do painel InfoSimples, recebido em 2026-07-26 (sem chamada externa):
     * - modos: cda, cnpj, cnpj_base, cpf, ie ou renavam;
     * - fluxo atual: somente cpf/cnpj do alvo;
     * - 200: detalhe cda{}, cdas_lista[], quantidade, total e URL de resumo em data[0];
     * - 611: origem incompleta; 612: nenhum registro; ambos billable no exemplo;
     * - site_receipt pode ser nulo mesmo quando site_resumo_url está presente.
     *
     * SMOKE REAL AUTORIZADO 2026-07-27 (primeiro 200 desta fonte; alvo escolhido por já ter
     * `cnd_estadual = Positiva` na base — débito de ICMS reconhecido pela SEFAZ-SP):
     * - `code 200`, `header.billable: true`, `header.price: "0.24"` — preço CONFIRMADO, não é mais
     *   exemplo do painel. A cobrança interna segue no stub de R$ 1,00 (preço de venda, decisão
     *   comercial separada do custo).
     * - `data[0]`: cda, cdas_lista, cdas_quantidade, cdas_valor_total, site_resumo_url, site_receipt.
     * - `cdas_valor_total` veio NUMBER (44850721.0); o painel documenta valor formatado em outros
     *   modos, por isso `valorTotal()` aceita as duas formas.
     * - A grafia `normalizad_valor_atualizado` (sem o "o") é DO PROVEDOR, confirmada no corpo real.
     *   `camposResumo()` mantém as duas grafias para sobreviver a uma eventual correção da origem.
     * - `site_receipt` veio `.html` (NÃO PDF) e com expiração assinada na URL — arquivar na hora.
     *
     * ⚠️ `cda` (singular) é o detalhe de UMA CDA — a primeira da lista —, não o consolidado. No
     * smoke, `receitas_debito` (principal/juros/multa/honorários) somava R$ 32,8 mi da CDA
     * 1386863842, enquanto `cdas_valor_total` era R$ 44,8 mi das 4 CDAs. Exibir o detalhamento
     * colado no total induz o usuário a ler um como decomposição do outro.
     */
    protected function camposResumo(): array
    {
        return [
            'tipo',
            'origem',
            'cnpj',
            'cpf',
            'cda',
            'inscricao_estadual',
            'etiqueta',
            'valor_atualizado',
            'normalizad_valor_atualizado',
            'normalizado_valor_atualizado',
            'observacao',
        ];
    }

    protected function mapearSucesso(array $data): array
    {
        // Relação AUSENTE não é relação vazia — ver FonteListaInfoSimples::relacaoAusente().
        if (($ausente = $this->relacaoAusente($data, 'cdas_lista', ['cdas_quantidade', 'cdas_valor_total', 'cda'])) !== null) {
            return $ausente;
        }

        $cdas = array_values(array_filter(
            (array) ($data['cdas_lista'] ?? []),
            fn ($cda) => is_array($cda),
        ));
        $quantidade = is_numeric($data['cdas_quantidade'] ?? null)
            ? (int) $data['cdas_quantidade']
            : count($cdas);
        $detalhe = is_array($data['cda'] ?? null) ? $data['cda'] : [];
        $temDivida = $quantidade > 0 || $cdas !== [] || $detalhe !== [];

        return [
            'status' => $temDivida ? 'Positiva' : 'Negativa',
            'nada_consta' => ! $temDivida,
            'total_registros' => $quantidade,
            'registros' => array_map(
                fn (array $cda) => array_intersect_key($cda, array_flip($this->camposResumo())),
                array_slice($cdas, 0, $this->maxRegistros()),
            ),
            'valor_total' => $this->valorTotal($data['cdas_valor_total'] ?? null),
            'resumo_url' => $data['site_resumo_url'] ?? null,
            'cda_detalhe' => $detalhe === [] ? null : array_intersect_key($detalhe, array_flip([
                'tipo',
                'origem',
                'etiqueta',
                'inscricao_estadual',
                'observacao',
                'consulta_datahora',
                'cnpj',
                'cpf',
                'devedor',
                'cda',
                'numero_processo',
                'numero_processo_judicial',
                'numero_processo_outros',
                'situacao',
                'data_inscricao',
                'saldo',
                'aiim',
                'partes_autor',
                'partes_reu',
                'comarca_foro',
                'vara',
                'receitas_debito',
                'natureza_divida',
                'natureza_divida_referencias',
                'normalizado_data_inscricao',
                'normalizado_cnpj',
                'normalizado_consulta_datahora',
                'normalizado_saldo',
            ])),
            'mensagem' => $temDivida
                ? "Constam {$quantidade} inscrição(ões) na Dívida Ativa do Estado de São Paulo."
                : 'Nada consta na Dívida Ativa do Estado de São Paulo.',
        ];
    }

    /**
     * `cdas_valor_total` chega como number no smoke real, mas o painel documenta valor formatado
     * em pt-BR nos outros modos. Devolve float sempre — string BR nunca vaza pro front.
     */
    private function valorTotal(mixed $bruto): ?float
    {
        if (is_float($bruto) || is_int($bruto)) {
            return (float) $bruto;
        }

        if (! is_string($bruto) || trim($bruto) === '') {
            return null;
        }

        $limpo = str_contains($bruto, ',')
            ? str_replace(',', '.', str_replace('.', '', $bruto))
            : $bruto;

        return is_numeric($limpo) ? (float) $limpo : null;
    }
}
