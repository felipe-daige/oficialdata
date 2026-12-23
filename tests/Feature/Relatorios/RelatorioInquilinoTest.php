<?php

use App\Models\RelatorioPedido;
use App\Models\User;
use App\Services\Relatorios\ComposicaoInquilino;
use App\Services\Relatorios\PrecoRelatorioInquilino;
use App\Services\Relatorios\RelatorioPedidoService;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

if (! function_exists('relInqCatalogo')) {
    /** Catálogo com as fontes medidas no ar em 2026-10-07 (CCF e sócios fora). */
    function relInqCatalogo(?array $disponiveis = null): App\Services\Advocacia\CatalogoFontesAvulsas
    {
        $disponiveis ??= ['cadastro', 'cadastro_pf', 'cadastro_quod', 'credito_score_pf', 'credito_score_pj', 'renda_presumida',
            'protestos', 'cadin_nacional', 'pgfn_devedores', 'cndt', 'investigativa_cpf', 'participacao_societaria',
            'certidao_tjsp_civel', 'certidao_tjsp_falencias', 'tjsp_esaj_primeiro_grau', 'tjsp_esaj_segundo_grau',
            'certidao_tjms_falencia', 'tjms_esaj_primeiro_grau', 'tjms_esaj_segundo_grau'];
        $soPf = ['cadastro_pf', 'credito_score_pf', 'renda_presumida', 'investigativa_cpf'];
        $soPj = ['cadastro', 'credito_score_pj', 'certidao_tjsp_falencias', 'certidao_tjms_falencia'];
        $cat = Mockery::mock(App\Services\Advocacia\CatalogoFontesAvulsas::class);
        $cat->shouldReceive('chavesDisponiveis')->andReturn($disponiveis);
        $cat->shouldReceive('aceitaTipo')->andReturnUsing(fn ($chave, $tipo) => ! ($tipo === 'PJ' && in_array($chave, $soPf, true)) && ! ($tipo === 'PF' && in_array($chave, $soPj, true)));
        $fonte = Mockery::mock(App\Services\Consultas\Contracts\Fonte::class);
        $cat->shouldReceive('fonteDe')->andReturnUsing(fn ($chave) => in_array($chave, $disponiveis, true) ? $fonte : null);
        app()->instance(App\Services\Advocacia\CatalogoFontesAvulsas::class, $cat);

        return $cat;
    }
}

it('R4 compõe crédito, renda e TJ cível para CPF e corta o que está fora do ar', function () {
    relInqCatalogo();
    $c = app(ComposicaoInquilino::class);

    expect($c->identificacao('PF'))->toBe(['cadastro_quod']);
    $mapa = $c->principal('PF', ['SP', 'MS']);
    expect(array_keys($mapa))->toBe(['SP'])
        ->and($mapa['SP'])->toContain('credito_score_pf', 'renda_presumida', 'protestos', 'cadin_nacional', 'pgfn_devedores', 'certidao_tjsp_civel')
        ->and($mapa['SP'])->not->toContain('cndt', 'credito_score_pj', 'certidao_tjsp_falencias', 'certidao_tjsp_criminal', 'investigativa_cpf')
        ->and($c->indisponiveis())->toContain('cheque_sem_fundo')
        ->and($c->indisponiveis())->not->toContain('restricoes_socios_pj')
        ->and($c->processos('PF', ['SP', 'MS']))->toBe(['SP' => ['tjsp_esaj_primeiro_grau', 'tjsp_esaj_segundo_grau'], 'MS' => ['tjms_esaj_primeiro_grau', 'tjms_esaj_segundo_grau']]);
});

it('R4 sinaliza a falta de protestos nacionais sem substituir pela paulista', function (string $tipo) {
    config(['relatorios.composicao.protestos' => ['protestos_resumo', 'protestos', 'cenprot_sp_protestos']]);
    relInqCatalogo(['cenprot_sp_protestos', 'protestos_resumo', 'cadin_nacional']);
    $composicao = app(ComposicaoInquilino::class);
    $mapa = $composicao->principal($tipo, ['SP']);

    expect($mapa['SP'])->toBe(['cadin_nacional'])
        ->and($composicao->indisponiveis())->toContain('protestos')
        ->not->toContain('cenprot_sp_protestos', 'protestos_resumo');
})->with(['PF', 'PJ']);

