<?php

use App\Models\Certidao;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\MonitoramentoAssinatura;
use App\Models\MonitoramentoConsulta;
use App\Models\MonitoramentoPlano;
use App\Models\Participante;
use App\Models\ParticipanteGrupo;
use App\Models\RelatorioPedido;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('local');
    $this->seed(Database\Seeders\SubscriptionPlanSeeder::class);
    $this->admin = User::factory()->create(['is_admin' => true]);
    $this->actingAs($this->admin);
});

it('mantém os painéis no piloto administrativo', function ($rota) {
    $this->actingAs(User::factory()->create())->get($rota.'?estudio=1')->assertForbidden();
})->with(['/app/arquivos', '/app/monitoramento', '/app/planos', '/app/perfil/equipe', '/app/tarefas']);

it('lista e filtra documentos somente da conta', function () {
    $outro = User::factory()->create();
    Storage::disk('local')->put("arquivos/{$this->admin->id}/2026/07/01ABC/contrato.pdf", '%PDF-user');
    Storage::disk('local')->put("arquivos/{$outro->id}/2026/07/01XYZ/segredo.pdf", '%PDF-outro');
    $resposta = $this->get('/app/arquivos?estudio=1')->assertOk()
        ->assertSeeInOrder(['estudio-titulos.js', 'estudio-paineis.js'])
        ->assertSee('contrato.pdf')->assertDontSee('segredo.pdf')
        ->assertSeeInOrder(['<template data-documentos id="doc-', '<details class="file-card"', 'data-previa="PDF"', '<template>', '<iframe'], false)
        ->assertDontSee('Carregando PDF')
        ->assertSee('Baixar contrato.pdf')->assertDontSee('Limpar Filtros');
    expect($resposta->getContent())->toMatch('/<details class="file-card"\s+open\s*>/');

    $this->get('/app/arquivos?estudio=1&q=ausente')->assertOk()
        ->assertSee('Nenhum Documento Encontrado')->assertSee('Limpar Filtros')
        ->assertSee('href="?estudio=1"', false);
    $this->get('/app/arquivos?estudio=1&origem=relatorio')->assertOk()->assertDontSee('contrato.pdf');
});

it('abre Documentos sem detectar o conteúdo de cada arquivo', function () {
    $real = Storage::disk('local');
    foreach (range(1, 25) as $i) {
        $real->put("comprovantes/{$this->admin->id}/2026/12/Contrato__{$i}.pdf", '%PDF');
    }
    $real->put("arquivos/{$this->admin->id}/mensagens-privadas/2026/12/reservado.txt", 'secreto');
    $disco = Mockery::mock($real);
    $disco->shouldNotReceive('allFiles');
    $disco->shouldNotReceive('mimeType');
    $disco->shouldNotReceive('size');
    $disco->shouldNotReceive('lastModified');
    Storage::shouldReceive('disk')->with('local')->andReturn($disco);

    $this->get('/app/arquivos?estudio=1')
        ->assertOk()
        ->assertDontSee('reservado.txt')
        ->assertViewHas('arquivos', fn ($lista) => $lista->total() === 25 && $lista->count() === 20)
        ->assertViewHas('resumoArquivos', fn ($resumo) => $resumo['usado_bytes'] === 107 && $resumo['total_uploads'] === 0);
});

it('mostra a carteira e permite controlar a assinatura do titular', function () {
    $user = User::factory()->trialAtivo()->create(['is_admin' => true]);
    $this->actingAs($user);
    $participante = Participante::create(['cliente_id' => donoTeste($user->id), 'user_id' => $user->id, 'documento' => '11222333000181', 'razao_social' => 'Horizonte Logística Ltda', 'uf' => 'SP']);
    $assinatura = MonitoramentoAssinatura::create(['user_id' => $user->id, 'participante_id' => $participante->id, 'plano_id' => MonitoramentoPlano::porCodigo('licitacao')->id, 'status' => 'ativo', 'frequencia_dias' => 30]);
    $response = $this->get('/app/monitoramento?estudio=1');
    $response->assertOk()->assertSee('Limpar Filtros')->assertSee('data-icon="pause"', false)
        ->assertSee('Horizonte Logística Ltda')->assertSee('Cadastro da Receita Federal')->assertSee('O Que Verificamos')
        ->assertSee('Mudar o Que Acompanhar')->assertSee('Pausar')->assertSee('estudio-paineis.js')
        ->assertDontSee('Salvar Frequência')->assertDontSee('name="frequencia"', false)
        // Mudar abre a gaveta de acompanhar na própria página, não a carteira antiga.
        ->assertSee('data-mudar-acompanhamento="11.222.333/0001-81"', false)
        ->assertDontSee(route('app.monitoramento.painel').'#freq-rotulo-'.$assinatura->id);
    $this->postJson(route('app.monitoramento.assinatura.pausar', $assinatura->id))->assertOk();
    $this->get('/app/monitoramento?estudio=1')->assertOk()->assertSee('Retomar')->assertSee('Sem Custo');
});

