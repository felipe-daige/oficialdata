<?php

use App\Models\ColaboracaoAssunto;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\User;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(SubscriptionPlanSeeder::class);
    [$this->dono, $this->colega, $this->membro] = contaComColaborador(['tarefas' => true, 'consultas' => true, 'processos' => true]);
    $this->contaId = $this->membro->account_id;
    $this->lote = ConsultaLote::create(['user_id' => $this->dono->id, 'status' => ConsultaLote::STATUS_FINALIZADO, 'fontes_selecionadas' => ['cadastro'], 'total_participantes' => 1, 'creditos_cobrados' => 0]);
    $this->origem = ['origem_tipo' => 'lote', 'origem_id' => $this->lote->id];
    $this->tarefa = ['tipo' => 'tarefa', 'titulo' => 'Analisar matrícula', 'responsavel_id' => $this->colega->id, 'prioridade' => 'alta'] + $this->origem;
});

function assuntoColaboracaoTeste($teste, array $dados = []): ColaboracaoAssunto
{
    $teste->actingAs($teste->dono)->post('/app/tarefas', $dados + $teste->tarefa)->assertRedirect();

    return ColaboracaoAssunto::latest('id')->firstOrFail();
}

function versaoColaboracaoTeste(ColaboracaoAssunto $assunto): int
{
    return (int) $assunto->registros()->max('id');
}

it('não cria nada ao ler um resultado ou abrir o formulário opcional', function () {
    $this->actingAs($this->dono)->get('/app/tarefas/nova?'.http_build_query($this->origem))->assertOk()->assertSee('Criar tarefa');
    $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'X-Colaboracao-Modal' => '1'])->get('/app/tarefas/nova?'.http_build_query(['tipo' => 'conversa'] + $this->origem))->assertOk()->assertSee('Esta conversa não cria uma tarefa');
    expect(ColaboracaoAssunto::count())->toBe(0);
});

it('conversa e menciona colega sem criar tarefa nem definir responsável', function () {
    $this->actingAs($this->dono)->post('/app/tarefas', ['tipo' => 'conversa', 'titulo' => 'Veja este resultado', 'mencoes' => [$this->colega->id]] + $this->origem)->assertRedirect();
    $assunto = ColaboracaoAssunto::firstOrFail();
    expect($assunto->tipo)->toBe('conversa')->and($assunto->responsavel_id)->toBeNull()->and($assunto->prazo)->toBeNull()
        ->and(ColaboracaoAssunto::where('tipo', 'tarefa')->count())->toBe(0);
    $this->assertDatabaseHas('colaboracao_avisos', ['assunto_id' => $assunto->id, 'user_id' => $this->colega->id, 'lido_em' => null]);
    $this->get('/app/tarefas/nova?'.http_build_query(['tipo' => 'conversa'] + $this->origem))->assertRedirect('/app/tarefas/'.$assunto->id);
});

it('cria tarefa avulsa e delega com aviso ao responsável', function () {
    $dados = $this->tarefa;
    unset($dados['origem_tipo'], $dados['origem_id']);
    $assunto = assuntoColaboracaoTeste($this, $dados + ['origem_tipo' => null, 'origem_id' => null]);
    expect($assunto->origem_modulo)->toBeNull()->and($assunto->status)->toBe('pendente');
    $this->assertDatabaseHas('colaboracao_avisos', ['assunto_id' => $assunto->id, 'user_id' => $this->colega->id]);
});

it('registra a autoria do colaborador em vez de usar o dono da conta', function () {
    $this->actingAs($this->colega)->post('/app/tarefas', $this->tarefa)->assertRedirect();
    $assunto = ColaboracaoAssunto::firstOrFail();
    expect($assunto->criado_por)->toBe($this->colega->id)->and($assunto->account_id)->toBe($this->contaId)
        ->and($assunto->registros()->first()->autor_id)->toBe($this->colega->id);
});

