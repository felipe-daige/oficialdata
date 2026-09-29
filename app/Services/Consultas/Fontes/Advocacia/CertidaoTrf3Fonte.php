<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Fontes\Concerns\VereditoNadaConsta;
use App\Services\Consultas\Fontes\FonteCertidaoInfoSimples;

/**
 * Certidão de Distribuição do TRF3 (Justiça Federal 3ª Região — SP/MS), sem GOV.BR.
 * Contrato em docs/provedores/infosimples/README.md.
 *
 * ⚠️ Ao contrário dos TJs (2 etapas), o TRF3 **resolve na etapa 1**: `tribunal/trf3/certidao-distr`
 * já devolve `nada_consta` + `numero_certidao` + `site_receipt`. Por isso é SINGLE-CALL — a etapa 2
 * (`obter-certidao`) só rebaixaria o mesmo PDF por outra cobrança. Se o PDF OFICIAL da etapa 2 vier
 * a ser exigido, promover para FonteDuasEtapas (a máquina de estados já suporta).
 *
 * Gated (validadaParaPublico) até o smoke pago confirmar params/abrangência.
 */
class CertidaoTrf3Fonte extends FonteCertidaoInfoSimples
{
    use VereditoNadaConsta;

    public function chave(): string
    {
        return 'certidao_trf3';
    }

    public function slug(): string
    {
        return 'tribunal/trf3/certidao-distr';
    }

    /**
     * De pé por UM de dois caminhos: a revenda liberada, ou o caminho direto
     * ({@see CertidaoTrf3DiretaFonte}, robô no formulário do TRF3) pronto — o resolver troca a
     * instância no job. A revenda está PAUSADA na InfoSimples desde a validação de 2026-07-25.
     */
    public function pronta(): bool
    {
        return $this->revendaLiberada() || $this->diretaPronta();
    }

    /**
     * 🔴 Sem a revenda liberada, esta instância só existe para ser TROCADA pela direta — que exige
     * documento. Alvo sem documento chegando aqui iria para o slug pausado da InfoSimples.
     */
    public function aplicavelPara(array $alvo): bool
    {
        if (! $this->revendaLiberada()) {
            return false;
        }

        return trim((string) ($alvo['razao_social'] ?? $alvo['nome'] ?? '')) !== '';
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return $this->revendaLiberada()
            ? 'A Certidão de Distribuição do TRF3 exige o nome/razão social do consultado.'
            : 'A certidão do TRF3 exige o CPF ou o CNPJ do consultado. Nada foi cobrado.';
    }

    private function revendaLiberada(): bool
    {
        return parent::pronta() && $this->validadaParaPublico();
    }

    private function diretaPronta(): bool
    {
        $direta = app(\App\Services\Consultas\FonteRegistry::class)
            ->get(\App\Services\Consultas\CaminhoDiretoResolver::CAMINHOS_DIRETOS[$this->chave()] ?? '');

        return $direta instanceof CertidaoTrf3DiretaFonte && $direta->pronta();
    }

    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.certidao_trf3', 1.00);
    }

    public function params(array $alvo): array
    {
        // ⚠️ Endpoint recusa documento + nome JUNTOS (607: "'cpf' não deve ser informado caso
        // 'nome' ou 'razao_social' forem informados" — smoke pago 2026-07-25). A doc do painel
        // lista o par `cpf`+`nome`, mas o endpoint vivo exige UM identificador. O fonte é
        // nome-first (aplicavelPara exige nome) — então NÃO chama parent::params (que injetaria
        // cpf/cnpj) e envia só o nome/razão social.
        $params = [
            'abrangencia' => (string) config('advocacia.trf3.abrangencia', '1'),
            'tipo' => (string) config('advocacia.trf3.tipo', '1'),
        ];

        $nome = trim((string) ($alvo['razao_social'] ?? $alvo['nome'] ?? ''));
        if (strtoupper((string) ($alvo['tipo_pessoa'] ?? 'PJ')) === 'PF') {
            $params['nome'] = $nome;
        } else {
            $params['razao_social'] = $nome;
        }

        return $params;
    }

    protected function mapearSucesso(array $data): array
    {
        // O resultado sai na etapa 1 e o PDF vem em `site_receipt`. 🔴 O `?? true` que estava
        // aqui inventava um nada-consta quando a origem omitia o campo — desfecho seguro para o
        // alvo e errado para quem paga pela diligência. Regra canônica no trait.
        $status = $this->vereditoNadaConsta($data['nada_consta'] ?? null, $data['mensagem'] ?? null);
        $nadaConsta = $status === 'Negativa';

        return [
            'status' => $status,
            'nada_consta' => $nadaConsta,
            'certidao_codigo' => $data['numero_certidao'] ?? null,
            'codigo_verificacao' => $data['codigo_verificacao'] ?? null,
            'protocolo' => $data['dados_solicitacao']['protocolo'] ?? null,
            'mensagem' => $nadaConsta
                ? 'Nada consta na distribuição do TRF3.'
                : 'Constam feitos na distribuição do TRF3.',
        ];
    }
}