it('distingue pessoa, empresa e grupo na lista e nos detalhes de Monitoramento', function () {
    $user = User::factory()->trialAtivo()->create(['is_admin' => true]);
    $this->actingAs($user);
    $plano = [
        'user_id' => $user->id, 'plano_id' => MonitoramentoPlano::porCodigo('licitacao')->id,
        'status' => 'ativo', 'frequencia_dias' => 30,
    ];
    $grupo = ParticipanteGrupo::create(['user_id' => $user->id, 'nome' => 'Grupo de clientes']);
    foreach (['52998224725' => 'Marina da Costa', '00000000E08G12' => 'Horizonte Logística'] as $doc => $nome) {
        $pessoa = Participante::create([
            'cliente_id' => donoTeste($user->id), 'user_id' => $user->id,
            'documento' => (string) $doc, 'razao_social' => $nome, 'uf' => 'SP',
        ]);
        MonitoramentoAssinatura::create($plano + ['participante_id' => $pessoa->id]);
        if (\App\Support\Documento::ehCnpj($pessoa->documento)) {
            $grupo->participantes()->attach($pessoa->id);
        }
    }
    MonitoramentoAssinatura::create($plano + ['grupo_id' => $grupo->id]);

    $html = $this->get('/app/monitoramento?estudio=1')->assertOk()->assertSee('<small>1 participante</small>', false)->getContent();
    foreach (['pessoa' => 'Marina da Costa', 'empresa' => 'Horizonte Logística', 'users' => 'Grupo de clientes'] as $icon => $nome) {
        expect(substr_count($html, 'class="ico" data-icon="'.$icon.'"'))->toBe(1)
            ->and($html)->toContain('data-selo="'.$icon.'"');
        expect($html)->toMatch('/data-icon="'.$icon.'"><\/span>\s*<span><b data-titulo-estudio>'.$nome.'<\/b>/');
    }
});

it('reúne comprovantes da mesma consulta e encontra cada fonte no Estúdio', function () {
    $lote = \App\Models\ConsultaLote::create([
        'user_id' => $this->admin->id,
        'plano_id' => MonitoramentoPlano::firstOrFail()->id,
        'status' => \App\Models\ConsultaLote::STATUS_CONCLUIDO,
        'total_participantes' => 1,
        'creditos_cobrados' => 0,
        'tab_id' => 'tab-documentos',
    ]);
    $dados = [];
    foreach (['confirmacao_veicular' => 'Veículo ABC1D23', 'cnd_federal' => 'Certidão federal'] as $fonte => $nome) {
        $path = "comprovantes/{$this->admin->id}/2026/12/{$nome}__01ABC.pdf";
        Storage::disk('local')->put($path, '%PDF-teste');
        $dados[$fonte] = ['status_consulta' => 'SUCESSO', 'comprovante_arquivo' => $path];
    }
    $participante = Participante::create(['cliente_id' => donoTeste($this->admin->id), 'user_id' => $this->admin->id, 'documento' => '11222333000181', 'razao_social' => 'Horizonte Logística Ltda', 'uf' => 'SP']);
    \App\Models\ConsultaResultado::create([
        'participante_id' => $participante->id,
        'consulta_lote_id' => $lote->id,
        'status' => \App\Models\ConsultaResultado::STATUS_SUCESSO,
        'consultado_em' => now(),
        'resultado_dados' => $dados,
    ]);

    foreach (['', 'ABC1D23', 'certidao', 'proprietario', "Consulta #{$lote->id}"] as $termo) {
        $this->get('/app/arquivos?estudio=1&origem=comprovante&q='.urlencode($termo))
            ->assertOk()->assertViewHas('arquivos', fn ($lista) => $lista->total() === 1)
            ->assertSee('2 comprovantes')->assertSee('Proprietário do veículo (placa)')
            ->assertSee('Receita Federal do Brasil')->assertSee(\App\Support\LogoMiniatura::caminho('images/orgaos/receita-federal.svg'))
            ->assertSee('<dd data-titulo-estudio>Horizonte Logística Ltda</dd>', false)->assertSee('11.222.333/0001-81')
            ->assertSee('Fonte privada')->assertSee('PLACA')->assertSee('Modificado em')
            ->assertSee('Veículo ABC1D23')->assertSee('Certidão federal');
    }
});