it('executa entrega revisão devolução e conclusão com histórico', function () {
    $a = assuntoColaboracaoTeste($this);
    $url = '/app/tarefas/'.$a->id.'/status';
    $this->actingAs($this->colega)->post($url, ['status' => 'em_andamento', 'versao' => versaoColaboracaoTeste($a)])->assertRedirect();
    $this->actingAs($this->colega)->post($url, ['status' => 'em_revisao', 'texto' => 'Análise anexada: verificar penhora.', 'versao' => versaoColaboracaoTeste($a)])->assertRedirect();
    $this->actingAs($this->colega)->post($url, ['status' => 'concluida', 'versao' => versaoColaboracaoTeste($a)])->assertForbidden();
    $this->actingAs($this->dono)->post($url, ['status' => 'em_andamento', 'texto' => 'Confira a data do registro.', 'versao' => versaoColaboracaoTeste($a)])->assertRedirect();
    $this->actingAs($this->colega)->post($url, ['status' => 'em_revisao', 'texto' => 'Data conferida.', 'versao' => versaoColaboracaoTeste($a)])->assertRedirect();
    $this->actingAs($this->dono)->post($url, ['status' => 'concluida', 'versao' => versaoColaboracaoTeste($a)])->assertRedirect();
    expect($a->fresh()->status)->toBe('concluida')->and($a->fresh()->concluido_em)->not->toBeNull()->and($a->registros()->where('tipo', 'status')->count())->toBe(5);
});

it('exige descrição ao entregar para revisão', function () {
    $a = assuntoColaboracaoTeste($this);
    $this->actingAs($this->colega)->post('/app/tarefas/'.$a->id.'/status', ['status' => 'em_andamento', 'versao' => versaoColaboracaoTeste($a)]);
    $this->postJson('/app/tarefas/'.$a->id.'/status', ['status' => 'em_revisao', 'versao' => versaoColaboracaoTeste($a)])->assertUnprocessable()->assertJsonValidationErrors('texto');
    expect($a->fresh()->status)->toBe('em_andamento');
});

it('não permite pular execução e revisão para concluir', function () {
    $a = assuntoColaboracaoTeste($this);
    $this->actingAs($this->dono)->post('/app/tarefas/'.$a->id.'/status', ['status' => 'concluida', 'versao' => versaoColaboracaoTeste($a)])->assertForbidden();
});

it('não deixa colega não responsável alterar andamento ou redistribuir', function () {
    $a = assuntoColaboracaoTeste($this, ['responsavel_id' => $this->dono->id]);
    $this->actingAs($this->colega)->post('/app/tarefas/'.$a->id.'/status', ['status' => 'em_andamento', 'versao' => versaoColaboracaoTeste($a)])->assertForbidden();
    $this->actingAs($this->colega)->patch('/app/tarefas/'.$a->id, ['titulo' => 'Mudou', 'responsavel_id' => $this->colega->id, 'prioridade' => 'normal', 'versao' => versaoColaboracaoTeste($a)])->assertForbidden();
});

it('barra referência da conta alheia na criação e no formulário', function () {
    $outro = User::factory()->create();
    $lote = ConsultaLote::create(['user_id' => $outro->id, 'status' => ConsultaLote::STATUS_FINALIZADO, 'fontes_selecionadas' => ['cadastro'], 'total_participantes' => 1, 'creditos_cobrados' => 0]);
    $this->actingAs($this->dono)->post('/app/tarefas', ['origem_id' => $lote->id] + $this->tarefa)->assertNotFound();
    $this->get('/app/tarefas/nova?'.http_build_query(['origem_tipo' => 'lote', 'origem_id' => $lote->id]))->assertNotFound();
});

it('não aceita responsável ou menção de outra conta', function () {
    $outro = User::factory()->create();
    $this->actingAs($this->dono)->postJson('/app/tarefas', ['responsavel_id' => $outro->id] + $this->tarefa)->assertUnprocessable()->assertJsonValidationErrors('responsavel_id');
    $this->postJson('/app/tarefas', ['mencoes' => [$outro->id]] + $this->tarefa)->assertUnprocessable()->assertJsonValidationErrors('mencoes');
});

it('isola listagem leitura comentários avisos e alterações entre contas', function () {
    $a = assuntoColaboracaoTeste($this);
    $outro = User::factory()->create();
    $this->actingAs($outro)->get('/app/tarefas?aba=equipe')->assertOk()->assertDontSee('Analisar matrícula');
    $this->get('/app/tarefas/'.$a->id)->assertNotFound();
    $this->post('/app/tarefas/'.$a->id.'/comentarios', ['texto' => 'Invadindo'])->assertNotFound();
    $this->actingAs($outro)->getJson('/app/tarefas/resumo')->assertOk()->assertJsonPath('nao_lidos', 0);
});

