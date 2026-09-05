<?php

namespace App\Services\Rpa\Dto;

use App\Services\Rpa\EstadoLeitura;

/**
 * Um item de `ResultadoConsulta[]` — a ocorrência de um cartório (contrato oficial em
 * docs/plataforma/rpa/onr-ridigital.md §1.3).
 */
final class OcorrenciaPesquisaPrevia
{
    /** `QtdeOcorrencias`: 1 = tem · 0 = não tem · **-1 = erro na pesquisa**. */
    public const QTDE_ERRO = -1;

    public function __construct(
        /** `IDCartorio` / `NomeCartorio` — a serventia da ocorrência. */
        public readonly ?int $idCartorio,
        public readonly ?string $nomeCartorio,

        /**
         * `Matricula` — O ACHADO. Alimenta `bens_encontrados` e o encadeamento para a matrícula.
         *
         * 🔴 `null` quando o portal devolveu "matrícula não informada" — o que NÃO é o mesmo que
         * "não tem". Na prévia isso obriga a Pesquisa Qualificada, que cobra de novo.
         */
        public readonly ?string $matricula,

        /**
         * `UltimaAtualizacao` — a medida de COBERTURA daquele cartório. É o que permite declarar
         * alcance real em vez de prometer no vazio.
         *
         * O RPA provavelmente não consegue raspar isto (§4 do doc do alvo): então é `null`, e null
         * aqui significa "não sabemos até quando este cartório está atualizado".
         */
        public readonly ?string $ultimaAtualizacao,

        /** `QtdeOcorrencias`. `null` = o RPA não conseguiu ler o número — nunca `0`. */
        public readonly ?int $qtdeOcorrencias,
    ) {}

    /**
     * 🔴 O ponto inteiro da invariante 1, aplicado a UMA ocorrência.
     *
     * `-1` é erro DECLARADO pela origem, e `null` é erro NOSSO (não conseguimos ler). Os dois são
     * `FALHA`. Só `0` — o zero que a origem afirmou — pode virar `VAZIO`.
     */
    public function estado(): EstadoLeitura
    {
        if ($this->qtdeOcorrencias === null || $this->qtdeOcorrencias === self::QTDE_ERRO) {
            return EstadoLeitura::FALHA;
        }

        return EstadoLeitura::deMarcadores(
            marcadorPositivo: $this->qtdeOcorrencias > 0,
            textoNenhumaOcorrencia: $this->qtdeOcorrencias === 0,
        );
    }

    /** @param array<string, mixed> $bruto */
    public static function deArray(array $bruto): self
    {
        return new self(
            idCartorio: isset($bruto['IDCartorio']) ? (int) $bruto['IDCartorio'] : null,
            nomeCartorio: self::texto($bruto['NomeCartorio'] ?? null),
            matricula: self::texto($bruto['Matricula'] ?? null),
            ultimaAtualizacao: self::texto($bruto['UltimaAtualizacao'] ?? null),
            // Sem `?? 0`: campo ausente é `null`, e `null` é FALHA. Um `0` inventado aqui viraria
            // "nada consta" num laudo.
            qtdeOcorrencias: isset($bruto['QtdeOcorrencias']) ? (int) $bruto['QtdeOcorrencias'] : null,
        );
    }

    private static function texto(mixed $valor): ?string
    {
        if ($valor === null) {
            return null;
        }

        $limpo = trim((string) $valor);

        return $limpo === '' ? null : $limpo;
    }

    /** @return array<string, mixed> */
    public function paraArray(): array
    {
        return [
            'IDCartorio' => $this->idCartorio,
            'NomeCartorio' => $this->nomeCartorio,
            'Matricula' => $this->matricula,
            'UltimaAtualizacao' => $this->ultimaAtualizacao,
            'QtdeOcorrencias' => $this->qtdeOcorrencias,
            'estado' => $this->estado()->value,
        ];
    }
}
