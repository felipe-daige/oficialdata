<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteNaoIdempotente;
use App\Services\Consultas\Providers\SefazSpCertidaoProvider;

/** Mesmo produto; SIDEB consolidado SFP/PGE, gate fechado. */
class CndEstadualDiretaSpFonte extends CndEstadualDiretaPortalFonteBase implements FonteNaoIdempotente
{
    public const UF = 'SP';

    public const GATE = 'cnd_estadual_direta_sp';

    public function provider(): string
    {
        return 'sefaz_sp_certidao';
    }

    public function slug(): string
    {
        return 'sefaz-sp/certidao-negativa';
    }

    public function aceitaPessoa(): array
    {
        return ['PJ'];
    }

    public function pronta(): bool
    {
        return parent::pronta() && trim((string) config('rpa.sefaz_sp.base_url', '')) !== '';
    }

    public function aplicavelPara(array $alvo): bool
    {
        return parent::aplicavelPara($alvo) && SefazSpCertidaoProvider::documentoAutorizado((string) $this->documento($alvo));
    }

    public function motivoSemReteste(): string
    {
        return 'SP não entregou documento conferível; pode haver emissão já processada. Não repetimos automaticamente. Confira a origem. O valor desta consulta será devolvido.';
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        if ($status === 'sucesso' && (($raw['situacao'] ?? '') !== 'NEGATIVA'
            || ($raw['data_conferida_com_origem'] ?? false) !== true)) {
            return [];
        }

        $bloco = parent::normalizar($raw, $status);
        if ($status === 'sucesso' && isset($bloco['cnd_estadual'])) {
            foreach (['escopo', 'abrange_matriz_filiais', 'data_emissao_pdf_original', 'data_emissao_origem_original', 'data_pdf_formato', 'data_conferida_com_origem', 'validade_calculada', 'prazo_validade_dias'] as $campo) {
                $bloco['cnd_estadual'][$campo] = $raw[$campo] ?? null;
            }
        }

        return $bloco;
    }

    protected function orgao(): string
    {
        return 'SFP/PGE-SP';
    }

    protected function estado(): string
    {
        return 'São Paulo';
    }

    protected function frase(array $raw): string
    {
        return 'Certidão negativa de tributos estaduais da SFP e dívida ativa da PGE-SP, abrangendo matriz e filiais. '.($raw['observacao_origem'] ?? '');
    }
}
