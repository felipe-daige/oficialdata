<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteNaoIdempotente;
use App\Services\Consultas\Providers\SefazCeCertidaoProvider;

/** Mesmo produto estadual; HTML é original, impressão PDF é derivada. Gate fechado. */
class CndEstadualDiretaCeFonte extends CndEstadualDiretaPortalFonteBase implements FonteNaoIdempotente
{
    public const UF = 'CE';

    public const GATE = 'cnd_estadual_direta_ce';

    public function provider(): string
    {
        return 'sefaz_ce_certidao';
    }

    public function slug(): string
    {
        return 'sefaz-ce/certidao-debitos';
    }

    public function aceitaPessoa(): array
    {
        return ['PJ'];
    }

    public function pronta(): bool
    {
        return parent::pronta() && trim((string) config('rpa.sefaz_ce.base_url', '')) !== '';
    }

    public function aplicavelPara(array $alvo): bool
    {
        return parent::aplicavelPara($alvo) && SefazCeCertidaoProvider::documentoAceito($this->documento($alvo));
    }

    public function motivoSemReteste(): string
    {
        return 'CE exige conferência do pedido anterior; não repetimos emissão ou desafio automaticamente.';
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        $r = parent::normalizar($raw, $status);
        if ($status === 'sucesso' && isset($r[$this->chave()])) {
            $r[$this->chave()]['comprovante_arquivo'] = $raw['certidao_pdf_arquivo'] ?? null;
            $r[$this->chave()]['comprovante_arquivado_em'] = $raw['certidao_pdf_arquivado_em'] ?? null;
            foreach (['documento_original_arquivo', 'documento_original_sha256', 'documento_formato_original', 'documento_pdf_tipo', 'escopo'] as $k) {
                $r[$this->chave()][$k] = $raw[$k] ?? null;
            }
        }

        return $r;
    }

    protected function orgao(): string
    {
        return 'SEFAZ-CE';
    }

    protected function estado(): string
    {
        return 'Ceará';
    }

    protected function frase(array $raw): string
    {
        return 'Negativa dos registros do Cadastro de Inadimplentes da Fazenda Pública Estadual (CADINE), emitida pela PGE-CE. '
            .'HTML oficial preservado; PDF é impressão derivada desse original.';
    }
}
