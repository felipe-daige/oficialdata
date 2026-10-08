<?php

namespace App\Services\Rpa\Dto;

use App\Services\Rpa\EstadoLeitura;

/**
 * SAÍDA de `ConsultaPesquisaPrevia_v4`, campo a campo (docs/provedores/onr/onr-ridigital.md §1.3).
 *
 * 🔴 **Campo não raspado é `null`, NUNCA `0`.** Um `vlTaxaIss` ausente que vire `0.00` fecha a conta
 * do cliente errada e ninguém percebe até o fechamento do mês. Todos os monetários são `?float` de
 * propósito, e não existe default numérico em lugar nenhum desta classe.
 */
final class PesquisaPreviaResultado
{
    /**
     * @param  list<OcorrenciaPesquisaPrevia>  $ocorrencias
     */
    public function __construct(
        public readonly EstadoLeitura $estado,
        /** `Retorno` (bool) — o "deu certo" da própria origem. */
        public readonly ?bool $retorno,
        /** `Codigoerro` · `Errodescricao` — o que separa "não achou" de "quebrou" no contrato oficial. */
        public readonly ?string $codigoErro,
        public readonly ?string $erroDescricao,
        /** `IDPesquisa` · `Protocolo` — a chave da RECONCILIAÇÃO (F3). Sem isto, pedido pago vira órfão. */
        public readonly ?string $idPesquisa,
        public readonly ?string $protocolo,
        /** `VlPesquisa` · `VlTaxaAdmin` · `VlTaxaISS` · `VlTotal` — o Web Service entrega calculado; o RPA, talvez não. */
        public readonly ?float $vlPesquisa,
        public readonly ?float $vlTaxaAdmin,
        public readonly ?float $vlTaxaIss,
        public readonly ?float $vlTotal,
        /** `ResultadoConsulta[]`. */
        public readonly array $ocorrencias = [],
        /** Fora do contrato oficial: de onde veio (rpa|webservice) e a prova arquivada. */
        public readonly string $origem = 'rpa',
        public readonly ?string $comprovanteHtml = null,
        public readonly ?string $comprovanteImagem = null,
    ) {}

    /**
     * A falha que não custa nada de errado: sem ocorrência lida, sem valor inventado.
     *
     * Existe para que o caminho de erro seja tão fácil de construir quanto o de sucesso — quando
     * não é, alguém acaba devolvendo um resultado "vazio" no lugar.
     */
    public static function falha(string $codigoErro, ?string $descricao = null, string $origem = 'rpa'): self
    {
        return new self(
            estado: EstadoLeitura::FALHA,
            retorno: false,
            codigoErro: $codigoErro,
            erroDescricao: $descricao,
            idPesquisa: null,
            protocolo: null,
            vlPesquisa: null,
            vlTaxaAdmin: null,
            vlTaxaIss: null,
            vlTotal: null,
            ocorrencias: [],
            origem: $origem,
        );
    }

    /**
     * 🔴 O total NÃO é calculado quando falta parcela.
     *
     * O contrato oficial entrega `VlTotal` pronto. Somar aqui o que der e chamar de total produz um
     * número plausível e errado — e é justamente o número que vai para a cobrança. Faltou parcela,
     * o total é `null` e quem consome decide o que fazer com a ignorância, em vez de herdá-la
     * disfarçada de valor.
     */
    public function totalConferido(): ?float
    {
        if ($this->vlPesquisa === null || $this->vlTaxaAdmin === null || $this->vlTaxaIss === null) {
            return null;
        }

        return round($this->vlPesquisa + $this->vlTaxaAdmin + $this->vlTaxaIss, 2);
    }

    /** O total lido diverge da soma das parcelas? `null` = não dá para afirmar nem uma coisa nem outra. */
    public function divergenciaDeTotal(): ?bool
    {
        $conferido = $this->totalConferido();

        if ($conferido === null || $this->vlTotal === null) {
            return null;
        }

        return abs($conferido - $this->vlTotal) >= 0.01;
    }

    /** @return list<OcorrenciaPesquisaPrevia> */
    public function ocorrenciasComMatricula(): array
    {
        return array_values(array_filter(
            $this->ocorrencias,
            fn (OcorrenciaPesquisaPrevia $o) => $o->matricula !== null && $o->estado() === EstadoLeitura::SUCESSO,
        ));
    }

    /** @return array<string, mixed> */
    public function paraArray(): array
    {
        return [
            'estado' => $this->estado->value,
            'Retorno' => $this->retorno,
            'Codigoerro' => $this->codigoErro,
            'Errodescricao' => $this->erroDescricao,
            'IDPesquisa' => $this->idPesquisa,
            'Protocolo' => $this->protocolo,
            'VlPesquisa' => $this->vlPesquisa,
            'VlTaxaAdmin' => $this->vlTaxaAdmin,
            'VlTaxaISS' => $this->vlTaxaIss,
            'VlTotal' => $this->vlTotal,
            'ResultadoConsulta' => array_map(fn (OcorrenciaPesquisaPrevia $o) => $o->paraArray(), $this->ocorrencias),
            'origem' => $this->origem,
        ];
    }
}
