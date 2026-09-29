<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteSemComprovanteDaOrigem;
use App\Services\Consultas\Fontes\FonteCertidaoInfoSimples;

/**
 * TCU — Certidão de Processos (a "Negativa de Processo" da revenda), por CPF ou CNPJ.
 *
 * Caminho próprio desde 2026-09-29 (`tcu_certidoes`, portal público do TCU, R$ 0): o mesmo fluxo de
 * captcha Altcha + emissão + download do CNI, na família `processos`. Ver
 * {@see \App\Services\Consultas\Providers\TcuCertidoesProvider} e
 * `docs/plataforma/camada-consultas/fontes-sancao-caminho-proprio.md`.
 *
 * 🔴 **`POSITIVA_COM_EFEITO_NEGATIVA` não é irregular.** É "consta como responsável ou interessado
 * em processos de controle externo, nos quais não constam pendências em seu nome" — a mesma figura
 * da CND. Sai como "Positiva com efeitos de negativa", que o `CertidaoBadge` lê como regular, e o
 * PDF oficial traz a lista de processos. Modelo desconhecido nunca vira Negativa por omissão.
 */
class TcuCnpFonte extends FonteCertidaoInfoSimples implements FonteSemComprovanteDaOrigem
{
    /** `modeloCertidao` da origem → status da certidão. */
    private const STATUS_POR_MODELO = [
        'NEGATIVA' => 'Negativa',
        'POSITIVA_COM_EFEITO_NEGATIVA' => 'Positiva com efeitos de negativa',
    ];

    public function chave(): string
    {
        return 'tcu_cnp';
    }

    public function slug(): string
    {
        return 'tcu/cnp';
    }

    /** Flip por chave, reversível sem deploy — mesmo padrão de `TcuCniFonteBase::provider()`. */
    public function provider(): string
    {
        return (string) config('consultas.tcu_cnp_provider', 'infosimples');
    }

    /** O gate de lançamento vale nos DOIS ramos (lição do CNI, 2026-09-05). */
    public function pronta(): bool
    {
        if ($this->provider() === 'tcu_certidoes') {
            return trim((string) config('consultas.providers.tcu_certidoes.base_url_cni', '')) !== ''
                && $this->validadaParaPublico();
        }

        return parent::pronta() && $this->validadaParaPublico();
    }

    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.tcu_cnp', 1.00);
    }

    protected function mapearSucesso(array $data): array
    {
        return [
            'status' => $this->statusDoModelo($data),
            'certidao_codigo' => $data['codigo_controle'] ?? null,
            'emissao_data' => $data['data_emissao'] ?? null,
            'data_validade' => $data['data_validade'] ?? null,
            'conseguiu_emitir' => (bool) ($data['conseguiu_emitir_certidao_negativa'] ?? false),
            'requerente' => $data['requerente'] ?? null,
            'nome' => $data['nome'] ?? null,
            'mensagem' => $data['mensagem'] ?? null,
            // A certidão do próprio TCU (caminho nativo). O job arquiva os bytes e tira a chave do
            // bloco; nula, a revenda traz `site_receipt` ou o comprovante sintético cobre.
            'comprovante_bytes_base64' => $data['certidao_pdf_base64'] ?? null,
        ];
    }

    /** A origem não devolve tabela: o comprovante sintético (só sem PDF) sai sem linhas. */
    public function colunasComprovante(): array
    {
        return [];
    }

    private function statusDoModelo(array $data): ?string
    {
        $modelo = $data['modelo_certidao'] ?? null;

        if (! is_string($modelo) || $modelo === '') {
            return $this->statusCertidao($data);
        }

        return self::STATUS_POR_MODELO[$modelo]
            ?? (str_contains($modelo, 'NEGATIVA') ? 'Positiva com efeitos de negativa' : 'Positiva');
    }
}
