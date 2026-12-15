<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteNaoIdempotente;
use App\Services\Consultas\Providers\SefazPiCertidaoProvider;

/** CND estadual do PI pelo portal público do SIAT, com PDF original da SEFAZ-PI. */
final class CndEstadualDiretaPiFonte extends CndEstadualDiretaPortalFonteBase implements FonteNaoIdempotente
{
    public const UF = 'PI';

    public const GATE = 'cnd_estadual_direta_pi';

    public function provider(): string
    {
        return 'sefaz_pi_certidao';
    }

    public function slug(): string
    {
        return 'sefaz-pi/certidao-negativa';
    }

    public function pronta(): bool
    {
        return parent::pronta() && trim((string) config('rpa.sefaz_pi.base_url', '')) !== '';
    }

    public function aplicavelPara(array $alvo): bool
    {
        return parent::aplicavelPara($alvo) && SefazPiCertidaoProvider::documentoAceito($this->documento($alvo));
    }

    public function motivoSemReteste(): string
    {
        return 'A SEFAZ-PI não entregou uma certidão conferível. O pedido não é reenviado automaticamente.';
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        $r = parent::normalizar($raw, $status);
        if ($status === 'sucesso' && isset($r[$this->chave()])) {
            $r[$this->chave()]['comprovante_arquivo'] = $raw['certidao_pdf_arquivo'] ?? null;
            $r[$this->chave()]['comprovante_arquivado_em'] = $raw['certidao_pdf_arquivado_em'] ?? null;
            foreach (['escopo', 'numero_solicitacao', 'tipo_solicitacao', 'validade_calculada', 'reemissao_vigente'] as $campo) {
                $r[$this->chave()][$campo] = $raw[$campo] ?? null;
            }
        }

        return $r;
    }

    protected function orgao(): string
    {
        return 'SEFAZ-PI';
    }

    protected function estado(): string
    {
        return 'Piauí';
    }
}
