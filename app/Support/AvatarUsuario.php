<?php

namespace App\Support;

use App\Models\User;

/**
 * Fonte única do avatar do usuário — as iniciais e a cor que representam a pessoa.
 *
 * Existe porque o mesmo usuário aparecia de três jeitos diferentes na mesma tela: iniciais num
 * quadrado navy no perfil (`/app/perfil`), um boneco de linha cinza no rodapé da sidebar e um
 * boneco branco em círculo azul na topbar. Três desenhos para uma identidade só — e nenhum deles
 * dizia QUEM era, o que é justamente o trabalho do avatar.
 *
 * Regras:
 * - As iniciais vêm do ATOR (quem está logado), nunca do dono da conta. Dentro de /app o
 *   `ResolveAccountContext` troca o usuário da requisição pelo owner nas rotas de dados; passar o
 *   ator explicitamente é o que impede o colaborador de ver a inicial de outra pessoa.
 * - Nome + sobrenome quando houver; só o nome quando não; a primeira letra do e-mail como último
 *   recurso. `?` é o fim da linha (usuário anônimo/ausente), nunca uma letra chutada.
 * - Cor ÚNICA (`#1e4fa0`, o azul de ação da plataforma). Cor por usuário daria três tons na
 *   mesma faixa navy e o avatar viraria decoração; quem identifica é a letra.
 */
class AvatarUsuario
{
    /** Azul de ação da plataforma — ver docs/plataforma/design-system/README.md. */
    public const COR = '#1e4fa0';

    /** No máximo 2 letras, sempre maiúsculas. */
    public static function iniciais(?User $user): string
    {
        if (! $user) {
            return '?';
        }

        $nome = trim((string) ($user->name ?? ''));
        $sobrenome = trim((string) ($user->sobrenome ?? ''));

        $iniciais = mb_strtoupper(mb_substr($nome, 0, 1).mb_substr($sobrenome, 0, 1));

        if ($iniciais === '' && $nome !== '') {
            $iniciais = mb_strtoupper(mb_substr($nome, 0, 1));
        }

        if ($iniciais === '') {
            $email = trim((string) ($user->email ?? ''));
            $iniciais = $email !== '' ? mb_strtoupper(mb_substr($email, 0, 1)) : '';
        }

        return $iniciais !== '' ? $iniciais : '?';
    }

    /** Nome completo para `title`/`aria-label` — mesmo fallback das iniciais. */
    public static function nome(?User $user): string
    {
        if (! $user) {
            return 'Usuário';
        }

        $completo = trim(((string) ($user->name ?? '')).' '.((string) ($user->sobrenome ?? '')));

        return $completo !== '' ? $completo : (trim((string) ($user->email ?? '')) ?: 'Usuário');
    }
}
