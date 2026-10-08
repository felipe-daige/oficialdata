<?php

namespace App\Services\Relatorios;

class TermometroBens
{
    public function avaliar(array $oficiais, array $base, array $empresas, bool $completo): array
    {
        $bens = array_filter($oficiais, function ($b) {
            if (in_array($b['origem'] ?? '', ['Base privada', 'Base própria OficialData'], true)) {
                return false;
            }
            if (($b['tipo'] ?? '') === 'marca') {
                $situacao = mb_strtolower((string) data_get($b, 'detalhes.situacao', ''));

                return str_contains($situacao, 'registro') && (str_contains($situacao, 'vigor') || str_contains($situacao, 'concedido'));
            }

            return in_array($b['tipo'] ?? '', ['imovel_matriculado', 'imovel_uniao', 'imovel_rural', 'credito'], true);
        });
        $indicios = $base !== [] || collect($empresas)->contains(fn ($e) => (float) ($e['capital_social'] ?? 0) >= 100000 || ! empty($e['jucesp_ativa']));
        $faixa = $bens !== [] ? 'localizados' : ($indicios ? 'indicios' : ($completo ? 'nada' : 'inconclusivo'));

        return ['faixa' => $faixa, 'rotulo' => self::rotulo($faixa), 'contagens' => array_count_values(array_column(array_values($bens), 'tipo'))];
    }

    public static function rotulo(?string $faixa): string
    {
        return ['localizados' => 'Bens localizados', 'indicios' => 'Indícios', 'nada' => 'Nada localizado', 'inconclusivo' => 'Inconclusivo'][$faixa ?? ''] ?? 'Em apuração';
    }
}