it('R4 para CNPJ leva score PJ, CNDT e falência, sem renda', function () {
    relInqCatalogo();
    $c = app(ComposicaoInquilino::class);

    expect($c->identificacao('PJ'))->toBe(['cadastro', 'cadastro_quod']);
    $mapa = $c->principal('PJ', ['MS']);
    expect($mapa['MS'])->toContain('credito_score_pj', 'cndt', 'certidao_tjms_falencia')
        ->and($mapa['MS'])->not->toContain('renda_presumida', 'credito_score_pf')
        ->and($c->indisponiveis())->toContain('cheque_sem_fundo', 'restricoes_socios_pj');
});

it('R4 sem Quod no ar identifica pelo fluxo do R1', function () {
    relInqCatalogo(['cadastro_pf', 'investigativa_cpf', 'participacao_societaria']);

    expect(app(ComposicaoInquilino::class)->identificacao('PF'))->toBe(['investigativa_cpf', 'participacao_societaria']);
});

it('R4 cobra 29 no CPF, 39 no CNPJ e 9,90 por UF extra, com piso no custo', function () {
    relInqCatalogo();
    $user = User::factory()->create();
    $preco = app(PrecoRelatorioInquilino::class);

    expect($preco->precificar($user, 'PF', ['MS'])['total'])->toBe(29.0)
        ->and($preco->precificar($user, 'PJ', ['MS'])['total'])->toBe(39.0)
        ->and($preco->precificar($user, 'PF', ['MS', 'SP'])['bruto'])->toBe(38.9)
        ->and($preco->precificar($user, 'PF', ['MS'])['custo_estimado'])->toBeGreaterThan(1.0);
});

it('R4 aplica o desconto do plano sem descer do custo', function () {
    relInqCatalogo();
    $user = User::factory()->create();
    $ent = Mockery::mock(App\Services\Entitlements\EntitlementService::class)->makePartial();
    $ent->shouldReceive('margemRelatorios')->andReturn(['tipo' => 'desconto', 'valor' => 20]);
    app()->instance(App\Services\Entitlements\EntitlementService::class, $ent);

    $p = app(PrecoRelatorioInquilino::class)->precificar($user, 'PF', ['MS']);
    expect($p['total'])->toBe(23.2)->and($p['desconto_pct'])->toBe(20.0);

    $ent2 = Mockery::mock(App\Services\Entitlements\EntitlementService::class)->makePartial();
    $ent2->shouldReceive('margemRelatorios')->andReturn(['tipo' => 'desconto', 'valor' => 100]);
    app()->instance(App\Services\Entitlements\EntitlementService::class, $ent2);
    $piso = app(PrecoRelatorioInquilino::class)->precificar($user, 'PF', ['MS']);
    expect($piso['total'])->toBe($piso['custo_estimado']);
});

it('R4 sem primeiro depósito recusa antes de cobrar', function () {
    Illuminate\Support\Facades\Bus::fake();
    relInqCatalogo();
    config()->set('advocacia.fontes_exigem_deposito', ['credito_score_pf', 'credito_score_pj']);
    $admin = User::factory()->create(['is_admin' => true]);
    app(App\Services\SaldoService::class)->add($admin, 100, type: 'manual_add', description: 'teste');

    expect(fn () => app(RelatorioPedidoService::class)->abrir($admin, $admin, [
        'tipo' => 'inquilino', 'documento' => '52998224725', 'tipo_pessoa' => 'PF', 'ufs' => ['MS'],
        'finalidade' => 'Análise cadastral e de crédito para locação de imóvel', 'aluguel' => 2500,
    ]))->toThrow(RuntimeException::class, App\Support\Consultas\ExigeDeposito::MOTIVO);
    expect(RelatorioPedido::count())->toBe(0)
        ->and(app(App\Services\SaldoService::class)->getBalance($admin->fresh()))->toBe(100.0);
});

