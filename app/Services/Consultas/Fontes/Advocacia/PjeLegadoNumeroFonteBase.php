<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteReconheceNumero;
use App\Support\Egresso\Egresso;

/**
 * Fonte processual do PJe 1.x lida só por NÚMERO, num tribunal que divide o grau com outro sistema
 * (TJMG com eproc, TJCE com e-SAJ). Provider: {@see \App\Services\Consultas\Providers\PjeLegadoPorNumeroProvider}.
 *
 * - Declara `FonteReconheceNumero` (sistema `pje`): fica com o sequencial que nasce no PJe daquele
 *   tribunal e com o processo marcado `pje` (migrado para cá). O outro sistema não declara o contrato
 *   e fica com o resto; desligado o PJe, tudo volta a ele.
 * - Sem busca por CPF/CNPJ (a relação do PJe para em 30) e fora da vitrine: liberada só para o motor.
 * - Sem custo de origem: a varredura acompanha o outro grau do mesmo PJe toda vez.
 */
abstract class PjeLegadoNumeroFonteBase extends EsajProcessosFonteBase implements FonteReconheceNumero
{
    /**
     * Primeiros dígitos do sequencial CNJ que NASCEM neste PJe, medidos (DJEN, portal) — nunca presumidos.
     *
     * @return list<string>
     */
    abstract protected function prefixosDoSequencial(): array;

    /** Chave em `consultas.providers.*`. */
    abstract protected function chaveConfig(): string;

    public function sistema(): string
    {
        return 'pje';
    }

    public function reconheceNumero(string $numeroCnj, ?string $sistema = null): bool
    {
        if ($sistema !== null) {
            return strtolower($sistema) === $this->sistema();
        }

        $digitos = preg_replace('/\D/', '', $numeroCnj) ?? '';

        return strlen($digitos) === 20 && in_array($digitos[0], $this->prefixosDoSequencial(), true);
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
        return (bool) config('consultas.providers.'.$this->chaveConfig().'.habilitado', false)
            && Egresso::pronto($this->chave())
            && in_array($this->chave(), (array) config('advocacia.fontes_publicas_liberadas', []), true);
    }

    public function aplicavelPara(array $alvo): bool
    {
        return ! empty($this->params($alvo)['processo']);
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return 'O PJe do '.strtoupper($this->tribunal()).' é consultado só pelo número do processo.';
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
