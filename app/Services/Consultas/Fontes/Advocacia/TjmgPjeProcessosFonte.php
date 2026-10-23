<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteReconheceNumero;
use App\Support\Egresso\Egresso;

/**
 * TJMG pelo PJe 1.x — só por NÚMERO, só 1º grau: o acervo `5…` que ainda não migrou para o eproc.
 *
 * Volta em 2026-10-23 por outro caminho e com outro escopo. A leitura antiga (`tjmg_pje_processos`
 * pelo robô) saiu do projeto em 2026-09-14 porque a relação por CPF/CNPJ para em 30 processos; isso
 * não atinge a busca por número, que é a do monitoramento. Por isso esta fonte não busca por
 * documento e não entra na vitrine (`advocacia.grupos.processual`) — fica liberada só para o motor.
 *
 * Divide o tribunal com o eproc ({@see TjmgEprocPrimeiroGrauFonte}): o PJe numera `5…`, o eproc `1…`,
 * e o TJMG migra o `5…` para o eproc com o MESMO número. Esta fonte reconhece o `5…` e quem já está
 * marcado como `pje`; o migrado (`extras.migrado_para = eproc`) e o resto ficam com o eproc, que não
 * declara o contrato. PJe sem o número devolve a vez ao eproc (`TribunalRouter::outrosSistemas`).
 *
 * Contrato: docs/provedores/tjmg/pje.md.
 */
class TjmgPjeProcessosFonte extends EsajProcessosFonteBase implements FonteReconheceNumero
{
    public function chave(): string
    {
        return 'tjmg_pje_processos';
    }

    public function provider(): string
    {
        return 'tjmg_pje';
    }

    public function slug(): string
    {
        return 'tjmg-pje/primeiro-grau';
    }

    protected function tribunal(): string
    {
        return 'tjmg';
    }

    protected function caderno(): string
    {
        return 'primeiro-grau';
    }

    protected function estadoPorExtenso(): string
    {
        return 'de Minas Gerais';
    }

    public function tribunaisAtendidos(): array
    {
        return ['8.13'];
    }

    public function grausAtendidos(): array
    {
        return [1];
    }

    public function sistema(): string
    {
        return 'pje';
    }

    /** O `5…` que nasce no PJe do TJMG, ou o processo já marcado como `pje`. */
    public function reconheceNumero(string $numeroCnj, ?string $sistema = null): bool
    {
        if ($sistema !== null) {
            return strtolower($sistema) === $this->sistema();
        }

        $digitos = preg_replace('/\D/', '', $numeroCnj) ?? '';

        return strlen($digitos) === 20 && $digitos[0] === '5';
    }

    /** A relação por documento para em 30, os mais antigos — ver o cabeçalho. */
    public function aceitaBuscaPorDocumento(): bool
    {
        return false;
    }

    public function aceitaBuscaPorOab(): bool
    {
        return false;
    }

    /** Origem pública, sem captcha e sem proxy pago. */
    public function custoCreditos(): float
    {
        return 0.0;
    }

    public function pronta(): bool
    {
        return (bool) config('consultas.providers.tjmg_pje.habilitado', false)
            && Egresso::pronto($this->chave())
            && in_array($this->chave(), (array) config('advocacia.fontes_publicas_liberadas', []), true);
    }

    public function aplicavelPara(array $alvo): bool
    {
        return ! empty($this->params($alvo)['processo']);
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return 'O PJe do TJMG é consultado só pelo número do processo.';
    }

    /** Uma ficha por consulta: não há relação a cortar. */
    public function tetoDaRelacao(): ?int
    {
        return null;
    }

    protected function chavesExtras(): array
    {
        return array_merge(parent::chavesExtras(), ['sistema_origem', 'identidade_confirmada']);
    }

    public function movimentacoesDe(array $registro): array
    {
        $out = parent::movimentacoesDe($registro);
        usort($out, fn ($a, $b) => strcmp($b['data'], $a['data']));

        return $out;
    }
}
