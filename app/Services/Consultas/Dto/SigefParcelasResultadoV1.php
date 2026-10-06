<?php

namespace App\Services\Consultas\Dto;

/** Relação comprovada da origem. Login/captcha/F5 nunca podem construir este DTO. */
final readonly class SigefParcelasResultadoV1
{
    private function __construct(
        public int $totalRegistros,
        public array $parcelas,
        public int $paginaAtual,
        public int $totalPaginas,
        public string $arquivoComprovante,
    ) {}

    public static function deRpa(array $r, string $documento, int $pagina): ?self
    {
        $estado = $r['estado'] ?? null;
        $total = $r['total_registros'] ?? null;
        $parcelas = $r['parcelas'] ?? null;
        $paginas = $r['total_paginas'] ?? null;
        $arquivo = $r['arquivo'] ?? null;

        if (! in_array($estado, ['SUCESSO', 'VAZIO'], true)
            || ($r['documento_consultado'] ?? null) !== $documento
            || ($r['pagina_atual'] ?? null) !== $pagina
            || ! is_int($total) || $total < 0
            || ! is_int($paginas) || $paginas < $pagina
            || ! is_array($parcelas) || ! array_is_list($parcelas)
            || ! is_string($arquivo)
            || ! preg_match('#^rpa/sigef/[a-zA-Z0-9-]+\.pdf$#D', $arquivo)) {
            return null;
        }

        if (($estado === 'VAZIO' && ($total !== 0 || $parcelas !== [] || $pagina !== 1 || $paginas !== 1))
            || ($estado === 'SUCESSO' && ($total === 0 || $parcelas === [] || count($parcelas) > $total))) {
            return null;
        }

        $vistos = [];
        foreach ($parcelas as $parcela) {
            $codigo = is_array($parcela) ? ($parcela['codigo_parcela'] ?? null) : null;
            if (! is_string($codigo)
                || ! preg_match('/^[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}$/iD', $codigo)
                || isset($vistos[strtolower($codigo)])
                || ($parcela['pagina'] ?? null) !== $pagina) {
                return null;
            }
            $vistos[strtolower($codigo)] = true;
        }

        return new self($total, $parcelas, $pagina, $paginas, $arquivo);
    }

    /** Mesmo data[0] que a fonte vigente já normaliza. */
    public function paraProvider(): array
    {
        return [
            'resultados' => $this->totalRegistros,
            'resultados_retornados' => count($this->parcelas),
            'paginas' => $this->totalPaginas,
            'paginas_retornadas' => 1,
            'parcelas' => $this->parcelas,
            'arquivo_rpa' => $this->arquivoComprovante,
        ];
    }
}