it('revalida módulo da origem e não revela assunto em avisos após revogação', function () {
    $a = assuntoColaboracaoTeste($this);
    $this->membro->update(['permissoes' => ['tarefas' => true, 'consultas' => false]]);
    $this->actingAs($this->colega)->get('/app/tarefas/'.$a->id)->assertNotFound();
    $this->actingAs($this->colega)->get('/app/tarefas?aba=equipe')->assertOk()->assertDontSee('Analisar matrícula');
    $this->actingAs($this->colega)->getJson('/app/tarefas/resumo')->assertJsonPath('nao_lidos', 0);
    $this->actingAs($this->colega)->get('/app/tarefas/nova?'.http_build_query($this->origem))->assertForbidden();
    $this->actingAs($this->dono)->postJson('/app/tarefas', $this->tarefa)->assertUnprocessable()->assertJsonValidationErrors('responsavel_id');
});

it('respeita o módulo de tarefas na rota e na navegação', function () {
    $this->membro->update(['permissoes' => ['tarefas' => false, 'consultas' => true, 'painel' => true]]);
    $this->actingAs($this->colega)->get('/app/tarefas')->assertForbidden();
    $this->actingAs($this->colega)->getJson('/app/tarefas/resumo')->assertForbidden();
});

it('acesso de leitura não cria não comenta e não executa', function () {
    $a = assuntoColaboracaoTeste($this);
    $this->membro->update(['papel' => 'leitura']);
    $this->actingAs($this->colega)->get('/app/tarefas/'.$a->id)->assertOk()->assertDontSee('Enviar comentário');
    $this->actingAs($this->colega)->get('/app/tarefas/nova')->assertForbidden();
    $this->actingAs($this->colega)->post('/app/tarefas', $this->tarefa)->assertForbidden();
    $this->actingAs($this->colega)->post('/app/tarefas/'.$a->id.'/comentarios', ['texto' => 'Não permitido'])->assertForbidden();
});

it('pessoas com leitura não podem ser responsáveis por tarefa', function () {
    $this->membro->update(['papel' => 'leitura']);
    $this->actingAs($this->dono)->postJson('/app/tarefas', $this->tarefa)->assertUnprocessable()->assertJsonValidationErrors('responsavel_id');
});

it('marca apenas os avisos do ator ao abrir o assunto', function () {
    $a = assuntoColaboracaoTeste($this);
    $this->actingAs($this->colega)->post('/app/tarefas/'.$a->id.'/comentarios', ['texto' => 'Recebi a demanda.'])->assertRedirect();
    $this->actingAs($this->colega)->getJson('/app/tarefas/resumo')->assertJsonPath('nao_lidos', 1);
    $this->actingAs($this->colega)->get('/app/tarefas/'.$a->id)->assertOk();
    $this->actingAs($this->colega)->getJson('/app/tarefas/resumo')->assertJsonPath('nao_lidos', 0);
    expect(DB::table('colaboracao_avisos')->where('user_id', $this->dono->id)->whereNull('lido_em')->count())->toBe(1);
});

it('preserva histórico se a origem é removida', function () {
    $a = assuntoColaboracaoTeste($this);
    $this->lote->delete();
    $this->actingAs($this->dono)->get('/app/tarefas/'.$a->id)->assertOk()->assertSee('conteúdo de origem foi removido');
});

it('recusa alteração de formulário desatualizado sem sobrescrever a entrega', function () {
    $a = assuntoColaboracaoTeste($this);
    $versao = versaoColaboracaoTeste($a);
    $this->actingAs($this->colega)->post('/app/tarefas/'.$a->id.'/comentarios', ['texto' => 'Novas informações.']);
    $this->actingAs($this->dono)->patchJson('/app/tarefas/'.$a->id, ['titulo' => 'Título velho', 'prioridade' => 'normal', 'responsavel_id' => $this->colega->id, 'versao' => $versao])->assertUnprocessable()->assertJsonValidationErrors('versao');
    expect($a->fresh()->titulo)->toBe('Analisar matrícula');
});

