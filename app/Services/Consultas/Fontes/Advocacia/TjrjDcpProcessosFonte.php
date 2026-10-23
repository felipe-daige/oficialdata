<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteReconheceNumero;
use App\Support\Egresso\Egresso;

/**
 * TJRJ pelo sistema antigo (DCP) — só por NÚMERO, só 1º grau: o acervo `0…` anterior ao eproc.
 *
 * Divide o 1º grau com o eproc ({@see TjrjEprocPrimeiroGrauFonte}), que numera `3…` e não acha o
 * `0…` por número (responde `retry`). Esta fonte reconhece o `0…` e quem já está marcado `dcp`; o
 * resto fica com o eproc, que não declara o contrato. DCP sem o número (ou o TJRJ apontando outro
 * sistema) devolve a vez ao eproc (`TribunalRouter::outrosSistemas`).
 *
 * Fica liberada só para o motor: não busca por documento e não entra na vitrine
 * (`advocacia.grupos.processual`). A fonte paga `tjrj_processos` (InfoSimples, por parte e comarca,
 * travada no `600`) segue desligada; esta lê a Consulta Processual pública, de graça.
 *
 * Contrato: docs/provedores/tjrj/dcp.md.
 */
class TjrjDcpProcessosFonte extends EsajProcessosFonteBase implements FonteReconheceNumero
{
    public function chave(): string
    {
        return 'tjrj_dcp_processos';
    }

    public function provider(): string
    {
        return 'tjrj_dcp';
    }

    public function slug(): string
    {
        return 'tjrj-dcp/primeiro-grau';
    }

    protected function tribunal(): string
    {
        return 'tjrj';
    }

    protected function caderno(): string
    {
        return 'primeiro-grau';
    }

    protected function estadoPorExtenso(): string
    {
        return 'do Rio de Janeiro';
    }

    public function tribunaisAtendidos(): array
    {
        return ['8.19'];
    }

    public function grausAtendidos(): array
    {
        return [1];
    }

    public function sistema(): string
    {
        return 'dcp';
    }

    /** O `0…` do acervo anterior ao eproc, ou o processo já marcado como `dcp`. */
    public function reconheceNumero(string $numeroCnj, ?string $sistema = null): bool
    {
        if ($sistema !== null) {
            return strtolower($sistema) === $this->sistema();
        }

        $digitos = preg_replace('/\D/', '', $numeroCnj) ?? '';

        return strlen($digitos) === 20 && $digitos[0] === '0';
    }

    public function aceitaBuscaPorDocumento(): bool
    {
        return false;
    }

    public function aceitaBuscaPorOab(): bool
    {
        return false;
    }

    /** API pública, sem captcha e sem proxy pago. */
    public function custoCreditos(): float
    {
        return 0.0;
    }

    public function pronta(): bool
    {
        return (bool) config('consultas.providers.tjrj_dcp.habilitado', false)
            && Egresso::pronto($this->chave())
            && in_array($this->chave(), (array) config('advocacia.fontes_publicas_liberadas', []), true);
    }

    public function aplicavelPara(array $alvo): bool
    {
        return ! empty($this->params($alvo)['processo']);
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return 'O sistema antigo do TJRJ é consultado só pelo número do processo.';
    }

    /** Uma ficha por consulta: não há relação a cortar. */
    public function tetoDaRelacao(): ?int
    {
        return null;
    }

    protected function chavesExtras(): array
    {
        return array_merge(parent::chavesExtras(), ['sistema_origem', 'identidade_confirmada', 'situacao']);
    }

    public function movimentacoesDe(array $registro): array
    {
        $out = parent::movimentacoesDe($registro);
        usort($out, fn ($a, $b) => strcmp($b['data'], $a['data']));

        return $out;
    }
}