if (! function_exists('relInqFatos')) {
    /** Fatos de um pretendente limpo, renda 4× o aluguel — a base que cada teste suja num ponto. */
    function relInqFatos(array $troca = []): array
    {
        return array_replace_recursive([
            'tipo_pessoa' => 'PF',
            'aluguel' => 2500.0,
            'cadastral_irregular' => null,
            'credito' => ['situacao' => 'negativa', 'score' => 750, 'faixa' => null, 'negativacoes' => 0, 'valor_negativado' => null],
            'ccf' => ['situacao' => 'negativa'],
            'restricoes_socios' => null,
            'renda' => ['situacao' => 'positiva', 'valor' => 10000.0],
            'locacao' => ['reu' => 0, 'sem_polo' => 0],
            'outros_reu' => 0,
            'itens' => [
                ['chave' => 'protestos_resumo', 'rotulo' => 'Protestos', 'grupo' => 'protesto', 'situacao' => 'negativa'],
                ['chave' => 'pgfn_devedores', 'rotulo' => 'PGFN', 'grupo' => 'divida', 'situacao' => 'negativa'],
            ],
        ], $troca);
    }
}

it('parecer aprova pretendente limpo com renda de 4 aluguéis', function () {
    $p = app(App\Services\Relatorios\ParecerLocacao::class)->avaliar(relInqFatos());
    expect($p['cor'])->toBe('verde')->and($p['rotulo'])->toBe('Aprovar')->and($p['renda_multiplo'])->toBe(4.0)->and($p['gatilhos'])->toBe([]);
});

it('parecer vermelho em cada gatilho grave', function (array $troca, string $trecho) {
    $p = app(App\Services\Relatorios\ParecerLocacao::class)->avaliar(relInqFatos($troca));
    expect($p['cor'])->toBe('vermelho')->and($p['rotulo'])->toBe('Alto risco')
        ->and(implode(' | ', array_column($p['gatilhos'], 'texto')))->toContain($trecho);
})->with([
    'despejo como réu' => [['locacao' => ['reu' => 1]], 'despejo'],
    'cheque sem fundo' => [['ccf' => ['situacao' => 'positiva']], 'Cheque'],
    'negativação ≥ aluguel' => [['credito' => ['situacao' => 'positiva', 'negativacoes' => 1, 'valor_negativado' => 2500.0]], 'Negativa'],
    'score de alto risco pela faixa' => [['credito' => ['score' => 600, 'faixa' => 'Baixo']], 'Score'],
    'score de alto risco pelo número' => [['credito' => ['score' => 250]], 'Score'],
    'CPF irregular' => [['cadastral_irregular' => 'titular falecido'], 'titular falecido'],
    'falência' => [['itens' => [['chave' => 'certidao_tjsp_falencias', 'rotulo' => 'Falência TJSP', 'grupo' => 'tj_falencia', 'situacao' => 'positiva']]], 'Falência'],
]);

it('parecer pede garantia em cada gatilho intermediário', function (array $troca, string $trecho) {
    $p = app(App\Services\Relatorios\ParecerLocacao::class)->avaliar(relInqFatos($troca));
    expect($p['cor'])->toBe('amarelo')->and($p['rotulo'])->toBe('Aprovar com garantia')
        ->and($p['sugestao'])->toContain('fiador')
        ->and(implode(' | ', array_column($p['gatilhos'], 'texto')))->toContain($trecho);
})->with([
    'renda abaixo de 3×' => [['renda' => ['valor' => 5000.0]], 'Renda presumida'],
    'renda sem dado' => [['renda' => ['situacao' => 'negativa', 'valor' => null]], 'renda'],
    'score intermediário pela faixa' => [['credito' => ['score' => 371, 'faixa' => 'Regular']], 'Score'],
    'score intermediário pelo número' => [['credito' => ['score' => 450]], 'Score'],
    'protesto' => [['itens' => [['chave' => 'protestos_resumo', 'rotulo' => 'Protestos', 'grupo' => 'protesto', 'situacao' => 'positiva']]], 'Protesto'],
    'dívida ativa' => [['itens' => [['chave' => 'cadin_nacional', 'rotulo' => 'CADIN', 'grupo' => 'divida', 'situacao' => 'positiva']]], 'Dívida'],
    'negativação abaixo do aluguel' => [['credito' => ['situacao' => 'positiva', 'negativacoes' => 1, 'valor_negativado' => 300.0]], 'Negativa'],
    'negativação sem valor' => [['credito' => ['situacao' => 'positiva', 'negativacoes' => 2, 'valor_negativado' => null]], 'valor não informado'],
    'outro cível como réu' => [['outros_reu' => 2], 'cível'],
    'locação sem polo' => [['locacao' => ['sem_polo' => 1]], 'polo'],
    'fonte sem resposta' => [['itens' => [['chave' => 'pgfn_devedores', 'rotulo' => 'PGFN', 'grupo' => 'divida', 'situacao' => 'nao_respondeu']]], 'não respondeu'],
    'score sem resposta' => [['credito' => ['situacao' => 'nao_respondeu', 'score' => null]], 'crédito'],
    'score indeterminado' => [['credito' => ['situacao' => 'indeterminada', 'score' => null]], 'crédito'],
    'score não consultado' => [['credito' => ['situacao' => 'nao_consultada', 'score' => null]], 'crédito'],
]);

