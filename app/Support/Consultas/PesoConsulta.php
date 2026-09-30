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
     * Custo de referência de uma unidade de franquia (escada 2026-10, 2026-09-30).
     *
     * Era R$ 0,30 — o teto da chamada simples da InfoSimples. Com o catálogo em robôs próprios a
     * média real caiu para R$ 0,022 por execução, e a base de 0,30 deixava o pior caso da cota 3×
     * acima do que ela custa de fato. Em 0,10, as fontes próprias continuam pesando 1 e as três
     * que ainda são pagas (CND Federal enquanto o robô está desligado, Cadastro PF, SINTEGRA)
     * pesam 3.
     *
     * Mexer aqui muda o pior caso de TODOS os planos: ele é `franquia × BASE`.
     */
    public const BASE_REAIS = 0.10;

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
