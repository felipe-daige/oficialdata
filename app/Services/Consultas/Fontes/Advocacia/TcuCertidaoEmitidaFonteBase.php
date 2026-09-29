<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteSemComprovanteDaOrigem;
use App\Services\Consultas\Fontes\FonteCertidaoInfoSimples;

/**
 * Certidões do TCU cujo veredito SAI DA EMISSÃO (`modeloCertidao`), pelo portal público
 * `certidoes.apps.tcu.gov.br` (Altcha + emissão + download, R$ 0) — ver
 * {@see \App\Services\Consultas\Providers\TcuCertidoesProvider} e
 * `docs/plataforma/camada-consultas/fontes-sancao-caminho-proprio.md`.
 *
 * Hoje: processos (`tcu_cnp`) e contas julgadas irregulares (`tcu_contas_irregulares`, e a de fins
 * eleitorais). Modelo desconhecido nunca vira Negativa por omissão.
 */
abstract class TcuCertidaoEmitidaFonteBase extends FonteCertidaoInfoSimples implements FonteSemComprovanteDaOrigem
{
    /** `modeloCertidao` da origem → status da certidão. */
    private const STATUS_POR_MODELO = [
        'NEGATIVA' => 'Negativa',
        // "consta … em processos, nos quais não constam pendências" (Petrobras, 2026-09-29): a
        // mesma figura da CND, que o `CertidaoBadge` lê como regular.
        'POSITIVA_COM_EFEITO_NEGATIVA' => 'Positiva com efeitos de negativa',
        'POSITIVA' => 'Positiva',
    ];

    /**
     * Flip por chave, reversível sem deploy (`consultas.{chave}_provider`). Sem a chave de config
     * vale o caminho próprio — as fontes que nasceram depois da revenda nem têm slug nela.
     */
    public function provider(): string
    {
        return (string) config("consultas.{$this->chave()}_provider", 'tcu_certidoes');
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

    public function custoCreditos(): float
    {
        return (float) config("consultas.fontes.{$this->chave()}", 1.00);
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
            // Os processos da positiva (contas irregulares), lidos da lista pública do TCU. Mesma
            // chave que o card de lista e o comprovante sintético leem.
            'registros' => array_slice(is_array($data['processos'] ?? null) ? $data['processos'] : [], 0, 50),
            'total_processos' => is_array($data['processos'] ?? null) ? count($data['processos']) : null,
            // A certidão do próprio TCU (caminho nativo). O job arquiva os bytes e tira a chave do
            // bloco; nula, a revenda traz `site_receipt` ou o comprovante sintético cobre.
            'comprovante_bytes_base64' => $data['certidao_pdf_base64'] ?? null,
        ];
    }

    /** Colunas do comprovante sintético (só sai sem o PDF do TCU) — uma linha por processo. */
    public function colunasComprovante(): array
    {
        return [
            'processo' => 'Processo',
            'acordao' => 'Acórdão',
            'data_transito_julgado' => 'Trânsito em julgado',
            'efeito_eleitoral_ate' => 'Efeito eleitoral até',
        ];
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
