<?php

namespace App\Support;

/**
 * Trilha "Home > Grupo > Tela" da topbar autenticada.
 *
 * NÃO tem tabela própria de nomes: o rótulo de cada tela vem do `PaletteRegistry::catalogo()`,
 * que já é a fonte única do Ctrl+K. Uma segunda lista de "caminho → nome" envelheceria na
 * primeira rota renomeada, e o usuário veria dois nomes para a mesma tela.
 *
 * Casamento por PREFIXO DE SEGMENTO, o mais longo vence: `/app/clearance/notas` casa
 * `/app/clearance/notas`, e `/app/processos/123` casa `/app/processos` (o id não é rótulo).
 * Caminho que não casa nada cai na humanização dos segmentos — melhor "Consulta · Lote" do que
 * uma barra vazia numa tela de detalhe.
 *
 * O mesmo algoritmo roda no cliente (`public/js/topbar.js`) porque o SPA troca só o `#app` e a
 * topbar sobrevive à navegação. Mudou a regra aqui? Mude lá — o teste
 * `tests/Feature/Layout/TopbarTest.php` guarda o lado servidor.
 */
class Breadcrumb
{
    /**
     * Segmentos cujo rótulo humanizado sairia errado ou feio. O resto vira `ucfirst` do
     * segmento com hífen virando espaço.
     */
    private const ROTULOS = [
        'bi' => 'BI',
        'cnpj' => 'CNPJ',
        'cpf' => 'CPF',
        'efd' => 'EFD',
        'xml' => 'XML',
        'nfe' => 'NF-e',
        'cte' => 'CT-e',
        'historico' => 'Histórico',
        'relatorio' => 'Relatório',
        'relatorios' => 'Relatórios',
        'calculos' => 'Cálculos',
        'novo' => 'Novo',
        'editar' => 'Editar',
        'lote' => 'Lote',
        'nota' => 'Nota',
        'notas' => 'Notas',
        'resultado' => 'Resultado',
        'importacao' => 'Importação',
        'configuracoes' => 'Configurações',
        'servicos' => 'Serviços',
        'usuarios' => 'Usuários',
        'pendencias' => 'Pendências',
        'certidoes-quarentena' => 'Certidões por e-mail',
        'pendencias-fontes' => 'Consultas penduradas',
        'movimentacao-rotulos' => 'Rótulos processuais',
        'bloqueios-cartorio' => 'Bloqueios de cartório',
        'fila-credito' => 'Fila de crédito',
        'armazenamento' => 'Armazenamento',
        'auditoria' => 'Auditoria',
        'admin' => 'Admin',
        'marketing' => 'Marketing',
        'ficha' => 'Ficha do cliente',
    ];

    /**
     * Prefixo do detalhe de um lote de consulta. Não é destino do catálogo (o painel mora em
     * `/app/consultas` e a lista em `/app/consulta/historico`), então nenhum prefixo casa e o
     * caminho precisa da trilha montada à mão — ver `trilhaDoLoteDeConsulta()`.
     */
    private const LOTE_DE_CONSULTA = '/app/consulta/lote';

