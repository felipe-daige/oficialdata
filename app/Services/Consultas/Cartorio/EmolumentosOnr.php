<?php

namespace App\Services\Consultas\Cartorio;

/**
 * Emolumentos MEDIDOS de visualização de matrícula e certidão de inteiro teor, município a município,
 * na tabela pública do RI Digital — e o piso nacional que sai deles.
 *
 * 🔴 Existe porque o "a partir de" mentia (2026-09-24). O piso da certidão era UM cartório medido
 * (Taquaritinga/SP, R$ 76,98 de emolumento → "a partir de R$ 96,83") e a mesma certidão custa
 * R$ 57 de emolumento no MS; o da visualização vinha de 3 praças escolhidas para mostrar a FAIXA
 * (BH, SP, RJ), não o mínimo. Piso que não é o mínimo não é piso. Este arquivo é a varredura dos
 * 3.369 municípios, e o piso é o menor valor que ela achou — com a praça e a data ao lado.
 *
 * Gerado por `php artisan onr:medir-emolumentos` em `dados/emolumentos-onr.php`, por UF.
 */
class EmolumentosOnr
{
    public const SERVICOS = [
        'visualizacao' => ['servico' => CotacaoRiDigital::SERVICO_VISUALIZACAO, 'tipo' => null],
        'certidao' => [
            'servico' => CotacaoRiDigital::SERVICO_CERTIDAO,
            'tipo' => \App\Services\Consultas\Fontes\Advocacia\RegistradoresCertidaoFonte::TIPO_INTEIRO_TEOR,
        ],
    ];

    public static function arquivo(): string
    {
        return __DIR__.'/dados/emolumentos-onr.php';
    }

    /**
     * @return array<string, array{medido_em: string, municipios: array<string, array{visualizacao: ?float, certidao: ?float}>}>
     */
    public static function ufs(): array
    {
        static $cache = null;

        if ($cache === null) {
            $cache = is_file(static::arquivo()) ? (array) ((require static::arquivo())['ufs'] ?? []) : [];
        }

        return $cache;
    }

    /**
     * O menor emolumento medido no país para o serviço, com onde e quando. `null` enquanto não houver
     * medição — quem chama decide o que fazer, nunca inventar.
     *
     * @param  'visualizacao'|'certidao'  $servico
     * @return array{valor: float, municipio: string, uf: string, medido_em: string, municipios_medidos: int}|null
     */
    public static function piso(string $servico): ?array
    {
        static $memo = [];

        return array_key_exists($servico, $memo) ? $memo[$servico] : ($memo[$servico] = static::calcularPiso($servico));
    }

    /** @return array{valor: float, municipio: string, uf: string, medido_em: string, municipios_medidos: int}|null */
    private static function calcularPiso(string $servico): ?array
    {
        $piso = null;
        $medidos = 0;

        foreach (static::ufs() as $uf => $dados) {
            foreach ((array) ($dados['municipios'] ?? []) as $municipio => $valores) {
                $valor = $valores[$servico] ?? null;
                if (! is_numeric($valor) || (float) $valor <= 0) {
                    continue;
                }

                $medidos++;
                if ($piso === null || (float) $valor < $piso['valor']) {
                    $piso = [
                        'valor' => (float) $valor,
                        'municipio' => (string) $municipio,
                        'uf' => (string) $uf,
                        'medido_em' => (string) ($dados['medido_em'] ?? ''),
                    ];
                }
            }
        }

        return $piso === null ? null : $piso + ['municipios_medidos' => $medidos];
    }
}