it('preserva filtros e limita a página aos itens disponíveis no Estúdio', function () {
    foreach (range(1, 21) as $i) {
        Storage::disk('local')->put("arquivos/{$this->admin->id}/2026/12/01ABC/contrato-$i.pdf", '%PDF');
    }
    $this->get('/app/arquivos?estudio=1&origem=upload&q=contrato&page=222')
        ->assertOk()->assertViewHas('arquivos', fn ($lista) => $lista->currentPage() === 2 && $lista->count() === 1)
        ->assertSee('Página anterior')->assertSee('estudio=1&origem=upload&q=contrato&page=1');
});

it('identifica o TJMS no comprovante, na página arquivada e na versão anterior', function () {
    $lote = \App\Models\ConsultaLote::create([
        'user_id' => $this->admin->id,
        'plano_id' => MonitoramentoPlano::firstOrFail()->id,
        'status' => \App\Models\ConsultaLote::STATUS_CONCLUIDO,
        'total_participantes' => 1,
        'creditos_cobrados' => 0,
        'tab_id' => 'tab-documentos',
    ]);
    $base = "comprovantes/{$this->admin->id}/2026/12/Tjms Esaj Primeiro Grau";
    $dados = ['tjms_esaj_primeiro_grau' => [
        'comprovante_arquivo' => $base.'__01AAA.pdf',
        'comprovantes_anteriores' => [$base.'__01AAB.pdf'],
        'origem_paginas' => [['arquivo' => $base.' pagina 1__01AAC.html']],
    ]];
    foreach (['__01AAA.pdf', '__01AAB.pdf', ' pagina 1__01AAC.html'] as $arquivo) {
        Storage::disk('local')->put($base.$arquivo, 'teste');
    }
    $participante = Participante::create(['cliente_id' => donoTeste($this->admin->id), 'user_id' => $this->admin->id, 'documento' => '11222333000181', 'razao_social' => 'Horizonte Logística Ltda', 'uf' => 'SP']);
    \App\Models\ConsultaResultado::create([
        'participante_id' => $participante->id,
        'consulta_lote_id' => $lote->id,
        'status' => \App\Models\ConsultaResultado::STATUS_SUCESSO,
        'consultado_em' => now(),
        'resultado_dados' => $dados,
    ]);
    $response = $this->get('/app/arquivos?estudio=1')->assertOk()
        ->assertSee('Página da origem 1')->assertSee('Versão anterior')
        ->assertSee('Tribunal de Justiça de Mato Grosso do Sul (TJMS)')
        ->assertDontSee('Tjms Esaj Primeiro Grau pagina 1</small>', false)
        ->assertSeeInOrder(['id="studioHeader"', 'aria-label="Caminho de navegação"', 'href="/app/investigacao/estudio#inicio"', '<h1>Documentos</h1>', 'data-open="enviar"', 'id="theme"', '</header>', 'id="enviar"', 'id="bar"'], false);
    $logo = \App\Support\LogoMiniatura::caminho('images/orgaos/tjms-oficial.svg');
    expect(substr_count($response->getContent(), $logo))->toBe(4)
        ->and($response->viewData('arquivos')->first()['servicos'])->toHaveCount(1);
});