    /**
     * Todo crumb do caminho de volta leva href (Home, grupo, tela) — trilha que só informa
     * obriga a pessoa a achar o caminho de volta na sidebar. Só a tela ATUAL fica sem link, e
     * ela é a única em negrito (ver `.topbar__trilha-atual`).
     *
     * @return list<array{rotulo: string, href: ?string}> — o último item é a tela atual (href null).
     */
    public static function trilha(string $caminho): array
    {
        parse_str((string) parse_url($caminho, PHP_URL_QUERY), $parametros);
        $caminho = self::normalizar($caminho);
        $inicial = self::rotaInicial();

        $trilha = [['rotulo' => 'Home', 'href' => $inicial]];

        if ($caminho === '' || $caminho === self::normalizar($inicial)) {
            $trilha[] = ['rotulo' => self::rotuloDoDestino($caminho) ?? 'Dashboard', 'href' => null];

            return $trilha;
        }

        // Console admin: a trilha é `Home › Admin › <tela>`, e quem nomeia a tela é
        // App\Support\AdminNav — a mesma fonte da sidebar e das abas do console.
        //
        // 🔴 Pelo catálogo do Ctrl+K o crumb do meio saía "Visão Geral" em TODA tela do console:
        // o prefixo mais longo que casa `/app/admin/pendencias` é `/app/admin`, cujo rótulo é o
        // nome da tela inicial. "Home › Admin › Visão Geral › Pendências" dizia que Pendências
        // fica dentro da Visão Geral, o que não é verdade em lugar nenhum do produto.
        if (str_starts_with($caminho, '/app/admin')) {
            return self::marcarAtual(self::trilhaDoConsole($caminho, $inicial));
        }

        // Resultado de consulta (`/app/consulta/lote/{id}`): o fallback por segmentos entregava
        // "Consulta › Lote" — dois crumbs mudos, sem volta para a lista e sem dizer QUAL lote.
        // Aqui a trilha assume esse papel (2026-09-07), e o link "Histórico de consultas" que
        // abria o cabeçalho da view saiu junto: era a mesma volta, repetida um palmo abaixo.
        if ($caminho === self::LOTE_DE_CONSULTA || str_starts_with($caminho, self::LOTE_DE_CONSULTA.'/')) {
            return self::marcarAtual(self::trilhaDoLoteDeConsulta($caminho, $inicial));
        }

        if (preg_match('#^/app/(calculos|atualizacao-judicial|custo-processo)(/|$)#', $caminho)) {
            return self::trilhaDosCalculos($caminho, $parametros, $inicial);
        }

        $melhor = self::melhorDestino($caminho);

        if ($melhor !== null) {
            $trilha[] = ['rotulo' => $melhor['grupo'], 'href' => self::hrefDoGrupo($melhor['grupo'], $caminho)];
            $trilha[] = ['rotulo' => self::semPrefixoDoGrupo($melhor['label'], $melhor['grupo']), 'href' => self::normalizar($melhor['href'])];

            $resto = self::segmentos(substr($caminho, strlen(self::normalizar($melhor['href']))));
            $extra = self::primeiroSegmentoFalante($resto);

            if ($extra !== null) {
                $trilha[] = ['rotulo' => $extra, 'href' => null];
            }

            return self::marcarAtual($trilha);
        }

        // Sem destino registrado (telas de detalhe, sobretudo): o próprio caminho responde.
        // Aqui os crumbs do meio ficam SEM link de propósito — se nenhum prefixo casou o
        // registro, `/app/consulta` de `/app/consulta/lote/9` não é rota: o link daria 404.
        $segmentos = self::segmentos($caminho);
        array_shift($segmentos); // 'app'

        $rotulos = [];
        foreach ($segmentos as $segmento) {
            if (self::ehIdentificador($segmento)) {
                continue;
            }
            $rotulos[] = self::humanizar($segmento);
            if (count($rotulos) === 2) {
                break;
            }
        }

        foreach ($rotulos as $rotulo) {
            $trilha[] = ['rotulo' => $rotulo, 'href' => null];
        }

        if (count($trilha) === 1) {
            $trilha[] = ['rotulo' => 'Painel', 'href' => null];
        }

        return self::marcarAtual($trilha);
    }

    /**
     * Registro compacto entregue ao `topbar.js` para recalcular a trilha depois de cada
     * navegação SPA — sem ele a topbar mostraria para sempre a tela da primeira carga.
     *
     * GATEADO, igual ao Ctrl+K: o registro vai inteiro para o HTML, e mandar destino que este
     * acesso não abre é anunciar rota escondida (era o que o `CommandPaletteTest` pegava).
     * Nada se perde: a trilha só nomeia a tela em que a pessoa já está.
     *
     * @return list<array{href: string, label: string, grupo: string}>
     */
    public static function registro(): array
    {
        return array_values(array_map(
            fn (array $item): array => [
                'href' => self::normalizar($item['href']),
                'label' => $item['label'],
                'grupo' => $item['grupo'],
                'fluxo' => self::fluxoDoDestino($item['href']),
            ],
            PaletteRegistry::build(auth()->user())
        ));
    }

    private static function fluxoDoDestino(string $href): ?string
    {
        parse_str((string) parse_url($href, PHP_URL_QUERY), $parametros);

        return is_string($parametros['fluxo'] ?? null) ? $parametros['fluxo'] : null;
    }

