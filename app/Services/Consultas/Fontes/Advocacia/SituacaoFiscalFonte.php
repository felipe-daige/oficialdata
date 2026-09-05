<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Fontes\FonteGovBrInfoSimples;
use App\Support\Documento;

/**
 * Receita Federal — Situação Fiscal (pendências PGFN + RFB) de CPF ou CNPJ, via portal e-CAC.
 * Exige login GOV.BR do SOLICITANTE (ver FonteGovBrInfoSimples).
 *
 * ⚠️ PARTICULARIDADE (doc do painel): o alvo NÃO vai em `cnpj`/`cpf` — vai em
 * `perfil_procurador_cnpj`/`perfil_procurador_cpf`. O portal exige que o titular do login GOV.BR
 * seja PROCURADOR do alvo no e-CAC (ou o próprio titular). Com a credencial de SISTEMA (fase de
 * validação) só resolve os documentos que esse login representa; a consulta de qualquer CNPJ/CPF
 * de terceiro depende da migração para cert A1 POR USUÁRIO (cada advogado usa suas procurações).
 *
 * Contrato confirmado só após smoke pago com credencial real — params/normalização vêm da doc do
 * painel (2026-07-24). Fica atrás do gate de smoke (validadaParaPublico, herdado) até validar.
 */
class SituacaoFiscalFonte extends FonteGovBrInfoSimples
{
    public function chave(): string
    {
        return 'receita_situacao_fiscal';
    }

    public function slug(): string
    {
        return 'receita-federal/situacao';
    }

    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.receita_situacao_fiscal', 1.00);
    }

    public function aplicavelPara(array $alvo): bool
    {
        $doc = Documento::normalizar((string) ($alvo['documento'] ?? $alvo['cpf'] ?? $alvo['cnpj'] ?? ''));

        return strlen($doc) === 11 || strlen($doc) === 14;
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return 'A Situação Fiscal exige um CPF ou CNPJ válido.';
    }

    /**
     * O alvo entra como `perfil_procurador_{cpf|cnpj}` (não `cpf`/`cnpj`) — por isso NÃO chama
     * parent::params (que injetaria o documento plano). A credencial GOV.BR do solicitante é
     * acrescentada como nas demais fontes autenticadas.
     */
    public function params(array $alvo): array
    {
        $doc = Documento::normalizar((string) ($alvo['documento'] ?? $alvo['cpf'] ?? $alvo['cnpj'] ?? ''));
        $tipo = strtoupper((string) ($alvo['tipo_pessoa'] ?? (strlen($doc) === 11 ? 'PF' : 'PJ')));

        $alvoParam = $tipo === 'PF'
            ? ['perfil_procurador_cpf' => $doc]
            : ['perfil_procurador_cnpj' => $doc];

        return $alvoParam + $this->credencialGovBr();
    }

    protected function mapearSucesso(array $data): array
    {
        $tipo = strtolower((string) ($data['tipo_documento'] ?? ''));
        $cadastrais = $tipo === 'cnpj'
            ? (array) ($data['dados_cadastrais_pj_matriz'] ?? [])
            : (array) ($data['dados_cadastrais_pf'] ?? []);

        $pendPgfn = is_array($data['pendencias_procuradoria_geral'] ?? null) ? $data['pendencias_procuradoria_geral'] : [];
        $pendRfb = is_array($data['pendencias_receita_federal'] ?? null) ? $data['pendencias_receita_federal'] : [];
        $totalPend = count($pendPgfn) + count($pendRfb);
        $certidao = (array) ($data['certidao_emitida'] ?? []);
        $socios = is_array($data['socios_e_administradores'] ?? null) ? $data['socios_e_administradores'] : [];

        return [
            // Veredito pela existência de PENDÊNCIAS (PGFN + RFB), não pela situação cadastral:
            // um CNPJ ATIVO pode ter débitos. Sem pendência = certidão negativa = regular.
            'status' => $totalPend > 0 ? 'Positiva' : 'Negativa',
            'nada_consta' => $totalPend === 0,
            'situacao_cadastral' => $cadastrais['situacao'] ?? null,
            'nome' => $data['nome'] ?? null,
            'documento' => $data['normalizado_cnpj'] ?? ($data['normalizado_cpf'] ?? ($data['cpf_cnpj'] ?? null)),
            'certidao_numero' => $certidao['certidao_negativa'] ?? null,
            'certidao_emissao' => $certidao['data_emissao'] ?? null,
            'certidao_validade' => $certidao['data_validade'] ?? null,
            'total_pendencias' => $totalPend,
            'pendencias_pgfn' => array_slice(array_values($pendPgfn), 0, 20),
            'pendencias_receita' => array_slice(array_values($pendRfb), 0, 20),
            'total_socios' => count($socios),
            'consulta_em' => $data['normalizado_data_hora_consulta'] ?? ($data['data_hora_consulta'] ?? null),
            'mensagem' => $totalPend > 0
                ? "Constam {$totalPend} pendência(s) fiscal(is) para este documento."
                : 'Nada consta — situação fiscal regular.',
        ];
    }
}
