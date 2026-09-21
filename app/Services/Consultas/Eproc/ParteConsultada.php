<?php

namespace App\Services\Consultas\Eproc;

use App\Services\Monitoramento\PolosProcesso;

/**
 * Qual das partes do processo é o ALVO da consulta, e em que polo ele está.
 *
 * ## Por que existe
 *
 * É a resposta a "meu cliente processa ou é processado?" — a pergunta que, segundo o docblock do
 * e-SAJ, faz alguém comprar a pesquisa. No e-SAJ ela é de graça: a relação **estampa** o documento
 * consultado em cada linha (`Interessado: Instituto Nacional do Seguro Social - Inss`), e
 * `Esaj\ProcessoParser` só copia. O eproc não estampa nada — publica os polos
 * (`exequente`, `executado`, `perito`…) e cala sobre qual deles foi procurado.
 *
 * Resultado: `parteConsultadaDaLinha()` lia um campo que só o parser do e-SAJ produzia, e as
 * cinco fontes eproc em produção (TRF6, TJMG 1º/2º, TJRJ 1º/2º) entregavam sem a coluna. Medido no
 * TJSC em 2026-09-20: no 2º grau o portal não nomeia o alvo em **135 de 1000** linhas — estampa a
 * pessoa física e "OS MESMOS" —, e sem este campo o cliente não tem como saber por que aquela
 * linha veio na busca dele.
 *
 * ## Por que casa por NOME, e por que isso é seguro aqui
 *
 * O documento das partes vem MASCARADO do eproc (`(01.4****)`), então não serve de chave. Sobra o
 * nome — que, como diz `NomeCompativel`, não é identidade. A diferença é o que já se sabe: o alvo
 * É parte do processo **por construção**, porque foi o documento dele que trouxe esta linha. Não
 * se pergunta "quem é essa pessoa?", e sim "qual destes polos é o que eu já sei que está aqui?".
 *
 * 🔴 **Empate não chuta.** Nome que casa em dois polos devolve `null`, exatamente como o
 * `CnpjMascaradoResolver` degrada para "não identificado" na colisão: dizer ao advogado que o
 * cliente dele é o exequente quando é o executado inverte o sentido do processo. Ausência é
 * recuperável; atribuição errada, não — e o campo vazio é o comportamento que já existia.
 */
class ParteConsultada
{
    public function __construct(private readonly PolosProcesso $polos = new PolosProcesso) {}

    /**
     * @param  array<string, mixed>  $processo
     * @return array{0: string, 1: string}|null `[nome da parte, rótulo do polo]`
     */
    public function resolver(array $processo, string $alvoNome): ?array
    {
        $alvo = trim($alvoNome);

        if ($alvo === '') {
            return null;
        }

        $achados = [];

        foreach ((array) ($processo['partes_rotulos'] ?? []) as $polo) {
            $polo = (string) $polo;
            $bruto = $processo[$polo] ?? null;

            if (! is_string($bruto) || $bruto === '') {
                continue;
            }

            // Litisconsortes vêm empilhados com ` | ` (convenção do `FichaParser::partes`), e a
            // cauda de advogados é cortada pelo mesmo helper que o monitoramento usa.
            foreach (explode(' | ', $bruto) as $candidato) {
                $nome = trim((string) $this->polos->semAdvogados($candidato));

                if ($nome !== '' && $this->mesmaParte($nome, $alvo)) {
                    $achados[$polo] = $nome;
                    break;
                }
            }
        }

        // Um polo só, ou nada. Ver o docblock: empate não chuta.
        if (count($achados) !== 1) {
            return null;
        }

        return [reset($achados), $this->rotuloDoPolo((string) array_key_first($achados))];
    }

    /**
     * `reu` => `Reu`, para a coluna ficar legível ao lado da do e-SAJ, que imprime `Interessado:`.
     *
     * ⚠️ O acento não volta: quem monta a chave é `FichaParser::chaveDoRotulo()`, que já removeu
     * acento e pontuação do cabeçalho da coluna, e o texto original não é guardado. Recuperá-lo
     * exigiria mudar o retorno do `FichaParser`, consumido também por `partes_rotulos`.
     *
     * 🔴 **Sem mapa `reu => Réu`.** O rótulo do polo vem da ORIGEM, e é regra do e-SAJ que nenhuma
     * lista fixa cobre as classes processuais todas — foi assim que a 2ª instância inteira ficou
     * sem polo uma vez. Title-case erra um acento; lista fixa erra o polo.
     */
    private function rotuloDoPolo(string $chave): string
    {
        return mb_convert_case($chave, MB_CASE_TITLE, 'UTF-8');
    }

    /**
     * Igual, ou um contido no outro — comparando LISTA DE TOKENS, não string.
     *
     * A folga existe porque os dois lados nomeiam a mesma entidade de formas diferentes: a Receita
     * publica `INSTITUTO NACIONAL DO SEGURO SOCIAL` e o tribunal estampa
     * `INSTITUTO NACIONAL DO SEGURO SOCIAL - INSS`.
     *
     * 🔴 **Por token, e não por prefixo de string, por causa do contraexemplo:** `TRANSPORTES SILVA`
     * é prefixo de `TRANSPORTES SILVEIRA`, e casar as duas daria a uma empresa os processos da
     * outra. Em token o segundo elemento difere e a comparação morre ali.
     */
    private function mesmaParte(string $a, string $b): bool
    {
        [$ta, $tb] = [$this->tokens($a), $this->tokens($b)];

        if ($ta === [] || $tb === []) {
            return false;
        }

        [$curto, $longo] = count($ta) <= count($tb) ? [$ta, $tb] : [$tb, $ta];

        return array_slice($longo, 0, count($curto)) === $curto;
    }

    /**
     * Nome => tokens comparáveis: maiúsculas, sem acento, pontuação como separador.
     *
     * ⚠️ **Tokens de uma letra seguidos são fundidos**, e é isso que faz `S.A.` casar com `SA` —
     * sem a fusão, `CONSTRUCOES SAO JOSE S A` e `CONSTRUCOES SAO JOSE SA` seriam nomes diferentes,
     * e a sociedade anônima é a forma mais comum do lado que a Receita publica. Vale igual para
     * `C.E.F.` e `S/A`.
     *
     * @return list<string>
     */
    private function tokens(string $texto): array
    {
        $texto = mb_strtoupper(trim($texto), 'UTF-8');
        $texto = (string) preg_replace('/\p{Mn}/u', '', \Normalizer::normalize($texto, \Normalizer::FORM_D) ?: $texto);
        $brutos = preg_split('/[^A-Z0-9]+/u', $texto, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        $tokens = [];

        foreach ($brutos as $token) {
            $ultimo = count($tokens) - 1;

            if (strlen($token) === 1 && $ultimo >= 0 && strlen($tokens[$ultimo]) <= 2
                && preg_match('/^[A-Z]+$/', $tokens[$ultimo]) === 1) {
                $tokens[$ultimo] .= $token;

                continue;
            }

            $tokens[] = $token;
        }

        return $tokens;
    }
}
