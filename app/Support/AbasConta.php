<?php

namespace App\Support;

/**
 * Abas das duas famílias de tela da conta: "Minha conta" e "Assinatura e saldo".
 *
 * Existe porque o rodapé da sidebar carregava 13 linhas (2 headings + 8 destinos + divisores)
 * para telas que são o MESMO assunto — e metade delas já tinha porta na topbar (avatar → perfil,
 * chip → saldo) e no Ctrl+K. O menu virou 1 destino por família; quem escolhe a tela é a aba,
 * que é rota de verdade (server-side): deep link, botão voltar e breadcrumb continuam valendo.
 *
 * Fonte única dos rótulos e dos gates — o blade não repete `canManageTeam()`, e o
 * `PaletteRegistry` (Ctrl+K) lê os mesmos endereços. Aba nova entra AQUI, não na view.
 *
 * ⚠️ A família financeira NÃO tem gate próprio: `EnforceAccountAccess::isBillingRoute` já barra
 * colaborador nas três rotas. Duplicar o gate aqui seria uma segunda regra para divergir.
 */
class AbasConta
{
    public const CONTA = 'conta';

    public const FINANCEIRO = 'financeiro';

    /** Título da família — é o `<h1>` da tela, e a aba vira o subtítulo. */
    public static function titulo(string $familia): string
    {
        return match ($familia) {
            self::FINANCEIRO => 'Assinatura e saldo',
            'processos' => 'Processos',
            'fiscal' => 'Fiscal',
            'historico' => 'Histórico',
            'investigacao' => 'Investigação',
            'clientes' => 'Clientes',
            'relatorios' => 'Relatórios',
            'notas' => 'Notas fiscais',
            'importacao' => 'Importação',
            'clearance' => 'Clearance',
            'inteligencia' => 'Inteligência fiscal',
            default => 'Minha conta',
        };
    }

    /** @return list<array{id: string, label: string, href: string}> */
    public static function para(string $familia): array
    {
        return match ($familia) {
            self::FINANCEIRO => self::financeiro(),
            'processos', 'fiscal', 'historico', 'investigacao', 'clientes', 'relatorios', 'notas', 'importacao', 'clearance', 'inteligencia' => self::produto($familia),
            default => self::conta(),
        };
    }

    /** @return list<array{id: string, label: string, href: string}> */
    public static function conta(): array
    {
        return self::visiveis([
            ['id' => 'perfil', 'label' => 'Perfil', 'href' => '/app/perfil', 'visivel' => true],
            ['id' => 'equipe', 'label' => 'Equipe', 'href' => '/app/perfil/equipe', 'visivel' => self::gereConta()],
            ['id' => 'atividade', 'label' => 'Atividade', 'href' => '/app/perfil/equipe/atividade', 'visivel' => self::gereConta()],
            ['id' => 'privacidade', 'label' => 'Privacidade', 'href' => '/app/perfil/privacidade', 'visivel' => true],
            ['id' => 'notificacoes', 'label' => 'Notificações', 'href' => '/app/perfil/configuracoes', 'visivel' => true],
            // API e integração. Mesmo gate da tela: dono + assinatura ativa Essencial ou acima.
            // Aba que aparece para quem toma 403 ao clicar é pior que aba ausente.
            //
            // ⚠️ A URI fica em `/app/apis/tokens`, fora do prefixo `/app/perfil`. É de propósito: a
            // tela já existe nesse endereço, está no Ctrl+K e pode estar em favorito de integrador.
            // A aba é NAVEGAÇÃO, não rota — mudar o endereço para ficar bonito na lista quebraria
            // link de quem já usa.
            ['id' => 'api', 'label' => 'API e consumo', 'href' => '/app/apis/tokens', 'visivel' => self::podeGerenciarApi()],
        ]);
    }

    /**
     * URI preservada de propósito: `/app/planos` é destino da landing e de links já enviados.
     * A unificação aqui é de navegação, não de rota.
     *
     * @return list<array{id: string, label: string, href: string}>
     */
    public static function financeiro(): array
    {
        return self::visiveis([
            ['id' => 'saldo', 'label' => 'Saldo e recarga', 'href' => '/app/saldo', 'visivel' => true],
            // Bônus de qualificação: aparece enquanto houver algo a fazer ou acompanhar.
            ['id' => 'bonus', 'label' => 'Solicitar trial', 'href' => '/app/ganhe-saldo', 'visivel' => self::bonusVisivel()],
            ['id' => 'consumo', 'label' => 'Consumo e benefícios', 'href' => '/app/faixa-comercial', 'visivel' => true],
            ['id' => 'planos', 'label' => 'Planos', 'href' => '/app/planos', 'visivel' => true],
        ]);
    }

    /**
     * Prefixos extras que acendem cada tela do grupo na sidebar (`data-active-paths`), para as
     * telas de detalhe que não começam pelo `href` da aba: o lote em `/app/consulta/{id}` é da
     * Nova consulta, a nota em `/app/clearance/nota/{id}` é do Dashboard do clearance. Onde o
     * `href` já cobre o detalhe por prefixo, a família fica de fora.
     *
     * @return array<string, string> id da aba => prefixos separados por vírgula
     */
    public static function caminhosAtivos(string $familia): array
    {
        return match ($familia) {
            'consultas' => ['nova' => '/app/consulta,/app/consultas'],
            'relatorios' => ['novo' => '/app/relatorios'],
            'clearance' => ['dashboard' => '/app/clearance'],
            'inteligencia' => ['dashboard' => '/app/bi'],
            default => [],
        };
    }

