<?php

namespace App\Support\Reports;

/** Campos da ficha PDF derivados exclusivamente do registro recebido, sem consultas. */
final class FichaEmpresaPdf
{
    public static function campos(array $empresa): array
    {
        $capital = $empresa['capital_social'] ?? null;
        $endereco = $empresa['endereco'] ?? null;
        if (is_array($endereco)) {
            $endereco = implode(', ', array_filter([
                trim(($endereco['tipo_logradouro'] ?? '').' '.($endereco['logradouro'] ?? '')),
                $endereco['numero'] ?? null, $endereco['bairro'] ?? null,
                implode(' / ', array_filter([$endereco['municipio'] ?? '', $endereco['uf'] ?? ''])),
                $endereco['cep'] ?? null,
            ]));
        }
        $descricao = fn ($valor) => is_array($valor) ? ($valor['descricao'] ?? $valor['codigo'] ?? null) : $valor;

        return array_filter([
            'Nome fantasia' => $empresa['nome_fantasia'] ?? null,
            'Situação cadastral' => $empresa['situacao_cadastral'] ?? $empresa['situacao'] ?? null,
            'Vínculo do consultado' => $empresa['qualificacao_descricao'] ?? $empresa['qualificacao'] ?? null,
            'Entrada no quadro' => self::data($empresa['data_entrada'] ?? null),
            'Capital social' => is_numeric($capital) ? 'R$ '.number_format((float) $capital, 2, ',', '.') : $capital,
            'Natureza jurídica' => $descricao($empresa['natureza_juridica'] ?? null),
            'Porte' => $descricao($empresa['porte'] ?? null),
            'Abertura' => self::data($empresa['data_inicio_atividade'] ?? null),
            'Atividade principal' => $descricao($empresa['cnae_principal'] ?? null),
            'Endereço' => $endereco,
            'Localidade' => implode(' / ', array_filter([$empresa['municipio'] ?? '', $empresa['uf'] ?? ''])),
        ], fn ($valor) => $valor !== null && $valor !== '' && $valor !== []);
    }

    public static function data(?string $valor): ?string
    {
        if (! $valor || ! preg_match('/^\d{4}-\d{2}-\d{2}/', $valor)) {
            return $valor;
        }
        try {
            return \Carbon\Carbon::parse($valor)->format('d/m/Y');
        } catch (\Throwable) {
            return $valor;
        }
    }
}
