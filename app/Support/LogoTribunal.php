<?php

namespace App\Support;

use App\Support\Monitoramento\TribunalCnj;

/**
 * Logo de um tribunal pela sigla (ou pela chave da fonte), dos arquivos locais de `config/orgaos.php`.
 *
 * Uma regra só para três lugares: o `<x-logo-tribunal>` (Blade), o drawer "Colar vários" (JS, via
 * `mapa()`) e o mapa do acompanhamento da colagem (no retrato do `AcompanhamentoColagem`).
 * - `orgaos.tribunais` vence `orgaos.marcas` (lá moram fundo e janela do símbolo de quem precisa);
 * - TRT sem marca própria usa o símbolo nacional da Justiça do Trabalho;
 * - TRF sem marca própria usa o símbolo da Justiça Federal (CJF).
 *
 * Spec: docs/produtos/monitoramento-processos/colar-varios-cnj-conferencia.md
 */
final class LogoTribunal
{
    /**
     * @return array{codigo: string, logo: string, fundo: string, simbolo_largura: ?int}|null
     */
    public static function para(?string $sigla, string $chave = ''): ?array
    {
        $codigo = strtolower((string) preg_replace('/[^a-zA-Z0-9]/', '', (string) $sigla));
        if ($codigo === '' && preg_match('/^((?:tj[a-z]{2,3}|tr[ft]\d{1,2}|stj|stf|tst))(?:_|$)/i', $chave, $match)) {
            $codigo = strtolower($match[1]);
        }
        if ($codigo === '') {
            return null;
        }

        $marca = config('orgaos.tribunais.'.$codigo) ?: config('orgaos.marcas.'.$codigo);
        if (! $marca && preg_match('/^trt\d{1,2}$/', $codigo)) {
            $marca = config('orgaos.tribunais.justica_trabalho');
        }
        if (! $marca && preg_match('/^trf[1-6]$/', $codigo)) {
            $marca = config('orgaos.marcas.cjf');
        }
        if (empty($marca['logo']) || ! is_string($marca['logo'])) {
            return null;
        }

        return [
            'codigo' => strtoupper($codigo),
            'logo' => $marca['logo'],
            'fundo' => is_string($marca['fundo'] ?? null) ? $marca['fundo'] : '#ffffff',
            'simbolo_largura' => isset($marca['simbolo_largura']) ? (int) $marca['simbolo_largura'] : null,
        ];
    }

    /**
     * Sigla → logo de todos os tribunais do mapa CNJ que têm logo, para o navegador (caminho a
     * partir da raiz, sem domínio).
     *
     * @return array<string, array{logo: string, fundo: string, simbolo_largura: ?int}>
     */
    public static function mapa(): array
    {
        return self::mapaDe(TribunalCnj::siglas());
    }

    /**
     * Sigla → logo só das siglas pedidas (as que têm logo), no formato do navegador.
     *
     * @param  iterable<?string>  $siglas
     * @return array<string, array{logo: string, fundo: string, simbolo_largura: ?int}>
     */
    public static function mapaDe(iterable $siglas): array
    {
        $mapa = [];
        foreach ($siglas as $sigla) {
            if (! is_string($sigla) || $sigla === '' || isset($mapa[$sigla])) {
                continue;
            }
            $marca = self::para($sigla);
            if ($marca !== null) {
                $mapa[$sigla] = ['logo' => '/'.ltrim($marca['logo'], '/'), 'fundo' => $marca['fundo'], 'simbolo_largura' => $marca['simbolo_largura']];
            }
        }

        return $mapa;
    }
}
