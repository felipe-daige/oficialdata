<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * Pesquisa processual do TJGO (Projudi "de fábrica", não o fork SCMPP), por CPF/CNPJ/nome/número
 * — sem login, achado em 2026-09-22 sondando o link "Pública processual" da landing.
 *
 * 🔴 **A busca é ÚNICA para 1º e 2º grau** — a origem não marca instância por linha, então
 * `grausAtendidos()` declara os dois e o parser nunca escreve `grau`/`classe`/`assunto` (a
 * relação não traz essas colunas; moram na ficha, não implementada). `caderno()` devolve um valor
 * fixo só porque a base o exige para montar `recebido_em`/`juiz`/`relator` — nenhum dos três é
 * populado por este parser, então o ramo escolhido é inerte.
 *
 * Custa um token de Turnstile por consulta (residencial). Ver `ProjudiTjgoProvider` e
 * docs/provedores/tjgo-projudi/README.md.
 */
class TjgoProjudiProcessosFonte extends EsajProcessosFonteBase
{
    public function chave(): string
    {
        return 'tjgo_projudi_processos';
    }

    public function provider(): string
    {
        return 'projudi_tjgo';
    }

    public function slug(): string
    {
        return 'projudi_tjgo/tjgo';
    }

    protected function tribunal(): string
    {
        return 'tjgo';
    }

    /** Inerte — ver docblock da classe. */
    protected function caderno(): string
    {
        return 'primeiro-grau';
    }

    protected function estadoPorExtenso(): string
    {
        return 'de Goiás';
    }

    public function siglaCurta(): string
    {
        return 'TJGO';
    }

    public function tribunaisAtendidos(): array
    {
        return ['8.09'];
    }

    public function grausAtendidos(): array
    {
        return [1, 2];
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.providers.projudi_tjgo.custo_captcha', 0.03);
    }

    /**
     * Pronta quando o gate está ligado, liberada E a saída residencial está ligada — mesmo
     * princípio do Projudi do TJPR: fonte "coberta" que devolve Turnstile recusado a 100% é pior
     * que fonte descoberta.
     */
    public function pronta(): bool
    {
        if (! (bool) config('consultas.providers.projudi_tjgo.habilitado', false)) {
            return false;
        }

        if (! (bool) config('rpa.proxy_residencial.ativo', false)) {
            return false;
        }

        return in_array($this->chave(), (array) config('advocacia.fontes_publicas_liberadas', []), true);
    }
}