it('mantém a navegação e as ações de conta nos painéis do Estúdio', function ($rota, $titulo, $acao) {
    $pagina = $this->get($rota.'?estudio=1')->assertOk();
    $marca = \Illuminate\Support\Facades\Route::has($acao) ? route($acao) : $acao;
    $pagina->assertSeeInOrder(['id="studioHeader"', '<h1>'.$titulo.'</h1>', 'id="studioActions"', $marca, 'id="theme"', '</header>'], false)
        ->assertSeeInOrder(['estudio-titulos.js', 'estudio-identidade.js', 'estudio-navegacao.js'])
        ->assertSee('estudio-identidade.css')
        ->assertDontSee('Ver Condições e Saldo');
    if ($rota === '/app/monitoramento') {
        $pagina->assertSeeInOrder(['estudio-navegacao.js', 'estudio-paineis.js']);
    } else {
        $pagina->assertDontSee('src="/js/estudio-paineis.js', false);
    }
    expect(substr_count($pagina->getContent(), '<h1>'))->toBe(1);
})->with([
    ['/app/perfil/equipe', 'Equipe', 'Convidar Pessoa'],
    ['/app/tarefas', 'Tarefas', 'Nova Tarefa'],
    // Acompanhar abre a gaveta na página: o botão não leva mais à contratação antiga.
    ['/app/monitoramento', 'Monitoramento', 'Acompanhar Pessoa ou Empresa'],
]);

it('compara os planos pelas mesmas linhas e não manda à tela antiga', function () {
    $pagina = $this->get('/app/planos?estudio=1')->assertOk()
        ->assertSee('<h1>Planos e Preços</h1>', false)->assertSee('estudio-planos.js')
        ->assertSee('data-assinar-plano="profissional"', false)->assertSee('aria-label="Assinar Profissional"', false)
        ->assertDontSee('data-cancelar-plano', false)->assertDontSee('href="'.route('app.planos').'"', false)
        ->assertDontSee('sem mensalidade')->getContent();
    $trecho = fn (string $nome) => \Illuminate\Support\Str::before(\Illuminate\Support\Str::after($pagina, '<h3>'.$nome.'</h3>'), '</article>');
    expect($trecho('Profissional'))->toContain('<dt>Consultas por Dia</dt><dd>25</dd>')->toContain('<dt>OABs</dt><dd>3</dd>')
        ->and($trecho('Escritório'))->toContain('<dt>Cartório sem Taxa</dt><dd>3 por Dia</dd>')
        ->and($trecho('Investigação 15'))->toContain('<dt>Localizações por Dia</dt><dd>15</dd>')->toContain('<dt>Consultas de Crédito por Mês</dt><dd>30</dd>');
});

it('mostra no topo o plano assinado, a próxima cobrança e o cancelamento', function () {
    $assinatura = \App\Models\AccountSubscription::create([
        'user_id' => $this->admin->id, 'subscription_plan_id' => \App\Models\SubscriptionPlan::where('codigo', 'profissional')->value('id'),
        'status' => 'ativa', 'ciclo' => 'mensal', 'iniciada_em' => now(), 'renova_em' => $renova = now()->addDays(12), 'asaas_subscription_id' => 'sub_teste',
    ]);
    $this->get('/app/planos?estudio=1')->assertOk()
        ->assertSeeInOrder(['Seu Plano<b>Profissional</b>', '0 de 25 Consultas', 'Próxima Cobrança<b>'.$renova->format('d/m/Y'), 'data-cancelar-plano', 'Escolha o Plano'], false)
        ->assertSee('aria-label="Mudar para Escritório"', false)->assertDontSee('data-assinar-plano="profissional"', false);

    $assinatura->update(['cancela_em' => $renova]);
    $this->get('/app/planos?estudio=1')->assertOk()->assertSee('Vale Até<b>'.$renova->format('d/m/Y'), false)->assertDontSee('data-cancelar-plano', false);

    $assinatura->update(['cancela_em' => null, 'status' => 'inadimplente']);
    $this->get('/app/planos?estudio=1')->assertOk()->assertSee('Pagamento Pendente')->assertSee('data-cancelar-plano', false);
});

