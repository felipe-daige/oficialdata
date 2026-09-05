<?php

namespace App\Support;

/**
 * Iniciais de um NOME QUALQUER — a âncora visual de uma lista agrupada por parte.
 *
 * Existe porque o mesmo bloco de duas letras aparece no cabeçalho de grupo de duas telas (o acervo
 * de processos por cliente e o acervo patrimonial por alvo), e a regra tem uma sutileza que se
 * perde na segunda cópia: nome de UMA palavra só (`JBS`, `Itaú`) rende DUAS letras. Com uma só,
 * metade da carteira vira um "I" cinza e a âncora deixa de ancorar.
 *
 * Não confundir com `AvatarUsuario`: aquele identifica a PESSOA LOGADA (tem cor, fallback por
 * e-mail e regra de ator). Aqui o insumo é uma string — razão social, nome de parte — e não existe
 * usuário para consultar.
 */
class Iniciais
{
    /** No máximo 2 letras, sempre maiúsculas. `?` quando não sobra nenhuma letra ou dígito. */
    public static function de(?string $nome): string
    {
        // Pontuação vira espaço antes do split: `F. DEVECCHI` sem isso renderia `F.`, e o ponto
        // ocupava metade do bloco.
        $palavras = preg_split(
            '/\s+/u',
            trim(preg_replace('/[^\p{L}\p{N}\s]/u', ' ', (string) $nome)),
            -1,
            PREG_SPLIT_NO_EMPTY
        ) ?: ['?'];

        return count($palavras) > 1
            ? mb_strtoupper(mb_substr($palavras[0], 0, 1).mb_substr($palavras[1], 0, 1))
            : mb_strtoupper(mb_substr($palavras[0], 0, 2));
    }
}