    /** Abas de produto: destinos preservados e permissões iguais às rotas/Ctrl+K. */
    private static function produto(string $familia): array
    {
        $ator = in_array($familia, ['investigacao', 'relatorios'], true) && app()->bound(AccountContext::class)
            ? app(AccountContext::class)->actor() : auth()->user();
        $abas = match ($familia) {
            'clientes' => [
                ['clientes', 'Clientes', '/app/clientes'],
                ['participantes', 'Participantes', '/app/participantes'],
            ],
            'investigacao' => array_values(array_filter([
                BuscaBens::liberadaPara($ator) ? ['investigacoes', 'Investigações', '/app/investigacao'] : null,
                BuscaBens::acervoLiberadoPara($ator) ? ['bens', 'Bens localizados', '/app/bens'] : null,
            ])),
            'processos' => [
                ['monitorados', 'Processos', '/app/processos'],
                ['acervo', 'Acervo', '/app/processos/acervo'],
            ],
            'historico' => array_values(array_filter([
                ['consultas', 'Consultas', '/app/consulta/historico'],
                // Renovação automática de certidão (2026-10-14), atrás da flag até o e2e.
                \App\Support\Monitoramento\RenovacaoCertidao::liberada() ? ['vencimentos', 'Vencimentos', '/app/consultas/vencimentos'] : null,
                ['monitoramento', 'Monitoramento', '/app/monitoramento'],
            ])),
            'relatorios' => [
                ['novo', 'Novo relatório', '/app/relatorios'],
                ...(\App\Services\Relatorios\RelatorioPedidoService::liberadoPara($ator) ? [['historico', 'Histórico', '/app/relatorios/historico']] : []),
            ],
            'fiscal' => [
                ['notas', 'Notas', self::permiteDestino('/app/notas') ? '/app/notas' : '/app/catalogo'],
                ['importacao', 'Importação', '/app/importacao/efd'],
                ['clearance', 'Clearance', '/app/clearance/dashboard'],
                ['inteligencia', 'Inteligência', self::permiteDestino('/app/bi/dashboard') ? '/app/bi/dashboard' : '/app/score-risco'],
            ],
            'notas' => [
                ['listagem', 'Listagem', '/app/notas'],
                ['dashboard', 'Dashboard', '/app/notas/dashboard'],
                ['catalogo', 'Catálogo', '/app/catalogo'],
            ],
            'importacao' => [
                ['efd', 'EFD', '/app/importacao/efd'],
                ['xml', 'XML', '/app/importacao/xml'],
                ['historico', 'Histórico', '/app/importacao/historico'],
            ],
            'clearance' => [
                ['dashboard', 'Dashboard', '/app/clearance/dashboard'],
                ['notas', 'Verificar notas', '/app/clearance/notas'],
                ...(config('clearance.busca_avulsa.habilitada') ? [['buscar', 'Buscar notas', '/app/clearance/buscar']] : []),
            ],
            'inteligencia' => [
                ['dashboard', 'Dashboard BI', '/app/bi/dashboard'],
                ['score', 'Score de Risco', '/app/score-risco'],
                ['catalogo', 'Catálogo de itens', '/app/bi/catalogo-itens'],
                ['cruzamentos', 'Cruzamentos', '/app/bi/cruzamentos'],
                ['resumo', 'Resumo Fiscal', '/app/resumo-fiscal'],
            ],
        };

        return array_values(array_map(
            fn ($aba) => ['id' => $aba[0], 'label' => $aba[1], 'href' => $aba[2]],
            array_filter($abas, fn ($aba) => self::permiteDestino($aba[2]))
        ));
    }

    private static function permiteDestino(string $href): bool
    {
        if (! app()->bound(AccountContext::class)) {
            return true;
        }

        $modulos = ModuloRotas::modulosParaCaminho($href);

        return $modulos === [] || array_filter($modulos, fn ($modulo) => app(AccountContext::class)->permits($modulo)) !== [];
    }

    /** Só o dono que passa no `AcessoApi`: assinatura Pro ou superior (Essencial não tem
     *  `api_tokens`), trial vigente, piloto ou R$ 500 em depósitos pagos (2026-10-14); a liberação
     *  manual da conta continua exigida em todos os casos. */
    private static function podeGerenciarApi(): bool
    {
        if (! app()->bound(AccountContext::class)) {
            // Catálogo estático/CLI não tem conta para consultar. O gate real continua no
            // controller; em request autenticado o ResolveAccountContext sempre está ligado.
            return true;
        }

        $contexto = app(AccountContext::class);

        return $contexto->isOwner()
            && \App\Support\AcessoApi::liberado($contexto->account());
    }

    /** Dono elegível ao bônus, ou com qualificação para acompanhar. Sem contexto: aparece. */
    private static function bonusVisivel(): bool
    {
        if (! app()->bound(AccountContext::class)) {
            return true;
        }

        $dono = app(AccountContext::class)->owner();
        $bonus = app(\App\Services\Comercial\BonusQualificacaoService::class);

        return $bonus->elegivel($dono) || $bonus->daConta($dono) !== null;
    }

    /** Mesmo gate do `PaletteRegistry`: sem contexto (fluxo legado) a aba aparece. */
    private static function gereConta(): bool
    {
        return ! app()->bound(AccountContext::class)
            || app(AccountContext::class)->canManageTeam();
    }

    /**
     * @param  list<array{id: string, label: string, href: string, visivel: bool}>  $abas
     * @return list<array{id: string, label: string, href: string}>
     */
    private static function visiveis(array $abas): array
    {
        return array_values(array_map(
            function (array $aba): array {
                unset($aba['visivel']);

                return $aba;
            },
            array_filter($abas, fn (array $aba): bool => $aba['visivel'])
        ));
    }
}
