<?php

namespace Tests\Support;

use App\Services\Consultas\Contracts\Fonte;
use App\Services\Consultas\Contracts\FonteComDiagnostico;

/**
 * Fonte de mentira com `FonteComDiagnostico` configurável, para exercitar o resolver e o veto de
 * reconsulta sem depender de uma fonte REAL — que amanhã pode ganhar ou perder um override e
 * derrubar um teste que não é sobre ela.
 */
class FonteDiagnosticoFake implements Fonte, FonteComDiagnostico
{
    /** @param array<int, array<string, mixed>> $diagnosticos código => diagnóstico */
    public function __construct(
        private string $chave,
        private array $diagnosticos = [],
        private float $custo = 1.0,
    ) {}

    public function chave(): string
    {
        return $this->chave;
    }

    public function fornece(): array
    {
        return [];
    }

    public function provider(): string
    {
        return 'infosimples';
    }

    public function slug(): string
    {
        return 'teste/'.$this->chave;
    }

    public function slugPara(array $alvo): string
    {
        return $this->slug();
    }

    public function params(array $alvo): array
    {
        return [];
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        return [];
    }

    public function custoCreditos(): float
    {
        return $this->custo;
    }

    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    public function pronta(): bool
    {
        return true;
    }

    public function aplicavelPara(array $alvo): bool
    {
        return true;
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return '';
    }

    public function diagnosticoDe(int $codigo, array $raw = []): ?array
    {
        return $this->diagnosticos[$codigo] ?? null;
    }
}
