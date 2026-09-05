<?php

namespace App\Services\Consultas\Dto;

use Illuminate\Support\Carbon;

/**
 * Contrato de saída TIPADO e VERSIONADO da fonte `improbidade` no ramo `cnj_improbidade`.
 * 🔴 O DTO é a verdade; `resultado_dados` é projeção. 🔴 Campo não lido é `null`, NUNCA `0`.
 * Modela só o desfecho com veredito (NEGATIVA/POSITIVA). Falha fica em `RespostaProvider`.
 */
final class ImprobidadeResultadoV1
{
    public readonly bool $temCondenacao;

    private function __construct(
        public readonly ImprobidadeClasse $classe,
        public readonly int $totalRegistros,
        /** @var array<int, array{cpf_cnpj:?string,nome:?string,processo:?string,condenacao:?string}> */
        public readonly array $registros,
        public readonly ?ImprobidadeClasse $certidaoClasse,
        public readonly ?string $certidaoCodigo,
        /** ISO 8601 `Y-m-d`, ou `null`. */
        public readonly ?string $emissaoData,
        public readonly ?string $mensagem,
        /** Caminho do PDF relativo a `storage/app` (começa em `rpa/`), ou `null`. */
        public readonly ?string $arquivoComprovante,
        /** 'cnj' (nativo) ou 'infosimples' (fallback). */
        public readonly string $providerEfetivo,
    ) {
        $this->temCondenacao = $totalRegistros > 0;
    }

    public static function de(
        ImprobidadeClasse $classe,
        int $totalRegistros,
        array $registros,
        ?ImprobidadeClasse $certidaoClasse = null,
        ?string $certidaoCodigo = null,
        ?string $emissaoData = null,
        ?string $mensagem = null,
        ?string $arquivoComprovante = null,
        string $providerEfetivo = 'cnj',
    ): self {
        return new self(
            $classe,
            max(0, $totalRegistros),
            array_values($registros),
            $certidaoClasse,
            self::limpo($certidaoCodigo),
            self::iso($emissaoData),
            self::limpo($mensagem),
            self::limpo($arquivoComprovante),
            $providerEfetivo === 'infosimples' ? 'infosimples' : 'cnj',
        );
    }

    /** Reidrata a partir do `data[0]` que `paraProvider()` serializou. `null` quando irreconhecível. */
    public static function deProvider(array $data0): ?self
    {
        $negativa = (bool) ($data0['certidao_negativa'] ?? false);
        $positiva = (bool) ($data0['certidao_positiva'] ?? false);
        $total = (int) ($data0['registros'] ?? count($data0['registros_lista'] ?? []));

        $classe = match (true) {
            $positiva || $total > 0 => ImprobidadeClasse::POSITIVA,
            $negativa => ImprobidadeClasse::NEGATIVA,
            default => ImprobidadeClasse::INDETERMINADO,
        };

        return self::de(
            $classe,
            $total,
            array_values($data0['registros_lista'] ?? []),
            ImprobidadeClasse::deRotulo($data0['certidao_classe'] ?? null),
            $data0['certidao_codigo'] ?? null,
            self::deBr($data0['emissao_data'] ?? null),
            $data0['mensagem'] ?? null,
            $data0['arquivo_rpa'] ?? null,
            ($data0['_provider_efetivo'] ?? 'cnj') === 'infosimples' ? 'infosimples' : 'cnj',
        );
    }

    /** `data[0]` no shape InfoSimples-compatível. Datas `d/m/Y`. */
    public function paraProvider(): array
    {
        return [
            'registros_lista' => $this->registros,
            'registros' => $this->totalRegistros,
            'certidao_negativa' => $this->classe === ImprobidadeClasse::NEGATIVA,
            'certidao_positiva' => $this->classe === ImprobidadeClasse::POSITIVA,
            'certidao_classe' => $this->certidaoClasse?->rotulo(),
            'certidao_codigo' => $this->certidaoCodigo,
            'emissao_data' => self::br($this->emissaoData),
            'arquivo_rpa' => $this->arquivoComprovante,
            'mensagem' => $this->mensagem,
            '_provider_efetivo' => $this->providerEfetivo,
            '_certidao_oficial' => $this->providerEfetivo === 'cnj' && $this->certidaoCodigo !== null,
        ];
    }

    /** Projeção aditiva sobre o bloco que `FonteListaInfoSimples::mapearSucesso` já monta. */
    public function paraBlocoResultado(): array
    {
        return array_filter([
            'certidao_codigo' => $this->certidaoCodigo,
            'certidao_oficial' => $this->providerEfetivo === 'cnj' && $this->certidaoCodigo !== null,
            'provider_efetivo' => $this->providerEfetivo,
            'emissao_data' => self::br($this->emissaoData),
        ], fn ($v) => $v !== null);
    }

    /** Projeção canônica da API — `saidaDto` do manifesto. Datas ISO, classe string estável. */
    public function paraArrayV1(): array
    {
        return [
            'versao' => 'v1',
            'classe' => $this->classe->value,
            'tem_condenacao' => $this->temCondenacao,
            'total_registros' => $this->totalRegistros,
            'registros' => $this->registros,
            'certidao_classe' => $this->certidaoClasse?->value,
            'certidao_codigo' => $this->certidaoCodigo,
            'emissao_data' => $this->emissaoData,
            'mensagem' => $this->mensagem,
            'arquivo_comprovante' => $this->arquivoComprovante,
            'provider_efetivo' => $this->providerEfetivo,
        ];
    }

    private static function limpo(?string $v): ?string
    {
        $v = $v === null ? null : trim($v);

        return ($v === null || $v === '') ? null : $v;
    }

    private static function iso(?string $v): ?string
    {
        $v = self::limpo($v);

        if ($v === null) {
            return null;
        }

        try {
            return Carbon::parse($v)->format('Y-m-d');
        } catch (\Throwable) {
            return null;
        }
    }

    private static function deBr(?string $v): ?string
    {
        $v = self::limpo($v);

        if ($v === null) {
            return null;
        }

        try {
            return Carbon::createFromFormat('d/m/Y', $v)->format('Y-m-d');
        } catch (\Throwable) {
            return null;
        }
    }

    private static function br(?string $iso): ?string
    {
        return $iso === null ? null : Carbon::createFromFormat('Y-m-d', $iso)->format('d/m/Y');
    }
}
