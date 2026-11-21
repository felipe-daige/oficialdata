<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Fontes\Concerns\RelacaoPjeLegadoPorData;

/**
 * Fonte processual de um tribunal cuja consulta pública é só o PJe 1.x, lida por número e por
 * CPF/CNPJ pelo {@see \App\Services\Consultas\Providers\PjeLegadoPortaisProvider} (14/11/2026).
 *
 * Tudo do portal vem de `consultas.providers.pje_legado.portais.{tribunal}`: segmento, graus e os
 * graus com busca por documento. Como o PJe é o único sistema público do tribunal, ela reconhece
 * qualquer sequencial (o legado migrado entra com o mesmo número).
 */
abstract class PjeLegadoPortalFonteBase extends PjeLegadoNumeroFonteBase
{
    use RelacaoPjeLegadoPorData;

    public function chave(): string
    {
        return $this->tribunal().'_pje_'.str_replace('-', '_', $this->caderno());
    }

    public function provider(): string
    {
        return 'pje_legado';
    }

    public function slug(): string
    {
        return $this->tribunal().'-pje/'.$this->caderno();
    }

    protected function chaveConfig(): string
    {
        return 'pje_legado.portais.'.$this->tribunal();
    }

    public function tribunaisAtendidos(): array
    {
        $s = (string) config('consultas.providers.'.$this->chaveConfig().'.segmento', '');

        return $s === '' ? [] : [$s[0].'.'.substr($s, 1)];
    }

    public function grausAtendidos(): array
    {
        return [$this->grau()];
    }

    /** Único sistema público do tribunal: todo sequencial é dele. */
    protected function prefixosDoSequencial(): array
    {
        return ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];
    }

    private function grau(): int
    {
        return $this->caderno() === 'segundo-grau' ? 2 : 1;
    }

    /** Ligada por config e só no grau com prova (`graus_documento`). */
    public function aceitaBuscaPorDocumento(): bool
    {
        $c = (array) config('consultas.providers.'.$this->chaveConfig(), []);

        return (bool) ($c['busca_documento'] ?? false)
            && in_array($this->grau(), array_map('intval', (array) ($c['graus_documento'] ?? [])), true);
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
