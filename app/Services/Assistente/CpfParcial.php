<?php

namespace App\Services\Assistente;

use App\Services\Rfb\NomeCanonico;
use App\Services\Rfb\ParticipacaoSocietaria;
use App\Support\Cpf;
use Illuminate\Support\Str;

/**
 * CPF parcial no texto da pessoa: a máscara que a Receita e os diários publicam (`***.964.921-**`).
 *
 * 🔴 Conversa 29 (23/11/2026): com o nome completo e os seis dígitos na mão, a Clara perguntou o
 * ESTADO, e o usuário desistiu. O caminho certo já existia: a Investigação abre um alvo mascarado e
 * `BuscarCpfPorNome` filtra os homônimos por esses dígitos, confirmando sozinha quando sobra um.
 * A detecção é em código porque prompt não é trava, e o que o modelo recebe daqui é instrução,
 * nunca o nome da pessoa.
 *
 * O preparo (`?preparo=<token>`) existe para a máscara e o nome não viajarem na URL: a URL vai para
 * o log de acesso e para o histórico do navegador; o token é opaco e expira.
 */
class CpfParcial
{
    /** Asteriscos, seis dígitos com a pontuação da Receita no meio, asteriscos. */
    private const PADRAO = '/\*{2,3}[\s.]*\d{3}[\s.]*\d{3}[\s.\-]*\*{1,2}/u';

    private const PREPARO_MINUTOS = 30;

    /**
     * Máscaras do texto, normalizadas (`***964921**`), sem repetição e na ordem em que aparecem.
     *
     * @return list<string>
     */
    public static function mascaras(string $texto): array
    {
        preg_match_all(self::PADRAO, $texto, $achados);
        $mascaras = [];
        foreach ($achados[0] as $bruto) {
            $mascara = ParticipacaoSocietaria::normalizarMascara($bruto);
            if ($mascara !== null && ! in_array($mascara, $mascaras, true)) {
                $mascaras[] = $mascara;
            }
        }

        return $mascaras;
    }

    /** `***964921**` → `***.964.921-**`, o formato que o campo da Investigação reconhece. */
    public static function formatada(string $mascara): string
    {
        $d = (string) preg_replace('/\D/', '', $mascara);

        return '***.'.substr($d, 0, 3).'.'.substr($d, 3, 3).'-**';
    }

    /**
     * Instrução do turno, ou '' quando a mensagem não fala de CPF parcial.
     *
     * Sem máscara ainda, "só tenho uma parte do CPF" é o 1º turno da conversa 29, que a Clara leu como
     * "parte dos dados" e respondeu "que parte você tem: nome, telefone ou e-mail?".
     */
    public static function instrucao(string $mensagem): string
    {
        $mascaras = self::mascaras($mensagem);
        if ($mascaras === []) {
            $normal = mb_strtolower(Str::ascii($mensagem));

            return str_contains($normal, 'cpf')
                && preg_match('/\bparte\b|parcia|incomplet|mascarad|pedaco|metade|alguns (digitos|numeros)/', $normal) === 1
                ? "\nA pessoa diz ter só PARTE do CPF do alvo: em uma frase, peça o nome civil completo e os dígitos que "
                    .'aparecem (como ***.123.456-**). Com eles, a busca do CPF aqui no chat filtra os homônimos. '
                    .'Não pergunte telefone, e-mail nem estado.'
                : '';
        }

        // 26/11/2026 (conversa 49): o atalho para a Investigação parava a conversa sem buscar nada. A busca
        // agora roda no próprio chat (`descobrir_cpf`), com o cartão de confirmar e o resultado na conversa.
        return "\nCPF PARCIAL nesta mensagem: ".implode(', ', $mascaras).' (dígitos do meio, como a Receita publica). '
            .'Chame descobrir_cpf com nome = o nome civil completo que a pessoa escreveu ("" se ela não escreveu) e '
            .'mascara = a máscara: o cartão busca o CPF filtrando os homônimos por esses dígitos, depois do clique dela. '
            .'Não chame roteiro_consulta nem catalogo_fontes neste turno. Não pergunte o estado: a busca não depende dele.';
    }

    /**
     * A pessoa quer ACHAR o CPF de alguém ("só tenho uma parte", "descobrir o CPF", "qual o CPF de...").
     * Pedir para CONSULTAR um CPF que ela já tem não conta.
     */
    public static function pedeParaAcharCpf(string $texto): bool
    {
        $normal = mb_strtolower(Str::ascii($texto));
        if (! str_contains($normal, 'cpf')) {
            return false;
        }

        // "Parte" só como PEDAÇO do CPF: "parte contrária, CPF ..." é o alvo do advogado, não um CPF incompleto.
        return preg_match('/\b(so|apenas) tenho (uma |a )?parte\b|\bparte do (cpf|numero|documento)|parcia|incomplet|mascarad'
            .'|pedaco|metade|alguns (digitos|numeros)/', $normal) === 1
            // Só artigo entre o verbo e o CPF: "qual consulta faço com o CPF" não é pedido de achar.
            || preg_match('/\b(encontrar|achar|descobrir|localizar|saber|qual(?: e| seria)?|nao sei|nao tenho|buscar|busca)'
                .'(?:\s+(?:o|a|do|da|de|um|seu|meu|numero))*\s+cpf\b/', $normal) === 1;
    }

