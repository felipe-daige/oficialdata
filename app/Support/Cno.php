<?php

namespace App\Support;

/**
 * CNO — Cadastro Nacional de Obras, o identificador da obra na Receita Federal.
 *
 * É a ENTRADA da `cnd_obra` (a Certidão de Regularidade Fiscal de Obra), do mesmo jeito que o SQL é
 * a entrada das fontes do GeoSampa: o alvo do lote continua sendo o CPF/CNPJ do consulente, e quem
 * endereça a consulta é a obra.
 *
 * 🔴 **O dígito verificador é o único filtro barato que existe aqui.** Uma corrida do robô contra o
 * hCaptcha da Receita custa dezenas de minutos e pode não passar; deixar um CNO com um dígito
 * trocado chegar ao robô gasta todo esse tempo para a origem responder "não cadastrado" no fim.
 * Conferir o DV antes custa microssegundos e é a mesma checagem que a PRÓPRIA tela da origem faz
 * antes de habilitar o botão.
 *
 * 🔴 **O algoritmo é o da origem, portado letra por letra** do bundle da SPA de certidões
 * (`chunk-HRHJGXSL.js`, `validarObra`), lido em 2026-09-09. Não é o mod-11 de CPF/CNPJ e não se
 * parece com ele: os pesos são `[7,4,1,8,5,2,1,6,3,7,4]` e o fechamento mistura a dezena com a
 * unidade da soma. Escrever "o de sempre" aqui reprovaria CNO válido — e o sintoma seria a fonte
 * ficar INDISPONÍVEL para um número que a Receita aceita.
 *
 * ⚠️ **O DV prova a FORMA, nunca a existência.** Obra que nunca foi cadastrada tem CNO bem-formado
 * e volta `NaoCadastrado` da origem — que é resposta dela sobre a obra, não erro nosso.
 */
class Cno
{
    /** Pesos do DV, na ordem em que a origem os aplica aos 11 primeiros dígitos. */
    private const PESOS = [7, 4, 1, 8, 5, 2, 1, 6, 3, 7, 4];

    /**
     * Só os dígitos, com zeros à esquerda até 12 — a máscara da tela é `99.999.99999/99`.
     *
     * O `padStart` é da origem: quem digita `123` no campo recebe `00.000.00000/03` de volta, e é
     * o número completado que ela valida e envia. Normalizar de outro jeito faria o mesmo CNO ter
     * duas grafias no nosso banco.
     */
    public static function normalizar(?string $valor): string
    {
        $digitos = preg_replace('/\D/', '', (string) $valor) ?? '';

        if ($digitos === '') {
            return '';
        }

        return str_pad(substr($digitos, -12), 12, '0', STR_PAD_LEFT);
    }

    /** `00.000.00000/03` — a grafia da tela da Receita, para exibição e comprovante. */
    public static function formatar(?string $valor): string
    {
        $cno = self::normalizar($valor);

        if ($cno === '') {
            return '';
        }

        return substr($cno, 0, 2).'.'.substr($cno, 2, 3).'.'.substr($cno, 5, 5).'/'.substr($cno, 10, 2);
    }

    /**
     * O DV confere?
     *
     * Porte fiel de `validarObra` do bundle da origem:
     *
     *   soma  = Σ dígito[i] × peso[i], i de 0 a 10
     *   dv    = (10 - ((soma div 10) mod 10 + soma mod 10) mod 10) mod 10
     *
     * ⚠️ O 12º dígito é o DV; os 11 primeiros são o número. CNO com menos de 12 dígitos é
     * completado com zeros à esquerda ANTES da conta, como a tela faz.
     */
    public static function valido(?string $valor): bool
    {
        $cno = self::normalizar($valor);

        if ($cno === '' || ! ctype_digit($cno)) {
            return false;
        }

        // 🔴 ÚNICA divergência deliberada em relação ao `validarObra` da origem, e ela existe
        // porque o algoritmo tem um ponto cego: com todos os dígitos zerados a soma é zero, o DV
        // calculado é zero, e `000000000000` passa. A origem aceita — e responde `NaoCadastrado`
        // depois de uma corrida inteira de robô contra o captcha.
        //
        // O caminho para cá não é hipotético: `normalizar()` completa com zeros à esquerda (é o que
        // a tela da Receita faz), então quem digitar um único `0` chega exatamente aqui. Barrar
        // custa nada e economiza dezenas de minutos por engano de digitação.
        if (ltrim($cno, '0') === '') {
            return false;
        }

        $soma = 0;

        foreach (self::PESOS as $i => $peso) {
            $soma += ((int) $cno[$i]) * $peso;
        }

        $dv = (10 - (intdiv($soma, 10) % 10 + $soma % 10) % 10) % 10;

        return $dv === (int) $cno[11];
    }

    /**
     * Aferição da obra: 3 dígitos, completados com zero à esquerda.
     *
     * ⚠️ **`000` é o padrão, não "vazio".** O campo é obrigatório na tela da origem e o
     * `placeholder` dela é literalmente `000`; quem não tem aferição própria manda zeros. Deixar em
     * branco não é opção — o formulário não submete, e o sintoma seria a fonte "não responder".
     */
    public static function afericao(?string $valor): string
    {
        $digitos = preg_replace('/\D/', '', (string) $valor) ?? '';

        if ($digitos === '') {
            return '000';
        }

        return str_pad(substr($digitos, -3), 3, '0', STR_PAD_LEFT);
    }
}
