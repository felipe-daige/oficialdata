<?php

namespace App\Support;

/**
 * De/para entre rota e módulo da conta multiusuário (AccountMember::MODULOS).
 *
 * Fonte única de "esta tela pertence a qual módulo". O middleware casa por NOME de rota
 * (é o que ele tem em mãos) e a command palette casa por CAMINHO (ela só conhece hrefs).
 * Os dois mapas vivem lado a lado de propósito: quando um item novo entra em um, a falta
 * no outro fica visível — era assim que a sidebar oferecia destino que o gate barrava.
 */
class ModuloRotas
{
    /**
     * Rotas que mais de um módulo alcança. A Central de Alertas é o destino dos alertas de
     * MOVIMENTAÇÃO e PRAZO processual, então prendê-la só em `painel` deixava o produto do
     * vertical advocacia sem saída: o colaborador com `processos` recebia o alerta e batia
     * em 403 ao tentar abrir. Quem tem qualquer um dos módulos entra.
     *
     * @var array<string, list<string>>
     */
    public const MODULOS_ALTERNATIVOS = [
        'app.alertas' => ['painel', 'processos'],
    ];

    /** @var array<string, list<string>> */
    public const POR_NOME = [
        'tarefas' => ['app.tarefas', 'app.mensagens'],
        'painel' => ['dashboard', 'app.dashboard', 'app.alertas'],
        'clientes' => ['app.cliente', 'app.clientes', 'app.participante', 'app.participantes'],
        'documentos' => ['app.importacao', 'app.notas', 'app.clearance', 'app.arquivos'],
        // `app.bens` (Busca de Bens) entra em `consultas`: é leitura do que a consulta paga já
        // trouxe, e sem o mapeamento a rota nasceria SEM módulo — ou seja, aberta a qualquer
        // membro, inclusive o que teve `consultas` revogado.
        'consultas' => ['app.consulta', 'app.consultas', 'app.monitoramento', 'app.risk', 'app.bens', 'app.investigacao', 'app.relatorios'],
        // Vertical advocacia (seção DIREITO). Ficava sem módulo: um membro sem consultas
        // abria processo, prazo e cálculo à vontade porque nenhum prefixo casava.
        'processos' => [
            'app.processos', 'app.prazos', 'app.vigilancia', 'app.calculos',
            'app.atualizacao-judicial', 'app.custo-processo',
        ],
        'relatorios' => ['app.bi', 'app.resumo-fiscal', 'app.catalogo'],
    ];

    /** @var array<string, list<string>> */
    public const POR_CAMINHO = [
        'tarefas' => ['/app/tarefas', '/app/mensagens'],
        'painel' => ['/app/dashboard', '/app/alertas'],
        'clientes' => ['/app/cliente', '/app/clientes', '/app/participante', '/app/participantes'],
        'documentos' => ['/app/importacao', '/app/notas', '/app/clearance', '/app/arquivos'],
        // /app/score-fiscal responde por app.risk.* — o caminho não denuncia o nome da rota.
        'consultas' => ['/consultas', '/app/consulta', '/app/consultas', '/app/monitoramento', '/app/score-fiscal', '/app/bens', '/app/investigacao', '/app/relatorios'],
        'processos' => [
            '/app/processos', '/app/prazos', '/app/vigilancia', '/app/calculos',
            '/app/atualizacao-judicial', '/app/custo-processo',
        ],
        'relatorios' => ['/app/bi', '/app/resumo-fiscal', '/app/catalogo'],
    ];

    /** Módulo exigido por um nome de rota, ou null se a rota não é gateada por módulo. */
    public static function paraNome(string $nome): ?string
    {
        foreach (self::POR_NOME as $modulo => $prefixos) {
            foreach ($prefixos as $prefixo) {
                if ($nome === $prefixo || str_starts_with($nome, $prefixo.'.')) {
                    return $modulo;
                }
            }
        }

        return null;
    }

    /**
     * Todos os módulos que abrem esta rota. Basta ter UM deles.
     *
     * @return list<string>
     */
    public static function modulosParaNome(string $nome): array
    {
        foreach (self::MODULOS_ALTERNATIVOS as $prefixo => $modulos) {
            if ($nome === $prefixo || str_starts_with($nome, $prefixo.'.')) {
                return $modulos;
            }
        }

        $modulo = self::paraNome($nome);

        return $modulo === null ? [] : [$modulo];
    }

    /**
     * Idem, pelo caminho (a command palette só conhece hrefs).
     *
     * @return list<string>
     */
    public static function modulosParaCaminho(string $caminho): array
    {
        $normalizado = '/'.trim(parse_url($caminho, PHP_URL_PATH) ?: '', '/');

        if ($normalizado === '/app/alertas' || str_starts_with($normalizado, '/app/alertas/')) {
            return self::MODULOS_ALTERNATIVOS['app.alertas'];
        }

        $modulo = self::paraCaminho($caminho);

        return $modulo === null ? [] : [$modulo];
    }

    /** Módulo exigido por um caminho (href da palette), ou null se não é gateado. */
    public static function paraCaminho(string $caminho): ?string
    {
        $caminho = '/'.trim(parse_url($caminho, PHP_URL_PATH) ?: '', '/');

        foreach (self::POR_CAMINHO as $modulo => $prefixos) {
            foreach ($prefixos as $prefixo) {
                if ($caminho === $prefixo || str_starts_with($caminho, $prefixo.'/')) {
                    return $modulo;
                }
            }
        }

        return null;
    }
}