it('convida pela gaveta no Estúdio e mantém o formulário da tela antiga', function () {
    $this->get('/app/perfil/equipe?estudio=1')->assertOk()
        ->assertSeeInOrder(['id="studioHeader"', 'data-convidar', 'Convidar Pessoa', '</header>', 'data-membro='], false)
        ->assertDontSee('?convidar=1', false);
    $aberto = '/<details id="team-invite"[^>]*\bopen\b[^>]*>/';
    $foco = '/<input [^>]*id="team-invite-email"[^>]*\bautofocus\b[^>]*>/';
    expect($this->get('/app/perfil/equipe?convidar=1')->assertOk()->getContent())
        ->toMatch($aberto)->toMatch($foco);
    expect($this->get('/app/perfil/equipe')->assertOk()->getContent())
        ->not->toMatch($aberto)->not->toMatch($foco);
});

it('pagina tarefas da equipe com o filtro aplicado e abre o detalhe correto', function () {
    $this->get('/app/tarefas?estudio=1')->assertOk();
    $conta = app(\App\Support\AccountContext::class)->account();
    foreach (range(1, 21) as $i) {
        $tarefa = \App\Models\ColaboracaoAssunto::create([
            'account_id' => $conta->id, 'criado_por' => $this->admin->id, 'responsavel_id' => $this->admin->id,
            'tipo' => 'tarefa', 'titulo' => 'Revisar pedido '.$i, 'status' => 'pendente', 'prioridade' => 'normal',
        ]);
    }
    $url = '/app/tarefas?estudio=1&aba=equipe&busca=Revisar';
    $this->get($url)->assertOk()->assertSee('od-paginacao')
        ->assertSee('data-tarefa="'.$tarefa->id.'"', false)
        ->assertSee('estudio=1&aba=equipe&busca=Revisar&page=2');
    $this->get($url.'&page=2')->assertOk()->assertViewHas('assuntos', fn ($lista) => $lista->count() === 1);
});

it('abre o painel sem o motor e os estilos da investigação', function (string $rota) {
    $this->get($rota.'?estudio=1')->assertOk()
        ->assertSee('estudio-base.css')->assertSee('estudio-navegacao.js')
        // O importmap cita todos os módulos sem carregar nenhum: o que conta é o `src`.
        // As folhas de Processos só ficam citadas em `data-processos`, para a prévia do menu.
        ->assertDontSee('src="/js/estudio.js', false)->assertDontSee('href="/css/estudio.css', false)
        ->assertDontSee('src="/js/estudio-acervo.js', false)->assertDontSee('src="/js/estudio-catalogo.js', false)
        ->assertHeader('Cache-Control', 'no-store, private');
})->with(['/app/arquivos', '/app/monitoramento', '/app/relatorios/historico', '/app/planos', '/app/perfil/equipe', '/app/tarefas']);

