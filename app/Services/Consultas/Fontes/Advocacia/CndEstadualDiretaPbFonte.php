<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteNaoIdempotente;

/** Mesma chave/preço; PB REGULAR com escopo e ressalvas próprios, fora do registry. */
class CndEstadualDiretaPbFonte extends CndEstadualDiretaPortalFonteBase implements FonteNaoIdempotente
{
    public const UF = 'PB';

    public const GATE = 'cnd_estadual_direta_pb';

    public function provider(): string
    {
        return 'sefaz_pb_certidao';
    }

    public function slug(): string
    {
        return 'sefaz-pb/certidao-debitos';
    }

    public function aceitaPessoa(): array
    {
        return ['PJ'];
    }

    public function pronta(): bool
    {
        return parent::pronta() && trim((string) config('rpa.sefaz_pb.base_url', '')) !== '';
    }

    public function aplicavelPara(array $alvo): bool
    {
        return parent::aplicavelPara($alvo) && in_array($this->documento($alvo), ['63112970000107', '44230464000160'], true);
    }

    public function motivoSemReteste(): string
    {
        return 'PB não entregou documento conferível; não repetimos a emissão. Confira o ato anterior e eventual captcha na origem. O valor desta consulta será devolvido.';
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        if ($status === 'sucesso' && (($raw['situacao_origem'] ?? '') !== 'REGULAR'
            || ($raw['situacao'] ?? '') !== 'NEGATIVA')) {
            return [];
        }
        $r = parent::normalizar($raw, $status);
        if ($status === 'sucesso' && isset($r['cnd_estadual'])) {
            foreach (['escopo', 'situacao_origem', 'sem_inscricao_ativa', 'validade_calculada', 'prazo_validade_dias'] as $c) {
                $r['cnd_estadual'][$c] = $raw[$c] ?? null;
            }
        }

        return $r;
    }

    protected function orgao(): string
    {
        return 'SEFAZ-PB';
    }

    protected function estado(): string
    {
        return 'Paraíba';
    }

    protected function frase(array $raw): string
    {
        return 'Certidão SEFAZ-PB: situação REGULAR quanto a débitos fiscais administrativos definitivamente constituídos e inscritos em dívida ativa. '.($raw['observacao_origem'] ?? '');
    }
}