it('CCF fora do ar não impede a aprovação; CNPJ não depende de renda', function () {
    $parecer = app(App\Services\Relatorios\ParecerLocacao::class);
    expect($parecer->avaliar(relInqFatos(['ccf' => null]))['cor'])->toBe('verde')
        ->and($parecer->avaliar(array_replace(relInqFatos(['tipo_pessoa' => 'PJ']), ['renda' => null]))['cor'])->toBe('verde');
});

it('detector acha despejo como réu e ignora autor e classe alheia', function () {
    $d = app(App\Services\Relatorios\DetectorLocacao::class);
    $nome = 'Luiz Alberto Chaves Pinto';
    $despejo = ['classe' => 'Despejo por Falta de Pagamento Cumulado Com Cobrança', 'assunto' => 'Inadimplemento',
        'partes' => 'Reqte: Amanda Bicudo Piovezzani Advogada: Luciana Baroni; Reqdo: Luiz Alberto Chaves Pinto Advogado: Luís Medeiros'];

    expect($d->classificar($despejo, $nome))->toBe(['locacao' => true, 'polo' => 'passivo'])
        ->and($d->classificar($despejo, 'Amanda Bicudo Piovezzani'))->toBe(['locacao' => true, 'polo' => 'ativo'])
        ->and($d->classificar(['classe' => 'Procedimento Comum Cível', 'assunto' => 'Indenização por Dano Moral', 'parte_consultada' => 'Réu: '.$nome], $nome))->toBe(['locacao' => false, 'polo' => 'passivo'])
        ->and($d->classificar(['classe' => 'Apelação Cível', 'assunto' => 'Locação de Imóvel', 'parte_consultada_polo' => 'Apelado', 'parte_consultada' => $nome], $nome))->toBe(['locacao' => true, 'polo' => 'passivo'])
        ->and($d->classificar(['classe' => 'Ação de Cobrança de Aluguéis', 'assunto' => ''], $nome))->toBe(['locacao' => true, 'polo' => null]);

    $r = $d->resumir([$despejo, ['classe' => 'Despejo', 'partes' => 'Autor: Luiz Alberto Chaves Pinto; Réu: Fulano']], $nome);
    expect($r['locacao_reu'])->toHaveCount(1)->and($r['locacao_sem_polo'])->toBe([])->and($r['outros_reu'])->toBe(0);
});

