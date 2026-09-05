<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Fontes\Concerns\BasesConsultadas;
use App\Services\Consultas\Fontes\FonteCertidaoInfoSimples;

/**
 * CGU — Certidão Negativa Correcional (CNC). Contrato comum às duas emissões.
 *
 * A origem publica DOIS endpoints com resposta idêntica e escopo diferente, e cobra uma chamada
 * por endpoint — então são duas fontes comerciais distintas, como o TCU CNI:
 *
 *   - `cgu/cnc-tipo1`  entes privados   → ePAD, CGU-PJ, CEIS, CNEP, CEPIM (5 bases)
 *   - `cgu/cnc-tipo2`  agentes públicos → ePAD, CGU-PAD, Banco de Sanções
 *
 * É CERTIDÃO, não lista: traz `codigo_controle`, `data_validade` e `datahora_emissao`, então
 * alimenta a tabela `certidoes` (validade → alertas de vencimento → re-emissão em 1 clique).
 * Contrato e smoke em `docs/provedores/infosimples/README.md` §4.4.
 *
 * DUAS REGRAS QUE NÃO PODEM SER "SIMPLIFICADAS":
 *
 * 1. **`612` aqui NÃO é "nada consta".** O nada consta chega DENTRO do `200`, em
 *    `bases_dados_consultas[].situacao`. O `612` ("Nenhum registro foi localizado com os parâmetros
 *    informados") significa que a origem não localizou o documento — a base trata como
 *    NAO_ENCONTRADA, e é por isso que esta família NÃO estende `FonteListaInfoSimples`.
 * 2. **O veredito é a CONJUNÇÃO das bases**, como no TRF unificada: basta uma `situacao` diferente
 *    de "Nada Consta" para a certidão ser Positiva — e o bloco diz QUAL base acusou, senão o
 *    usuário recebe um vermelho sem causa.
 *
 * `conseguiu_emitir_certidao_negativa = false` com todas as bases limpas NÃO vira "Positiva": pode
 * ser falha de emissão. Nesse caso o status é INDETERMINADO (mesma regra do `pref/sp/sao-paulo/iptu`).
 */
abstract class CguCncFonteBase extends FonteCertidaoInfoSimples
{
    use BasesConsultadas;

    public function pronta(): bool
    {
        return parent::pronta() && $this->validadaParaPublico();
    }

    protected function mapearSucesso(array $data): array
    {
        $itens = is_array($data['bases_dados_consultas'] ?? null) ? $data['bases_dados_consultas'] : [];
        // `url_detalhes` só vem nas bases do Portal da Transparência; CGU-PJ, ePAD, CGU-PAD e
        // Banco de Sanções trazem apenas nome e situação (confirmado nos smokes de 2026-07-29).
        $c = $this->classificarBases($itens, 'situacao', ['nome', 'situacao', 'url_detalhes']);
        $conseguiuEmitir = (bool) ($data['conseguiu_emitir_certidao_negativa'] ?? false);

        return [
            'status' => $this->statusConsolidado($c, $conseguiuEmitir),
            'certidao_codigo' => $data['codigo_controle'] ?? null,
            'emissao_data' => $this->dataDe($data['datahora_emissao'] ?? null),
            'datahora_emissao' => $data['datahora_emissao'] ?? null,
            'data_validade' => $data['data_validade'] ?? null,
            'conseguiu_emitir' => $conseguiuEmitir,
            'cpf_cnpj' => $data['cpf_cnpj'] ?? null,
            // Nome COMO A CGU O CONHECE — no smoke de 2026-07-29 veio diferente da razão social do
            // cadastro. É informativo: não identifica o alvo nem pode sobrescrever cadastro.
            'nome' => $data['consultado'] ?? null,
            'bases_consultadas' => $c['bases'],
            'total_bases' => count($c['bases']),
            'bases_com_apontamento' => $c['apontamentos'],
            // Base cuja resposta não bate com nenhum padrão conhecido. Fica visível de propósito:
            // é como a grafia real chega da produção sem chamada paga de descoberta.
            'bases_nao_classificadas' => $c['nao_classificadas'],
            'mensagem' => $data['mensagem'] ?? null,
        ];
    }

    /**
     * `datahora_emissao` vem como `d/m/Y H:i:s`; o `CertidaoRegistro` usa `DataBr::parse`, que só
     * reconhece `d/m/Y` puro (com a hora junto, o Carbon leria 16/12 como mês 16 e devolveria null,
     * fazendo a emissão virar "hoje"). Recorta a data.
     */
    private function dataDe(mixed $datahora): ?string
    {
        if (! is_string($datahora)) {
            return null;
        }

        return preg_match('#^(\d{2}/\d{2}/\d{4})#', trim($datahora), $m) === 1 ? $m[1] : null;
    }
}
