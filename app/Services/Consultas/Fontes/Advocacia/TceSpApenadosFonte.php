<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Fontes\FonteListaInfoSimples;

/**
 * TCE-SP — Certidão de Apenados. Impedimentos aplicados pelo Tribunal de Contas do Estado de São
 * Paulo. Complementa o TCU (`tcu_cni_*`, federal) na diligência de licitação estadual/municipal
 * paulista: quem está apenado pelo TCE-SP não pode contratar com o poder público do estado.
 *
 * Contrato do painel InfoSimples, colado em 2026-07-29 (`docs/provedores/infosimples/README.md` §4) — NENHUMA
 * chamada externa foi feita para escrever esta classe:
 * - params: `cpf` **ou** `cnpj`, mais `tipo_certidao`. ⚠️ **O painel documenta 1 = licitação e
 *   2 = repasse, e o endpoint vivo faz o INVERSO** — ver a nota em `config/advocacia.php` (`tce_sp`)
 *   e os 2 smokes de 2026-07-30. Default nosso: **2**, que é o impedimento de licitar;
 * - `200` em `data[0]`: `impedimentos_licitacao_contrato_chamamento_celebracao[]`,
 *   `impedimentos_repasse[]`, `nada_consta` (**boolean nativo**), `mensagem`, `titulo`,
 *   `mensagem_documento_certificado`, `data_hora_documento_certificado_digitalmente`;
 * - `611` e `612` são **billable** no exemplo do painel;
 * - preço: R$ 0,24 + **R$ 0,04 de adicional por chamada** = R$ 0,28 de custo real. A venda segue no
 *   padrão de R$ 1,00 (decisão comercial separada do custo).
 *
 * ⚠️ **`tipo_certidao` é 1 chamada = 1 tipo.** O exemplo do painel mostra os dois arrays juntos, mas
 * o param existe justamente para escolher, e o contrato de `Fonte` é uma chamada. Buscar o outro
 * tipo seria uma segunda chamada paga: mesma regra da paginação sob demanda (nunca fan-out
 * automático). Default **2** — é o impedimento de licitar, o que interessa à diligência; o outro
 * tipo (repasse) atinge convênio e é decisão de produto, não de código.
 */
class TceSpApenadosFonte extends FonteListaInfoSimples
{
    public function chave(): string
    {
        return 'tce_sp_apenados';
    }

    public function slug(): string
    {
        return 'tce/sp/certidao-apenados';
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.tce_sp_apenados', 1.00);
    }

    public function pronta(): bool
    {
        return parent::pronta() && $this->validadaParaPublico();
    }

    /**
     * A origem indexa por CPF e por CNPJ (o param aceita os dois), mas o caminho PF só é vendido
     * depois de observado — `tiposPessoaComPfValidado()` mantém a fonte em PJ até o CPF entrar em
     * `advocacia.fontes_pf_liberadas`. Apenação de pessoa física existe (dirigente responsabilizado),
     * então o ramo PF é real, só não está provado.
     *
     * ⚠️ **PF liberado em 2026-08-24 SEM smoke pago**, por decisão do Felipe, para teste manual na
     * tela. Segue sem corpo real de CPF observado: a primeira consulta PF de produção é o teste, e
     * ela cobra. Voltando `606`/`607`, tirar a chave de `ADVOCACIA_FONTES_PF_LIBERADAS`.
     */
    public function aceitaPessoa(): array
    {
        return $this->tiposPessoaComPfValidado();
    }

    public function params(array $alvo): array
    {
        return parent::params($alvo) + [
            'tipo_certidao' => (string) config('advocacia.tce_sp.tipo_certidao', '1'),
        ];
    }

    /**
     * ⚠️ **A chave do array NÃO diz o tipo do apontamento.** O smoke de 2026-07-30 com
     * `tipo_certidao=2` devolveu a certidão de LICITAÇÃO (texto do PDF do TCE-SP) com o registro
     * dentro de `impedimentos_repasse` — o nome da chave segue a mesma inversão do param.
     *
     * Por isso lemos as DUAS chaves: o veredito passa a depender de haver registro, não de acertar
     * qual balde a origem escolheu. Não trocar por leitura de uma chave só.
     */
    protected function chavesLista(): array
    {
        return ['impedimentos_licitacao_contrato_chamamento_celebracao', 'impedimentos_repasse'];
    }

    /**
     * `nada_consta` é o sinal DESTA origem: a presença dele prova que o bloco foi respondido, mesmo
     * sem o array. Declarado aqui (e não com uma chamada própria a `relacaoAusente()`) porque o
     * guard da base roda dentro de `parent::mapearSucesso()` — chamar os dois indeterminaria pelo
     * `total`, que esta origem não devolve.
     */
    protected function chavesSinalRelacao(): array
    {
        return ['nada_consta', 'total'];
    }

    protected function camposResumo(): array
    {
        return [
            // Tipo 1 (licitação/contrato/chamamento/celebração).
            'nome_beneficiario',
            'cnpj_cpf',
            'processo',
            'orgao_apenador',
            'data_publicacao_sentenca',
            'data_transito_julgado',
            // Tipo 2 (repasse).
            'tipo_apenacao',
            'observacao',
            'data_inicio',
            'data_termino',
        ];
    }

    /**
     * O veredito sai do `nada_consta` NATIVO da origem cruzado com a relação, nas duas direções e
     * de forma assimétrica:
     *
     * | `nada_consta` | relação | veredito |
     * |---|---|---|
     * | qualquer | com itens | `Positiva` — item presente é apontamento, a flag não apaga |
     * | `true` | vazia/ausente | `Negativa` — a origem afirmou que nada consta |
     * | `false` | vazia/ausente | **`INDETERMINADO`** — diz que consta e não mostra o quê |
     * | ausente | vazia/ausente | **`INDETERMINADO`** — nada foi respondido |
     *
     * A 3ª linha é a lição do `MteCertidaoDebitosFonte` (flag ≠ veredito) e do `PgeSpCndtFonte`
     * (falha de emissão ≠ positiva): não dá para acusar sem o apontamento, nem certificar limpo
     * contra a própria flag da origem.
     */
    protected function mapearSucesso(array $data): array
    {
        // O guard de relação ausente roda aqui dentro, com `chavesSinalRelacao()` acima.
        $bloco = parent::mapearSucesso($data);

        if (($bloco['status'] ?? null) === 'INDETERMINADO') {
            return $bloco;
        }

        $nadaConsta = $data['nada_consta'] ?? null;

        // Origem afirma que CONSTA, mas não devolveu nenhum item: não conclui.
        if ($nadaConsta === false && ($bloco['total_registros'] ?? 0) === 0) {
            return [
                'status' => 'INDETERMINADO',
                'mensagem' => 'O TCE-SP indicou que consta apenação, mas não devolveu a relação de '
                    .'impedimentos: não é possível afirmar o que consta nem que nada consta.',
            ];
        }

        return $bloco + [
            'titulo' => $data['titulo'] ?? null,
            // Data/hora da certificação digital do documento — é o que dá fé do print, já que esta
            // origem não emite código de controle nem validade.
            'emissao_data' => $data['data_hora_documento_certificado_digitalmente'] ?? null,
            'tipo_certidao' => (string) config('advocacia.tce_sp.tipo_certidao', '1'),
        ];
    }
}