    private static function trilhaDosCalculos(string $caminho, array $parametros, string $inicial): array
    {
        $trilha = [
            ['rotulo' => 'Home', 'href' => $inicial],
            ['rotulo' => self::rotuloDoDestino('/app/calculos') ?? 'Cálculos', 'href' => self::hrefRegistrado('/app/calculos')],
        ];
        if ($caminho === '/app/calculos') {
            return self::marcarAtual($trilha);
        }

        $rotulo = str_starts_with($caminho, '/app/custo-processo') ? 'Custo do processo' : 'Atualização judicial';
        foreach (self::registro() as $item) {
            if ($item['href'] === $caminho && $item['fluxo'] === ($parametros['fluxo'] ?? null)) {
                $rotulo = $item['label'];
                break;
            }
        }
        $trilha[] = ['rotulo' => $rotulo, 'href' => null];

        return $trilha;
    }

    /**
     * Rótulo exato de um destino registrado, se houver.
     *
     * Sem o prefixo do grupo, pela mesma razão do crumb da tela: no Ctrl+K o rótulo aparece solto
     * e precisa dizer "Marketing — Clientes novos", mas na trilha o grupo já é (ou seria) o crumb
     * anterior. Quem começa o dia numa tela que É a sua rota inicial — o perfil de marketing em
     * `/app/marketing` — caía neste caminho e via `Home › Marketing — Clientes novos`.
     */
    public static function rotuloDoDestino(string $caminho): ?string
    {
        $caminho = self::normalizar($caminho);

        foreach (self::registro() as $item) {
            if ($item['href'] === $caminho) {
                return self::semPrefixoDoGrupo($item['label'], $item['grupo']);
            }
        }

        return null;
    }

    /** @return array{href: string, label: string, grupo: string}|null */
    private static function melhorDestino(string $caminho): ?array
    {
        $melhor = null;

        foreach (self::registro() as $item) {
            $href = $item['href'];

            if ($caminho !== $href && ! str_starts_with($caminho, $href.'/')) {
                continue;
            }

            if ($melhor === null || strlen($href) > strlen($melhor['href'])) {
                $melhor = $item;
            }
        }

        return $melhor;
    }

    /**
     * O crumb do grupo ("Consultas", "Cadastros") não tem tela própria — grupo é seção da
     * sidebar, não rota. Para ele ser clicável como o resto da trilha, aponta para o PRIMEIRO
     * destino do grupo que este acesso abre, que é a mesma ordem da sidebar.
     *
     * Devolve null quando esse primeiro destino é a própria tela atual: crumb que recarrega a
     * página em que a pessoa já está é clique sem resposta, e o único gasto seria o susto.
     */
    private static function hrefDoGrupo(string $grupo, string $caminhoAtual): ?string
    {
        foreach (self::registro() as $item) {
            if ($item['grupo'] !== $grupo) {
                continue;
            }

            return $item['href'] === $caminhoAtual ? null : $item['href'];
        }

        return null;
    }

    /**
     * O catálogo do Ctrl+K qualifica o rótulo com o grupo ("Admin — Novidades", "Clearance —
     * Verificar Notas") porque lá o item aparece solto numa lista. Na trilha o grupo já é o
     * crumb anterior, então repetir vira "Admin › Admin — Novidades".
     */
    private static function semPrefixoDoGrupo(string $label, string $grupo): string
    {
        foreach ([$grupo.': ', $grupo.' — ', $grupo.' - '] as $prefixo) {
            if (str_starts_with($label, $prefixo)) {
                return substr($label, strlen($prefixo));
            }
        }

        return $label;
    }

    private static function rotaInicial(): string
    {
        if (app()->bound(AccountContext::class)) {
            return app(AccountContext::class)->rotaInicial();
        }

        return '/app/dashboard';
    }

    private static function normalizar(string $valor): string
    {
        $valor = preg_replace('/[?#].*$/', '', $valor) ?? $valor;
        $valor = rtrim($valor, '/');

        return $valor === '' ? '' : $valor;
    }

    /** @return list<string> */
    private static function segmentos(string $caminho): array
    {
        return array_values(array_filter(explode('/', trim($caminho, '/')), fn ($s) => $s !== ''));
    }

    /** @param  list<string>  $segmentos */
    private static function primeiroSegmentoFalante(array $segmentos): ?string
    {
        foreach ($segmentos as $segmento) {
            if (! self::ehIdentificador($segmento)) {
                return self::humanizar($segmento);
            }
        }

        return null;
    }

