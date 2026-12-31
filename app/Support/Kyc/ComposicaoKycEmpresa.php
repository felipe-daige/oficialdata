<?php

namespace App\Support\Kyc;

use App\Services\Consultas\Fontes\Advocacia\PdpjProcessosFonte;
use InvalidArgumentException;

/**
 * Composição do KYC de empresa: quais fontes, em que ordem, e quanto cada uma pesa no preço.
 *
 * Cada bloco é uma parte que o cliente escolhe (o `cadastro` entra sempre). Os processos são um PDPJ
 * por tribunal na chave sem grau (`pdpj_processos_<sigla>`), que traz 1º e 2º grau na mesma chamada;
 * as `_g1`/`_g2` varreriam a mesma relação duas vezes.
 */
final class ComposicaoKycEmpresa
{
    /** Finalidade gravada na trilha quando o lote consulta o bureau de cobranças (fonte sensível). */
    public const FINALIDADE = 'KYC de cliente (prevenção à lavagem de dinheiro)';

    /** bloco => peso no preço do pacote. */
    public const BLOCOS = [
        'cadastro' => 0.0,
        'dividas' => 0.10,
        'cobrancas' => 0.40,
        'trabalhista' => 0.15,
        'processos' => 0.35,
    ];

    /** Partes cobradas: as quatro juntas são o pacote. */
    public const PARTES_PAGAS = ['dividas', 'cobrancas', 'trabalhista', 'processos'];

    private const FONTES_UNICAS = [
        'cadastro' => 'cadastro',
        'pgfn_devedores' => 'dividas',
        'quod_restritivo_acoes' => 'cobrancas',
        'cndt' => 'trabalhista',
    ];

    /**
     * @param  list<string>  $partes  vazio = todas
     * @return list<string>
     */
    public static function fontes(array $partes = []): array
    {
        if ($desconhecidas = array_diff($partes, array_keys(self::BLOCOS))) {
            throw new InvalidArgumentException('Parte desconhecida no KYC: '.implode(', ', $desconhecidas).'.');
        }

        $todas = [...array_keys(self::FONTES_UNICAS), ...PdpjProcessosFonte::chaves()];
        if ($partes === []) {
            return $todas;
        }

        return array_values(array_filter(
            $todas,
            fn (string $chave) => $chave === 'cadastro' || in_array(self::blocoDe($chave), $partes, true),
        ));
    }

    public static function blocoDe(string $chave): string
    {
        return self::FONTES_UNICAS[$chave]
            ?? (in_array($chave, PdpjProcessosFonte::chaves(), true)
                ? 'processos'
                : throw new InvalidArgumentException("Fonte '{$chave}' não faz parte do KYC."));
    }

    /**
     * Preço do pacote repartido por fonte, pelos pesos de {@see self::BLOCOS}. Fonte ausente da lista
     * não passa o peso às outras: a soma cai.
     *
     * @param  list<string>  $fontes
     * @return array<string, float>
     */
    public static function ratear(float $total, array $fontes): array
    {
        return self::ratearBlocos(array_map(fn (float $peso) => $total * $peso, self::BLOCOS), $fontes);
    }

    /**
     * Reparte o valor de cada bloco em partes iguais entre as fontes dele, em décimos de milésimo de
     * real (o centavo não divide os processos por tribunal). O resto fica na primeira fonte do bloco:
     * cada bloco fecha exato no próprio valor, e o piso de uma parte ({@see PrecoKyc}) vale para a
     * soma das fontes dela.
     *
     * @param  array<string, float>  $valores  bloco => R$
     * @param  list<string>  $fontes
     * @return array<string, float>
     */
    public static function ratearBlocos(array $valores, array $fontes): array
    {
        $porBloco = array_count_values(array_map(self::blocoDe(...), self::fontes()));
        $unidades = $exato = $somado = $primeira = [];
        foreach ($fontes as $chave) {
            $bloco = self::blocoDe($chave);
            $doBloco = (int) round(($valores[$bloco] ?? 0.0) * 10000);
            $unidades[$chave] = intdiv($doBloco, $porBloco[$bloco]);
            $exato[$bloco] = ($exato[$bloco] ?? 0.0) + $doBloco / $porBloco[$bloco];
            $somado[$bloco] = ($somado[$bloco] ?? 0) + $unidades[$chave];
            $primeira[$bloco] ??= $chave;
        }
        foreach ($primeira as $bloco => $chave) {
            $unidades[$chave] += (int) round($exato[$bloco]) - $somado[$bloco];
        }

        return array_map(fn (int $u) => $u / 10000.0, $unidades);
    }
}
