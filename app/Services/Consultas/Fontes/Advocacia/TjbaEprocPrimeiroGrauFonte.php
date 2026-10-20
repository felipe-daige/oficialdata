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

    /**
     * Só o sequencial que NASCE aqui (`5…`), mais o sistema explícito (base).
     *
     * Reconhecer qualquer número valia enquanto o eproc era a única fonte vendável do TJBA. Com PJe
     * e Projudi no ar, ele ficava com todo número por ser o primeiro registrado — e a busca por
     * número no eproc só sabe dizer `sucesso` ou `retry`, então a cadeia de outros sistemas nunca
     * chegava ao PJe. Medido em 19/10/2026 (u583): sete processos PJe `80…` monitorados acabaram em
     * "o tribunal não respondeu"; o PJe 1º grau achou o primeiro no smoke pago do mesmo dia.
     *
     * Base do dígito: o Decreto Judiciário 835/2025 restringe o eproc à competência delegada (piloto
     * INSS), todo número eproc TJBA medido é `5…` (vara 0229, ver smokes) e o PJe numera `8…`.
     */
    protected function prefixosDoSequencial(): array
    {
        return ['5'];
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