    /** Id numérico, hash e chave de 44 dígitos não são nome de tela. */
    private static function ehIdentificador(string $segmento): bool
    {
        return $segmento === ''
            || ctype_digit($segmento)
            || strlen($segmento) > 24
            || preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}/i', $segmento) === 1;
    }

    private static function humanizar(string $segmento): string
    {
        if (isset(self::ROTULOS[$segmento])) {
            return self::ROTULOS[$segmento];
        }

        return mb_convert_case(str_replace('-', ' ', $segmento), MB_CASE_TITLE, 'UTF-8');
    }

    /**
     * `Home › Consulta › Histórico › Lote {id}`.
     *
     * Os dois crumbs do meio são rota de verdade — "Consulta" abre o painel (primeiro destino do
     * grupo que este acesso enxerga) e "Histórico" abre a lista —, então os dois são clicáveis,
     * ao contrário do fallback por segmentos, onde o link daria 404. O href do histórico sai do
     * REGISTRO (gateado): acesso que não abre a lista não recebe o link, só o texto.
     *
     * O id entra no último crumb porque "Lote" sozinho nomeia todas as telas de resultado do
     * produto — o número é o que distingue uma consulta da outra no histórico do navegador.
     *
     * @return list<array{rotulo: string, href: ?string}>
     */
    private static function trilhaDoLoteDeConsulta(string $caminho, string $inicial): array
    {
        $id = self::segmentos(substr($caminho, strlen(self::LOTE_DE_CONSULTA)))[0] ?? null;

        return [
            ['rotulo' => 'Home', 'href' => $inicial],
            ['rotulo' => 'Consulta', 'href' => self::hrefDoGrupo('Consultas', $caminho)],
            ['rotulo' => self::humanizar('historico'), 'href' => self::hrefRegistrado('/app/consulta/historico')],
            ['rotulo' => $id !== null && ctype_digit($id) ? 'Lote '.$id : 'Lote', 'href' => null],
        ];
    }

    /** Href só quando o destino está no registro gateado — link para rota fechada é rota anunciada. */
    private static function hrefRegistrado(string $href): ?string
    {
        foreach (self::registro() as $item) {
            if ($item['href'] === $href) {
                return $href;
            }
        }

        return null;
    }

    /**
     * `Home › Admin › <tela>`. Três níveis e não quatro (com o grupo no meio) porque o GRUPO já
     * está dito na sidebar, no item ativo — repeti-lo aqui alongaria a trilha para informar o que
     * a pessoa está vendo do lado.
     *
     * @return list<array{rotulo: string, href: ?string}>
     */
    private static function trilhaDoConsole(string $caminho, string $inicial): array
    {
        $trilha = [
            ['rotulo' => 'Home', 'href' => $inicial],
            ['rotulo' => 'Admin', 'href' => '/app/admin'],
        ];

        $chave = AdminNav::grupoDoCaminho($caminho) ?? 'visao';
        $grupo = AdminNav::grupos()[$chave];

        // Tela dentro do grupo: o href mais longo que casa. `/app/admin/usuarios/571` é a tela
        // Contas — o id não é rótulo.
        $tela = null;
        $tamanho = -1;

        foreach ($grupo['filhos'] as [$rotulo, $href]) {
            $href = rtrim(self::normalizar($href), '/');

            if (($caminho === $href || str_starts_with($caminho, $href.'/')) && strlen($href) > $tamanho) {
                $tela = $rotulo;
                $tamanho = strlen($href);
            }
        }

        // Grupo de tela única (Visão Geral) ou caminho que não casou nenhuma folha: o nome do
        // grupo é o nome da tela. Segmento cru só como último recurso — melhor "Consultas" do
        // que uma barra vazia numa tela que ainda não entrou no AdminNav.
        $trilha[] = ['rotulo' => $tela ?? self::rotuloDeCaminhoAdmin($caminho, $grupo['rotulo']), 'href' => null];

        return $trilha;
    }

    /** Nome de fallback da tela do console: o último segmento falante, ou o rótulo do grupo. */
    private static function rotuloDeCaminhoAdmin(string $caminho, string $rotuloDoGrupo): string
    {
        $segmentos = array_slice(self::segmentos($caminho), 2); // 'app', 'admin'

        foreach (array_reverse($segmentos) as $segmento) {
            if (! self::ehIdentificador($segmento)) {
                return self::humanizar($segmento);
            }
        }

        return $rotuloDoGrupo;
    }

    /**
     * @param  list<array{rotulo: string, href: ?string}>  $trilha
     * @return list<array{rotulo: string, href: ?string}>
     */
    private static function marcarAtual(array $trilha): array
    {
        $ultimo = count($trilha) - 1;
        $trilha[$ultimo]['href'] = null;

        return $trilha;
    }
}
