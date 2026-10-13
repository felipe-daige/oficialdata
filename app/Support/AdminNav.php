<?php

namespace App\Support;

use App\Models\User;

/**
 * Os grupos do console administrativo — **fonte única** da navegação do admin.
 *
 * Nasceu em 2026-09-03, quando a sidebar passou a montar o console no chapéu `admin`: a lista
 * vivia dentro de `admin/partials/nav.blade.php` e uma segunda cópia na sidebar divergiria na
 * primeira tela acrescentada — que é exatamente como as 13 abas antigas viraram duas listas.
 *
 * 1º nível é a ENTIDADE (9 grupos), 2º nível são as telas daquele grupo. Grupo sem filhos é uma
 * tela só (Visão Geral). O mesmo array serve o console admin E o chapéu marketing
 * (`gruposPara()` filtra por permissão — o ator de marketing só vê `marketing`/`funil`/`mensageria`).
 */
final class AdminNav
{
    /**
     * @return array<string, array{rotulo: string, href: string, filhos: array<string, array{0: string, 1: string}>}>
     */
    public static function grupos(): array
    {
        return [
            'visao' => ['rotulo' => 'Visão Geral', 'href' => '/app/admin', 'filhos' => []],
            'usuarios' => ['rotulo' => 'Usuários', 'href' => '/app/admin/usuarios', 'filhos' => [
                'usuarios' => ['Contas', '/app/admin/usuarios'],
                'trilha-consultas' => ['Trilha de consultas', '/app/admin/consultas'],
            ]],
            'fontes' => ['rotulo' => 'Fontes', 'href' => '/app/admin/fontes', 'filhos' => [
                'fontes' => ['Catálogo e saúde', '/app/admin/fontes'],
                'pendencias-fontes' => ['Consultas penduradas', '/app/admin/pendencias-fontes'],
                'tempos-fontes' => ['Tempo por fonte', '/app/admin/fontes/tempos'],
                'tjgo-teste' => ['Teste TJGO', '/app/admin/tjgo'],
            ]],
            'comercial' => ['rotulo' => 'Comercial', 'href' => '/app/admin/planos', 'filhos' => [
                'planos' => ['Planos', '/app/admin/planos'],
                'acordos' => ['Acordos personalizados', '/app/admin/acordos'],
                'comparativo-planos' => ['Comparativo de planos', '/app/admin/comparativo-planos'],
                'qualificacoes' => ['Pedidos de trial', '/app/admin/qualificacoes'],
                'kits' => ['Kits', '/app/admin/kits'],
                'parametros' => ['Parâmetros', '/app/admin/comercial'],
                'cadastro' => ['Cadastro', '/app/admin/cadastro'],
            ]],
            'operacao' => ['rotulo' => 'Operação', 'href' => '/app/admin/pendencias', 'filhos' => [
                'pendencias' => ['Pendências', '/app/admin/pendencias'],
                'certidoes-quarentena' => ['Certidões por e-mail', '/app/admin/certidoes-quarentena'],
                'remocoes-lgpd' => ['Remoções LGPD', '/app/admin/remocoes-lgpd'],
                'atendimento-assistido' => ['Atendimento assistido', '/app/admin/atendimento-assistido'],
                'provedores' => ['Caixa nos provedores', '/app/admin/provedores'],
                'fila-credito' => ['Fila de crédito', '/app/admin/fila-credito'],
                'bloqueios-cartorio' => ['Bloqueios de cartório', '/app/admin/bloqueios-cartorio'],
                'movimentacao-rotulos' => ['Rótulos processuais', '/app/admin/movimentacao-rotulos'],
            ]],
            'marketing' => ['rotulo' => 'Clientes novos', 'href' => '/app/marketing', 'filhos' => []],
            'funil' => ['rotulo' => 'Funil', 'href' => '/app/marketing/funil', 'filhos' => []],
            // WhatsApp tem permissão própria, inclusive revogação individual.
            'mensageria' => ['rotulo' => 'WhatsApp', 'href' => '/app/whatsapp', 'filhos' => []],
            'sistema' => ['rotulo' => 'Sistema', 'href' => '/app/admin/armazenamento', 'filhos' => [
                'armazenamento' => ['Armazenamento', '/app/admin/armazenamento'],
                'mapas' => ['Mapas e geolocalização', '/app/admin/mapas'],
                'bases-locais' => ['Bases locais', '/app/admin/bases-locais'],
                'auditoria' => ['Auditoria', '/app/admin/auditoria'],
                'novidades' => ['Novidades', '/app/admin/novidades'],
            ]],
        ];
    }

