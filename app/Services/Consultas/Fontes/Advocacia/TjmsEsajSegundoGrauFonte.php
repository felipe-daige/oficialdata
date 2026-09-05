<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TJMS — 2º grau, lido direto do e-SAJ público (`esaj.tjms.jus.br/cposg5`), R$ 0,00.
 *
 * **Tribunal NOVO na plataforma.** O TJMS estava vetado com "`200` de 5,7 KB, página de
 * indisponibilidade servida com código de sucesso". Aqueles 5,7 KB eram o **shell Next.js do
 * portal SAJ6** montado em `/esaj`, que renderiza no cliente e devolve o mesmo corpo para
 * qualquer rota inexistente. Não era indisponibilidade: era o caminho velho.
 *
 * O endereço real está no menu que o próprio portal publica em `/esaj/api/menus`.
 *
 * ## Medido em 2026-09-02, via proxy BR, sem captcha
 *
 * `DOCPARTE` com o CNPJ do Bradesco: **783 processos**, classes de Câmara (Apelação Cível,
 * Agravo de Instrumento).
 *
 * ⚠️ **O 1º grau deste mesmo tribunal exige reCAPTCHA v3** e por isso nasce gated — ver
 * {@see TjmsEsajPrimeiroGrauFonte}. É a única assimetria da família: aqui o 2º grau é a porta
 * barata e o 1º é a cara.
 *
 * ⚠️ O DJEN mostra `eproc1g.tjms.jus.br` em **170 de 250** permalinks contra 68 do e-SAJ: o MS
 * está migrando para o eproc. Este acervo é real e é grátis, mas está encolhendo.
 */
class TjmsEsajSegundoGrauFonte extends EsajProcessosFonteBase
{
    public function chave(): string
    {
        return 'tjms_esaj_segundo_grau';
    }

    protected function tribunal(): string
    {
        return 'tjms';
    }

    protected function caderno(): string
    {
        return 'segundo-grau';
    }

    protected function estadoPorExtenso(): string
    {
        return 'do Mato Grosso do Sul';
    }

    /** Segmento `J.TR` do CNJ para a Justiça Estadual. */
    public function tribunaisAtendidos(): array
    {
        return ['8.12'];
    }

    public function grausAtendidos(): array
    {
        return [2];
    }
}
