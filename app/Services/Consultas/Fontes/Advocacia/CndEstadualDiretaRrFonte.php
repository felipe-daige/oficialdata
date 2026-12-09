<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteNaoIdempotente;

class CndEstadualDiretaRrFonte extends CndEstadualDiretaPortalFonteBase implements FonteNaoIdempotente
{
    public const UF = 'RR';

    public const GATE = 'cnd_estadual_direta_rr';

    public function provider(): string
    {
        return 'sefaz_rr_certidao';
    }

    public function slug(): string
    {
        return 'sefaz-rr/certidao-debitos';
    }

    public function aceitaPessoa(): array
    {
        return ['PJ'];
    }

    public function pronta(): bool
    {
        return parent::pronta() && trim((string) config('rpa.sefaz_rr.base_url', '')) !== '';
    }

    /** Independente do gate público: requer provisionamento explícito do runtime local.
     * A autorização nominal 2Captcha consumida não habilita pedidos do piloto.
     */
    public function prontaParaPilotoAdministrativo(): bool
    {
        return config('rpa.sefaz_rr.piloto_admin', false)
            && config('rpa.sefaz_rr.piloto_ocr') === 'local'
            && filled(config('rpa.sefaz_rr.base_url')) && filled(config('rpa.token'));
    }

    /** O formulário do RR pede a razão social; o portal costuma preencher, e esta só entra se vier vazio. */
    public function params(array $alvo): array
    {
        $nome = trim((string) ($alvo['razao_social'] ?? $alvo['nome'] ?? ''));

        return parent::params($alvo) + ($nome !== '' ? ['razao_social' => $nome] : []);
    }

    public function aplicavelPara(array $alvo): bool
    {
        return parent::aplicavelPara($alvo) && \App\Services\Consultas\Providers\SefazRrCertidaoProvider::documentoAceito($this->documento($alvo));
    }

    public function motivoSemReteste(): string
    {
        return 'RR exige conferência da intenção anterior; não repetimos desafio, validação ou emissão automaticamente.';
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        $r = parent::normalizar($raw, $status);
        if ($status === 'sucesso' && isset($r[$this->chave()])) {
            $r[$this->chave()]['comprovante_arquivo'] = $raw['certidao_pdf_arquivo'] ?? null;
            $r[$this->chave()]['comprovante_arquivado_em'] = $raw['certidao_pdf_arquivado_em'] ?? null;
            $r[$this->chave()]['escopo'] = $raw['escopo'] ?? null;
        }

        return $r;
    }

    protected function orgao(): string
    {
        return 'SEFAZ-RR';
    }

    protected function estado(): string
    {
        return 'Roraima';
    }

    protected function frase(array $raw): string
    {
        return 'Negativa de obrigações e débitos tributários administrados pela SEFAZ-RR. Não abrange débitos ainda não processados; nome e CNPJ informados pelo solicitante.';
    }
}
