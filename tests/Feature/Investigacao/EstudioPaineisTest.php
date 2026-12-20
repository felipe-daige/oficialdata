<?php

use App\Models\MonitoramentoAssinatura;
use App\Models\MonitoramentoPlano;
use App\Models\Participante;
use App\Models\ParticipanteGrupo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
        ->assertSeeInOrder(['<template data-documentos>', '<details class="file-card"', 'Carregando PDF…', '<template>', '<iframe'], false)
        ->assertSee('role="status"', false)
        ->assertSee('Baixar contrato.pdf')->assertDontSee('Limpar filtros');
    expect($resposta->getContent())->toMatch('/<details class="file-card"\s+open\s*>/');

    $this->get('/app/arquivos?estudio=1&q=ausente')->assertOk()
        ->assertSee('Nenhum documento encontrado')->assertSee('Limpar filtros')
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
    $response->assertOk()->assertSee('Limpar filtros')->assertSee('data-icon="pause"', false)
        ->assertSee('Horizonte Logística Ltda')->assertSee('Receita Federal do Brasil')->assertSee('Salvar frequência')->assertSee('data-cost=', false)
        ->assertSee('Pausar monitoramento')->assertSee('estudio-paineis.js');
    $this->postJson(route('app.monitoramento.assinatura.pausar', $assinatura->id))->assertOk();
    $this->get('/app/monitoramento?estudio=1')->assertOk()->assertSee('Retomar monitoramento');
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
        expect(substr_count($html, 'class="ico" data-icon="'.$icon.'"'))->toBe(2);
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
    $pagina->assertSeeInOrder(['id="studioHeader"', '<h1>'.$titulo.'</h1>', 'id="studioActions"', route($acao), 'id="theme"', '</header>'], false)
        ->assertSeeInOrder(['estudio-titulos.js', 'estudio-identidade.js', 'estudio-navegacao.js', 'estudio-paineis.js'])
        ->assertSee('estudio-identidade.css')
        ->assertDontSee('Ver condições e saldo');
    expect(substr_count($pagina->getContent(), '<h1>'))->toBe(1);
})->with([
    ['/app/planos', 'Planos e preços', 'app.planos'],
    ['/app/perfil/equipe', 'Equipe', 'app.equipe.index'],
    ['/app/tarefas', 'Tarefas', 'app.tarefas.create'],
    ['/app/monitoramento', 'Monitoramento', 'app.monitoramento.nova'],
]);

it('leva ao formulário de convite sem perder o acesso à gestão da equipe', function () {
    $this->get('/app/perfil/equipe?estudio=1')->assertOk()
        ->assertSee('<span class="ico" data-icon="pessoa"></span>', false)
        ->assertSeeInOrder(['id="studioHeader"', '?convidar=1#team-invite-email', 'Convidar membro', '</header>', 'Gerenciar equipe'], false);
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
        ->assertSee(route('app.tarefas.show', $tarefa->id), false)
        ->assertSee('estudio=1&aba=equipe&busca=Revisar&page=2');
    $this->get($url.'&page=2')->assertOk()->assertViewHas('assuntos', fn ($lista) => $lista->count() === 1);
});