it('registra redistribuição e notifica o novo responsável', function () {
    $a = assuntoColaboracaoTeste($this);
    $this->actingAs($this->dono)->patch('/app/tarefas/'.$a->id, ['titulo' => 'Analisar matrícula', 'prioridade' => 'urgente', 'responsavel_id' => $this->dono->id, 'versao' => versaoColaboracaoTeste($a)])->assertRedirect();
    expect($a->fresh()->responsavel_id)->toBe($this->dono->id)
        ->and($a->registros()->where('tipo', 'alteracao')->first()->dados['antes']['responsavel_id'])->toBe($this->colega->id);
});

it('escapa comentários e nomes mencionados na página', function () {
    $a = assuntoColaboracaoTeste($this);
    $this->actingAs($this->colega)->post('/app/tarefas/'.$a->id.'/comentarios', ['texto' => '<script>alert(1)</script>', 'mencoes' => [$this->dono->id]])->assertRedirect();
    $this->get('/app/tarefas/'.$a->id)->assertOk()->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)->assertDontSee('<script>alert(1)</script>', false);
});

it('anexa arquivo privado com download autorizado sem liberar documento entre contas', function () {
    Storage::fake('local');
    $a = assuntoColaboracaoTeste($this);
    $this->actingAs($this->colega)->post('/app/tarefas/'.$a->id.'/comentarios', ['texto' => 'Segue análise.', 'anexos' => [UploadedFile::fake()->create('analise.pdf', 20, 'application/pdf')]])->assertRedirect();
    $registro = $a->registros()->where('tipo', 'comentario')->firstOrFail();
    expect($registro->dados['anexos'][0])->toStartWith('arquivos/'.$this->dono->id.'/');
    $url = '/app/tarefas/'.$a->id.'/anexos/'.$registro->id.'/0';
    $this->get($url)->assertOk()->assertDownload('analise.pdf');
    $this->actingAs(User::factory()->create())->get($url)->assertNotFound();
});

it('minhas tarefas usa o ator e filtra atrasadas por data brasileira', function () {
    assuntoColaboracaoTeste($this, ['prazo' => today('America/Sao_Paulo')->subDay()->toDateString()]);
    assuntoColaboracaoTeste($this, ['titulo' => 'Trabalho do dono', 'responsavel_id' => $this->dono->id]);
    $this->actingAs($this->colega)->get('/app/tarefas?status=atrasadas')->assertOk()->assertSee('Analisar matrícula')->assertDontSee('Trabalho do dono')->assertSee('Entrega atrasada');
});

it('membro removido deixa de acessar dados da antiga equipe', function () {
    $a = assuntoColaboracaoTeste($this);
    $this->membro->delete();
    $this->actingAs($this->colega)->get('/app/tarefas/'.$a->id)->assertNotFound();
    $this->actingAs($this->colega)->getJson('/app/tarefas/resumo')->assertJsonPath('nao_lidos', 0);
    $this->actingAs($this->dono)->postJson('/app/tarefas', $this->tarefa)->assertUnprocessable()->assertJsonValidationErrors('responsavel_id');
});

it('prefetch não marca aviso como lido', function () {
    $a = assuntoColaboracaoTeste($this);
    $this->actingAs($this->colega)->withHeaders(['X-SPA-Prefetch' => '1', 'X-Requested-With' => 'XMLHttpRequest'])->get('/app/tarefas/'.$a->id)->assertOk();
    expect(DB::table('colaboracao_avisos')->where('user_id', $this->colega->id)->whereNull('lido_em')->count())->toBe(1);
});

it('membro bloqueado não recebe novas menções', function () {
    $a = assuntoColaboracaoTeste($this);
    $this->colega->update(['bloqueado_em' => now()]);
    $this->actingAs($this->dono)->postJson('/app/tarefas/'.$a->id.'/comentarios', ['texto' => 'Veja isto', 'mencoes' => [$this->colega->id]])->assertUnprocessable()->assertJsonValidationErrors('mencoes');
});

it('vincula um resultado pelo lote sem depender de cadastro do alvo', function () {
    $resultado = ConsultaResultado::create(['consulta_lote_id' => $this->lote->id, 'alvo_tipo' => 'cpf', 'alvo_documento' => '01234567890', 'status' => 'sucesso', 'resultado_dados' => []]);
    $a = assuntoColaboracaoTeste($this, ['origem_tipo' => 'resultado', 'origem_id' => $resultado->id]);
    $this->actingAs($this->dono)->get('/app/tarefas/'.$a->id)->assertOk()->assertSee('/app/consulta/lote/'.$this->lote->id, false);
});

