<?php

namespace App\Services\Investigacao;

use App\Support\Dinheiro;

final class CreditoEstudio
{
    public static function ehFonte(string $chave): bool
    {
        return in_array($chave, ['credito_score_pf', 'credito_score_pj'], true);
    }

    public static function ler(array $bloco): array
    {
        $faixa = $bloco['score_faixa'] ?? null;
        $score = is_numeric($bloco['score'] ?? null)
            ? ['valor' => (int) $bloco['score'], 'faixa' => is_string($faixa) ? $faixa : null]
            : null;
        $negativacoes = self::negativacoes($bloco);

        return compact('score', 'negativacoes') + self::resumo($score, $negativacoes);
    }

    public static function porCredor(array $registros): array
    {
        return DividaEstudio::porCredor($registros, 'debito');
    }

    public static function resumo(?array $score, ?array $negativacoes): array
    {
        $total = $negativacoes['total'] ?? 0;
        $protestos = $negativacoes['protestos'] ?? 0;
        $valor = $negativacoes['valor'] ?? null;
        $contagem = match (true) {
            $total > 0 => number_format($total, 0, ',', '.').($total === 1 ? ' Negativação' : ' Negativações'),
            $protestos > 0 => number_format($protestos, 0, ',', '.').($protestos === 1 ? ' Protesto Informado' : ' Protestos Informados'),
            default => null,
        };
        $destaque = match (true) {
            $total > 0 && $valor > 0 => 'R$ '.number_format($valor, 2, ',', '.'),
            $contagem !== null => $contagem,
            $negativacoes['nada'] ?? false => 'Nada Consta',
            default => 'Não Informado',
        };
        $apoio = implode(', ', array_filter([$contagem, $score !== null ? 'Score '.$score['valor'] : null]));

        return compact('destaque', 'apoio');
    }

    private static function negativacoes(array $bloco): ?array
    {
        $registros = [];
        foreach ((array) ($bloco['registros'] ?? []) as $r) {
            if (! is_array($r) || ! ($r = array_filter($r, 'is_scalar'))) {
                continue;
            }
            $registros[] = [
                // O bureau antepõe o código da praça ao credor.
                'credor' => preg_replace('#^[A-Z]{2}-[A-Z]{2,4}/(?=\S)#', '', trim((string) ($r['informante'] ?? ''))) ?: null,
                'valor' => Dinheiro::lerReais($r['valor'] ?? null),
                'debito' => $r['data_debito'] ?? null, 'inclusao' => $r['data_disponibilizacao'] ?? null,
                'base' => $r['praca'] ?? null, 'uf' => $r['uf'] ?? null,
            ];
        }
        $total = max((int) ($bloco['total_registros'] ?? $bloco['total'] ?? 0), count($registros));
        $protestos = max(0, (int) ($bloco['protestos_informados'] ?? 0));
        $nada = $total === 0 && $protestos === 0;
        $confirmado = $bloco['nada_consta'] ?? ((isset($bloco['total_registros']) || isset($bloco['total']))
            && mb_strtolower((string) ($bloco['status'] ?? '')) === 'negativa');
        if ($nada && $confirmado !== true) {
            return null;
        }
        usort($registros, fn ($a, $b) => ($b['valor'] ?? 0) <=> ($a['valor'] ?? 0));
        $valor = Dinheiro::lerReais($bloco['valor_total'] ?? null);

        return compact('nada', 'total', 'valor', 'protestos', 'registros');
    }
}
