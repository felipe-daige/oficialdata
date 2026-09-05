<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Fontes\FonteCertidaoInfoSimples;

/**
 * Contrato comum da certidão do TRF6 — Justiça Federal da 6ª Região, que é **Minas Gerais**.
 *
 * 🔴 **Esta é a ÚNICA porta para a Justiça Federal de MG no catálogo.** A `certidao_trf`
 * (`tribunal/trf/cert-unificada`, CJF) devolve `detalhes_certidao.tribunais` só com `trf1..trf5`, e
 * `CertidaoTrfFonte::coberturaPorRegiao()` já declara MG como região FORA — a vitrine ADMITE ao
 * cliente que Minas não é coberta. Sem o TRF6, quem consulta um alvo mineiro paga a unificada e
 * recebe uma certidão que não cita o estado dele.
 *
 * Diferenças que importam em relação às outras certidões judiciais do catálogo:
 *
 * - **Não usa GOV.BR.** Ao contrário do TJSP/TJSC/TJMS/TJRJ, não há credencial do solicitante — por
 *   isso estende `FonteCertidaoInfoSimples` direto, e não `FonteGovBrInfoSimples`.
 * - **É single-call.** Resolve na primeira chamada (`conseguiu_emitir_certidao_negativa` +
 *   `site_receipt` no mesmo `data[0]`), como o TRF3 e ao contrário das certidões de 2 etapas. Não
 *   protocola ato no tribunal, então não gera pedido órfão no smoke.
 * - **Aceita o documento DIRETO** (`cpf` ou `cnpj`), sem exigir nome. O TRF3 recusa documento e
 *   nome juntos (`607`) e por isso é nome-first; aqui a base monta o param normalmente.
 *
 * ⚠️ **`tipo_certidao` é ESCALAR — uma chamada por tipo.** Cível e criminal são duas consultas
 * pagas (R$ 0,24 cada no provedor), logo duas fontes comerciais distintas, exatamente como
 * `TcuCniFonteBase` faz com `tipo_relacao`. Vender "cível e criminal" numa fonte só cobraria uma
 * chamada e entregaria metade do documento.
 *
 * ⚠️ **Sem `data_validade`.** O contrato não publica validade, então a certidão entra em
 * `certidoes` sem `valida_ate` — a regra de vigência aplicada é a de
 * `config('certidoes.validade_default_dias')`. Não inventar fallback aqui: foi o que fez a CND de
 * Belo Horizonte ficar fora dos alertas de vencimento até 2026-08-22.
 *
 * Contrato colado do painel em 2026-08-23: `docs/provedores/infosimples/README.md` §4.4.
 */
abstract class CertidaoTrf6FonteBase extends FonteCertidaoInfoSimples
{
    /** `CIVEL` | `CRIMINAL` | `ELEITORAL` — grafia EXATA da origem, sem acento. */
    abstract protected function tipoCertidao(): string;

    public function slug(): string
    {
        return 'tribunal/trf6/certidao';
    }

    public function pronta(): bool
    {
        return parent::pronta() && $this->validadaParaPublico();
    }

    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    /**
     * NÃO é gated por UF, pelo mesmo motivo do `certidao_tjsp`: a 6ª Região julga o que corre em
     * Minas, e empresa de qualquer estado pode ser parte lá — é justamente esse o caso que se quer
     * investigar. Restringir a alvos com sede em MG esconderia o achado.
     */
    public function params(array $alvo): array
    {
        return parent::params($alvo) + [
            'tipo_certidao' => $this->tipoCertidao(),
            // `1_2_GRAU` (o default da origem) é o que o cliente espera de "certidão do TRF6":
            // 1º e 2º graus na mesma folha. Explícito porque depender de default de provedor é
            // como a grafia de param se perde — e aqui o default silencioso mudaria a abrangência.
            'orgao' => (string) config('advocacia.trf6.orgao', '1_2_GRAU'),
            // Matriz E filiais. Numa certidão de PJ, deixar filial de fora produz "nada consta"
            // que não vale para o grupo — o oposto do que uma due diligence quer saber.
            'considera_filiais' => (string) config('advocacia.trf6.considera_filiais', '1'),
        ];
    }

    protected function mapearSucesso(array $data): array
    {
        return [
            // `statusCertidao` deriva de `conseguiu_emitir_certidao_negativa` quando não há `tipo`,
            // que é o caso aqui — o contrato não traz campo de tipo de certidão na resposta.
            'status' => $this->statusCertidao($data),
            'certidao_codigo' => $data['certidao_codigo_com_ano'] ?? $data['certidao_codigo'] ?? null,
            'codigo_verificacao' => $data['codigo_validacao'] ?? null,
            // A origem devolve data E hora juntas (`dd/mm/aaaa HH:MM:SS`); o card mostra a data.
            'emissao_data' => $this->apenasData($data['emissao_datahora'] ?? null),
            'conseguiu_emitir' => (bool) ($data['conseguiu_emitir_certidao_negativa'] ?? false),
            'cpf_cnpj' => $data['normalizado_cpf_cnpj'] ?? $data['cpf_cnpj'] ?? null,
            'nome' => $data['nome'] ?? null,
            'mensagem' => $data['mensagem'] ?? null,
        ];
    }

    private function apenasData(?string $datahora): ?string
    {
        if (! is_string($datahora) || trim($datahora) === '') {
            return null;
        }

        return preg_match('/^(\d{2}\/\d{2}\/\d{4})/', trim($datahora), $m) ? $m[1] : trim($datahora);
    }
}
