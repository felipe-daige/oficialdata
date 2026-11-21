<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Fontes\Concerns\RelacaoPjeLegadoPorData;

/**
 * TJCE pelo PJe, 1º grau: por número e, desde 13/11/2026, por CPF/CNPJ.
 *
 * O acervo novo do 1º grau do Ceará nasce no PJe (`3…`) e o e-SAJ não o enxerga; a busca por
 * documento do e-SAJ também não devolve pessoa física (cinco partes PF locais sem retorno, 13/11).
 * Esta é a porta de descoberta da parte nesse acervo. A relação para em 30 por busca e o provider
 * divide o período de autuação; o que não couber vira período pendente declarado.
 * Medição e prova: docs/provedores/tjce/pje.md e smokes.md.
 */
class TjcePjePrimeiroGrauFonte extends TjcePjeFonteBase
{
    use RelacaoPjeLegadoPorData;

    public function chave(): string
    {
        return 'tjce_pje_primeiro_grau';
    }

    protected function caderno(): string
    {
        return 'primeiro-grau';
    }

    /** Ligada por config: entra na vitrine e na varredura por documento só com a chave ligada. */
    public function aceitaBuscaPorDocumento(): bool
    {
        return (bool) config('consultas.providers.tjce_pje.busca_documento', false);
    }

    public function aplicavelPara(array $alvo): bool
    {
        $p = $this->params($alvo);

        return ! empty($p['processo']) || ($this->aceitaBuscaPorDocumento() && ! empty($p['documento']));
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return $this->aceitaBuscaPorDocumento()
            ? 'Informe o CPF/CNPJ da parte ou o número do processo.'
            : parent::motivoIndisponivel($alvo);
    }
}