if (! function_exists('relInqPedido')) {
    function relInqPedido(array $extra = []): RelatorioPedido
    {
        $user = User::factory()->create(['is_admin' => true]);

        return RelatorioPedido::create(array_merge([
            'user_id' => $user->id, 'tipo' => 'inquilino', 'documento' => '52998224725', 'tipo_pessoa' => 'PF',
            'ufs' => ['MS'], 'finalidade' => 'Análise cadastral e de crédito para locação de imóvel',
            'status' => RelatorioPedido::STATUS_PROCESSANDO, 'etapa' => RelatorioPedido::ETAPA_IDENTIFICACAO,
            'etapa_iniciada_em' => now(), 'preco_cobrado' => 29,
            'composicao' => ['opcoes' => ['aluguel' => 2500.0, 'aceite_autorizacao' => true]],
        ], $extra));
    }

    /** Lote fechado com o resultado dado, registrado na etapa (sem motor). */
    function relInqLote(RelatorioPedido $pedido, string $etapa, array $dados, array $fontes = []): App\Models\ConsultaLote
    {
        $lote = App\Models\ConsultaLote::create(['user_id' => $pedido->user_id, 'status' => 'concluido', 'total_participantes' => 1,
            'creditos_cobrados' => 0, 'origem' => App\Models\ConsultaLote::ORIGEM_RELATORIO, 'fontes_selecionadas' => $fontes]);
        App\Models\ConsultaResultado::create(['consulta_lote_id' => $lote->id, 'alvo_tipo' => 'participante',
            'resultado_dados' => $dados, 'status' => App\Models\ConsultaResultado::STATUS_SUCESSO, 'consultado_em' => now()]);
        $lotes = (array) $pedido->lotes;
        $lotes[$etapa][] = $lote->id;
        $pedido->update(['lotes' => $lotes]);

        return $lote;
    }

    /** LoteRelatorio falso: grava o que seria aberto e devolve lote fechado vazio. */
    function relInqLotesFalsos(): ArrayObject
    {
        $abertos = new ArrayObject;
        $fake = Mockery::mock(App\Services\Relatorios\LoteRelatorio::class);
        $fake->shouldReceive('fechados')->andReturnUsing(fn ($ids) => App\Models\ConsultaLote::whereIn('id', $ids)->where('status', '!=', 'concluido')->doesntExist());
        $fake->shouldReceive('abrir')->andReturnUsing(function ($pedido, $alvo, $fontes, $etapa) use ($abertos) {
            $abertos[] = ['etapa' => $etapa, 'uf' => $alvo['uf'] ?? null, 'fontes' => $fontes, 'alvo' => $alvo];

            return relInqLote($pedido, $etapa, [], $fontes);
        });
        app()->instance(App\Services\Relatorios\LoteRelatorio::class, $fake);
        $alvos = Mockery::mock(App\Services\Relatorios\AlvoRelatorio::class);
        $alvos->shouldReceive('montar')->andReturnUsing(fn ($p, $uf, $extra = []) => array_merge(['uf' => $uf, 'tipo' => 'participante', 'id' => 1], $extra));
        app()->instance(App\Services\Relatorios\AlvoRelatorio::class, $alvos);

        return $abertos;
    }
}

it('R4 identifica CPF pelo Quod e confirma na Receita com a data do Quod', function () {
    Illuminate\Support\Facades\Bus::fake();
    relInqCatalogo();
    $abertos = relInqLotesFalsos();
    $pedido = relInqPedido();
    relInqLote($pedido, 'identificacao', ['cadastro_quod' => ['status' => 'Positiva', 'nome' => 'FULANO DE TAL', 'data_nascimento' => '10/05/1980',
        'registros' => [['tipo' => 'Endereço', 'contato' => 'RUA A, 10 - CENTRO - CAMPO GRANDE/MS - CEP 79000000']]]]);

    app()->call([new App\Jobs\Relatorios\GerarRelatorioJob($pedido->id), 'handle']);

    expect($abertos)->toHaveCount(1)->and($abertos[0]['fontes'])->toBe(['cadastro_pf'])
        ->and($abertos[0]['alvo']['birthdate'])->toBe('1980-05-10')
        ->and($pedido->fresh()->dados_identificacao['nome'])->toBe('FULANO DE TAL')
        ->and($pedido->fresh()->dados_identificacao['uf_privada'])->toBe('MS');
});

it('R4 abre a identificação pelo Quod, sem base privada', function () {
    Illuminate\Support\Facades\Bus::fake();
    relInqCatalogo();
    $abertos = relInqLotesFalsos();
    $pedido = relInqPedido();

    app()->call([new App\Jobs\Relatorios\GerarRelatorioJob($pedido->id), 'handle']);

    expect($abertos[0]['fontes'])->toBe(['cadastro_quod']);
});

it('R4 abre o lote de crédito mesmo quando a UF do imóvel não tem certidão cível', function () {
    Illuminate\Support\Facades\Bus::fake();
    relInqCatalogo();
    $abertos = relInqLotesFalsos();
    $pedido = relInqPedido(['etapa' => 'principal', 'ufs' => ['MS', 'SP'], 'dados_identificacao' => ['nome' => 'FULANO', 'uf' => 'MS']]);

    app()->call([new App\Jobs\Relatorios\GerarRelatorioJob($pedido->id), 'handle']);

    expect(array_column($abertos->getArrayCopy(), 'uf'))->toBe(['MS', 'SP'])
        ->and($abertos[0]['fontes'])->toContain('credito_score_pf', 'renda_presumida', 'protestos')
        ->and($abertos[1]['fontes'])->toBe(['certidao_tjsp_civel'])
        ->and($pedido->fresh()->composicao['indisponiveis'])->toContain('cheque_sem_fundo');
});