it('instala o chat em uma base anterior e aceita reaplicação sem perder tarefas', function () {
    $a = assuntoColaboracaoTeste($this);
    Schema::table('colaboracao_assuntos', fn ($table) => $table->dropColumn(['chat_chave', 'chat_destinatario_id']));

    $this->artisan('colaboracao:instalar')->assertSuccessful();
    $this->artisan('colaboracao:instalar')->assertSuccessful();

    expect(Schema::hasColumns('colaboracao_assuntos', ['chat_chave', 'chat_destinatario_id']))->toBeTrue();
    expect($a->fresh())->not->toBeNull()->and($a->registros()->count())->toBe(1);
});

it('não marca entrega de hoje como atrasada por diferença de timezone', function () {
    $a = assuntoColaboracaoTeste($this, ['prazo' => today('America/Sao_Paulo')->toDateString()]);
    expect($a->fresh()->atrasada())->toBeFalse();
    $this->actingAs($this->colega)->get('/app/tarefas?status=atrasadas')->assertDontSee('Analisar matrícula');
});

it('não cria tarefa ao ler o resultado e oferece as ações opcionais', function () {
    ConsultaResultado::create(['consulta_lote_id' => $this->lote->id, 'alvo_tipo' => 'cpf', 'alvo_documento' => '01234567890', 'status' => 'sucesso', 'resultado_dados' => []]);
    $this->actingAs($this->dono)->get('/app/consulta/lote/'.$this->lote->id)->assertOk()->assertSee('Conversar com a equipe')->assertSee('Criar tarefa');
    expect(ColaboracaoAssunto::count())->toBe(0);
});

it('revogação da janela de investigação oculta também colaboração e avisos vinculados', function () {
    config(['busca_bens.publica' => true]);
    $investigacao = App\Models\Investigacao::create(['user_id' => $this->dono->id, 'nome' => 'Investigação teste', 'alvo_tipo' => 'documento', 'alvo_documento' => '01234567890', 'grafo' => []]);
    $a = assuntoColaboracaoTeste($this, ['origem_tipo' => 'investigacao', 'origem_id' => $investigacao->id]);
    config(['busca_bens.publica' => false]);
    $this->actingAs($this->colega)->get('/app/tarefas/'.$a->id)->assertNotFound();
    $this->actingAs($this->colega)->getJson('/app/tarefas/resumo')->assertJsonPath('nao_lidos', 0);
    $this->actingAs($this->dono)->get('/app/tarefas/nova?origem_tipo=investigacao&origem_id='.$investigacao->id)->assertForbidden();
});

it('não aceita origem de investigação da conta alheia mesmo com janela pública', function () {
    config(['busca_bens.publica' => true]);
    $investigacao = App\Models\Investigacao::create(['user_id' => User::factory()->create()->id, 'nome' => 'Conta alheia', 'alvo_tipo' => 'documento', 'alvo_documento' => '01234567890', 'grafo' => []]);
    $this->actingAs($this->dono)->post('/app/tarefas', ['origem_tipo' => 'investigacao', 'origem_id' => $investigacao->id] + $this->tarefa)->assertNotFound();
});

it('faz redistribuição pelo colega criador e avisa ao responsável real', function () {
    $this->actingAs($this->colega)->post('/app/tarefas', $this->tarefa)->assertRedirect();
    $a = ColaboracaoAssunto::firstOrFail();
    $this->actingAs($this->colega)->patch('/app/tarefas/'.$a->id, ['titulo' => $a->titulo, 'prioridade' => 'alta', 'responsavel_id' => $this->dono->id, 'versao' => versaoColaboracaoTeste($a)])->assertRedirect();
    $registro = $a->registros()->where('tipo', 'alteracao')->firstOrFail();
    $this->assertDatabaseHas('colaboracao_avisos', ['registro_id' => $registro->id, 'user_id' => $this->dono->id, 'lido_em' => null]);
});

