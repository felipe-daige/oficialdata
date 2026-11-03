<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteNaoIdempotente;

/** DF conserva chave comercial, gate fechado e ressalvas do original. */
class CndEstadualDiretaDfFonte extends CndEstadualDiretaPortalFonteBase implements FonteNaoIdempotente
{
    public const UF = 'DF';

    public const GATE = 'cnd_estadual_direta_df';

    public function provider(): string
    {
        return 'sefaz_df_certidao';
    }

    public function slug(): string
    {
        return 'sefaz-df/certidao-debitos';
    }

    public function aceitaPessoa(): array
    {
        return ['PJ'];
    }

    public function pronta(): bool
    {
        return parent::pronta() && trim((string) config('rpa.sefaz_df.base_url', '')) !== '';
    }

    public function aplicavelPara(array $alvo): bool
    {
        return parent::aplicavelPara($alvo) && in_array($this->documento($alvo), ['63112970000107', '44230464000160'], true);
    }

    public function motivoSemReteste(): string
    {
        return 'DF não entregou documento conferível; não repetimos. Confira o ato anterior. O valor não entregue será devolvido.';
    }

    protected function orgao(): string
    {
        return 'Receita do Distrito Federal';
    }

    protected function estado(): string
    {
        return 'Distrito Federal';
    }

    protected function frase(array $raw): string
    {
        return 'Negativa de tributos do Distrito Federal, inclusive dívida ativa. '.($raw['observacao_origem'] ?? '');
    }
}