it('mantém o custo do grupo por CNPJ e a consulta mais recente separada dos dois sucessos sem SQL por assinatura', function () {
    $user = $this->admin;
    $owner = donoTeste($user->id);
    $grupo = ParticipanteGrupo::create(['user_id' => $user->id, 'nome' => 'Grupo sintético']);
    $grupo->participantes()->attach(Participante::create([
        'cliente_id' => $owner, 'user_id' => $user->id, 'documento' => '52998224725', 'razao_social' => 'Pessoa física',
    ]));
    $assinaturaGrupo = MonitoramentoAssinatura::create([
        'user_id' => $user->id, 'grupo_id' => $grupo->id, 'plano_id' => MonitoramentoPlano::porCodigo('licitacao')->id,
        'frequencia_dias' => 30, 'status' => 'ativo',
    ]);
    $adicionar = function ($i) use ($user, $owner, $grupo) {
        $p = Participante::create(['cliente_id' => $owner, 'user_id' => $user->id,
            'documento' => sprintf('112223330%03d81', $i), 'razao_social' => 'Empresa '.$i]);
        $grupo->participantes()->attach($p);
        $a = MonitoramentoAssinatura::create([
            'user_id' => $user->id, 'participante_id' => $p->id, 'fontes' => ['cnd_federal'],
            'modo' => 'vencimento', 'frequencia_dias' => 30, 'status' => 'ativo',
        ]);
        Certidao::create(['user_id' => $user->id, 'participante_id' => $p->id, 'alvo_tipo' => 'participante',
            'alvo_documento' => $p->documento, 'tipo' => 'cnd_federal', 'status' => 'Negativa',
            'emitida_em' => now()->subDays(5), 'valida_ate' => now()->addDays(25)]);
        $ciclo = ['user_id' => $user->id, 'participante_id' => $p->id, 'assinatura_id' => $a->id, 'tipo' => 'assinatura'];
        foreach (['Negativa', 'Positiva'] as $j => $status) {
            $lote = ConsultaLote::create(['user_id' => $user->id, 'status' => ConsultaLote::STATUS_CONCLUIDO,
                'total_participantes' => 1, 'creditos_cobrados' => 0, 'tab_id' => "ciclo-$i-$j"]);
            ConsultaResultado::create(['participante_id' => $p->id, 'consulta_lote_id' => $lote->id,
                'status' => ConsultaResultado::STATUS_SUCESSO,
                'resultado_dados' => ['cenprot_sp_protestos' => ['status' => $status]]]);
            MonitoramentoConsulta::create($ciclo + ['status' => 'sucesso', 'executado_em' => now()->subDays(3 - $j), 'consulta_lote_id' => $lote->id]);
        }
        MonitoramentoConsulta::create($ciclo + ['status' => 'erro', 'executado_em' => now()]);
        MonitoramentoConsulta::create($ciclo + ['status' => 'pendente']);

        return $a;
    };
    $primeira = $adicionar(1);
    $medir = function () {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $resposta = $this->get('/app/monitoramento?estudio=1')->assertOk()
            ->assertViewMissing('grupos')->assertViewMissing('planos')->assertViewMissing('saldoReais');
        DB::disableQueryLog();

        return [$resposta, count(DB::getQueryLog())];
    };
    $medir();
    [, $pequena] = $medir();
    foreach (range(2, 12) as $i) {
        $adicionar($i);
    }
    [$res, $grande] = $medir();
    $linhas = $res->viewData('assinaturas')->keyBy('id');
    expect($grande)->toBeLessThanOrEqual($pequena + 1)
        ->and($linhas[$primeira->id]['ultima']['status'])->toBe('erro')
        ->and($linhas[$primeira->id]['renovacao']['acao'])->toBe('renovar')
        ->and($res->viewData('precisaDeVoce')['totais']['pioras'])->toBe(12)
        ->and($linhas[$assinaturaGrupo->id]['membros'])->toBe(12)
        ->and($linhas[$assinaturaGrupo->id]['custo_ciclo'])->toBe($assinaturaGrupo->fresh()->custoCiclo());
});

it('preserva rótulos, retenção e valores dos relatórios sem hidratar detalhes ou consultar certidões', function () {
    $pedido = RelatorioPedido::create([
        'user_id' => $this->admin->id, 'tipo_pessoa' => 'PJ', 'tipo' => 'bens', 'documento' => '00000000000191',
        'status' => 'pronto', 'preco_cobrado' => 28.20, 'finalidade' => 'Verificação de cadastro',
        'dados_identificacao' => ['nome' => 'Nome da consulta', 'outro' => 'Ignorado'],
        'composicao' => ['retencao' => ['excluido_em' => '2026-12-15'], 'socio_anexo' => ['pedido_origem_id' => 32],
            'cobertura_entregue' => ['parcial' => true], 'outro' => 'Ignorado'],
        'achados' => ['dado' => 'Ignorado'],
    ]);
    DB::enableQueryLog();
    $res = $this->get('/app/relatorios/historico?estudio=1')->assertOk()
        ->assertSee('Busca de Bens, Anexo de Sócio, Entrega Parcial')->assertSee('PDF Expirado')->assertSee('R$ 28,20')
        ->assertDontSee('Ignorado');
    $consultas = implode(' ', array_column(DB::getQueryLog(), 'query'));
    expect($res->viewData('pedidos')[0])->toMatchArray([
        'nome' => 'Nome da consulta', 'href' => route('app.relatorios.index', ['pedido' => $pedido->id, 'estudio' => 1]),
    ])
        ->and($consultas)->not->toContain('certidao_pedidos')
        ->and($consultas)->not->toMatch('/select \\* from "relatorio_pedidos"/');
});

