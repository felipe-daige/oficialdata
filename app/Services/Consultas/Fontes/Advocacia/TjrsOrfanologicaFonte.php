<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TJRS · "Certidão Judicial Cível Negativa de 1º Grau - Orfanológica" (`tipoDocumento` 5,
 * classe `cciv1o`).
 *
 * 🔴 **É a única do formulário que não fala em "distribuição".** O corpo do PDF real emitido em
 * 2026-09-21 (código `6fd094a6f362a2989fe8874a18148051`) diz *"por não constar feito orfanológico
 * em tramitação"* — foi ela que obrigou o fallback de `CertidaoTjrsDocumento::natureza()`. Sem
 * ele a natureza voltava `null` e a certidão passava sem a conferência que impede entregar um
 * documento de outra natureza como se fosse o comprado.
 *
 * Feito orfanológico é o que corre sobre o patrimônio de órfão e de incapaz (tutela, curatela,
 * herança de menor). Emitiu para CNPJ na medição.
 */
class TjrsOrfanologicaFonte extends TjrsDistribuicaoFonteBase
{
    public function chave(): string
    {
        return 'certidao_tjrs_orfanologica';
    }

    protected function tipoDocumento(): string
    {
        return '5';
    }

    protected function natureza(): string
    {
        return '/orfanol[óo]gico/iu';
    }

    protected function objeto(): string
    {
        return 'feito orfanológico';
    }

    /** O corpo diz "por não constar feito orfanológico em tramitação" — sem "distribuição de". */
    protected function frasePesquisada(): string
    {
        return $this->objeto();
    }
}
