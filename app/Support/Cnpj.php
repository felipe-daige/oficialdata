<?php

namespace App\Support;

/**
 * Helpers stateless de CNPJ.
 *
 * 🔴 O CNPJ deixou de ser um número. Pela **IN RFB 2.229/2024**, em vigor desde julho de 2026,
 * a raiz (8 posições) e a ordem (4) aceitam LETRAS — só os dois dígitos verificadores continuam
 * numéricos. O dump de Estabelecimentos de 2026-08 já traz esses registros; o primeiro é uma
 * agência do Banco do Brasil aberta em 31/07/2026: raiz `00000000`, ordem `E08G`, DV `12`.
 *
 * Por isso a chave canônica destes helpers é `normalizar()` (`[0-9A-Z]` em maiúscula), **não**
 * `digitos()`. `digitos()` segue existindo e segue numérico de propósito: `Documento::ehCpf()`
 * classifica CPF × CNPJ por `strlen(Cnpj::digitos($doc))`, então preservar letras ali faria
 * `"CPF 12345678901"` contar 14 caracteres e virar CNPJ. Não trocar um pelo outro sem ler o
 * chamador.
 *
 * ✅ Desde 2026-08-31 a plataforma **é alfanumérica ponta a ponta**: o componente da identidade
 * (`participantes.documento`, `clientes.documento`, `users.cnpj`, `xml_notas.*_documento`,
 * `nfe/cte_consultas.*_cnpj`) migrou inteiro — 196 sites PHP para `Documento::normalizar()` e
 * 27 sites SQL para `Documento::sqlChave()`. Os ~106 `preg_replace('/\D/')` que sobraram em
 * `app/` **não são documento** (CEP, telefone, chave de acesso de 44, processo, NIRE, matrícula,
 * RG, título, inscrição estadual, NCM, CNAE) ou são o ramo CPF, que não tem letra. Antes de
 * trocar um deles, leia `docs/plataforma/cnpj-alfanumerico.md`.
 *
 * A CND Federal (RFB/PGFN) é unificada por base e só é emitida para a MATRIZ (ordem 0001),
 * então o app deriva o CNPJ da matriz a partir de qualquer filial. Ver
 * ResultadoDetalhePresenter::notaMatrizFederal e docs/.
 *
 * (Arquivo restaurado 2026-07-01: era untracked e foi wipeado do working tree, mas é
 * dependência de código commitado — sua ausência quebrava blocos()/dossiê. Se outra sessão
 * mantinha uma versão mais rica, reconciliar.)
 */
final class Cnpj
{
    /**
     * Apenas os dígitos do documento.
     *
     * 🔴 NÃO é a chave canônica de CNPJ desde a IN 2.229/2024 — use `normalizar()`. Continua
     * numérico porque `Documento::ehCpf()`/`ehCnpj()` medem tamanho com ele sobre texto livre.
     */
    public static function digitos(?string $doc): string
    {
        return preg_replace('/\D/', '', (string) $doc) ?? '';
    }

    /**
     * A chave canônica: `[0-9A-Z]` em maiúscula, que é o alfabeto do CNPJ alfanumérico.
     *
     * O `strtoupper` vem ANTES do filtro para não descartar letra minúscula, e normaliza a
     * caixa: a Receita publica em maiúscula, e o dia que publicar minúscula o mesmo documento
     * viraria duas chaves distintas em índice único e em `array_unique`.
     */
    public static function normalizar(?string $doc): string
    {
        return preg_replace('/[^0-9A-Z]/', '', strtoupper((string) $doc)) ?? '';
    }

    /**
     * A chave de `$tamanho` posições, tolerando documento embutido em texto.
     *
     * `normalizar('CNPJ 12.345.678/0001-95')` devolve `CNPJ12345678000195` — as letras do RÓTULO
     * entram no alfanumérico e o tamanho estoura. Quando o alfanumérico não fecha e os dígitos
     * fecham, o documento é o numérico: exatamente o que `digitos()` sempre devolveu, então
     * nenhum chamador antigo muda de comportamento e o alfanumérico é ganho puro.
     */
    private static function chave(?string $doc, int $tamanho): string
    {
        $alfa = self::normalizar($doc);

        if (strlen($alfa) === $tamanho) {
            return $alfa;
        }

        $numerico = self::digitos($doc);

        return strlen($numerico) === $tamanho ? $numerico : $alfa;
    }

