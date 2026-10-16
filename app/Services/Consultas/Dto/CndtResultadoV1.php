<?php

namespace App\Services\Consultas\Dto;

use Illuminate\Support\Carbon;

/**
 * Contrato de saída TIPADO e VERSIONADO da fonte `cndt` no ramo `rpa_cndt` (F4 —
 * `docs/provedores/tst/cndt-tst.md` §6.5, `contrato-fonte-comercial.md`).
 *
 * 🔴 O DTO é a verdade; `resultado_dados` é projeção derivada dele (nunca o contrário).
 * 🔴 Campo não lido é `null`, NUNCA `0`/`''`/`false`.
 *
 * Modela apenas a EMISSÃO bem-sucedida — as 3 classes legais são todas "certidão emitida". Falha
 * continua em `RespostaProvider` (`retry`/`fatal`) e não gera bloco nenhum.
 *
 * Datas ficam em ISO 8601 (`Y-m-d`) aqui dentro — forma canônica e schema da API. As projeções
 * para o envelope do provider e para `resultado_dados` formatam `d/m/Y`, que é o que a InfoSimples
 * entrega e o que as telas leem.
 */
final class CndtResultadoV1
{
    public readonly bool $regular;

    public readonly bool $conseguiuEmitirNegativa;

    private function __construct(
        public readonly CndtClasse $classe,
        public readonly ?string $certidaoCodigo,
        /** ISO 8601 `Y-m-d`, ou `null`. */
        public readonly ?string $emissaoData,
        /** ISO 8601 `Y-m-d`, ou `null`. */
        public readonly ?string $dataValidade,
        public readonly ?string $mensagem,
        /** Caminho do PDF relativo a `storage/app` (começa em `rpa/`), ou `null`. */
        public readonly ?string $arquivoComprovante,
    ) {
        $this->regular = $classe->regular();
        $this->conseguiuEmitirNegativa = $classe === CndtClasse::NEGATIVA;
    }

    public static function de(
        CndtClasse $classe,
        ?string $certidaoCodigo = null,
        ?string $emissaoData = null,
        ?string $dataValidade = null,
        ?string $mensagem = null,
        ?string $arquivoComprovante = null,
    ): self {
        return new self(
            $classe,
            self::limpo($certidaoCodigo),
            self::iso($emissaoData),
            self::iso($dataValidade),
            self::limpo($mensagem),
            self::limpo($arquivoComprovante),
        );
    }

    /** Reidrata a partir do `data[0]` que `paraProvider()` serializou. `null` quando ilegível. */
    public static function deProvider(array $data0): ?self
    {
        $classe = CndtClasse::deRotulo($data0['tipo'] ?? null);

        if ($classe === null) {
            return null;
        }

        return self::de(
            $classe,
            $data0['certidao_codigo'] ?? $data0['numero_certidao'] ?? null,
            self::deBr($data0['emissao_data'] ?? null),
            self::deBr($data0['validade_data'] ?? null),
            $data0['mensagem'] ?? null,
            $data0['arquivo_rpa'] ?? null,
        );
    }

    /**
     * Reidrata a partir do bloco de `resultado_dados` ({@see projetarBloco()}, ou o mapeamento do
     * ramo InfoSimples, que tem as mesmas chaves). É o caminho da API: o motor grava o bloco da
     * tela e o acompanhamento entrega o v1. `null` quando a classe é ilegível (`INDISPONIVEL`).
     */
    public static function deBloco(array $bloco): ?self
    {
        $classe = CndtClasse::deRotulo($bloco['status'] ?? null);

        if ($classe === null) {
            return null;
        }

        return self::de(
            $classe,
            $bloco['certidao_codigo'] ?? null,
            self::deBr($bloco['emissao_data'] ?? null),
            self::deBr($bloco['data_validade'] ?? null),
            $bloco['mensagem'] ?? null,
        );
    }

    /**
     * `data[0]` no shape InfoSimples-compatível — o envelope que o provider devolve e que
     * `CndtFonte::mapearSucesso` (ramo InfoSimples) sabe ler. Datas `d/m/Y`.
     *
     * @return array<string, mixed>
     */
    public function paraProvider(): array
    {
        return [
            'tipo' => $this->classe->rotulo(),
            'conseguiu_emitir_certidao_negativa' => $this->conseguiuEmitirNegativa,
            'certidao_codigo' => $this->certidaoCodigo,
            'numero_certidao' => $this->certidaoCodigo,
            'emissao_data' => self::br($this->emissaoData),
            'validade_data' => self::br($this->dataValidade),
            'mensagem' => $this->mensagem,
            'arquivo_rpa' => $this->arquivoComprovante,
        ];
    }

    /**
     * Bloco de `resultado_dados` — projeção idêntica, chave a chave e na mesma ordem, ao que
     * `CndtFonte::mapearSucesso` entrega hoje pelo ramo InfoSimples. Datas `d/m/Y`.
     *
     * @return array<string, mixed>
     */
    public function projetarBloco(): array
    {
        return [
            'status' => $this->classe->rotulo(),
            'certidao_codigo' => $this->certidaoCodigo,
            'emissao_data' => self::br($this->emissaoData),
            'data_validade' => self::br($this->dataValidade),
            'conseguiu_emitir' => $this->conseguiuEmitirNegativa,
            'mensagem' => $this->mensagem,
        ];
    }

    /**
     * Projeção canônica da API — é o `saidaDto` que o manifesto publica. Datas ISO, classe como
     * string estável, versão explícita no corpo.
     *
     * @return array<string, mixed>
     */
    public function paraArrayV1(): array
    {
        return [
            'versao' => 'v1',
            'classe' => $this->classe->value,
            'regular' => $this->regular,
            'conseguiu_emitir_negativa' => $this->conseguiuEmitirNegativa,
            'certidao_codigo' => $this->certidaoCodigo,
            'emissao_data' => $this->emissaoData,
            'data_validade' => $this->dataValidade,
            'mensagem' => $this->mensagem,
            'arquivo_comprovante' => $this->arquivoComprovante,
        ];
    }

    private static function limpo(?string $valor): ?string
    {
        $valor = $valor === null ? null : trim($valor);

        return ($valor === null || $valor === '') ? null : $valor;
    }

    private static function iso(?string $valor): ?string
    {
        $valor = self::limpo($valor);

        return $valor === null ? null : Carbon::parse($valor)->format('Y-m-d');
    }

    private static function deBr(?string $valor): ?string
    {
        $valor = self::limpo($valor);

        return $valor === null ? null : Carbon::createFromFormat('d/m/Y', $valor)->format('Y-m-d');
    }

    private static function br(?string $iso): ?string
    {
        return $iso === null ? null : Carbon::createFromFormat('Y-m-d', $iso)->format('d/m/Y');
    }
}
