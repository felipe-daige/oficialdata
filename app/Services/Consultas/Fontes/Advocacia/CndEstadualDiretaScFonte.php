<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteNaoIdempotente;

class CndEstadualDiretaScFonte extends CndEstadualDiretaPortalFonteBase implements FonteNaoIdempotente
{
    public const UF = 'SC';

    public const GATE = 'cnd_estadual_direta_sc';

    public function provider(): string
    {
        return 'sefaz_sc_certidao';
    }

    public function slug(): string
    {
        return 'sefaz-sc/certidao-debitos';
    }

    public function aceitaPessoa(): array
    {
        return ['PJ'];
    }

    public function pronta(): bool
    {
        return parent::pronta() && trim((string) config('rpa.sefaz_sc.base_url', '')) !== '';
    }

    public function aplicavelPara(array $alvo): bool
    {
        return parent::aplicavelPara($alvo) && \App\Services\Consultas\Providers\SefazScCertidaoProvider::documentoAceito($this->documento($alvo));
    }

    public function motivoSemReteste(): string
    {
        return 'SC exige conferência da intenção anterior; não repetimos desafio, validação ou emissão automaticamente.';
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
        return 'SEFAZ-SC';
    }

    protected function estado(): string
    {
        return 'Santa Catarina';
    }

    protected function frase(array $raw): string
    {
        return 'Negativa SC para tributos, dívida ativa e demais débitos administrados pela SEF. Solicitante sem inscrição ICMS/SC; não ampliar para outros órgãos.';
    }
}
