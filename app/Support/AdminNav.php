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
 * Nove grupos; autorização aplicada por folha antes de renderizar qualquer destino. A trilha de
 * consultas virou grupo próprio em 2026-10-20  (saiu de Contas e pessoas) e as
 * sessões logadas também, a pedido do Felipe.
 * O mesmo array serve o console admin e a Comunicação do ator de marketing.
 */
final class AdminNav
{
    /**
     * @return array<string, array{rotulo: string, href: string, filhos: array<string, array{0: string, 1: string}>}>
     */
    public static function grupos(): array
    {
        $grupos = [
            // /app/admin é o Hoje do admin novo; a Central antiga mora em /central até a Entrega 4.
            'visao' => ['rotulo' => 'Central', 'href' => '/app/admin/central', 'filhos' => []],
            'analytics' => ['rotulo' => 'Analytics executivo', 'href' => '/app/admin/analytics', 'filhos' => []],
            'usuarios' => ['rotulo' => 'Contas e pessoas', 'href' => '/app/admin/usuarios', 'filhos' => [
                'usuarios' => ['Contas', '/app/admin/usuarios'],
                'nova-conta' => ['Criar usuário', '/app/admin/usuarios/novo'],
                'pessoas' => ['Pessoas', '/app/admin/usuarios?aba=pessoas'],
                'atalho-analista' => ['Analista de uso', '/app/admin/analista'],
            ]],
            'trilha-consultas' => ['rotulo' => 'Trilha de consultas', 'href' => '/app/admin/consultas', 'filhos' => []],
            'fontes' => ['rotulo' => 'Fontes e provedores', 'href' => '/app/admin/fontes', 'filhos' => [
                'fontes' => ['Catálogo e saúde', '/app/admin/fontes'],
                'provedores' => ['Caixa e mensalidades', '/app/admin/provedores'],
                'tempos-fontes' => ['Tempo por fonte', '/app/admin/fontes/tempos'],
            ]],
            // Item próprio desde 20/10: as sessões logadas do RPA são o que mais pede ação humana.
            'sessoes' => ['rotulo' => 'Sessões e logins', 'href' => '/app/admin/sessoes', 'filhos' => [
                'sessoes' => ['Sessões e logins', '/app/admin/sessoes'],
                // Prova de vida de TODAS as fontes próprias, com ou sem login (20/10).
                'todas-fontes' => ['Todas as fontes', '/app/admin/sessoes/fontes'],
            ]],
            'comercial' => ['rotulo' => 'Comercial', 'href' => '/app/admin/qualificacoes', 'filhos' => [
                'planos' => ['Planos', '/app/admin/planos'],
                'acordos' => ['Acordos personalizados', '/app/admin/acordos'],
                'notas-fiscais' => ['Notas fiscais', '/app/admin/notas-fiscais'],
                'comparativo-planos' => ['Comparativo de planos', '/app/admin/comparativo-planos'],
                'qualificacoes' => ['Pedidos de trial', '/app/admin/qualificacoes'],
                'analista' => ['Analista de uso', '/app/admin/analista'],
                'kits' => ['Kits', '/app/admin/kits'],
                'perguntas' => ['Perguntas e pautas', '/app/admin/perguntas'],
                'novo-kit' => ['Criar kit', '/app/admin/kits/novo'],
                'nova-pergunta' => ['Criar pergunta', '/app/admin/perguntas/novo'],
                'nova-pauta' => ['Criar pauta', '/app/admin/perguntas/pautas/nova'],
                'parametros' => ['Parâmetros', '/app/admin/comercial'],
                'cadastro' => ['Cadastro', '/app/admin/cadastro'],
            ]],
            'operacao' => ['rotulo' => 'Operação', 'href' => '/app/admin/operacao', 'filhos' => [
                'fila-trabalho' => ['Fila de trabalho', '/app/admin/operacao'],
                'pendencias-fontes' => ['Consultas penduradas', '/app/admin/pendencias-fontes'],
                'pendencias' => ['Pendências', '/app/admin/pendencias'],
                'certidoes-quarentena' => ['Certidões por e-mail', '/app/admin/certidoes-quarentena'],
                'remocoes-lgpd' => ['Remoções LGPD', '/app/admin/remocoes-lgpd'],
                'atendimento-assistido' => ['Atendimento assistido', '/app/admin/atendimento-assistido'],
                'fila-credito' => ['Fila de crédito', '/app/admin/fila-credito'],
                'bloqueios-cartorio' => ['Bloqueios de cartório', '/app/admin/bloqueios-cartorio'],
                'movimentacao-rotulos' => ['Rótulos processuais', '/app/admin/movimentacao-rotulos'],
            ]],
            'mensageria' => ['rotulo' => 'Comunicação', 'href' => '/app/whatsapp', 'filhos' => [
                'mensageria' => ['WhatsApp', '/app/whatsapp'],
                'marketing' => ['Clientes novos', '/app/marketing'],
                'funil' => ['Funil', '/app/marketing/funil'],
                // Materiais comerciais (27/10): propostas, portfólio e catálogo; vídeo de anúncio desde 18/11.
                'materiais' => ['Materiais comerciais', '/app/marketing/materiais'],
                'novidades' => ['Novidades', '/app/admin/novidades'],
                'atalho-analista' => ['Analista de uso', '/app/admin/analista'],
            ]],
            'sistema' => ['rotulo' => 'Sistema', 'href' => '/app/admin/sistema', 'filhos' => [
                'sistema-overview' => ['Visão geral', '/app/admin/sistema'],
                'armazenamento' => ['Armazenamento', '/app/admin/armazenamento'],
                'mapas' => ['Mapas e geolocalização', '/app/admin/mapas'],
                'bases-locais' => ['Bases locais', '/app/admin/bases-locais'],
                'auditoria' => ['Auditoria', '/app/admin/auditoria'],
            ]],
            // Uso da Clara (18/11/2026): grupo próprio na sidebar do console, não escondido em Sistema.
            // Conversas abre primeiro (quem falou, custo); Pedidos é o corpus por intenção. Os dois
            // contam só clientes por padrão.
            'assistente' => ['rotulo' => 'Clara · uso', 'href' => '/app/admin/assistente/conversas', 'filhos' => [
                'assistente-conversas' => ['Conversas', '/app/admin/assistente/conversas'],
                'assistente-pedidos' => ['Pedidos', '/app/admin/assistente/pedidos'],
            ]],
        ];

        return array_replace(array_fill_keys(['visao', 'analytics', 'usuarios', 'trilha-consultas', 'operacao', 'comercial', 'fontes', 'sessoes', 'mensageria', 'assistente', 'sistema'], []), $grupos);
    }

