<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteNaoIdempotente;

/** Fora do FonteRegistry. Mesmo produto cnd_estadual, somente UF=AP e CNPJ medido. */
class CndEstadualDiretaApFonte extends CndEstadualDiretaPortalFonteBase implements FonteNaoIdempotente
{
    public const UF = 'AP';

    public const GATE = 'cnd_estadual_direta_ap';

    public function provider(): string
    {
        return 'sefaz_ap_certidao';
    }

    public function slug(): string
    {
        return 'sefaz-ap/certidao-debitos';
    }

    public function aceitaPessoa(): array
    {
        return ['PJ'];
    }

    public function pronta(): bool
    {
        return parent::pronta() && trim((string) config('rpa.sefaz_ap.base_url', '')) !== '';
    }

    public function aplicavelPara(array $alvo): bool
    {
        return parent::aplicavelPara($alvo) && preg_match('/^\d{14}$/', $this->documento($alvo)) === 1;
    }

    public function motivoSemReteste(): string
    {
        return 'A SEFAZ-AP não entregou o documento conferível. O pedido pode ter sido processado; não repetimos a emissão automaticamente. Confira a certidão na origem antes de autorizar novo ato. O valor desta consulta será devolvido.';
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        $blocos = parent::normalizar($raw, $status);
        if ($status === 'sucesso' && ($raw['validade_calculada'] ?? false) === true && isset($blocos['cnd_estadual'])) {
            $blocos['cnd_estadual'] += [
                'validade_calculada' => true,
                'situacao_origem' => $raw['situacao_origem'] ?? null,
                'escopo' => $raw['escopo'] ?? null,
            ];
        }

        return $blocos;
    }

    protected function orgao(): string
    {
        return 'SEFAZ-AP';
    }

    protected function estado(): string
    {
        return 'Amapá';
    }

    protected function estadoRegido(): string
    {
        return 'do Amapá';
    }

    protected function frase(array $raw): string
    {
        return trim(parent::frase($raw).' '.($raw['observacao_origem'] ?? ''));
    }

    protected function abrangencia(): string
    {
        return 'Abrange tributos estaduais e dívida ativa do Estado, no âmbito da SEFAZ e da PGE registrados no SATE.';
    }
}
