<?php

namespace App\Support\Investigacao;

use App\Services\Rfb\NomeCanonico;

/**
 * "Estes dois nomes podem ser a mesma pessoa?" — a pergunta que se faz quando NÃO há documento.
 *
 * 🔴 A resposta nunca é "sim, é a mesma": é "vale perguntar ao usuário". Nome não é chave de
 * identidade (é a regra do `GrafoService`), e nada aqui promove, funde ou cria vínculo sozinho.
 * O único lugar em que um "sim" daqui pesa numa identificação automática é
 * `GrafoService::promoverPeloQuadro()`, e lá ele vem SOMADO à máscara de CPF publicada pela
 * Receita e a um CPF único já desenhado no quadro — nunca sozinho.
 *
 * O caso que originou a classe (investigação 4, 2026-08-26): a Receita publica a sócia como
 * `LENITA DE CAMPOS` e o agregador devolve a mãe como `LENITA ATANAZIO DE CAMPOS`. É a mesma
 * pessoa — mãe da investigada e sócia da empresa da família — mas o canvas desenhava duas, e a
 * versão sem CPF era um beco sem saída. Relação partida em duas é pior que relação ausente: o
 * investigador conclui que há duas mulheres onde há uma.
 *
 * ⚠️ **O sufixo geracional é o contraexemplo que manda na regra.** `JOSE DA SILVA` está contido em
 * `JOSE DA SILVA JUNIOR`, e são pai e filho — duas pessoas cujo grafo de relações é justamente o
 * que não pode ser fundido. Por isso a compatibilidade exige o MESMO último sobrenome, e recusa
 * quando um lado carrega marca de geração que o outro não tem.
 */
final class NomeCompativel
{
    /** Marcas de geração: quem as carrega é outra pessoa, não a mesma escrita por extenso. */
    private const GERACIONAIS = [
        'JUNIOR', 'JR', 'FILHO', 'FILHA', 'NETO', 'NETA', 'SOBRINHO', 'SOBRINHA',
        'SEGUNDO', 'SEGUNDA', 'TERCEIRO', 'TERCEIRA', 'PRIMEIRO', 'PRIMEIRA',
    ];

    /** Partículas que não identificam ninguém e variam de grafia entre origens. */
    private const PARTICULAS = ['DE', 'DA', 'DO', 'DAS', 'DOS', 'E', 'D'];

    /**
     * Um nome é a forma abreviada do outro?
     *
     * Verdadeiro quando, ignorando partículas: o primeiro nome é o mesmo, o último sobrenome é o
     * mesmo, todos os nomes do mais curto aparecem no mais longo NA MESMA ORDEM, e nenhum dos dois
     * carrega marca geracional que o outro não tenha.
     */
    public static function abreviacao(?string $a, ?string $b): bool
    {
        $tokensA = self::nucleo($a);
        $tokensB = self::nucleo($b);

        // Menos de dois nomes não identifica ninguém: "LENITA" casaria com toda Lenita do país.
        if (count($tokensA) < 2 || count($tokensB) < 2) {
            return false;
        }

        if (self::geracao($a) !== self::geracao($b)) {
            return false;
        }

        // Primeiro nome e último sobrenome são os âncoras — é o que sobrevive a toda abreviação
        // (a Receita corta o MEIO, nunca as pontas).
        if ($tokensA[0] !== $tokensB[0] || end($tokensA) !== end($tokensB)) {
            return false;
        }

        [$curto, $longo] = count($tokensA) <= count($tokensB)
            ? [$tokensA, $tokensB]
            : [$tokensB, $tokensA];

        return self::subsequencia($curto, $longo);
    }

    /**
     * O nome mais completo entre duas grafias da MESMA pessoa — só para exibir, depois que a
     * identidade já foi resolvida por outra prova (CPF, máscara + sociedade, confirmação).
     *
     * Mais frouxo que {@see abreviacao()} de propósito, porque aqui ninguém está decidindo se é a
     * mesma pessoa: `Lucia` (o apelido do cadastro) e `LUCIA ELIZABETE DEVECCHI` (a Receita) têm
     * de devolver o nome civil, e `abreviacao()` recusa nome de um token só. Continua exigindo o
     * mesmo primeiro nome, a mesma marca geracional e os nomes do curto na mesma ordem no longo —
     * sem isso "o mais longo" trocaria o nome da pessoa pelo de outra.
     *
     * `null` quando nenhum dos dois estende o outro: aí o nome exibido não muda.
     */
    public static function maisCompleto(?string $a, ?string $b): ?string
    {
        $tokensA = self::nucleo($a);
        $tokensB = self::nucleo($b);

        if ($tokensA === [] || $tokensB === [] || $tokensA[0] !== $tokensB[0]) {
            return null;
        }

        if (self::geracao($a) !== self::geracao($b)) {
            return null;
        }

        [$curto, $longo, $nomeLongo] = count($tokensA) <= count($tokensB)
            ? [$tokensA, $tokensB, (string) $b]
            : [$tokensB, $tokensA, (string) $a];

        return self::subsequencia($curto, $longo) ? trim($nomeLongo) : null;
    }

    /** Marca geracional presente, se houver — comparada entre os dois lados. */
    public static function geracao(?string $nome): ?string
    {
        foreach (self::tokens($nome) as $token) {
            if (in_array($token, self::GERACIONAIS, true)) {
                return $token;
            }
        }

        return null;
    }

    /**
     * Como a diferença é explicada para quem lê. `null` quando os nomes são idênticos — aí não há
     * nada a justificar.
     */
    public static function explicar(?string $a, ?string $b): ?string
    {
        $na = NomeCanonico::normalizar((string) $a);
        $nb = NomeCanonico::normalizar((string) $b);

        if ($na === $nb) {
            return null;
        }

        return 'Os nomes diferem no meio: uma origem publica a forma abreviada.';
    }

    /** @return list<string> Nomes que identificam, sem partículas nem marca geracional. */
    private static function nucleo(?string $nome): array
    {
        return array_values(array_filter(
            self::tokens($nome),
            fn (string $t) => ! in_array($t, self::PARTICULAS, true)
                && ! in_array($t, self::GERACIONAIS, true),
        ));
    }

    /** @return list<string> */
    private static function tokens(?string $nome): array
    {
        $canonico = NomeCanonico::normalizar(trim((string) $nome));

        if ($canonico === '') {
            return [];
        }

        return preg_split('/\s+/', $canonico) ?: [];
    }

    /**
     * Todo elemento do curto aparece no longo, na mesma ordem.
     *
     * A ORDEM importa: `MARIA SILVA SOUZA` e `MARIA SOUZA SILVA` têm os mesmos nomes trocados de
     * lugar, e sobrenome de pai e de mãe invertidos são duas pessoas de famílias diferentes.
     *
     * @param  list<string>  $curto
     * @param  list<string>  $longo
     */
    private static function subsequencia(array $curto, array $longo): bool
    {
        $i = 0;

        foreach ($longo as $token) {
            if ($i < count($curto) && $curto[$i] === $token) {
                $i++;
            }
        }

        return $i === count($curto);
    }
}
