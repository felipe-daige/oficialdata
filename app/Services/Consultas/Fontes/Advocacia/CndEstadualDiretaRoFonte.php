<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteNaoIdempotente;
use App\Services\Consultas\Providers\SefazRoCertidaoProvider;

/** CND estadual de RO pelo robô próprio (09/12/2026): HTML oficial e PDF de impressão. CNPJ e CPF. */
class CndEstadualDiretaRoFonte extends CndEstadualDiretaPortalFonteBase implements FonteNaoIdempotente
{
    public const UF = 'RO';

    public const GATE = 'cnd_estadual_direta_ro';

    public function provider(): string
    {
        return 'sefaz_ro_certidao';
    }

    public function slug(): string
    {
        return 'sefaz-ro/certidao-negativa';
    }

    public function pronta(): bool
    {
        return parent::pronta() && trim((string) config('rpa.sefaz_ro.base_url', '')) !== '';
    }

    public function aplicavelPara(array $alvo): bool
    {
        return parent::aplicavelPara($alvo) && SefazRoCertidaoProvider::documentoAceito($this->documento($alvo));
    }

    public function motivoSemReteste(): string
    {
        return 'RO não entregou certidão conferível; o pedido não é reenviado automaticamente.';
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        $r = parent::normalizar($raw, $status);
        if ($status === 'sucesso' && isset($r[$this->chave()])) {
            $r[$this->chave()]['comprovante_arquivo'] = $raw['certidao_pdf_arquivo'] ?? null;
            $r[$this->chave()]['comprovante_arquivado_em'] = $raw['certidao_pdf_arquivado_em'] ?? null;
            foreach (['documento_original_arquivo', 'documento_original_sha256', 'documento_formato_original', 'documento_pdf_tipo', 'escopo', 'codigo_controle'] as $k) {
                $r[$this->chave()][$k] = $raw[$k] ?? null;
            }
        }

        return $r;
    }

    protected function orgao(): string
    {
        return 'SEFIN-RO';
    }

    protected function estado(): string
    {
        return 'Rondônia';
    }

    protected function frase(array $raw): string
    {
        return 'Certidão negativa de tributos estaduais e dívida ativa tributária da SEFIN-RO. HTML oficial preservado; PDF é impressão derivada desse original.';
    }
}
