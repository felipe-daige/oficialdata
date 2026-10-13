<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteReconheceNumero;

/** TJBA: implantação gradativa, 1º grau. Contrato: docs/provedores/tjba/sistemas.md. */
class TjbaEprocPrimeiroGrauFonte extends EprocProcessosFonteBase implements FonteReconheceNumero
{
    public function chave(): string
    {
        return 'tjba_eproc_primeiro_grau';
    }

    protected function tribunal(): string
    {
        return 'tjba';
    }

    protected function caderno(): string
    {
        return 'primeiro-grau';
    }

    protected function estadoPorExtenso(): string
    {
        return 'da Bahia';
    }

    public function tribunaisAtendidos(): array
    {
        return ['8.05'];
    }

    public function grausAtendidos(): array
    {
        return [1];
    }

    public function aceitaBuscaPorOab(): bool
    {
        return true;
    }

    // Nenhuma heurística de sequencial: consultar o acervo atual por número, ou sistema explícito.
    public function reconheceNumero(string $numeroCnj, ?string $sistema = null): bool
    {
        return $sistema === null || $sistema === 'eproc';
    }

    public function params(array $alvo): array
    {
        $params = parent::params($alvo);
        if (empty($params['processo']) && empty($params['documento']) && empty($params['oab'])) {
            unset($params['alvo_nome']);
            $params['nome_parte'] = trim((string) ($alvo['nome_parte'] ?? $alvo['nome'] ?? $alvo['razao_social'] ?? ''));
        }

        return $params;
    }

    public function aplicavelPara(array $alvo): bool
    {
        $params = $this->params($alvo);

        return ! empty($params['processo']) || ! empty($params['documento']) || ! empty($params['oab']) || ! empty($params['nome_parte']);
    }

    protected function chavesExtras(): array
    {
        return array_merge(parent::chavesExtras(), ['busca_nominal', 'identidade_confirmada', 'candidatos_nominais']);
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        $saida = parent::normalizar($raw, $status);
        $saida[$this->chave()]['mensagem'] = trim(($saida[$this->chave()]['mensagem'] ?? '').' Implantação gradativa: cobre somente o acervo disponível no eproc do TJBA.');
        if ($raw['data'][0]['busca_nominal'] ?? false) {
            $saida[$this->chave()]['mensagem'] .= ' Busca por nome: confirme a identidade das partes; homônimos podem aparecer.';
        }

        return $saida;
    }
}