    /** Mesmas permissões dos middlewares; sempre recebe o ator, nunca o dono da conta. */
    public static function gruposPara(?User $actor): array
    {
        if (! $actor) {
            return [];
        }

        return array_filter(self::grupos(), fn (string $chave): bool => match ($chave) {
            'marketing', 'funil' => $actor->podeAcessarMarketing(),
            'mensageria' => $actor->podeAcessarWhatsapp(),
            default => (bool) $actor->is_admin,
        }, ARRAY_FILTER_USE_KEY);
    }

    /** Chaves antigas → folha atual. Mantém view legada funcionando durante a transição. */
    public const ALIAS = ['integracoes' => 'fontes', 'comercial' => 'parametros'];

    /** Qual grupo está ativo, dada a chave da FOLHA que a tela declara. */
    public static function grupoAtivo(string $tab): string
    {
        $folha = self::ALIAS[$tab] ?? $tab;

        foreach (self::grupos() as $chave => $grupo) {
            if ($chave === $folha || array_key_exists($folha, $grupo['filhos'])) {
                return $chave;
            }
        }

        return 'visao';
    }

    /**
     * Qual grupo o CAMINHO atual abre. A sidebar não recebe `tab` (ela é o layout, não a tela),
     * então precisa descobrir sozinha — pelo prefixo mais longo, para `/app/admin/usuarios/571`
     * cair em Usuários e `/app/admin` sozinho não capturar todo mundo.
     */
    public static function grupoDoCaminho(string $caminho): ?string
    {
        $caminho = '/'.trim(parse_url($caminho, PHP_URL_PATH) ?: '', '/');

        $melhor = null;
        $melhorTamanho = -1;

        foreach (self::grupos() as $chave => $grupo) {
            foreach (self::destinosDoGrupo($chave, $grupo) as $href) {
                $href = rtrim($href, '/');
                if (($caminho === $href || str_starts_with($caminho, $href.'/')) && strlen($href) > $melhorTamanho) {
                    $melhor = $chave;
                    $melhorTamanho = strlen($href);
                }
            }
        }

        return $melhor;
    }

    /**
     * Mapa `href => rótulo` de todas as telas do console, do caminho MAIS LONGO ao mais curto.
     *
     * Existe para a trilha da topbar recalculada no cliente (`public/js/topbar.js`) depois da
     * navegação SPA: sem isto o JS precisaria de uma cópia da árvore, e cópia de navegação é
     * exatamente o que esta classe veio acabar. A ordem importa — quem consome pega o primeiro
     * href que casa, e o mais longo tem de vir antes (`/app/admin/usuarios` antes de `/app/admin`).
     *
     * @return array<string, string>
     */
    public static function telasParaTrilha(): array
    {
        $telas = [];

        foreach (self::grupos() as $grupo) {
            if ($grupo['filhos'] === []) {
                $telas[rtrim($grupo['href'], '/')] = $grupo['rotulo'];

                continue;
            }

            foreach ($grupo['filhos'] as [$rotulo, $href]) {
                $telas[rtrim($href, '/')] = $rotulo;
            }
        }

        uksort($telas, fn (string $a, string $b): int => strlen($b) <=> strlen($a));

        return $telas;
    }

    /**
     * Todos os destinos que pertencem a um grupo — o href do próprio grupo mais os das telas.
     *
     * @param  array{rotulo: string, href: string, filhos: array<string, array{0: string, 1: string}>}  $grupo
     * @return list<string>
     */
    private static function destinosDoGrupo(string $chave, array $grupo): array
    {
        $hrefs = [$grupo['href']];

        foreach ($grupo['filhos'] as [$rotulo, $href]) {
            $hrefs[] = $href;
        }

        return $hrefs;
    }
}
