<?php

namespace App\Support\Reports;

use App\Support\Documento;

/** Apresentação dos fatos já recebidos; não consulta fontes nem determina propriedade. */
final class ResumoBensPdf
{
    public const TIPOS = [
        'imovel_matriculado' => 'Matrículas vinculadas',
        'imovel_uniao' => 'Imóveis da União',
        'imovel_rural' => 'Parcelas rurais',
        'imovel_iptu' => 'Imóveis no IPTU',
        'marca' => 'Marcas',
        'credito' => 'Valores a receber',
    ];

    public static function situacao(?string $situacao): string
    {
        return match ($situacao) {
            'positiva' => 'Com registros',
            'negativa' => 'Sem registros',
            'nao_respondeu' => 'Sem resposta',
            'nao_consultada' => 'Não consultado',
            'indeterminada' => 'Sem conclusão',
            default => 'Situação não informada',
        };
    }

    public static function montar(array $bens, array $empresas, array $fontes): array
    {
        $bensEmpresas = collect($empresas)->flatMap(fn ($empresa) => $empresa['bens'] ?? []);
        $contagens = [];
        foreach (self::TIPOS as $tipo => $rotulo) {
            $alvo = collect($bens)->where('tipo', $tipo)->count();
            $rede = $bensEmpresas->where('tipo', $tipo)->count();
            if ($alvo + $rede > 0) {
                $contagens[] = ['rotulo' => $rotulo, 'alvo' => $alvo, 'empresas' => $rede];
            }
        }
        $pendencias = collect($fontes)
            ->reject(fn ($fonte) => in_array($fonte['situacao'] ?? null, ['positiva', 'negativa'], true))
            ->groupBy(fn ($fonte) => json_encode([$fonte['fonte'], $fonte['situacao'] ?? null]))
            ->map(function ($grupo) {
                $fonte = $grupo->first();
                $ufs = $grupo->pluck('uf')->filter()->unique()->implode(', ');

                return $fonte['fonte'].($ufs !== '' ? ' ('.$ufs.')' : '').' - '.self::situacao($fonte['situacao'] ?? null);
            })->values()->all();
        $pendenciasEmpresas = collect($empresas)->flatMap(fn ($empresa) => $empresa['fontes'] ?? [])
            ->reject(fn ($fonte) => in_array($fonte['situacao'] ?? null, ['positiva', 'negativa'], true))->count();

        return ['contagens' => $contagens, 'pendencias' => $pendencias, 'pendencias_empresas' => $pendenciasEmpresas];
    }

    /** Identidade normalizada apenas para comparar; a exibição usa documento-pdf. */
    public static function outrasParticipacoes(array $vinculos, array $empresas): array
    {
        $documento = fn ($empresa) => Documento::normalizar((string) ($empresa['cnpj'] ?? $empresa['documento'] ?? ''));
        $pesquisadas = array_filter(array_map($documento, $empresas));

        return array_values(array_filter($vinculos, fn ($vinculo) => ! in_array($documento($vinculo), $pesquisadas, true)));
    }
}