it('abre a criação direta sobre a lista e entrega apenas o formulário ao modal', function () {
    $url = '/app/tarefas/nova?'.http_build_query($this->origem);
    $this->actingAs($this->dono)->get($url)->assertOk()->assertSee('Tarefas e equipe')->assertSee('data-colaboracao-abrir', false);
    $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'X-Colaboracao-Modal' => '1'])
        ->get($url)->assertOk()->assertSee('data-colaboracao-form', false)->assertDontSee('<html', false);
    expect(ColaboracaoAssunto::count())->toBe(0);
});

it('cria pelo modal com confirmação JSON e mantém validação sem persistência parcial', function () {
    $this->actingAs($this->dono)->postJson('/app/tarefas', ['tipo' => 'tarefa'])->assertUnprocessable()->assertJsonValidationErrors(['titulo', 'responsavel_id']);
    expect(ColaboracaoAssunto::count())->toBe(0);
    $this->postJson('/app/tarefas', $this->tarefa)->assertCreated()->assertJsonPath('tipo', 'tarefa')->assertJsonPath('mensagem', 'Tarefa criada.');
    expect(ColaboracaoAssunto::count())->toBe(1);
    $this->postJson('/app/tarefas', ['tipo' => 'conversa', 'titulo' => 'Revisar resultado'] + $this->origem)->assertCreated();
    $conversa = ColaboracaoAssunto::where('tipo', 'conversa')->firstOrFail();
    $this->withHeaders(['X-Colaboracao-Modal' => '1'])->get('/app/tarefas/nova?'.http_build_query(['tipo' => 'conversa'] + $this->origem))
        ->assertOk()->assertJsonPath('url', route('app.tarefas.show', $conversa->id));
});

it('devolve fragmento autorizado com versão atual após comentário sem redirect', function () {
    $a = assuntoColaboracaoTeste($this);
    $resposta = $this->actingAs($this->colega)->postJson('/app/tarefas/'.$a->id.'/comentarios', ['texto' => '<script>alert(1)</script>'])->assertOk()
        ->assertJsonPath('mensagem', 'Comentário enviado.')
        ->assertJsonPath('url', route('app.tarefas.show', $a->id));
    $html = $resposta->json('html');
    expect($html)->toContain('data-colaboracao-assunto="'.$a->id.'"')
        ->toContain('&lt;script&gt;alert(1)&lt;/script&gt;')->not->toContain('<html')->not->toContain('<script>alert(1)</script>');
    expect($a->registros()->where('tipo', 'comentario')->first()->autor_id)->toBe($this->colega->id);
});

it('devolve fragmento de edição e status com novo histórico e versão sem reload', function () {
    $a = assuntoColaboracaoTeste($this);
    $editada = $this->actingAs($this->dono)->patchJson('/app/tarefas/'.$a->id, [
        'titulo' => 'Título revisado', 'responsavel_id' => $this->colega->id, 'prioridade' => 'alta', 'versao' => versaoColaboracaoTeste($a),
    ])->assertOk()->assertJsonPath('mensagem', 'Dados salvos.');
    expect($editada->json('html'))->toContain('Título revisado')->toContain('name="versao" value="'.versaoColaboracaoTeste($a).'"');
    $andamento = $this->actingAs($this->colega)->postJson('/app/tarefas/'.$a->id.'/status', ['status' => 'em_andamento', 'versao' => versaoColaboracaoTeste($a)])
        ->assertOk()->assertJsonPath('mensagem', 'Andamento atualizado.');
    expect($andamento->json('html'))->toContain('Em andamento')->toContain('name="versao" value="'.versaoColaboracaoTeste($a).'"');
    expect($a->fresh()->status)->toBe('em_andamento');
});

it('salva etapas e estimativa sem apagar a conclusão das etapas mantidas', function () {
    $a = assuntoColaboracaoTeste($this);
    $url = '/app/tarefas/'.$a->id.'/produtividade';
    $this->actingAs($this->dono)->postJson($url, ['acao' => 'planejar', 'etapas' => "Conferir documentos\nPreparar parecer", 'estimativa_minutos' => 45, 'versao' => versaoColaboracaoTeste($a)])->assertOk();
    $service = app(\App\Services\Colaboracao\ProdutividadeTarefa::class);
    $etapa = $service->estado($a)['etapas'][0];
    $this->actingAs($this->colega)->post('/app/tarefas/'.$a->id.'/status', ['status' => 'em_andamento', 'versao' => versaoColaboracaoTeste($a)])->assertRedirect();
    $this->actingAs($this->colega)->postJson($url, ['acao' => 'marcar', 'etapa_id' => $etapa['id'], 'versao' => versaoColaboracaoTeste($a)])->assertOk();
    $this->actingAs($this->dono)->postJson($url, ['acao' => 'planejar', 'etapas' => "Conferir documentos\nPreparar parecer\nAnexar evidências", 'estimativa_minutos' => 60, 'versao' => versaoColaboracaoTeste($a)])->assertOk();
    $estado = $service->estado($a);
    expect($estado['etapas'])->toHaveCount(3)->and($estado['etapas'][0]['id'])->toBe($etapa['id'])
        ->and($estado['etapas'][0]['concluida'])->toBeTrue()->and($estado['etapas'][0]['concluida_por'])->toBe($this->colega->id)
        ->and($estado['estimativa_minutos'])->toBe(60);
});