    /** Mesmas permissões dos middlewares; sempre recebe o ator, nunca o dono da conta. */
    public static function gruposPara(?User $actor): array
    {
        if (! $actor) {
            return [];
        }

        $grupos = [];
        foreach (self::grupos() as $chave => $grupo) {
            if ($chave !== 'mensageria' && ! $actor->is_admin) {
                continue;
            }
            if ($chave === 'mensageria') {
                $grupo['filhos'] = array_filter($grupo['filhos'], fn ($folha) => match ($folha) {
                    'mensageria' => $actor->podeAcessarWhatsapp(),
                    'marketing', 'funil', 'materiais' => $actor->podeAcessarMarketing(),
                    default => (bool) $actor->is_admin,
                }, ARRAY_FILTER_USE_KEY);
                if ($grupo['filhos'] === []) {
                    continue;
                }
                $grupo['href'] = reset($grupo['filhos'])[1];
            }
            $grupos[$chave] = $grupo;
        }

        return $grupos;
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
                $href = rtrim(parse_url($href, PHP_URL_PATH), '/');
                if (($caminho === $href || str_starts_with($caminho, $href.'/')) && strlen($href) > $melhorTamanho) {
                    $melhor = $chave;
                    $melhorTamanho = strlen($href);
                }
            }
        }

        return $melhor;
    }

    /** Caminhos do grupo para o mesmo reconhecimento de rota no servidor e no SPA. */
    public static function caminhosDoGrupo(string $chave): array
    {
        $grupo = self::grupos()[$chave] ?? null;
        if ($grupo === null) {
            return [];
        }

        return array_values(array_unique(array_map(
            fn (string $href) => rtrim(parse_url($href, PHP_URL_PATH), '/'),
            self::destinosDoGrupo($chave, $grupo),
        )));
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

            foreach ($grupo['filhos'] as $folha => [$rotulo, $href]) {
                if (str_starts_with((string) $folha, 'atalho-')) {
                    continue;
                }
                $telas[rtrim(parse_url($href, PHP_URL_PATH), '/')] ??= $rotulo;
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
    /**
     * 🔴 Folha com chave `atalho-` NÃO entra aqui. Atalho é um link a mais para uma tela que mora em
     * OUTRO grupo; se entrasse, `grupoDoCaminho` passaria a resolver o caminho pelo primeiro grupo do
     * array (empate de comprimento resolve no primeiro) e a sidebar acenderia o grupo errado, em
     * desacordo com o `grupoAtivo()` que a própria tela declara. O destino continua único; o que se
     * duplica é o atalho.
     */
    private static function destinosDoGrupo(string $chave, array $grupo): array
    {
        $hrefs = [$grupo['href']];

        foreach ($grupo['filhos'] as $folha => [$rotulo, $href]) {
            if (! str_starts_with((string) $folha, 'atalho-')) {
                $hrefs[] = $href;
            }
        }

        return $hrefs;
    }
}
