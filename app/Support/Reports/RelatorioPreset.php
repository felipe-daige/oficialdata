<?php

namespace App\Support\Reports;

/**
 * Um modelo de exportação (PDF/planilha) por vertical. Value object só-leitura —
 * quem monta é sempre `RelatorioPresetRegistry`.
 */
final class RelatorioPreset
{
    public function __construct(
        public readonly string $slug,
        public readonly string $label,
        public readonly bool $comFiscal,
    ) {}
}
