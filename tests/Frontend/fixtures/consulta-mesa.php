<?php

require '/var/www/html/vendor/autoload.php';
$app = require '/var/www/html/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (config('database.connections.pgsql.database') !== 'oficialdata_test') {
    throw new RuntimeException('Exige banco isolado');
}
Illuminate\Support\Facades\Http::preventStrayRequests();
Illuminate\Support\Facades\DB::beginTransaction();
try {
    $user = App\Models\User::factory()->create(['name' => 'Revisão visual', 'is_admin' => true]);
    $user->setAttribute('cpf', '52998224725');
    $app['auth']->setUser($user);
    $account = App\Models\Account::firstOrCreate(['owner_user_id' => $user->id], ['nome' => 'Conta de revisão']);
    $member = new App\Models\AccountMember(['user_id' => $user->id, 'papel' => 'owner']);
    $ctx = new App\Support\AccountContext($user, $user, $account, $member);
    $app->instance(App\Support\AccountContext::class, $ctx);
    Illuminate\Support\Facades\View::share('accountContext', $ctx);
    Illuminate\Support\Facades\View::share('errors', new Illuminate\Support\ViewErrorBag);
    $keys = ['cadastro', 'cnd_federal', 'crf_fgts', 'cnd_estadual', 'cnd_municipal', 'cndt'];
    $names = ['Dados cadastrais', 'CND Federal', 'Regularidade do FGTS', 'Débitos Estaduais', 'Débitos Municipais', 'Certidão Trabalhista'];
    $lote = App\Models\ConsultaLote::create(['user_id' => $user->id, 'status' => 'processando', 'fontes_selecionadas' => $keys, 'tab_id' => 'visual-rede', 'total_participantes' => 2, 'creditos_cobrados' => 0]);
    $app->instance('request', Illuminate\Http\Request::create('https://rede.oficialdata.test/app/consulta/lote/'.$lote->id));
    $registry = app(App\Services\Consultas\FonteRegistry::class);
    $sources = [];
    foreach ($keys as $i => $key) {
        $sources[] = ['chave' => $key, 'executada' => $key, 'nome' => $names[$i], 'atributos' => $registry->get($key)?->fornece() ?? [$key]];
    }
    $cliente = App\Models\Cliente::create(['user_id' => $user->id, 'nome' => 'Carteira de revisão', 'razao_social' => 'Carteira de revisão', 'documento' => '00000000000191', 'tipo_pessoa' => 'PJ']);
    $p1 = App\Models\Participante::create(['user_id' => $user->id, 'cliente_id' => $cliente->id, 'documento' => '00000000000191', 'razao_social' => 'Empresa Exemplo Ltda.', 'uf' => 'SP']);
    $p2 = App\Models\Participante::create(['user_id' => $user->id, 'cliente_id' => $cliente->id, 'documento' => '12345678901', 'razao_social' => 'Segundo alvo de teste', 'uf' => 'SP']);
    $lote->participantes()->attach([$p1->id, $p2->id]);
    $dados = ['_alvo_contexto' => ['nome' => 'Empresa Exemplo Ltda.', 'documento' => '00000000000191'], '_rede_execucao' => ['tab_id' => $lote->tab_id, 'iniciado_em' => now()->subSeconds(222)->toIso8601String(), 'fontes' => $sources, 'ativa' => 'cnd_estadual', 'ativa_em' => now()->subMinute()->toIso8601String()], '_fontes_meta' => [], 'situacao_cadastral' => 'ATIVA', 'razao_social' => 'Empresa Exemplo Ltda.', 'cnd_federal' => ['status' => 'irregular', 'status_consulta' => 'POSITIVA'], 'crf_fgts' => ['status' => 'regular']];
    foreach (array_slice($keys, 0, 3) as $key) {
        $dados['_fontes_meta'][$key] = ['status' => 'sucesso', 'em' => now()->subMinutes(2)->toIso8601String()];
    }
    $row = App\Models\ConsultaResultado::create(['consulta_lote_id' => $lote->id, 'alvo_tipo' => 'participante', 'participante_id' => $p1->id, 'alvo_documento' => '00000000000191', 'status' => 'pendente', 'resultado_dados' => $dados]);
    $dados2 = $dados;
    $dados2['_alvo_contexto'] = ['nome' => 'Segundo alvo de teste', 'documento' => '12345678901'];
    $dados2['_rede_execucao']['ativa'] = 'cndt';
    App\Models\ConsultaResultado::create(['consulta_lote_id' => $lote->id, 'alvo_tipo' => 'participante', 'participante_id' => $p2->id, 'alvo_documento' => '12345678901', 'status' => 'pendente', 'resultado_dados' => $dados2]);
    $presenter = app(App\Services\Consultas\RedeOficialPresenter::class);
    $fixtures = ['rede' => $presenter->snapshot($lote), 'id' => $lote->id, 'row' => $row->id];
    $controller = app(App\Http\Controllers\Dashboard\ConsultaController::class);
    $view = $controller->showLote($app['request'], $lote->id);
    $fixtures['html'] = $view->render();
    $ajax = Illuminate\Http\Request::create('https://rede.oficialdata.test/app/consulta/lote/'.$lote->id);
    $ajax->headers->set('X-Requested-With', 'XMLHttpRequest');
    $fixtures['fragment'] = $controller->showLote($ajax, $lote->id)->getContent();
    $fixtures['resposta'] = $controller->respostaRede(Illuminate\Http\Request::create('/?fonte=cnd_federal'), $lote->id, $row->id)->getData(true)['html'];
    $dados['_fontes_meta']['cnd_estadual'] = ['status' => 'retry', 'em' => now()->toIso8601String()];
    $dados['_fontes_erro']['cnd_estadual'] = ['status' => 'retry'];
    $dados['cnd_estadual'] = ['status_consulta' => 'INDISPONIVEL'];
    foreach (['cnd_municipal', 'cndt'] as $key) {
        $dados['_fontes_meta'][$key] = ['status' => 'sucesso', 'em' => now()->toIso8601String()];
        $dados[$key] = ['status' => 'regular'];
    }
    $dados['_fontes_meta']['cndt']['status'] = 'indeterminado';
    $dados['cndt'] = ['status_consulta' => 'INDETERMINADO'];
    $row->update(['resultado_dados' => $dados, 'status' => 'sucesso']);
    $lote->update(['status' => 'finalizado', 'processado_em' => now()]);
    $fixtures['partial'] = $presenter->snapshot($lote);
    // A página de conclusão usa a mesma view real; o lote é revertido pela transação.
    $fixtures['finalHtml'] = $controller->showLote($app['request'], $lote->id)->render();
    $fixtures['finalFragment'] = $controller->showLote($ajax, $lote->id)->getContent();
    // Preview rico: view real com respostas sintéticas, sem chamadas a provedores.
    $base = $controller->showLote($app['request'], $lote->id)->getData();
    $block = fn ($key, $title, $label, $items = []) => ['chave' => $key, 'titulo' => $title, 'status_consulta' => 'SUCESSO', 'badge' => ['label' => $label, 'hex' => '#047857'], 'itens' => $items, 'listas' => []];
    $it = fn ($label, $value) => ['label' => $label, 'valor' => $value];
    $blocks = [
        $block('cadastro', 'Receita Federal', 'Cadastro ativo', [$it('Situação cadastral', 'ATIVA'), $it('Natureza jurídica', 'Sociedade empresária limitada'), $it('Início de atividade', '12/03/2010'), $it('Capital social', 'R$ 250.000,00'), $it('Município', 'São Paulo'), $it('UF', 'SP')]),
        $block('cnd_federal', 'CND Federal', 'Certidão negativa', [$it('Emissão', '14/10/2026'), $it('Validade', '12/04/2027')]),
        $block('crf_fgts', 'FGTS', 'Regular', [$it('Situação', 'Regular'), $it('Validade', '13/11/2026')]),
        $block('cndt', 'CNDT', 'Certidão negativa', [$it('Certidão nº', '123456/2026'), $it('Validade', '12/04/2027')]),
        $block('cnd_estadual', 'CND Estadual', 'Documento disponível', [$it('Emissão', '14/10/2026'), $it('Validade', 'Consultar documento'), $it('Consultado em', '14/10/2026 às 10:42'), $it('Documento', 'Certidão estadual')]),
        ['chave' => 'cnd_municipal', 'titulo' => 'CND Municipal', 'status_consulta' => 'INDISPONIVEL', 'badge' => ['label' => 'Sem resposta', 'hex' => '#64748b'], 'itens' => [], 'listas' => [], 'mensagem' => 'A origem não respondeu à solicitação. Confira a opção de reconsulta antes de executar.'],
    ];
    $blocks[4]['comprovante_url'] = '/app/consulta/resultado/99001/comprovante/cnd_estadual';
    $blocks[4]['comprovante_rotulo'] = 'Abrir comprovante';
    $blocks[4]['comprovante_entrega'] = true;
    $blocks[4]['mensagem'] = 'Leia a certidão para conferir o resultado.';
    $blocks[4]['parametros'] = [$it('CNPJ', '12.345.678/0001-90'), $it('UF', 'SP')];
    $rowPreview = ['is_cpf' => false, 'documento_formatado' => '12.345.678/0001-90', 'razao_social' => 'Aurora Comércio Ltda.', 'uf' => 'SP', 'consultado_em_label' => '14/10/2026 10:42', 'status_label' => 'Sucesso', 'status_hex' => '#047857', 'parecer' => [], 'detalhe_blocos' => $blocks];
    $render = function ($rows, $extra = []) use ($base) {
        $data = array_replace($base, ['resultados' => new Illuminate\Pagination\LengthAwarePaginator(collect($rows), count($rows), 20, 1), 'retryPendentes' => [], 'resultadoResumoTela' => null, 'fontesNaoAplicadas' => [], 'resumo' => [], 'redeOficial' => []], $extra);

        return view('autenticado.layouts.app', array_merge(['initialView' => 'autenticado.consulta.lote'], $data))->render();
    };
    $fixtures['editorial'] = $render([$rowPreview]);
    $previaPath = tempnam(sys_get_temp_dir(), 'previa-teste-');
    try {
        file_put_contents($previaPath, \Barryvdh\DomPDF\Facade\Pdf::loadHTML('<html><body style="font-family:DejaVu Sans;color:#18334d;padding:28px"><p style="font-size:10px">DOCUMENTO DEMONSTRATIVO · DADOS SINTÉTICOS</p><hr><h2>Certidão de exemplo</h2><p>Primeira página do documento arquivado</p><h3>Aurora Comércio Ltda.</h3><p>CNPJ 12.345.678/0001-90</p><p>Situação: Negativa</p><p>Emissão: 14/10/2026</p><p>Validade: 12/04/2027</p><hr><p>Documento fictício usado apenas para validar a prévia.</p><div style="page-break-before:always">Segunda página — não carregada na miniatura.</div></body></html>')->output());
        $fixtures['miniatura'] = base64_encode(app(App\Services\Consultas\ComprovantePrevia::class)->imagem($previaPath));
    } finally {
        unlink($previaPath);
    }
    $previaBlocks = $blocks;
    $previaBlocks[1]['comprovante_url'] = '/app/consulta/resultado/99002/comprovante/cnd_federal';
    $previaBlocks[3]['comprovante_url'] = '/app/consulta/resultado/99003/comprovante/cndt';
    $fixtures['previas'] = $render([array_replace($rowPreview, ['detalhe_blocos' => $previaBlocks])]);
    $fixtures['acoes_processos'] = $render([$rowPreview], ['temProcessual' => true]);
    $fixtures['acoes_sem_equipe'] = $render([$rowPreview], ['accountContext' => null]);
    $fixtures['acoes_legado'] = $render([$rowPreview], ['reconsultaTudo' => [
        'modo' => 'plano', 'total_alvos' => 2, 'participante_ids' => [$p1->id, $p2->id], 'cliente_ids' => [],
        'planos' => [['id' => 1, 'nome' => 'Validação', 'valor_unitario_reais' => 3, 'rotulo_preco' => 'R$ 3,00 por CNPJ']],
    ]]);
    $statusBlocks = $blocks;
    $statusBlocks[1]['badge'] = ['label' => 'Indeterminada', 'hex' => '#b45309'];
    $statusBlocks[3]['badge'] = ['label' => 'Irregular', 'hex' => '#dc2626'];
    $statusBlocks[4]['badge'] = ['label' => 'Negativa', 'hex' => '#047857'];
    $statusBlocks[5]['status_consulta'] = 'NAO_ENCONTRADO';
    $statusBlocks[5]['badge'] = ['label' => 'Não encontrado', 'hex' => '#6b7280'];
    $statusBlocks[5]['chave'] = 'sintegra';
    $statusBlocks[5]['titulo'] = 'SINTEGRA';
    $statusBlocks[5]['mensagem'] = 'Nenhuma inscrição encontrada para o documento consultado.';
    $statusBlocks[] = $blocks[5];
    $statusBlocks[] = $block('certidao_tcu', 'Certidão TCU', 'Positiva com efeitos de negativa');
    $statusBlocks[] = array_replace($block('certidao_tst', 'Certidão TST', 'Regular'), ['status_consulta' => 'ERRO', 'mensagem' => 'Falha de integração: não foi possível obter o resultado.']);
    $fixtures['estados'] = $render([array_replace($rowPreview, ['detalhe_blocos' => $statusBlocks])]);
    // Reproduz a densidade dos prints móveis do lote 930 com identidade sintética.
    $mobileBlocks = $blocks;
    $mobileBlocks[4] = array_replace($blocks[4], [
        'titulo' => 'CND Estadual (SEFAZ-MS)', 'badge' => ['label' => 'Regular', 'hex' => '#047857'],
        'itens' => [$it('Situação informada', 'Negativa'), $it('UF', 'MS'), $it('Certidão nº', '225050/2026'), $it('Emissão', '13/10/2026'), $it('Validade', '12/12/2026')],
        'ressalvas_leitura' => [['texto' => 'A consulta foi feita em MS, UF escolhida para esta consulta. A sede registrada na Receita Federal fica em SC (ITAJAÍ), e a situação lá não está neste resultado.']],
        'mensagem' => 'CERTIDÃO NEGATIVA DE DÉBITOS NÚM: 225050/2026',
    ]);
    $fixtures['mobile_realista'] = $render([array_replace($rowPreview, [
        'detalhe_blocos' => $mobileBlocks,
        'parecer' => [['badge_label' => 'Certidão federal não emitida', 'descricao' => 'Revise o retorno da Receita Federal.', 'chave' => 'cnd_federal']],
        'mensagem_exibivel' => 'As informações disponíveis na Receita Federal e na Procuradoria-Geral da Fazenda Nacional sobre o contribuinte são insuficientes para emitir a certidão pela Internet.',
    ])], ['fontesNaoAplicadas' => [['nome' => 'CND Municipal', 'alvos' => 1, 'detalhe' => 'A CND Municipal ainda não cobre Dourados/MS. A consulta não roda e não é cobrada.']]]);

    $process = $block('tjsp_esaj_primeiro_grau', 'Processos · TJSP · 1º grau', '12 processos encontrados', [$it('Total de processos', '12'), $it('Páginas recebidas', '1')]);
    $process['listas'] = [['titulo' => 'Processos encontrados', 'linhas' => array_map(fn ($n) => '100'.str_pad($n, 4, '0', STR_PAD_LEFT).'-00.2026.8.26.0001 · Cobrança · Parte demonstrativa · Em andamento', range(1, 12))]];
    $fixtures['processos'] = $render([array_replace($rowPreview, ['is_cpf' => true, 'documento_formatado' => '529.982.247-25', 'razao_social' => 'Pessoa demonstrativa com nome extenso para revisão da legibilidade', 'detalhe_blocos' => [$process]])]);
    $fixtures['sinalizacoes'] = $render([array_replace($rowPreview, ['parecer' => [['badge_label' => 'Certidão federal positiva', 'descricao' => 'Revise a certidão federal antes de concluir a análise.', 'chave' => 'cnd_federal']]])]);
    $fixtures['cadastro'] = $render([array_replace($rowPreview, ['detalhe_blocos' => [$blocks[0]]])]);
    $fixtures['multiplos'] = $render([
        array_replace($rowPreview, ['detalhe_blocos' => array_merge($blocks, [$process])]),
        array_replace($rowPreview, ['is_cpf' => true, 'razao_social' => 'Segundo alvo demonstrativo', 'documento_formatado' => '529.982.247-25', 'detalhe_blocos' => [$process]]),
    ]);
    foreach (['comprovante_pendente' => 'Documento do tribunal a caminho…', 'comprovante_excluido' => 'Documento excluído da central de arquivos.', 'comprovante_indisponivel' => 'O portal não disponibilizou o documento.'] as $state => $label) {
        $stateBlock = $blocks[4];
        $stateBlock[$state] = $label;
        $fixtures[$state] = $render([array_replace($rowPreview, ['detalhe_blocos' => [$stateBlock]])]);
    }
    $historyKeys = ['cadastro', 'cnd_federal', 'cndt', 'sintegra', 'crf_fgts', 'cnd_estadual'];
    $row->update(['resultado_dados' => [
        'razao_social' => 'Aurora Comércio Ltda.', 'situacao_cadastral' => 'ATIVA',
        '_fontes_meta' => array_fill_keys($historyKeys, ['status' => 'sucesso']),
        'cnd_federal' => ['status' => 'INDETERMINADO'], 'cndt' => ['status' => 'Positiva'],
        'sintegra' => ['situacao' => 'Não encontrado'], 'crf_fgts' => ['status' => 'Regular'],
        'cnd_estadual' => ['status' => 'Negativa'],
    ]]);
    $lote->resultados()->where('id', '!=', $row->id)->delete();
    $lote->update(['total_participantes' => 1]);
    $fixtures['historico_estados'] = $controller->historico(Illuminate\Http\Request::create('/app/consulta/historico'))->render();
    $fixtures['relatorios_clientes'] = app(App\Http\Controllers\Dashboard\DashboardController::class)
        ->clientes(Illuminate\Http\Request::create('/app/clientes'))->render();
    $fixtures['relatorios_cliente'] = app(App\Http\Controllers\Dashboard\DashboardController::class)
        ->clienteDetalhes(Illuminate\Http\Request::create('/app/cliente/'.$cliente->id), $cliente->id)->render();
    echo json_encode($fixtures, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} finally {
    Illuminate\Support\Facades\DB::rollBack();
}
