<?php

namespace App\Services\Rpa\Dto;

/**
 * ENTRADA de `ConsultaPesquisaPrevia_v4` — os nomes são os do Web Service oficial do ONR, de
 * propósito (contrato medido em docs/provedores/onr/onr-ridigital.md §1.3).
 *
 * O RPA é UMA implementação deste contrato. Quando o convênio sair, o adapter muda e este DTO não.
 *
 * `Hash` não mora aqui: é credencial de sessão do Web Service, e no caminho RPA quem carrega
 * sessão é o container. Autenticação é do adapter, não do pedido.
 */
final class PesquisaPreviaConsulta
{
    public function __construct(
        /** `CPFCNPJ` — só dígitos. O alvo da busca reversa. */
        public readonly string $cpfCnpj,

        /**
         * `IDEstado` — 🔴 UM estado por chamada. Busca nacional = N chamadas = N COBRANÇAS, e cada
         * uma debita emolumento do NOSSO saldo pré-pago. Orçamento por UF antes do disparo é
         * obrigatório (F4).
         */
        public readonly string $uf,

        /** `NomePessoa` — nome do alvo, quando conhecido. Opcional na origem. */
        public readonly ?string $nomePessoa = null,

        /** `NomeRequerente` · `EmailRequerente` · `CPFRequerente` — quem pede, declarado ao cartório. */
        public readonly ?string $nomeRequerente = null,
        public readonly ?string $emailRequerente = null,
        public readonly ?string $cpfRequerente = null,

        /**
         * `Finalidade` — declaração AO CARTÓRIO, não preferência técnica.
         * 1 = avaliação de crédito · 2 = investigação jurídica sobre o imóvel e sua titularidade ·
         * 3 = o solicitante É titular de direito real.
         * 🔴 `3` fica fora do default: due diligence de imóvel de terceiro não é titularidade, e
         * marcar 3 seria declaração falsa feita em nome do cliente.
         */
        public readonly int $finalidade = 2,
    ) {}

    public function ufSuportada(): bool
    {
        return in_array(strtoupper($this->uf), config('rpa.onr.ufs_com_cobertura', []), true);
    }

    /** @return array<string, mixed> Payload com a grafia EXATA do Web Service. */
    public function paraContratoOficial(): array
    {
        return [
            'CPFCNPJ' => $this->cpfCnpj,
            'NomePessoa' => $this->nomePessoa,
            'IDEstado' => strtoupper($this->uf),
            'NomeRequerente' => $this->nomeRequerente,
            'EmailRequerente' => $this->emailRequerente,
            'CPFRequerente' => $this->cpfRequerente,
            'Finalidade' => $this->finalidade,
        ];
    }
}
