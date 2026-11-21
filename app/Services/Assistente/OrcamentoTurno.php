<?php

namespace App\Services\Assistente;

/**
 * Teto de um turno do assistente: rodadas ao provedor, tempo de relógio e ferramentas executadas.
 * Esgotar o orçamento encerra o turno com o que já foi lido; nunca é erro.
 */
class OrcamentoTurno
{
    private int $rodadas = 0;

    private int $ferramentas = 0;

    private int $detalhesCatalogo = 0;

    private float $inicio;

    public function __construct(
        private readonly int $rodadasMax,
        private readonly int $segundosMax,
        private readonly int $ferramentasMax,
        private readonly int $detalhesCatalogoMax = 1,
    ) {
        $this->inicio = microtime(true);
    }

    /**
     * Abre um detalhe de grupo do catálogo se ainda couber no turno; conta quando abre.
     *
     * Teto PRÓPRIO, separado do de ferramentas: o cartão de um grupo é a peça mais longa da tela
     * (dezenas de linhas com preço, selo e requisito), e o turno que abria quatro deles virava
     * rolagem que ninguém lê — foi a reclamação de 09/11/2026. O panorama continua listando todos
     * os grupos, e a pessoa abre o que quiser clicando nele, sem gastar turno de IA.
     */
    public function podeDetalharCatalogo(): bool
    {
        if ($this->detalhesCatalogo >= $this->detalhesCatalogoMax) {
            return false;
        }
        $this->detalhesCatalogo++;

        return true;
    }

    /** Abre a próxima rodada se ainda houver rodada e tempo; conta a rodada quando abre. */
    public function podeOutraRodada(): bool
    {
        if ($this->rodadas >= $this->rodadasMax || $this->tempoEsgotado()) {
            return false;
        }
        $this->rodadas++;

        return true;
    }

    /** Segundos que ainda cabem no turno (nunca negativo). */
    public function segundosRestantes(): float
    {
        return max(0.0, $this->segundosMax - (microtime(true) - $this->inicio));
    }

    /** Timeout de uma chamada ao provedor: o que resta do turno, limitado ao teto da chamada; mínimo 1 s. */
    public function timeoutDaChamada(int $tetoChamada): int
    {
        return max(1, min($tetoChamada, (int) ceil($this->segundosRestantes())));
    }

    public function registrarFerramentas(int $quantas): void
    {
        $this->ferramentas += max(0, $quantas);
    }

    public function ferramentasRestantes(): int
    {
        return max(0, $this->ferramentasMax - $this->ferramentas);
    }

    /** Verdadeiro quando a rodada em curso é a última, ou o tempo ou as ferramentas acabaram: sem novas ferramentas. */
    public function esgotou(): bool
    {
        return $this->motivo() !== null;
    }

    public function motivo(): ?string
    {
        return match (true) {
            $this->tempoEsgotado() => 'tempo',
            $this->ferramentas >= $this->ferramentasMax => 'ferramentas',
            $this->rodadas >= $this->rodadasMax => 'rodadas',
            default => null,
        };
    }

    private function tempoEsgotado(): bool
    {
        return microtime(true) - $this->inicio > $this->segundosMax;
    }
}
