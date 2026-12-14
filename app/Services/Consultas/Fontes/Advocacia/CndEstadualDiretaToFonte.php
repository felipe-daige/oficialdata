<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteNaoIdempotente;
use App\Services\Consultas\Providers\SefazToCertidaoProvider;

/** CND estadual de TO pelo robô próprio (10/12/2026): PDF oficial da SEFAZ-TO. CNPJ e CPF. */
class CndEstadualDiretaToFonte extends CndEstadualDiretaPortalFonteBase implements FonteNaoIdempotente
{
    public const UF = 'TO';

    public const GATE = 'cnd_estadual_direta_to';

    public function provider(): string
    {
        return 'sefaz_to_certidao';
    }

    public function slug(): string
    {
        return 'sefaz-to/certidao-negativa';
    }

    public function pronta(): bool
    {
        return parent::pronta() && trim((string) config('rpa.sefaz_to.base_url', '')) !== '';
    }

    public function aplicavelPara(array $alvo): bool
    {
        return parent::aplicavelPara($alvo) && SefazToCertidaoProvider::documentoAceito($this->documento($alvo));
    }

    public function motivoSemReteste(): string
    {
        return 'TO não entregou certidão conferível; o pedido não é reenviado automaticamente.';
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        $r = parent::normalizar($raw, $status);
        if ($status === 'sucesso' && isset($r[$this->chave()])) {
            $r[$this->chave()]['comprovante_arquivo'] = $raw['certidao_pdf_arquivo'] ?? null;
            $r[$this->chave()]['comprovante_arquivado_em'] = $raw['certidao_pdf_arquivado_em'] ?? null;
            foreach (['escopo', 'codigo_validador', 'prazo_validade_dias', 'validade_calculada'] as $k) {
                $r[$this->chave()][$k] = $raw[$k] ?? null;
            }
        }

        return $r;
    }

    protected function orgao(): string
    {
        return 'SEFAZ-TO';
    }

    protected function estado(): string
    {
        return 'Tocantins';
    }

    protected function frase(array $raw): string
    {
        return 'Certidão negativa de débitos inscritos em dívida ativa da SEFAZ-TO, válida por trinta dias da emissão. PDF oficial preservado.';
    }
}
