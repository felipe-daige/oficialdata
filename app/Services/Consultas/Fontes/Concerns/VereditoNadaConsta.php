<?php

namespace App\Services\Consultas\Fontes\Concerns;

/**
 * Veredito de certidão a partir da flag `nada_consta` (ou `conseguiu_emitir_certidao_negativa`).
 *
 * 🔴 **A flag NÃO é o veredito.** É a regra canônica do provedor, escrita em
 * `docs/provedores/infosimples/README.md` §4.8: *"`nada_consta` é FLAG, não veredito: `false` sem
 * nenhum item = INDETERMINADO, item presente vence a flag"*. Este trait existe porque a regra
 * estava escrita e não estava aplicada — o padrão reincidiu em QUATRO fontes:
 *
 * - `mte_certidao_debitos` — a primeira, que gerou a regra;
 * - `tce_sp_apenados` — mesma lição, corrigida em 2026-07-30;
 * - `certidao_tjsp` / `certidao_tjsp_civel_2grau` — 2026-09-08, o caso que provou o pior cenário:
 *   `var_dump` mostrou **`nada_consta => bool(false)`** numa certidão cuja frase diz *"verificou-se
 *   que NÃO CONSTA processo em andamento neste Tribunal"*. A flag não estava ausente — estava
 *   ERRADA, e o mapeamento gravou "Positiva" para um alvo limpo;
 * - `certidao_tjms` — a flag ausente caía em `(bool) (… ?? false)`, ou seja, acusava por OMISSÃO.
 *
 * **Por que isso é o erro mais caro do produto:** a saída destas fontes vira parecer jurídico. Um
 * falso "consta" acusa quem está limpo; um falso "nada consta" libera quem não deveria passar. Os
 * dois são piores que admitir INDETERMINADO, que é o único desfecho honesto sem evidência.
 *
 * **A ordem, e ela é a mesma nas três fontes que usam este trait:**
 *  1. o TEXTO da certidão, quando a origem o devolve — é o que o documento afirma;
 *  2. a flag, mas só o `true`, que é seguro (não acusa ninguém);
 *  3. INDETERMINADO.
 */
trait VereditoNadaConsta
{
    /**
     * @param  mixed  $flag  `nada_consta` cru da origem — booleano, ausente, vazio, o que vier.
     * @param  string|null  $texto  Frase da certidão, quando a origem a devolve.
     * @return 'Negativa'|'Positiva'|'INDETERMINADO'
     */
    protected function vereditoNadaConsta(mixed $flag, ?string $texto = null): string
    {
        $doTexto = $this->vereditoDoTexto($texto);

        if ($doTexto !== null) {
            return $doTexto;
        }

        // Só o `true` decide sozinho. Um `false` sem texto que o confirme é exatamente o valor que
        // se provou mentiroso no TJSP — e acreditar nele é acusar.
        return $flag === true ? 'Negativa' : 'INDETERMINADO';
    }

    /**
     * O que a frase da certidão afirma, ou `null` quando ela não se pronuncia.
     *
     * ⚠️ "NÃO CONSTA" contém "CONSTA": o negativo é testado primeiro, senão toda certidão limpa
     * viraria acusação. A comparação ignora acento porque o PDF do TJSP usa ligaduras tipográficas
     * e a acentuação do payload varia entre origens.
     */
    private function vereditoDoTexto(?string $texto): ?string
    {
        $t = trim((string) $texto);

        if ($t === '') {
            return null;
        }

        $t = mb_strtoupper($t);
        $t = strtr($t, ['Ã' => 'A', 'Á' => 'A', 'Â' => 'A', 'À' => 'A', 'É' => 'E', 'Ê' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ô' => 'O', 'Õ' => 'O', 'Ú' => 'U', 'Ç' => 'C']);
        $t = (string) preg_replace('/\s+/u', ' ', $t);

        return match (true) {
            str_contains($t, 'NAO CONSTA'), str_contains($t, 'NADA CONSTA') => 'Negativa',
            str_contains($t, 'CONSTA') => 'Positiva',
            default => null,
        };
    }
}
