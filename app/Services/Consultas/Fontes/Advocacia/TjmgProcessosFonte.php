<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Fontes\FonteListaInfoSimples;

/**
 * TJMG — processos por parte, no PJe (`pje-consulta-publica.tjmg.jus.br`). Chamada única, sem
 * credencial.
 *
 * 🔴 **NÃO é certidão, e em Minas isso é a diferença que decide a venda.** O catálogo do provedor
 * não tem NENHUMA certidão cível ou criminal estadual de MG (varredura de 2026-08-23: o único slug
 * do TJMG é este). Quem procura "certidão do TJMG" encontra esta fonte e, sem o aviso, compra o
 * espelho da consulta pública achando que leva documento — exatamente o que aconteceu com o
 * `tjsp_primeiro_grau` em 2026-08-19 (lote 324). Por isso ela entra no grupo `processual`, que já
 * carrega o chip "Não é certidão" em toda a trilha de compra.
 *
 * Contrato colado do painel em 2026-08-23 (`docs/provedores/infosimples/README.md` §4.5): só
 * `token` é obrigatório; a busca aceita `cpf`, `cnpj`, `nome_parte`, `nome_advogado` ou
 * `numero_processo`. `data[0]` traz `lista_processos[]` **+ o drill de UM processo no mesmo nível**.
 *
 * ⚠️ **`lista_processos` é lista de NÚMEROS soltos**, como no TJSP 2º grau — a relação não diz nada
 * além do número. O detalhe que vem junto (classe, assunto, órgão julgador, polos, movimentações) é
 * de UM processo, e o contrato **não declara** que seja o primeiro da lista: no TJSP a relação e o
 * drill divergiam. Por isso vai para `processo_detalhado` e nunca é apresentado como "o primeiro".
 *
 * ⚠️ **Sem `total` e sem paginação no contrato** — `count()` da relação é a contagem honesta, e não
 * há como saber se o PJe truncou. Não prometer completude.
 *
 * 🔴 **Não implementa `FonteProcessual` de propósito.** O monitoramento de movimentações precisa
 * das movimentações de CADA processo do acervo, e esta fonte devolve as de um só por chamada —
 * declarar o contrato faria o `TribunalRouter` rotear o segmento `8.13` para uma fonte que não
 * consegue entregar, e o monitor de MG nasceria quebrado em silêncio. Cobrir MG no monitoramento
 * exige drill por número (1 chamada paga por processo), que é decisão de produto, não de classe.
 */
class TjmgProcessosFonte extends FonteListaInfoSimples
{
    /** Campos do drill preservados no bloco — subset enxuto do `data[0]`. */
    private const CAMPOS_DRILL = [
        'numero_processo', 'classe_judicial', 'assunto', 'data_distribuicao', 'jurisdicao',
        'orgao_julgador', 'processo_referencia', 'polo_ativo', 'polo_passivo', 'outros_interessados',
    ];

    public function chave(): string
    {
        return 'tjmg_processos';
    }

    public function slug(): string
    {
        return 'tribunal/tjmg/processo';
    }

    public function pronta(): bool
    {
        return parent::pronta() && $this->validadaParaPublico();
    }

    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.tjmg_processos', 1.00);
    }

    protected function chavesLista(): array
    {
        return ['lista_processos'];
    }

    /**
     * Campos do DRILL provam que a origem respondeu. Um alvo sem processo nenhum não traz
     * `lista_processos`, e sem estes sinais cairia em INDETERMINADO em vez de "nada consta".
     */
    protected function chavesSinalRelacao(): array
    {
        return ['numero_processo', 'classe_judicial', 'jurisdicao'];
    }

    protected function mapearSucesso(array $data): array
    {
        $bloco = parent::mapearSucesso($data);

        // A base converte escalar em `['descricao' => …]`; aqui o escalar É o número do processo, e
        // `descricao` faria a coluna sair rotulada como texto solto na tabela do resultado.
        if (isset($bloco['registros']) && is_array($bloco['registros'])) {
            $bloco['registros'] = array_map(
                fn ($r) => is_array($r) && array_keys($r) === ['descricao']
                    ? ['processo' => $r['descricao']]
                    : $r,
                $bloco['registros'],
            );
        }

        $drill = array_intersect_key($data, array_flip(self::CAMPOS_DRILL));
        if ($drill !== []) {
            $bloco['processo_detalhado'] = $drill;
        }

        return $bloco;
    }
}