it('cronometra no servidor acumula sessões e pausa na revisão sem duplicar tempo', function () {
    $a = assuntoColaboracaoTeste($this);
    $status = '/app/tarefas/'.$a->id.'/status';
    $url = '/app/tarefas/'.$a->id.'/produtividade';
    $service = app(\App\Services\Colaboracao\ProdutividadeTarefa::class);
    $this->travelTo(now()->startOfSecond());
    $this->actingAs($this->colega)->post($status, ['status' => 'em_andamento', 'versao' => versaoColaboracaoTeste($a)])->assertRedirect();
    $this->travel(65)->seconds();
    $this->actingAs($this->colega)->postJson($url, ['acao' => 'pausar', 'versao' => versaoColaboracaoTeste($a)])->assertOk();
    expect($service->estado($a)['segundos'])->toBe(65)->and($service->estado($a)['iniciado_em'])->toBeNull();
    $this->travel(5)->minutes();
    $this->actingAs($this->colega)->postJson($url, ['acao' => 'pausar', 'versao' => versaoColaboracaoTeste($a)])->assertOk();
    $this->actingAs($this->colega)->postJson($url, ['acao' => 'iniciar', 'versao' => versaoColaboracaoTeste($a)])->assertOk();
    $this->actingAs($this->colega)->postJson($url, ['acao' => 'iniciar', 'versao' => versaoColaboracaoTeste($a)])->assertOk();
    $this->travel(35)->seconds();
    $this->actingAs($this->colega)->postJson($status, ['status' => 'em_revisao', 'texto' => 'Parecer anexado.', 'versao' => versaoColaboracaoTeste($a)])->assertOk();
    $estado = $service->estado($a);
    expect($estado['segundos'])->toBe(100)->and($estado['sessoes'])->toBe(2)->and($estado['iniciado_em'])->toBeNull();
    $this->travelBack();
});

it('exige etapas concluídas na entrega e aceita retomada após ajustes', function () {
    $a = assuntoColaboracaoTeste($this);
    $url = '/app/tarefas/'.$a->id.'/produtividade';
    $status = '/app/tarefas/'.$a->id.'/status';
    $service = app(\App\Services\Colaboracao\ProdutividadeTarefa::class);
    $this->actingAs($this->dono)->postJson($url, ['acao' => 'planejar', 'etapas' => 'Conferir matrícula', 'versao' => versaoColaboracaoTeste($a)])->assertOk();
    $this->actingAs($this->colega)->post($status, ['status' => 'em_andamento', 'versao' => versaoColaboracaoTeste($a)])->assertRedirect();
    $this->actingAs($this->colega)->postJson($status, ['status' => 'em_revisao', 'texto' => 'Pronto', 'versao' => versaoColaboracaoTeste($a)])->assertUnprocessable()->assertJsonValidationErrors('etapas');
    expect($service->estado($a)['iniciado_em'])->not->toBeNull();
    $this->actingAs($this->colega)->postJson($url, ['acao' => 'marcar', 'etapa_id' => $service->estado($a)['etapas'][0]['id'], 'versao' => versaoColaboracaoTeste($a)])->assertOk();
    $this->actingAs($this->colega)->postJson($status, ['status' => 'em_revisao', 'texto' => 'Conferido', 'versao' => versaoColaboracaoTeste($a)])->assertOk();
    $this->actingAs($this->colega)->postJson($url, ['acao' => 'iniciar', 'versao' => versaoColaboracaoTeste($a)])->assertForbidden();
    $this->actingAs($this->dono)->postJson($status, ['status' => 'em_andamento', 'texto' => 'Confira o registro anterior', 'versao' => versaoColaboracaoTeste($a)])->assertOk();
    expect($service->estado($a)['iniciado_em'])->toBeNull();
    $this->actingAs($this->colega)->postJson($url, ['acao' => 'iniciar', 'versao' => versaoColaboracaoTeste($a)])->assertOk();
});

