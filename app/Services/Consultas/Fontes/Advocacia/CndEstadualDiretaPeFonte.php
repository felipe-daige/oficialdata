<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteNaoIdempotente;

/** Mesmo produto cnd_estadual; negativa PE de dívida ativa, inválida para licitação. */
class CndEstadualDiretaPeFonte extends CndEstadualDiretaPortalFonteBase implements FonteNaoIdempotente
{
    public const UF = 'PE';

    public const GATE = 'cnd_estadual_direta_pe';

    public function provider(): string
    {
        return 'sefaz_pe_certidao';
    }

    public function slug(): string
    {
        return 'sefaz-pe/certidao-negativa';
    }

    public function aceitaPessoa(): array
    {
        return ['PJ'];
    }

    public function pronta(): bool
    {
        return parent::pronta() && trim((string) config('rpa.sefaz_pe.base_url', '')) !== '';
    }

    public function aplicavelPara(array $alvo): bool
    {
        return parent::aplicavelPara($alvo) && preg_match('/^\d{14}$/', $this->documento($alvo)) === 1;
    }

    public function motivoSemReteste(): string
    {
        return 'A SEFAZ-PE não entregou documento conferível. A emissão pode ter sido processada; não repetimos automaticamente. Confira a origem antes de autorizar novo ato. O valor desta consulta será devolvido.';
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        if ($status === 'sucesso' && ($raw['situacao'] ?? '') !== 'NEGATIVA') {
            return [];
        }

        $bloco = parent::normalizar($raw, $status);
        if ($status === 'sucesso' && isset($bloco['cnd_estadual']) && ($raw['situacao'] ?? null) === 'NEGATIVA') {
            $bloco['cnd_estadual']['escopo'] = 'divida_ativa';
            $bloco['cnd_estadual']['invalida_licitacao'] = true;
        }

        return $bloco;
    }

    protected function orgao(): string
    {
        return 'SEFAZ-PE';
    }

    protected function estado(): string
    {
        return 'Pernambuco';
    }

    protected function frase(array $raw): string
    {
        return 'Certidão negativa da SEFAZ-PE: não constam débitos em situação irregular inscritos na Dívida Ativa do Estado de Pernambuco. '.($raw['observacao_origem'] ?? 'Inválida para Licitação Pública; para essa finalidade, a origem indica a Certidão de Regularidade Fiscal.');
    }
}