    /**
     * True se for um CNPJ válido (14 posições + dígitos verificadores mod-11 conferem).
     * Rejeita sequências repetidas (00000000000000, AAAAAAAAAAAAAA, ...). Espelha Cpf::valido
     * — fonte única da regra de DV de CNPJ, antes só existente dentro do CnpjMascaradoResolver.
     */
    public static function valido(?string $cnpj): bool
    {
        $d = self::chave($cnpj, 14);

        if (strlen($d) !== 14 || preg_match('/^(.)\1{13}$/', $d)) {
            return false;
        }

        return substr($d, 12, 2) === self::dv(substr($d, 0, 12));
    }

    /** True se for um CNPJ (14 posições) de FILIAL — ordem (posições 9-12) diferente de 0001. */
    public static function ehFilial(string $cnpj): bool
    {
        $d = self::chave($cnpj, 14);

        return strlen($d) === 14 && substr($d, 8, 4) !== '0001';
    }

    /**
     * CNPJ da matriz a partir de qualquer CNPJ da base: 8 posições da base + ordem 0001 +
     * dígitos verificadores recalculados (mod-11). Se não for um CNPJ de 14 posições, devolve
     * a chave original sem alterar.
     */
    public static function matriz(string $cnpj): string
    {
        $d = self::chave($cnpj, 14);
        if (strlen($d) !== 14) {
            return $d;
        }

        $base = substr($d, 0, 8).'0001';

        return $base.self::dv($base);
    }

    /**
     * CNPJ da matriz a partir das 8 posições da RAIZ (o `cnpj_basico` dos dados abertos da RFB).
     *
     * O dump de sócios da Receita só traz a raiz. Embora a projeção de contatos também importe o
     * CNPJ completo de `Estabelecimentos`, a resolução societária não depende dela: como a matriz
     * é sempre ordem `0001` e os dois verificadores são mod-11 sobre as 12 primeiras posições, o
     * número completo se calcula. Não é chute, é a mesma conta que a Receita faz.
     */
    public static function daRaiz(string $raiz8): string
    {
        $d = self::chave($raiz8, 8);

        if (strlen($d) !== 8) {
            return $d;
        }

        $base = $d.'0001';

        return $base.self::dv($base);
    }

    /**
     * CNPJ do estabelecimento de ordem `$ordem` (0002, 0003...) da raiz: a mesma conta de `daRaiz()`.
     * Só a ordem NUMÉRICA é sequencial; a alfanumérica (IN 2.229/2024) não se enumera.
     */
    public static function daOrdem(string $raiz8, int $ordem): string
    {
        $base = self::chave($raiz8, 8).str_pad((string) $ordem, 4, '0', STR_PAD_LEFT);

        return $base.self::dv($base);
    }

    /** Formata XX.XXX.XXX/XXXX-XX (CNPJ). Se não tiver 14 posições, devolve o valor original. */
    public static function formatar(string $cnpj): string
    {
        $d = self::chave($cnpj, 14);
        if (strlen($d) !== 14) {
            return $cnpj;
        }

        return substr($d, 0, 2).'.'.substr($d, 2, 3).'.'.substr($d, 5, 3).'/'.substr($d, 8, 4).'-'.substr($d, 12, 2);
    }

    /**
     * Os 2 dígitos verificadores (mod-11) a partir das 12 primeiras posições do CNPJ.
     *
     * 🔴 `ord($c) - 48`, NÃO `(int) $c`: no CNPJ alfanumérico cada posição entra na soma pelo
     * código ASCII menos 48 (`'0'` → 0 … `'9'` → 9, `'A'` → 17 … `'Z'` → 42). Os pesos não
     * mudam. Para `0-9` a conta é IDÊNTICA ao cast antigo, então a troca é retrocompatível por
     * construção — nenhum CNPJ numérico muda de DV. Conferido contra o registro real do dump
     * 2026-08: `00000000E08G` → `12`, que é o DV que a Receita publica.
     */
    private static function dv(string $base12): string
    {
        $calc = static function (string $posicoes): int {
            // dv1 usa peso inicial 5 (12 posições); dv2 usa 6 (13 posições). Decresce até 2 e
            // volta pra 9 — sequência oficial [5,4,3,2,9,8,7,6,5,4,3,2] / [6,5,...].
            $peso = strlen($posicoes) === 12 ? 5 : 6;
            $soma = 0;
            foreach (str_split($posicoes) as $c) {
                $soma += (ord($c) - 48) * $peso;
                $peso = $peso === 2 ? 9 : $peso - 1;
            }
            $resto = $soma % 11;

            return $resto < 2 ? 0 : 11 - $resto;
        };

        $dv1 = $calc($base12);
        $dv2 = $calc($base12.$dv1);

        return (string) $dv1.(string) $dv2;
    }
}