it('R4 pede processos mesmo com certidão negativa, sem aprofundar um resumo antigo', function () {
    Illuminate\Support\Facades\Bus::fake();
    relInqCatalogo();
    $abertos = relInqLotesFalsos();
    $pedido = relInqPedido(['etapa' => 'processos', 'ufs' => ['SP'], 'dados_identificacao' => ['nome' => 'FULANO', 'uf' => 'SP'],
        'composicao' => ['opcoes' => ['aluguel' => 2500.0], 'principal' => ['SP' => ['certidao_tjsp_civel', 'protestos_resumo']]]]);
    relInqLote($pedido, 'principal', [
        'certidao_tjsp_civel' => ['status' => 'Negativa', 'nada_consta' => true],
        'protestos_resumo' => ['status' => 'Positiva', 'nada_consta' => false, 'total_registros' => 2],
        '_fontes_meta' => ['certidao_tjsp_civel' => ['status' => 'sucesso'], 'protestos_resumo' => ['status' => 'sucesso']],
    ]);

    app()->call([new App\Jobs\Relatorios\GerarRelatorioJob($pedido->id), 'handle']);

    expect($abertos)->toHaveCount(1)
        ->and($abertos[0]['fontes'])->toBe(['tjsp_esaj_primeiro_grau', 'tjsp_esaj_segundo_grau']);
    expect($pedido->fresh()->composicao['processos_motivo'])->toBe([
        ['uf' => 'SP', 'tipo' => 'sempre'],
    ]);
});

if (! function_exists('relInqPedidoMontado')) {
    /** Pedido R4 com os lotes gravados como o motor gravaria — CPF com score Regular e despejo como réu. */
    function relInqPedidoMontado(): RelatorioPedido
    {
        config()->set('services.gemini.key', '');
        $pedido = relInqPedido(['etapa' => 'montagem', 'ufs' => ['SP'],
            'dados_identificacao' => ['nome' => 'LUIZ ALBERTO CHAVES PINTO', 'uf' => 'SP', 'nascimento_iso' => '1980-05-10', 'nascimento_confirmado' => true, 'situacao' => 'REGULAR'],
            'composicao' => ['opcoes' => ['aluguel' => 2500.0, 'aceite_autorizacao' => true],
                'principal' => ['SP' => ['credito_score_pf', 'renda_presumida', 'protestos_resumo', 'cadin_nacional', 'pgfn_devedores', 'certidao_tjsp_civel']],
                'processos' => ['SP' => ['tjsp_esaj_primeiro_grau']],
                'indisponiveis' => ['cheque_sem_fundo']]]);
        relInqLote($pedido, 'identificacao', [
            'cadastro_quod' => ['status' => 'Positiva', 'nome' => 'LUIZ ALBERTO CHAVES PINTO', 'data_nascimento' => '10/05/1980', 'situacao_origem' => 'Regular',
                'registros' => [['tipo' => 'Endereço', 'contato' => 'RUA SECRETA, 77 - CENTRO - SAO PAULO/SP - CEP 01000000'], ['tipo' => 'Telefone', 'contato' => '(67) 99999-1234']]],
            'cadastro_pf' => ['nome' => 'LUIZ ALBERTO CHAVES PINTO', 'situacao_cadastral' => 'REGULAR', 'data_nascimento' => '10/05/1980'],
        ]);
        relInqLote($pedido, 'principal', [
            'credito_score_pf' => ['status' => 'Positiva', 'nada_consta' => false, 'total_registros' => 1, 'valor_total' => 'R$ 800,00', 'score' => 371, 'score_faixa' => 'Regular',
                'registros' => [['informante' => 'BANCO X', 'data_debito' => '07/09/2026', 'valor' => 'R$ 800,00']]],
            'renda_presumida' => ['status' => 'Positiva', 'nada_consta' => false, 'classe_economica' => 'B', 'renda_presumida' => 'R$ 6.000,00', 'profissao' => 'ANALISTA SECRETO'],
            'protestos_resumo' => ['status' => 'Negativa', 'nada_consta' => true],
            'cadin_nacional' => ['status' => 'Negativa', 'nada_consta' => true],
            'pgfn_devedores' => ['status' => 'Negativa', 'nada_consta' => true],
            'certidao_tjsp_civel' => ['status' => 'Negativa', 'nada_consta' => true],
            '_fontes_meta' => array_fill_keys(['credito_score_pf', 'renda_presumida', 'protestos_resumo', 'cadin_nacional', 'pgfn_devedores', 'certidao_tjsp_civel'], ['status' => 'sucesso']),
        ]);
        relInqLote($pedido, 'processos', [
            'tjsp_esaj_primeiro_grau' => ['status' => 'Positiva', 'total_registros' => 2, 'processos' => [
                ['processo' => '1041510-27.2020.8.26.0114', 'classe' => 'Despejo por Falta de Pagamento Cumulado Com Cobrança', 'assunto' => 'Inadimplemento',
                    'partes' => 'Reqte: Amanda Piovezzani; Reqdo: Luiz Alberto Chaves Pinto', 'distribuicao' => '11/11/2020', 'valor_acao' => 'R$ 52.134,72'],
                ['processo' => '0000001-00.2021.8.26.0001', 'classe' => 'Procedimento Comum Cível', 'assunto' => 'Indenização', 'partes' => 'Autor: Luiz Alberto Chaves Pinto; Réu: Empresa Y'],
            ]],
            '_fontes_meta' => ['tjsp_esaj_primeiro_grau' => ['status' => 'sucesso']],
        ]);

        return $pedido->fresh();
    }
}

