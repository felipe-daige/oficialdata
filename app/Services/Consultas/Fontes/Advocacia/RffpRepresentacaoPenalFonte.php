<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteSemComprovanteDaOrigem;
use App\Services\Consultas\Fontes\FonteListaInfoSimples;

/**
 * Receita Federal: representações fiscais para fins penais encaminhadas ao Ministério Público
 * Federal (RFFP), por CPF ou CNPJ. É a lista que a Receita publica de quem ela representou ao MPF
 * por crime contra a ordem tributária, contra a Previdência, contrabando ou descaminho, com o
 * processo, a unidade, a data do envio, os responsáveis (sócios e diretores, CPF mascarado) e a
 * tipificação do ilícito. A publicação cobre representações enviadas desde 14/11/2018.
 *
 * Empresa é pesquisada pela RAIZ do CNPJ (matriz e filiais), como a própria tela da Receita faz.
 * O cargo de quem responde aparece no registro, mas a pesquisa por CPF só acha o CONTRIBUINTE
 * representado, não quem consta como responsável da empresa.
 *
 * Provider `rfb_rffp` (`RfbRffpProvider`), sem custo e sem captcha. Achado chega com o PDF da
 * Receita, que vira o comprovante; o "nada consta" chega em texto, e o comprovante é o nosso
 * (`FonteSemComprovanteDaOrigem`). Doc: docs/provedores/receita-federal/rffp.md.
 */
class RffpRepresentacaoPenalFonte extends FonteListaInfoSimples implements FonteSemComprovanteDaOrigem
{
    public function chave(): string
    {
        return 'rfb_representacao_penal';
    }

    public function slug(): string
    {
        return 'receita-federal/rffp';
    }

    public function provider(): string
    {
        return 'rfb_rffp';
    }

    /** Sem revenda e sem token: só a liberação ao público. */
    public function pronta(): bool
    {
        return $this->validadaParaPublico();
    }

    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.rfb_representacao_penal', 1.00);
    }

    protected function chavesLista(): array
    {
        return ['registros'];
    }

    /** Cada item do `data[]` é uma representação (ver `RfbRffpProvider`). */
    protected function relacaoNoTopo(): bool
    {
        return true;
    }

    protected function camposResumo(): array
    {
        return [
            'contribuinte',
            'documento',
            'processo',
            'area',
            'unidade_receita',
            'encaminhamento',
            'data_encaminhamento',
            'responsaveis',
            'tipificacao',
            'ilicito',
            // Só no PDF que não se deixou ler (ver `RfbRffpProvider`).
            'descricao',
            'responsaveis_lista',
            'tipificacoes',
        ];
    }

    /**
     * Tabela do comprovante NOSSO. Só sai no "nada consta" (vazia, com a frase), porque o achado
     * chega com o PDF da Receita, que é o documento arquivado.
     */
    public function colunasComprovante(): array
    {
        return [
            'processo' => 'Processo',
            'documento' => 'Documento',
            'data_encaminhamento' => 'Encaminhada em',
            'tipificacao' => 'Tipificação',
        ];
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        $bloco = parent::normalizar($raw, $status);
        $dados = $bloco[$this->chave()] ?? null;

        if (! is_array($dados)) {
            return $bloco;
        }

        if ($status === 'nao_encontrado') {
            $dados['mensagem'] = 'A Receita Federal não tem representação fiscal para fins penais encaminhada ao '
                .'Ministério Público Federal para este documento (publicação desde 14/11/2018).';
        }

        if ($status === 'sucesso') {
            foreach (['pesquisa', 'periodo', 'emitido_em'] as $campo) {
                if (is_string($raw[$campo] ?? null) && $raw[$campo] !== '') {
                    $dados[$campo] = $raw[$campo];
                }
            }

            if (is_string($raw['comprovante_bytes_base64'] ?? null) && $raw['comprovante_bytes_base64'] !== '') {
                $dados['comprovante_bytes_base64'] = $raw['comprovante_bytes_base64'];
            }
        }

        $bloco[$this->chave()] = $dados;

        return $bloco;
    }

    protected function mensagemRelacao(int $total, bool $truncada): string
    {
        if ($total === 0) {
            return parent::mensagemRelacao($total, $truncada);
        }

        return $total === 1
            ? 'A Receita Federal encaminhou 1 representação fiscal para fins penais ao Ministério Público Federal.'
            : "A Receita Federal encaminhou {$total} representações fiscais para fins penais ao Ministério Público Federal.";
    }
}
