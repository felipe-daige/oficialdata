<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Fontes\FonteListaInfoSimples;

/** Pendências no CADIN municipal de São Paulo. */
class PrefSpCadinFonte extends FonteListaInfoSimples
{
    public function chave(): string
    {
        return 'pref_sp_cadin';
    }

    public function slug(): string
    {
        return 'pref/sp/sao-paulo/cadin';
    }

    /**
     * `infosimples` (a revenda) ou `cadin_sp` (a consulta pública da Prefeitura, R$ 0 + OCR), trocado
     * por `consultas.pref_sp_cadin_provider`. As duas entregam o mesmo envelope.
     */
    public function provider(): string
    {
        return (string) config('consultas.pref_sp_cadin_provider', 'infosimples');
    }

    /** No caminho próprio não há token de revenda a exigir — só a liberação ao público. */
    public function pronta(): bool
    {
        if ($this->provider() === 'cadin_sp') {
            return $this->validadaParaPublico();
        }

        return parent::pronta() && $this->validadaParaPublico();
    }

    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.pref_sp_cadin', 1.00);
    }

    protected function chavesLista(): array
    {
        return ['pendencias'];
    }

    /**
     * Contrato do painel InfoSimples, recebido em 2026-07-26 (sem chamada externa):
     * - alvo: `cnpj` ou `cpf`;
     * - origem: https://www3.prefeitura.sp.gov.br/cadin/Pesq_Deb.aspx;
     * - 200: mensagem e pendencias[] em data[0];
     * - 611: origem incompleta; 612: nenhum registro; ambos billable no exemplo;
     * - comprovante: data[0].site_receipt e/ou site_receipts[].
     *
     * Smokes autorizados de 2026-07-27: um alvo repetiu code 600 não billable; outro CNPJ retornou
     * 612 billable, price=0.2 e comprovante no topo. Outros três CNPJs paulistanos do sistema
     * também retornaram 612 billable, price=0.2. O endpoint está operacional, mas ainda não há
     * fixture positiva; a cobrança interna segue no stub de R$ 1,00 e a fonte permanece gated.
     */
    protected function camposResumo(): array
    {
        return ['orgao_responsavel', 'pendencias', 'local_para_regularizacao'];
    }

    protected function mapearSucesso(array $data): array
    {
        // Relação AUSENTE não é relação vazia — ver FonteListaInfoSimples::relacaoAusente().
        // Aqui `mensagem` NÃO serve de sinal genérico: ela vem nos dois casos, então presença não
        // discrimina. Vale só quando o texto é reconhecidamente limpo, mesma assimetria de
        // Concerns\BasesConsultadas — "nada consta" é resposta, texto desconhecido não é.
        if (! str_contains($this->textoCanonico((string) ($data['mensagem'] ?? '')), 'nada consta')
            && ($ausente = $this->relacaoAusente($data, 'pendencias', [])) !== null) {
            return $ausente;
        }

        $pendencias = array_values(array_filter(
            (array) ($data['pendencias'] ?? []),
            fn ($pendencia) => is_array($pendencia),
        ));
        $totalPendencias = array_sum(array_map(
            fn (array $pendencia) => is_numeric($pendencia['pendencias'] ?? null)
                ? (int) $pendencia['pendencias']
                : 0,
            $pendencias,
        ));
        $temPendencia = $pendencias !== [] || $totalPendencias > 0;
        $mensagemOrigem = trim((string) ($data['mensagem'] ?? ''));

        return [
            'status' => $temPendencia ? 'Positiva' : 'Negativa',
            'nada_consta' => ! $temPendencia,
            'total_registros' => count($pendencias),
            'total_pendencias' => $totalPendencias,
            'registros' => array_map(
                fn (array $pendencia) => array_intersect_key($pendencia, array_flip($this->camposResumo())),
                array_slice($pendencias, 0, $this->maxRegistros()),
            ),
            'mensagem' => $mensagemOrigem !== ''
                ? $mensagemOrigem
                : ($temPendencia
                    ? 'Constam pendências no CADIN do Município de São Paulo.'
                    : 'Nada consta no CADIN do Município de São Paulo.'),
        ];
    }
}
