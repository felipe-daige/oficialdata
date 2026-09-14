<?php

namespace App\Support\Consultas;

/**
 * Quanto UMA consulta desta fonte consome da franquia do plano (D18, 2026-09-14).
 *
 * Existe porque franquia contada em chamadas **não limita custo**. As certidões de distribuição
 * custam por CICLO — pedido + conferências somados, `advocacia.custo_provedor_ciclo` — e valem
 * R$ 0,44 a R$ 0,66, enquanto o resto do catálogo vive entre R$ 0,20 e R$ 0,30. Para o cliente
 * cada uma é UMA fonte; sem peso, 3.000 delas custariam R$ 1.980 numa franquia desenhada para
 * R$ 900.
 *
 * Com o peso, o pior caso é **exatamente `franquia × BASE`** em qualquer mix — e isso é o que
 * dispensa um segundo limite denominado em reais. Um medidor em R$ na tela permitiria ao cliente
 * dividir gasto por consultas e descobrir nosso custo unitário.
 *
 * 🔴 O peso tem de aparecer no card da fonte ANTES do clique. Certidão que consome 3 sem avisar é
 * a mesma pegadinha, só com outro nome.
 */
final class PesoConsulta
{
    /**
     * Custo de referência de uma chamada de peso 1 — o teto medido da chamada SIMPLES no catálogo
     * (`cenprot_sp_protestos`, `cnd_federal`, `pgfn_devedores`, `sigef_*`, todas R$ 0,30).
     *
     * Mexer aqui muda o pior caso da franquia inteira: ele é `franquia × BASE`.
     */
    public const BASE_REAIS = 0.30;

    /**
     * Peso na franquia, sempre >= 1.
     *
     * ⚠️ Custo zero (fonte própria, sem provedor cobrando) e custo desconhecido (`null`) pesam 1,
     * jamais 0: peso 0 faria a fonte não decrementar nada, e "3.000 consultas inclusas" deixaria
     * de significar consultas.
     */
    public static function de(string $chave): int
    {
        $custo = CustoFonte::de($chave);

        if ($custo === null || $custo <= 0.0) {
            return 1;
        }

        return max(1, (int) ceil($custo / self::BASE_REAIS));
    }
}