it('R4 monta o PDF com parecer, renda por aluguel, locação e sem contato do pretendente', function () {
    relInqCatalogo();
    $pedido = relInqPedidoMontado();
    $dados = app(App\Services\Relatorios\MontarRelatorioInquilino::class)->dados($pedido);

    expect($dados['parecer']['cor'])->toBe('vermelho')
        ->and($dados['parecer']['renda_multiplo'])->toBe(2.4)
        ->and($dados['locacao']['reu'])->toHaveCount(1);

    $html = view('reports.relatorio.inquilino', $dados)->render();
    expect($html)->toContain('Alto risco')->toContain('Renda / aluguel')->toContain('Histórico de locação na Justiça')
        ->not->toContain('Fontes e metodologia')->toContain('Crédito')->toContain('Cheques sem fundo')->toContain('1041510-27.2020.8.26.0114')
        ->toContain('R$ 2.500,00')->toContain('estimativa da origem')
        ->toContain('RELATÓRIO DO INQUILINO')->toContain('>01<')
        ->toContain('Autenticidade')
        ->not->toContain('99999-1234')->not->toContain('RUA SECRETA')->not->toContain('ANALISTA SECRETO');

    app(App\Services\Relatorios\MontarRelatorioInquilino::class)->gerar($pedido);
    $pronto = $pedido->fresh();
    expect($pronto->status)->toBe('pronto')->and($pronto->semaforo)->toBe('vermelho')
        ->and(strlen(Illuminate\Support\Facades\Storage::disk('local')->get($pronto->arquivo_path)))->toBeGreaterThan(1024)
        ->and(app(RelatorioPedidoService::class)->paraTela($pronto)['semaforo_rotulo'])->toBe('Alto risco');
});

it('leitura por regra do R4 fala de locação e garantia, sem IA', function () {
    $texto = app(App\Services\Relatorios\LeituraRelatorio::class)->porRegra(['tipo' => 'inquilino', 'alvo' => ['nome' => 'Fulano'],
        'parecer' => ['cor' => 'amarelo', 'rotulo' => 'Aprovar com garantia', 'gatilhos' => [['texto' => 'Protesto em cartório: Protestos']]]]);
    expect($texto)->toContain('Aprovar com garantia')->toContain('fiador')->toContain('protesto em cartório');
});

if (! function_exists('relInqPayload')) {
    function relInqPayload(array $troca = []): array
    {
        return array_merge(['tipo' => 'inquilino', 'documento' => '529.982.247-25', 'ufs' => ['MS'], 'aluguel' => 2500,
            'aceite' => true, 'finalidade' => 'Análise cadastral e de crédito para locação de imóvel'], $troca);
    }
}

it('R4 fica Em breve e 403 para não-admin mesmo com o R1 aberto a todos', function () {
    config()->set('relatorios.liberado_para', 'todos');
    $user = User::factory()->create(['is_admin' => false]);

    $html = $this->actingAs($user)->get('/app/relatorios')->assertOk()->getContent();
    expect($html)->toContain('rel-inquilino-titulo')->not->toContain('id="rel-novo-inquilino"');
    $this->actingAs($user)->postJson('/app/relatorios', relInqPayload())->assertForbidden();
    $this->actingAs($user)->postJson('/app/relatorios/orcamento', relInqPayload())->assertForbidden();
});

