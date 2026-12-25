<?php

$app = require __DIR__.'/bootstrap.php';
$inventory = [];
$familias = [
    'usuarios' => ['E03', 'E04', 'E05', 'E18'], 'consultas' => ['E02', 'E04'], 'qualificacoes' => ['E06'],
    'pendencias-fontes' => ['E07', 'E08'], 'certidoes-quarentena' => ['E07', 'E09'], 'atendimento-assistido' => ['E07', 'E10'],
    'pendencias' => ['E07', 'E11'], 'fontes' => ['E12'], 'integracoes' => ['E12'], 'provedores' => ['E12'],
    'planos' => ['E13'], 'acordos' => ['E13'], 'kits' => ['E13'], 'comercial' => ['E13'], 'cadastro' => ['E13'],
    'novidades' => ['E15'], 'mapas' => ['E16'], 'armazenamento' => ['E16'], 'bases-locais' => ['E16'], 'auditoria' => ['E16'],
    'fila-credito' => ['E07', 'E08'], 'bloqueios-cartorio' => ['E07'], 'remocoes-lgpd' => ['E18'], 'movimentacao-rotulos' => ['E07', 'E11'], 'notas-fiscais' => ['E13'],
    'operacao' => ['E07'], 'sistema' => ['E16'], 'busca' => ['E17', 'E19'], 'contexto' => ['E03', 'E04', 'E17'], 'impersonar' => ['E18'],
];
$testesPorFamilia = [
    'usuarios' => ['AdminUsuariosHttpTest', 'AdminUsuarioCrudTest', 'AdminUsuarioShowAcoesTest', 'FontesSensiveisAdminTest', 'BloqueioEnforcementTest'],
    'consultas' => ['AdminTrilhaConsultasTest', 'TrilhaUsuariosEEscopoTest'], 'qualificacoes' => ['AdminQualificacoesTest'],
    'pendencias-fontes' => ['AdminPendenciasFontesTest'], 'certidoes-quarentena' => ['AdminCertidaoQuarentenaTest'],
    'atendimento-assistido' => ['AtendimentoAssistidoOperadorTest', 'TjgoAtendimentoTest'], 'pendencias' => ['AdminPendenciaHttpTest'],
    'fontes' => ['AdminFontesPrecoTest', 'ConsoleReorganizadoTest', 'AdminIntegracoesSaudeTest'], 'integracoes' => ['AdminIntegracaoTest'],
    'provedores' => ['PainelProvedoresTest', 'AdminSaldoOnrTest'], 'planos' => ['AdminPlanosTest'], 'acordos' => ['AdminAcordosTest'],
    'kits' => ['ConsultaKitsTest'], 'comercial' => ['AdminComercialPanelTest', 'AdminComercialCartorioTest'], 'cadastro' => ['CadastroEnxutoTest'],
    'novidades' => ['AdminNovidadesTest'], 'mapas' => ['AdminMapasTest'], 'armazenamento' => ['AdminArmazenamentoTest'],
    'bases-locais' => ['AdminBasesLocaisTest'], 'auditoria' => ['AdminAuditoriaViewTest'], 'fila-credito' => ['FilaCreditoProvedorTest'],
    'bloqueios-cartorio' => ['AdminBloqueiosCartorioTest'], 'remocoes-lgpd' => ['RemocaoSocioPublicoTest'], 'movimentacao-rotulos' => ['AdminRotulosTest'], 'notas-fiscais' => ['AdminNotasFiscaisTest'],
    'impersonar' => ['ImpersonacaoFluxoTest', 'ImpersonacaoReadOnlyTest'],
];
$todosTestes = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path('tests/Feature'))) as $arquivo) {
    if ($arquivo->isFile() && str_ends_with($arquivo->getFilename(), 'Test.php')) {
        $todosTestes[pathinfo($arquivo->getFilename(), PATHINFO_FILENAME)] = $arquivo->getPathname();
    }
}
foreach (Illuminate\Support\Facades\Route::getRoutes() as $route) {
    if (! preg_match('~^app/(admin|marketing|whatsapp)(/|$)~', $route->uri())) {
        continue;
    }
    $path = '/'.$route->uri();
    $destinosAdmin = array_reverse(App\Support\Admin\MenuAdmin::destinos(), true);
    $group = null;
    foreach ($destinosAdmin as $href => $rotulo) {
        $prefixo = parse_url($href, PHP_URL_PATH);
        if ($path === $prefixo || str_starts_with($path, $prefixo.'/')) {
            $group = $rotulo;
            break;
        }
    }
    $method = implode('|', $route->methods());
    $kind = ! in_array('GET', $route->methods()) ? 'acao' : (preg_match('~(anexo|comprovante|exportar|download)~', $path) ? 'download' : (str_ends_with($path, 'integracoes') ? 'redirecionamento' : (preg_match('~(novo|editar)~', $path) ? 'formulario' : 'pagina-ou-dados')));
    $familia = explode('/', trim($path, '/'))[2] ?? '';
    $browser = str_starts_with($path, '/app/whatsapp') ? ['E14', 'E17'] : (str_starts_with($path, '/app/marketing') ? ['E15', 'E17'] : ($familias[$familia] ?? ['E01', 'E02']));
    $nomes = str_starts_with($path, '/app/whatsapp') ? ['EnvioFalhaTest', 'MidiaWhatsappTest', 'FichaContatoTest', 'BuscaContatosTest', 'IdentidadeContatoTest'] : (str_starts_with($path, '/app/marketing') ? ['FilaSplitTest', 'PainelMarketingTest', 'DisparoRotasTest', 'FunilMarketingTest'] : ($testesPorFamilia[$familia] ?? ['AdminRedesignTest']));
    $testes = array_values(array_filter(array_map(fn ($nome) => isset($todosTestes[$nome]) ? str_replace(base_path().'/', '', $todosTestes[$nome]) : null, $nomes)));
    if (! $testes) {
        throw new RuntimeException('Família sem teste localizado: '.$familia);
    }
    $controller = explode('@', $route->getActionName())[0];
    $arquivoController = class_exists($controller) ? (new ReflectionClass($controller))->getFileName() : null;
    preg_match_all('/[\'\"](autenticado\.[a-zA-Z0-9_.-]+)[\'\"]/', $arquivoController ? file_get_contents($arquivoController) : '', $views);
    $inventory[] = ['method' => $method, 'name' => $route->getName(), 'path' => $path, 'action' => $route->getActionName(), 'group' => $group, 'middleware' => $route->gatherMiddleware(), 'kind' => $kind, 'views' => array_values(array_unique($views[1])), 'feature_tests' => $testes, 'browser_scenarios' => $browser];
}
echo json_encode($inventory, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