it('carrega só os dados de exibição da equipe e dos convites vigentes', function () {
    $this->get('/app/perfil/equipe?estudio=1')->assertOk();
    $conta = app(\App\Support\AccountContext::class)->account();
    foreach ([-1, 1] as $dias) {
        $conta->invitations()->create([
            'email' => "teste$dias@example.org", 'papel' => 'leitura', 'token_hash' => str_repeat((string) ($dias + 2), 64),
            'convidado_por' => $this->admin->id, 'expira_em' => now()->addDays($dias),
        ]);
    }
    $res = $this->get('/app/perfil/equipe?estudio=1')->assertOk()->assertSee('teste1@example.org')->assertDontSee('teste-1@example.org');
    expect($res->viewData('members')->first()->user->getAttributes())->not->toHaveKey('password')
        ->and($res->viewData('invitations')->first()->getAttributes())->not->toHaveKey('token_hash');
});

// A suíte de navegador mede as páginas reais do Estúdio com uma conta fictícia.
it('gera painéis de exemplo para o navegador sem executar serviços', function () {
    // A prévia de Relatórios testada aqui é a da página antiga; a do Conhecer está em estudio-relatorios.mjs.
    config()->set('relatorios.conhecer.liberado_para', 'ninguem');
    $this->admin->forceFill(['name' => 'Marina', 'sobrenome' => 'Prado', 'email' => 'marina@example.org'])->saveQuietly();
    $this->get('/app/perfil/equipe?estudio=1')->assertOk();
    $conta = app(\App\Support\AccountContext::class)->account();
    foreach (['Camila', 'João', 'Pedro'] as $i => $nome) {
        $membro = User::factory()->create(['name' => $nome, 'sobrenome' => 'Silva', 'email' => "membro$i@example.org"]);
        $conta->members()->create(['user_id' => $membro->id, 'papel' => 'operador', 'entrou_em' => now()]);
    }
    $conta->invitations()->create([
        'email' => 'convite@example.org', 'papel' => 'leitura', 'token_hash' => str_repeat('a', 64),
        'convidado_por' => $this->admin->id, 'expira_em' => now()->addDays(4),
    ]);
    $id = $this->admin->id;
    foreach (range(1, 20) as $i) {
        Storage::disk('local')->put("arquivos/$id/2026/12/EXEMPLO$i/Contrato $i.pdf", '%PDF-teste');
        \App\Models\ColaboracaoAssunto::create([
            'account_id' => $conta->id, 'criado_por' => $id, 'responsavel_id' => $id,
            'tipo' => 'tarefa', 'titulo' => "Revisar contrato $i", 'status' => 'pendente', 'prioridade' => 'normal',
        ]);
        RelatorioPedido::create([
            'user_id' => $id, 'tipo_pessoa' => 'PJ', 'tipo' => 'bens', 'documento' => '00000000000191',
            'status' => 'pronto', 'preco_cobrado' => 28.20, 'finalidade' => 'Exemplo de revisão',
            'dados_identificacao' => ['nome' => "Comércio Horizonte $i"],
        ]);
    }
    $cliente = donoTeste($id);
    $plano = MonitoramentoPlano::porCodigo('licitacao');
    foreach (range(1, 7) as $i) {
        $participante = Participante::create([
            'cliente_id' => $cliente, 'user_id' => $id, 'documento' => '1000000000010'.$i,
            'razao_social' => "Horizonte Logística $i", 'uf' => 'SP',
        ]);
        MonitoramentoAssinatura::create([
            'user_id' => $id, 'participante_id' => $participante->id,
            'plano_id' => $plano->id, 'status' => 'ativo', 'frequencia_dias' => 30,
        ]);
    }
    $paineis = [];
    foreach (['relatorios/historico', 'arquivos', 'monitoramento', 'tarefas', 'perfil/equipe', 'planos'] as $caminho) {
        $url = "/app/$caminho?estudio=1";
        $paineis[$url] = $this->get($url)->assertOk()->assertSee('estudio-esqueleto.js')->getContent();
    }
    if (getenv('ESTUDIO_PAINEIS')) {
        echo "\nESTUDIO_PAINEIS ".json_encode($paineis, JSON_THROW_ON_ERROR)."\n";
    }
});
