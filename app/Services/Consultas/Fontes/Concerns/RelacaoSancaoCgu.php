<?php

namespace App\Services\Consultas\Fontes\Concerns;

/**
 * Shape das sanções do Portal da Transparência quando a relação é o `data[]` do TOPO — CEIS e
 * CNEP —, confirmado nos DOIS smokes pagos de 2026-09-02 (`portal-transparencia/ceis`,
 * CNPJ 26.427.482/0001-54, 15 sanções; `portal-transparencia/cnep`, CNPJ 10.435.582/0001-92,
 * 10 punições):
 *
 *   data_count = 15
 *   data[i] = {cadastro, cadastro_receita, nome_fantasia, nome_informado, nome_sancionado,
 *              orgao_sancionador{nome, complemento, uf}, origem_informacao{...},
 *              sancao{tipo, inicio_data, fim_data, processo, fundamentacao_legal,
 *                     transito_julgado_data, valor_multa, ...}, site_receipt}
 *
 * 🔴 Difere de `SancaoPortalTransparencia` (CEPIM, leniência, CEAF), onde o `data[0]` é UM
 * registro e a relação é a etiqueta `sancoes[]` dentro dele. Aqui cada sanção é um item do
 * `data[]` — por isso `relacaoNoTopo()`, e por isso as duas famílias não compartilham o trait.
 *
 * O shape descrito acima é o da **revenda InfoSimples** (`provider() === 'infosimples'`). Com
 * `provider() === 'portal_transparencia'` o shape de origem é o da API oficial da CGU — ver
 * `PortalTransparenciaTradutor` e `docs/provedores/portal-transparencia/README.md` §4 (shapes
 * medidos). O tradutor entrega este mesmo envelope (`data[]` no topo), então o mapeamento abaixo
 * não muda entre os dois providers.
 */
trait RelacaoSancaoCgu
{
    /** A relação é o `data[]` do topo — ver `FonteListaInfoSimples::relacaoNoTopo()`. */
    protected function relacaoNoTopo(): bool
    {
        return true;
    }

    /**
     * A origem devolve no máximo 15 sanções e IGNORA `pagina`: medido em 2026-09-02, `pagina=2`
     * repetiu exatamente a mesma página 1 (os 15 números de processo idênticos). No mesmo dia o
     * dump oficial da CGU listava **65 sanções vigentes** para o CNPJ do smoke — ou seja, a
     * origem trunca em 15 e não oferece o resto. Por isso a relação se declara INCOMPLETA no
     * teto, em vez de afirmar um total que não veio.
     */
    protected function tetoRegistrosOrigem(): ?int
    {
        return 15;
    }

    /** Não se aplica: a relação está no topo, não dentro do `data[0]`. */
    protected function chavesLista(): array
    {
        return [];
    }

    protected function mapearRelacaoTopo(array $raw): array
    {
        $bloco = parent::mapearRelacaoTopo($raw);

        // Razão social que a Receita casa com o documento: alimenta o item "Nome" do card e
        // confirma que a relação é do alvo. No nível do BLOCO, não do registro, senão se repetiria
        // em cada uma das 15 linhas. Só no veredito positivo — em `Negativa` não há registro de
        // onde tirar, e em `INDETERMINADO` carimbar identidade sugeriria conteúdo inexistente.
        $nome = trim((string) ($raw['data'][0]['cadastro_receita'] ?? ''));
        if (($bloco['status'] ?? null) === 'Positiva' && $nome !== '') {
            $bloco['nome'] = $nome;
        }

        return $bloco;
    }

    /**
     * `**` é o placeholder de "sem informação" do Portal da Transparência (visto em
     * `publicacao_data` e `transito_julgado_data` no smoke). Vazio, `**` e `Sem Informação` são a
     * mesma ausência: deixá-los passar imprimiria "Trânsito em julgado: **" na linha do card.
     */
    protected function resumirRegistro(mixed $registro): array
    {
        return array_filter(
            parent::resumirRegistro($registro),
            fn ($valor) => ! is_string($valor) || ! in_array(trim($valor), ['', '**', 'Sem Informação'], true),
        );
    }
}
