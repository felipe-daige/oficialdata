<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteSemComprovanteDaOrigem;
use App\Services\Consultas\Fontes\FonteCertidaoInfoSimples;

/**
 * Contrato comum do TCU CNI.
 *
 * A origem cobra uma chamada por `tipo_relacao`, portanto Inidôneo e Inabilitado são fontes
 * comerciais distintas mesmo compartilhando slug e normalização.
 */
abstract class TcuCniFonteBase extends FonteCertidaoInfoSimples implements FonteSemComprovanteDaOrigem
{
    abstract protected function tipoRelacao(): int;

    public function slug(): string
    {
        return 'tcu/cni';
    }

    /**
     * De onde vem HOJE — flip STAGED por CHAVE (cada `tipo_relacao` é fonte comercial distinta,
     * cobrada à parte, então cada uma troca de provider independentemente). `infosimples`
     * (default) é a revenda; `tcu_certidoes` é o webservice público SEM AUTENTICAÇÃO
     * (`docs/plataforma/camada-consultas/fontes-sancao-caminho-proprio.md`).
     */
    public function provider(): string
    {
        return (string) config("consultas.{$this->chave()}_provider", 'infosimples');
    }

    /**
     * `validadaParaPublico()` vale nos DOIS ramos — corrigido em 2026-09-05. Na primeira versão só
     * o ramo revenda tinha o gate, e a origem nativa (que não depende de token/InfoSimples) virava
     * `pronta()=true` incondicionalmente assim que o `base_url_cni` resolvia, ignorando a decisão
     * de lançamento. Como `tcu_cni_inidoneo`/`tcu_cni_inabilitado` já estavam liberadas antes desta
     * fonte existir, isso não mudou nada em produção — mas quebrou testes que fixam a lista exata
     * do catálogo achando essas 2 ainda em manutenção. Mesmo padrão de CEIS/CEPIM/Leniência/CEAF
     * (`SancaoPortalTransparencia`/`CeafFonte`): o gate de negócio é do LANÇAMENTO, não do provedor.
     */
    public function pronta(): bool
    {
        if ($this->provider() === 'tcu_certidoes') {
            return trim((string) config('consultas.providers.tcu_certidoes.base_url_cni', '')) !== ''
                && $this->validadaParaPublico();
        }

        return parent::pronta() && $this->validadaParaPublico();
    }

    public function params(array $alvo): array
    {
        return parent::params($alvo) + ['tipo_relacao' => $this->tipoRelacao()];
    }

    protected function mapearSucesso(array $data): array
    {
        $processos = is_array($data['processos'] ?? null) ? $data['processos'] : [];

        return [
            'status' => $this->statusCertidao($data),
            'certidao_codigo' => $data['codigo_controle'] ?? null,
            'emissao_data' => $data['data_emissao'] ?? null,
            'data_validade' => $data['data_validade'] ?? null,
            'conseguiu_emitir' => (bool) ($data['conseguiu_emitir_certidao_negativa'] ?? false),
            'cpf_cnpj' => $data['normalizado_cpf_cnpj'] ?? $data['cpf_cnpj'] ?? null,
            'nome' => $data['nome'] ?? null,
            'titulo' => $data['titulo'] ?? null,
            'processos' => $this->processosAparados($processos),
            // Mesma chave que `ProcessarConsultaJob` lê pra tabela do comprovante sintético — sem
            // isto o ramo nativo (sem `site_receipt`) gerava documento com tabela vazia mesmo num
            // Positivo com processo. Ver `CertidaoTcuFonte` (mesma decisão).
            'registros' => $this->processosAparados($processos),
            'total_processos' => count($processos),
            'mensagem' => $data['mensagem'] ?? null,
            // 🔴 A certidão do PRÓPRIO TCU quando o caminho nativo consegue emiti-la
            // (`Tcu\TcuCertidaoEmissor`). O `ProcessarConsultaJob` arquiva estes bytes e a chave
            // sai do bloco — PDF em base64 dentro de `consulta_resultados` (jsonb) incharia a
            // linha sem servir a consulta nenhuma. Nulo aqui = comprovante sintético, que é
            // justamente o que `FonteSemComprovanteDaOrigem` cobre.
            'comprovante_bytes_base64' => $data['certidao_pdf_base64'] ?? null,
        ];
    }

    /** @param  array<int,mixed>  $processos */
    private function processosAparados(array $processos): array
    {
        return array_map(
            fn ($processo) => array_intersect_key((array) $processo, array_flip([
                'processo', 'acordao', 'entrada_cadastro', 'saida_cadastro',
            ])),
            array_slice($processos, 0, 20),
        );
    }

    /** Colunas da tabela do comprovante sintético — uma linha por processo. */
    public function colunasComprovante(): array
    {
        return [
            'processo' => 'Processo',
            'acordao' => 'Acórdão',
            'entrada_cadastro' => 'Entrada no cadastro',
            'saida_cadastro' => 'Saída do cadastro',
        ];
    }
}
