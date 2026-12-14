<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * Índice da lista de distribuição do eproc do TJSP, UM grau (Felipe, 01/12/2026: consultas sempre
 * separadas em 1º e 2º grau, cada uma cobrada). O índice (`eproc_distribuicoes`) já guarda o grau de
 * cada linha; a fonte fixa o grau nos parâmetros, e o `IndiceDistribuicaoProvider` filtra.
 *
 * Substitui a combinada (`TjspEprocDistribuicaoFonte`) na vitrine e na vigilância da parte: a
 * vigilância de cada grau lê o índice do grau dela, em vez de trazer os dois graus em toda vigilância.
 * A combinada segue registrada, fora da liberação, para os resultados antigos continuarem abrindo.
 */
abstract class TjspEprocDistribuicaoPorGrauFonteBase extends TjspEprocDistribuicaoFonte
{
    abstract protected function grau(): int;

    public function chave(): string
    {
        return 'tjsp_eproc_distribuicao_'.str_replace('-', '_', $this->caderno());
    }

    protected function caderno(): string
    {
        return $this->grau() === 2 ? 'segundo-grau' : 'primeiro-grau';
    }

    public function grausAtendidos(): array
    {
        return [$this->grau()];
    }

    /** O grau é o da fonte, nunca o do alvo. */
    public function params(array $alvo): array
    {
        return ['grau' => $this->grau()] + parent::params(['grau' => $this->grau()] + $alvo);
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        $bloco = parent::normalizar($raw, $status);

        if (isset($bloco[$this->chave()]['mensagem'])) {
            $outro = $this->grau() === 1 ? 2 : 1;
            $bloco[$this->chave()]['mensagem'] .= " Só distribuições do {$this->grau()}º grau; o {$outro}º grau é outra consulta.";
        }

        return $bloco;
    }
}
