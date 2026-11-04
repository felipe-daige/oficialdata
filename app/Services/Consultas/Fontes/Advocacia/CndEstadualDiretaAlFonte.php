<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteNaoIdempotente;

class CndEstadualDiretaAlFonte extends CndEstadualDiretaPortalFonteBase implements FonteNaoIdempotente
{
    public const UF = 'AL';

    public const GATE = 'cnd_estadual_direta_al';

    public function provider(): string
    {
        return 'sefaz_al_certidao';
    }

    public function slug(): string
    {
        return 'sefaz-al/certidao-debitos';
    }

    public function aceitaPessoa(): array
    {
        return ['PJ'];
    }

    public function pronta(): bool
    {
        return parent::pronta() && trim((string) config('rpa.sefaz_al.base_url', '')) !== '';
    }

    public function aplicavelPara(array $alvo): bool
    {
        return parent::aplicavelPara($alvo) && $this->documento($alvo) === '63112970000107';
    }

    public function motivoSemReteste(): string
    {
        return 'AL exige conferência da intenção anterior; não repetimos desafio, validação ou emissão automaticamente.';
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
        return 'SEFAZ-AL';
    }

    protected function estado(): string
    {
        return 'Alagoas';
    }

    protected function frase(array $raw): string
    {
        return 'Negativa SEFAZ-AL quanto a débitos tributários e obrigações acessórias, abrangendo todos os estabelecimentos. Não ampliar para dívida ativa/PGE.';
    }
}
