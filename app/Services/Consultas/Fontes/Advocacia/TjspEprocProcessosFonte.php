<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TJSP eproc por CPF/CNPJ com os DOIS graus numa consulta: a primeira forma, no ar de 01/12/2026 até a
 * troca por uma fonte por grau no mesmo dia (decisão do Felipe).
 *
 * @deprecated FORA do registro. Fica até o deploy seguinte reiniciar os workers e então é apagada,
 *             como manda o rito de remover fonte (CLAUDE.md: tirar do registro antes de apagar a classe).
 */
class TjspEprocProcessosFonte extends TjspEprocDocumentoFonteBase
{
    public function chave(): string
    {
        return 'tjsp_eproc_processos';
    }

    public function slug(): string
    {
        return 'tjsp-eproc/processos';
    }

    protected function caderno(): string
    {
        return 'primeiro-grau';
    }

    public function grausAtendidos(): array
    {
        return [1, 2];
    }

    public function params(array $alvo): array
    {
        return parent::params($alvo) + (($alvo['grau'] ?? '') !== '' ? ['grau' => (string) $alvo['grau']] : []);
    }
}
