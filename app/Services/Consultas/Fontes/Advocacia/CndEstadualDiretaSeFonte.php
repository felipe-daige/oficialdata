<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteNaoIdempotente;
use App\Services\Consultas\Providers\SefazSeCertidaoProvider;

/**
 * CND estadual de SE pelo robô próprio (login A1 da casa), para CNPJ e CPF. Aberta em 09/12/2026;
 * até então só o CNPJ da casa (piloto). docs/provedores/sefaz-se/README.md
 */
class CndEstadualDiretaSeFonte extends CndEstadualDiretaPortalFonteBase implements FonteNaoIdempotente
{
    public const UF = 'SE';

    public const GATE = 'cnd_estadual_direta_se';

    public function provider(): string
    {
        return 'sefaz_se_certidao';
    }

    public function slug(): string
    {
        return 'sefaz-se/certidao-debitos';
    }

    public function pronta(): bool
    {
        return parent::pronta() && filled(config('rpa.sefaz_se.base_url'));
    }

    public function aplicavelPara(array $alvo): bool
    {
        return parent::aplicavelPara($alvo) && SefazSeCertidaoProvider::documentoAceito($this->documento($alvo));
    }

    public function motivoSemReteste(): string
    {
        return 'SE não emitiu; repetimos pelo robô próprio, sem revenda.';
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
        return 'SEFAZ-SE';
    }

    protected function estado(): string
    {
        return 'Sergipe';
    }

    protected function frase(array $raw): string
    {
        return $raw['escopo_literal'] ?? 'Certidão estadual de Sergipe; conferir escopo e ressalvas do original.';
    }
}