it('barra produtividade de leitura colega não responsável e outra conta', function () {
    $a = assuntoColaboracaoTeste($this, ['responsavel_id' => $this->dono->id]);
    $url = '/app/tarefas/'.$a->id.'/produtividade';
    $dados = ['acao' => 'planejar', 'etapas' => 'Etapa indevida', 'versao' => versaoColaboracaoTeste($a)];
    $this->actingAs($this->colega)->postJson($url, $dados)->assertForbidden();
    $this->actingAs(User::factory()->create())->postJson($url, $dados)->assertNotFound();
    $this->membro->update(['papel' => 'leitura']);
    $this->actingAs($this->colega)->postJson($url, $dados)->assertForbidden();
    expect($a->registros()->where('tipo', 'produtividade')->count())->toBe(0);
});

it('recusa versão antiga e etapa de outra tarefa', function () {
    $a = assuntoColaboracaoTeste($this);
    $url = '/app/tarefas/'.$a->id.'/produtividade';
    $antiga = versaoColaboracaoTeste($a);
    $this->actingAs($this->colega)->post('/app/tarefas/'.$a->id.'/status', ['status' => 'em_andamento', 'versao' => $antiga])->assertRedirect();
    $this->postJson($url, ['acao' => 'pausar', 'versao' => $antiga])->assertUnprocessable()->assertJsonValidationErrors('versao');
    $this->postJson($url, ['acao' => 'marcar', 'etapa_id' => (string) \Illuminate\Support\Str::uuid(), 'versao' => versaoColaboracaoTeste($a)])->assertNotFound();
});

it('pausa o tempo ao redistribuir e ao cancelar a tarefa', function () {
    $a = assuntoColaboracaoTeste($this);
    $service = app(\App\Services\Colaboracao\ProdutividadeTarefa::class);
    $this->actingAs($this->colega)->post('/app/tarefas/'.$a->id.'/status', ['status' => 'em_andamento', 'versao' => versaoColaboracaoTeste($a)])->assertRedirect();
    $this->actingAs($this->dono)->patchJson('/app/tarefas/'.$a->id, ['titulo' => $a->titulo, 'responsavel_id' => $this->dono->id, 'prioridade' => 'normal', 'versao' => versaoColaboracaoTeste($a)])->assertOk();
    expect($service->estado($a)['iniciado_em'])->toBeNull();
    $this->postJson('/app/tarefas/'.$a->id.'/produtividade', ['acao' => 'iniciar', 'versao' => versaoColaboracaoTeste($a)])->assertOk();
    $this->postJson('/app/tarefas/'.$a->id.'/status', ['status' => 'cancelada', 'versao' => versaoColaboracaoTeste($a)])->assertOk();
    expect($service->estado($a)['iniciado_em'])->toBeNull();
});

it('valida o tamanho do plano e mantém o texto das etapas escapado', function () {
    $a = assuntoColaboracaoTeste($this);
    $url = '/app/tarefas/'.$a->id.'/produtividade';
    $this->actingAs($this->dono)->postJson($url, ['acao' => 'planejar', 'etapas' => implode("\n", array_fill(0, 31, 'Etapa')), 'versao' => versaoColaboracaoTeste($a)])->assertUnprocessable();
    $this->postJson($url, ['acao' => 'planejar', 'etapas' => '<img src=x onerror=alert(1)>', 'estimativa_minutos' => 0, 'versao' => versaoColaboracaoTeste($a)])->assertUnprocessable();
    $this->postJson($url, ['acao' => 'planejar', 'etapas' => '<img src=x onerror=alert(1)>', 'versao' => versaoColaboracaoTeste($a)])->assertOk();
    $this->get('/app/tarefas/'.$a->id)->assertOk()->assertSee('&lt;img src=x onerror=alert(1)&gt;', false)->assertDontSee('<img src=x', false);
});