it('R4 exige aluguel, aceite e UF', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $this->actingAs($admin)->postJson('/app/relatorios', relInqPayload(['aluguel' => null]))->assertUnprocessable()->assertJsonValidationErrors('aluguel');
    $this->actingAs($admin)->postJson('/app/relatorios', relInqPayload(['aceite' => false]))->assertUnprocessable()->assertJsonValidationErrors('aceite');
    $this->actingAs($admin)->postJson('/app/relatorios', relInqPayload(['ufs' => []]))->assertUnprocessable()->assertJsonValidationErrors('ufs');
});

it('R4 admin pede, paga uma vez e o segundo clique devolve o mesmo pedido', function () {
    Illuminate\Support\Facades\Bus::fake();
    config()->set('advocacia.fontes_exigem_deposito', []);
    $admin = User::factory()->create(['is_admin' => true]);
    app(App\Services\SaldoService::class)->add($admin, 100, type: 'manual_add', description: 'teste');
    $this->actingAs($admin)->get('/app/relatorios')->assertOk()->assertSee('id="rel-novo-inquilino"', false);
    relInqCatalogo();
    $orc = $this->actingAs($admin)->postJson('/app/relatorios/orcamento', relInqPayload())->assertOk()->json();
    expect($orc['preco']['total'])->toBe(29);

    $r1 = $this->actingAs($admin)->postJson('/app/relatorios', relInqPayload())->assertOk()->json('pedido');
    $r2 = $this->actingAs($admin)->postJson('/app/relatorios', relInqPayload())->assertOk()->json('pedido');
    $pedido = RelatorioPedido::findOrFail($r1['id']);

    expect($r2['id'])->toBe($r1['id'])->and($r1['tipo_rotulo'])->toBe('Inquilino')
        ->and($pedido->tipo)->toBe('inquilino')->and($pedido->composicao['opcoes']['aluguel'])->toBe(2500)
        ->and(app(App\Services\SaldoService::class)->getBalance($admin->fresh()))->toBe(71.0);
});

it('reserva o custo de todas as páginas pagas e bloqueia fonte com custo desconhecido', function () {
    $fonte = Mockery::mock(App\Services\Consultas\Contracts\Fonte::class, App\Services\Consultas\Contracts\FontePaginada::class);
    $fonte->shouldReceive('paginaMaximaConsultavel')->andReturn(4);
    $registry = Mockery::mock(App\Services\Consultas\FonteRegistry::class);
    $registry->shouldReceive('get')->andReturnUsing(fn ($chave) => $chave === 'pagina_teste' ? $fonte : null);
    app()->instance(App\Services\Consultas\FonteRegistry::class, $registry);
    config(['advocacia.custo_proprio.pagina_teste' => 0.50, 'relatorios.paginas_max_por_tribunal' => 20]);

    expect(App\Services\Relatorios\CustoRelatorio::somar(['pagina_teste', 'pagina_teste'], paginar: true))->toBe(4.0);
    expect(fn () => App\Services\Relatorios\CustoRelatorio::somar(['fonte_sem_custo_teste']))
        ->toThrow(RuntimeException::class, 'custo da fonte não definido');
});

it('R4 usa desconto da escada com piso de custo e impostos', function () {
    $user = User::factory()->create();
    $ent = Mockery::mock(App\Services\Entitlements\EntitlementService::class)->makePartial();
    $ent->shouldReceive('planoContratado')->andReturn(new App\Models\SubscriptionPlan([
        'codigo' => 'corporativo', 'capabilities' => ['escada_ordinarias' => true, 'desconto_relatorios_pct' => 80],
    ]));
    $ent->shouldReceive('margemRelatorios')->andReturnNull();
    app()->instance(App\Services\Entitlements\EntitlementService::class, $ent);
    config(['advocacia.custo_impostos_taxas_pct' => 15, 'advocacia.custo_proprio.cnd_federal' => 10]);
    $orcamento = app(App\Services\Relatorios\PrecoRelatorioInquilino::class)->precificar($user, 'PF', ['MS']);
    expect($orcamento['desconto_pct'])->toBe(80.0)->and($orcamento['regra'])->toBe('desconto_com_piso')
        ->and($orcamento['total'])->toBeGreaterThanOrEqual(App\Support\Planos\EscadaPlanos::comImpostos($orcamento['custo_estimado']));
});
