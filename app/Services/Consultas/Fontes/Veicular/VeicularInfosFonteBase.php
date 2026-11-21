<?php

namespace App\Services\Consultas\Fontes\Veicular;

use App\Services\Consultas\Fontes\FonteAppConsultaAiBase;

/**
 * Base das veiculares por PLACA da AppConsultaAi cujo `data` vem como `Infos[]`: cada item traz
 * `{Result, Status, Data: {<Seção>: ...}}`. Junta as seções encontradas num mapa `Seção => payload`
 * e entrega a `resumir()` da fonte. Item `Data` vazio (`[]`) ou não encontrado é ignorado; sem
 * nenhuma seção, ou com tudo `null` depois do resumo, o desfecho é INDETERMINADO (a origem calou —
 * nunca "nada consta"). Seção ausente fica `null`, nunca `false`. O `html` da origem jamais é
 * repassado.
 */
abstract class VeicularInfosFonteBase extends FonteAppConsultaAiBase
{
    /** Seções que carregam dados de PESSOA e só saem em fonte que existe para isso. */
    protected const SECOES_DE_PESSOA = ['NationalBase', 'CurrentOwner', 'NaturalPersonId'];

    /** Allowlist de campos escalares de veículo/ocorrência para fontes sem amostra (`genericas`). */
    protected const CAMPOS_DE_VEICULO = [
        'Plate', 'Chassi', 'Renavam', 'BrandModel', 'Brand', 'Model', 'ModelYear', 'FabricationYear',
        'VehicleColor', 'Fuel', 'VehicleType', 'Date', 'Description', 'Title', 'Status', 'Type',
        'Occurrence', 'Restrictions', 'Court', 'Judiciary', 'Proccess', 'Infringement', 'InfringementAuto',
        'InfringementDate', 'ActuatingOrgan', 'Recall', 'RecallDate', 'Campaign', 'Score', 'Grade',
    ];

    /** @param array<string, mixed> $secoes */
    abstract protected function resumir(array $secoes): array;

    protected function entrada(): string
    {
        return self::ENTRADA_PLACA;
    }

    protected function mapearSucesso(array $data): array
    {
        $secoes = [];
        foreach (is_array($data['Infos'] ?? null) ? $data['Infos'] : [] as $info) {
            if (! is_array($info) || ! is_array($info['Data'] ?? null) || $info['Data'] === []) {
                continue;
            }
            if (isset($info['Result']) && strcasecmp(trim((string) $info['Result']), 'Encontrado') !== 0) {
                continue;
            }
            foreach ($info['Data'] as $nome => $payload) {
                $secoes[(string) $nome] = $payload;
            }
        }

        $resumo = $secoes === [] ? [] : $this->resumir($secoes);
        if (array_filter($resumo, fn ($v) => $v !== null) === []) {
            return ['status' => 'INDETERMINADO', 'mensagem' => 'A origem respondeu sem dados desta consulta.'];
        }

        return ['status' => 'Positiva'] + $resumo;
    }

    /**
     * Linhas de uma seção em lista, só com os campos pedidos (`saida => Entrada`). `null` quando a
     * seção não veio.
     *
     * @param  array<string, string>  $mapa
     */
    protected function linhas(mixed $lista, array $mapa): ?array
    {
        if (! is_array($lista)) {
            return null;
        }
        $out = [];
        foreach (array_is_list($lista) ? $lista : [$lista] as $linha) {
            if (is_array($linha)) {
                $out[] = $this->campos($linha, $mapa);
            }
        }

        return $out;
    }

    /** @param array<string, string> $mapa */
    protected function campos(array $linha, array $mapa): array
    {
        $r = [];
        foreach ($mapa as $saida => $entrada) {
            $r[$saida] = $this->texto($linha[$entrada] ?? null);
        }

        return $r;
    }

    /** Bool só quando a origem disse; ausente/`null` fica `null`. */
    protected function flag(mixed $v): ?bool
    {
        return is_bool($v) ? $v : null;
    }

    /**
     * Resumo genérico (fonte sem amostra): cada seção vira linhas só com campos escalares, sem
     * `html` e sem as seções de pessoa.
     *
     * @param  array<string, mixed>  $secoes
     */
    protected function genericas(array $secoes, array $exceto = self::SECOES_DE_PESSOA): array
    {
        $out = [];
        foreach ($secoes as $nome => $payload) {
            if (in_array($nome, $exceto, true) || ! is_array($payload) || $payload === []) {
                continue;
            }
            $itens = array_is_list($payload) ? $payload : [$payload];
            $out[$nome] = array_values(array_filter(array_map(function ($i) {
                if (! is_array($i)) {
                    return null;
                }

                // Fail-closed: só campos de VEÍCULO/ocorrência já vistos; o resto é descartado.
                return array_filter(
                    array_map(fn ($v) => is_scalar($v) ? $this->texto($v) : null, array_intersect_key($i, array_flip(self::CAMPOS_DE_VEICULO))),
                    fn ($v) => $v !== null,
                );
            }, array_slice($itens, 0, 50)), fn ($l) => $l !== null && $l !== []));
        }

        return $out === [] ? [] : ['secoes' => $out];
    }
}
