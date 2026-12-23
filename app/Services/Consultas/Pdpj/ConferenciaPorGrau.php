<?php

namespace App\Services\Consultas\Pdpj;

/**
 * O total do PDPJ é do tribunal inteiro. Só uma varredura íntegra pode atestar a ausência em um grau.
 * A adesão é por tribunal e grau homologados em PdpjProcessosFonte::confereRelacaoPorGrau().
 */
final class ConferenciaPorGrau
{
    private ?int $total = null;

    private array $vistos = [];

    private array $cursores = [];

    private bool $parcial = false;

    /** Grau nulo confere a consulta combinada de primeiro e segundo graus. */
    public function __construct(private readonly string $sigla, private readonly ?int $grau) {}

    /** Antes de ler a sigla ou o número, rejeita alterações no formato da resposta. */
    public function estruturaValida(array $corpo): bool
    {
        if (! array_is_list($corpo['content'])
            || (isset($corpo['numberOfElements']) && ! in_array($corpo['numberOfElements'], [count($corpo['content']), (string) count($corpo['content'])], true))) {
            return false;
        }
        foreach ($corpo['content'] as $item) {
            if (! is_string($item['numeroProcesso'] ?? null) || trim($item['numeroProcesso']) === '' || ! is_string($item['siglaTribunal'] ?? '')) {
                return false;
            }
            foreach ((array) ($item['tramitacoes'] ?? []) as $t) {
                if (! is_string($t['tribunal']['sigla'] ?? '')) {
                    return false;
                }
            }
        }

        return true;
    }

    /** A sigla do processo não prova qual tribunal julgou cada recurso. */
    public function tramitacoes(array $item): array
    {
        $numero = $item['numeroProcesso'];
        if (isset($this->vistos[$numero])) {
            $this->parcial = true;
        }
        $this->vistos[$numero] = true;

        $doGrau = [];
        $tribunalConfirmado = false;
        foreach ((array) ($item['tramitacoes'] ?? []) as $tramitacao) {
            $sigla = $tramitacao['tribunal']['sigla'] ?? null;
            if (! is_string($sigla) || trim($sigla) === '') {
                $this->parcial = true;

                continue;
            }
            if (strtoupper($sigla) !== $this->sigla) {
                continue;
            }
            $tribunalConfirmado = true;
            $grau = $tramitacao['grau']['numero'] ?? null;
            if (! in_array($grau, [1, '1', 2, '2'], true)) {
                $this->parcial = true;
            } elseif ($this->grau === null || (int) $grau === $this->grau) {
                $doGrau[] = $tramitacao;
            }
        }
        if (! $tribunalConfirmado) {
            $this->parcial = true;
        }

        return $doGrau;
    }

    /** Uma página curta, por si só, não comprova o fim da relação. */
    public function proximoCursor(array $corpo): ?string
    {
        $total = filter_var($corpo['total'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        $this->total ??= $total === false ? null : $total;
        if ($total === false || $this->total !== $total || count($this->vistos) > $total) {
            $this->parcial = true;

            return null;
        }
        if (count($this->vistos) === $total) {
            return null;
        }

        $partes = $corpo['searchAfter'] ?? null;
        if ($corpo['content'] === [] || ! is_array($partes) || ! array_is_list($partes) || $partes === []
            || array_filter($partes, fn ($p) => ! (is_string($p) || is_int($p)) || trim((string) $p) === '')) {
            $this->parcial = true;

            return null;
        }
        $cursor = implode(',', $partes);
        // Mesmo contrato do atendente PDPJ. Um cursor malformado não justifica novo pedido.
        if (! preg_match('/^[\w.,:-]{1,400}$/D', $cursor) || isset($this->cursores[$cursor])) {
            $this->parcial = true;

            return null;
        }
        $this->cursores[$cursor] = true;

        return $cursor;
    }

    public function parcial(): bool
    {
        return $this->parcial;
    }
}