    /**
     * CPFs inteiros e válidos do texto, formatados, sem repetição. Dígito verificador errado não passa:
     * telefone e número de processo não viram CPF.
     *
     * @return list<string>
     */
    public static function cpfsCompletos(string $texto): array
    {
        preg_match_all('/(?<![\d*])\d{3}\.?\d{3}\.?\d{3}-?\d{2}(?![\d*])/', $texto, $achados);
        $cpfs = [];
        foreach ($achados[0] as $bruto) {
            $cpf = Cpf::formatar($bruto);
            if (Cpf::valido($bruto) && ! in_array($cpf, $cpfs, true)) {
                $cpfs[] = $cpf;
            }
        }

        return $cpfs;
    }

    /**
     * 🔴 Conversa 51 (27/11/2026): a pessoa disse que só tinha parte do CPF e, pedidos nome e dígitos,
     * mandou nome + CPF INTEIRO. A Clara foi direto ao objetivo e o CPF ficou sem conferência. Quem
     * queria achar o CPF e aparece com ele inteiro recebe a oferta de conferi-lo pelo nome (a mesma
     * busca, filtrada pelos dígitos do meio); o objetivo vem depois. Uma vez por conversa: com a busca
     * já no histórico, "Seguir com este CPF" vai ao objetivo.
     *
     * @param  string  $pedidosAnteriores  o que a pessoa escreveu antes nesta conversa
     */
    public static function instrucaoCpfCompleto(string $mensagem, string $pedidosAnteriores, bool $jaBuscouCpf): string
    {
        $cpfs = self::cpfsCompletos($mensagem);
        if ($jaBuscouCpf || $cpfs === [] || self::mascaras($mensagem) !== []
            || ! self::pedeParaAcharCpf($pedidosAnteriores."\n".$mensagem)) {
            return '';
        }

        return "\nCPF COMPLETO nesta mensagem (".implode(', ', $cpfs).'), e nesta conversa a pessoa queria ACHAR o CPF. '
            .'Antes de recomendar consulta, ofereça conferir se ele é mesmo desta pessoa: chame descobrir_cpf com nome = o '
            .'nome civil completo que ela escreveu ("" se não escreveu) e mascara = o CPF inteiro, como ela escreveu. '
            .'Não chame roteiro_consulta nem catalogo_fontes neste turno e não pergunte o objetivo ainda: ele vem depois '
            .'da conferência, e a pessoa pode dizê-lo agora se preferir seguir sem conferir.';
    }

    /**
     * O nome, se a PESSOA o escreveu: o modelo não inventa nem completa nome de terceiro.
     * Compara sem acento e sem caixa; exige duas palavras, porque a busca é por nome civil completo.
     */
    public static function nomeEscrito(string $nome, string $textoDaPessoa): string
    {
        $nome = trim((string) preg_replace('/\s+/u', ' ', $nome));
        $canonico = NomeCanonico::normalizar($nome);
        if (mb_strlen($canonico) < 5 || ! str_contains($canonico, ' ')) {
            return '';
        }
        $texto = NomeCanonico::normalizar((string) preg_replace('/\s+/u', ' ', $textoDaPessoa));

        return str_contains($texto, $canonico) ? $nome : '';
    }

    public static function chavePreparo(string $token): string
    {
        return 'assistente:investigacao:preparo:'.$token;
    }

    /** Guarda máscara e nome para a tela e devolve o token opaco. */
    public static function preparar(int $donoId, string $mascara, string $nome): string
    {
        $token = bin2hex(random_bytes(20));
        cache()->put(self::chavePreparo($token),
            ['dono_id' => $donoId, 'documento' => self::formatada($mascara), 'nome' => $nome],
            now()->addMinutes(self::PREPARO_MINUTOS));

        return $token;
    }

    /**
     * O preparo, se for desta conta. Token de outra conta não abre nada: devolve null em silêncio,
     * como um token vencido.
     *
     * @return array{documento: string, nome: string}|null
     */
    public static function lerPreparo(string $token, int $donoId): ?array
    {
        if (preg_match('/^[0-9a-f]{40}$/', $token) !== 1) {
            return null;
        }
        $preparo = cache()->get(self::chavePreparo($token));

        return is_array($preparo) && (int) ($preparo['dono_id'] ?? 0) === $donoId
            ? ['documento' => (string) $preparo['documento'], 'nome' => (string) $preparo['nome']]
            : null;
    }
}
