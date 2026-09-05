<?php

namespace App\Services\Consultas\Manifesto;

/**
 * A declaração comercial de uma fonte própria (`docs/plataforma/rpa/contrato-fonte-comercial.md`
 * §"O manifesto"). Dela sai — sem duplicação — página de doc, OpenAPI, catálogo da vitrine,
 * tabela de erros e SLA.
 *
 * 🔴 Preço NÃO entra aqui: já vive em `precoPara()` / `precoReferencia()`; número fixo aqui seria
 * uma segunda verdade.
 *
 * 🔴 `jurisdicao` é MEDIDA, nunca copiada da origem. `latencia*` é MEDIDA em produção; `null` até
 * o primeiro lote real. `exemplo` é o MESMO arquivo que serve de fixture ao teste.
 */
final class ManifestoFonte
{
    /**
     * @param  list<string>  $jurisdicao  ['SP','RJ',…] ou ['BR']
     * @param  class-string  $entradaDto
     * @param  class-string  $saidaDto
     * @param  list<ManifestoCodigo>  $codigos
     * @param  list<string>  $marcadores  cláusulas de borda declaradas (assíncrono, idempotência, estorno…)
     */
    public function __construct(
        public readonly string $chave,
        /** Versão DESTE contrato de saída: 'v1'. Nunca implícita. */
        public readonly string $versao,
        public readonly string $nomePublico,
        public readonly string $orgao,
        public readonly string $descricao,
        public readonly array $jurisdicao,
        public readonly string $entradaDto,
        public readonly string $saidaDto,
        public readonly array $codigos,
        public readonly array $marcadores,
        public readonly ?int $latenciaP50Segundos,
        public readonly ?int $latenciaP95Segundos,
        /** Caminho (relativo ao repo) do par real gravado: fixture de teste E exemplo da doc. */
        public readonly string $exemplo,
    ) {}

    /** @return array<string, mixed> */
    public function paraArray(): array
    {
        return [
            'chave' => $this->chave,
            'versao' => $this->versao,
            'nome_publico' => $this->nomePublico,
            'orgao' => $this->orgao,
            'descricao' => $this->descricao,
            'jurisdicao' => $this->jurisdicao,
            'entrada_dto' => $this->entradaDto,
            'saida_dto' => $this->saidaDto,
            'codigos' => array_map(fn (ManifestoCodigo $c) => $c->paraArray(), $this->codigos),
            'marcadores' => $this->marcadores,
            'latencia_p50_segundos' => $this->latenciaP50Segundos,
            'latencia_p95_segundos' => $this->latenciaP95Segundos,
            'exemplo' => $this->exemplo,
        ];
    }
}
