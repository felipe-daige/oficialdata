<?php

use App\Mail\SupportTicket;
use App\Models\ConsultaLote;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

const ATENDIMENTOS = '/app/suporte/atendimentos';

beforeEach(function () {
    Http::preventStrayRequests();
    Mail::fake();
    Storage::fake('local');
    $this->cliente = User::factory()->create();
    $this->admin = User::factory()->create(['is_admin' => true]);
});

it('registra, responde e resolve um atendimento com anexo privado', function () {
    $aberto = $this->actingAs($this->cliente)->withHeader('Accept', 'application/json')->post(ATENDIMENTOS, [
        'categoria' => 'duvida', 'assunto' => 'Cota de Hoje', 'mensagem' => 'Preciso de ajuda.',
        'anexo' => UploadedFile::fake()->create('consulta.pdf', 20, 'application/pdf'),
    ])->assertCreated()->assertJsonPath('status', 'em_andamento');
    $id = $aberto->json('id');
    $anexo = $aberto->json('mensagens.0.anexo_url');
    Mail::assertQueued(SupportTicket::class);
    $this->get($anexo)->assertDownload('consulta.pdf');

    $outro = User::factory()->create();
    $this->actingAs($outro)->getJson(ATENDIMENTOS.'/'.$id)->assertNotFound();
    $this->getJson($anexo)->assertNotFound();
    $this->getJson('/app/admin/atendimentos')->assertForbidden();
    $this->postJson(ATENDIMENTOS.'/'.$id.'/resolver')->assertNotFound();
    $this->postJson(ATENDIMENTOS.'/'.$id.'/respostas', ['mensagem' => 'Invasão.'])->assertNotFound();
    $this->postJson('/app/admin/atendimentos/'.$id.'/respostas', ['mensagem' => 'Invasão.'])->assertForbidden();
    $this->getJson(str_replace('/app/suporte/', '/app/admin/', $anexo))->assertForbidden();
    // O número do anexo de outra conversa não abre por dentro da própria.
    $proprio = $this->postJson(ATENDIMENTOS, ['categoria' => 'duvida', 'assunto' => 'Outro', 'mensagem' => 'Oi.'])->json('id');
    $this->getJson(preg_replace('~atendimentos/\d+~', 'atendimentos/'.$proprio, $anexo))->assertNotFound();
    $this->getJson(ATENDIMENTOS)->assertJsonCount(1, 'itens');

    $this->actingAs($this->admin)->get('/app/admin?fila=atendimentos')->assertOk()->assertSee('data-admin-atendimentos', false);
    $this->postJson('/app/admin/atendimentos/'.$id.'/respostas', ['mensagem' => 'Verificamos a cota.'])
        ->assertOk()->assertJsonPath('status', 'respondemos')->assertJsonPath('mensagens.1.equipe', true)
        ->assertJsonPath('conta', trim($this->cliente->name.' '.$this->cliente->sobrenome));
    Mail::assertQueued(SupportTicket::class, fn ($mail) => $mail->hasTo($this->cliente->email));

    $this->actingAs($this->cliente)->getJson(ATENDIMENTOS)->assertJsonPath('respondemos', 1);
    $this->postJson(ATENDIMENTOS.'/'.$id.'/respostas', ['mensagem' => 'Entendi.'])
        ->assertOk()->assertJsonPath('status', 'em_andamento');
    $this->postJson(ATENDIMENTOS.'/'.$id.'/resolver')->assertOk()->assertJsonPath('status', 'resolvido');
    $this->getJson(ATENDIMENTOS.'?resolvidos=1')->assertJsonCount(1, 'itens')->assertJsonPath('respondemos', 0);
    $this->postJson(ATENDIMENTOS.'/'.$id.'/respostas', ['mensagem' => 'Mensagem tardia.'])->assertConflict();
});

it('recusa a consulta de outra conta e extensão de anexo fora da lista', function () {
    $outro = User::factory()->create();
    $lote = ConsultaLote::create(['user_id' => $outro->id, 'tab_id' => 'teste', 'status' => 'pendente', 'total_participantes' => 1]);
    $dados = ['categoria' => 'duvida', 'assunto' => 'Consulta', 'mensagem' => 'Verificar consulta.'];
    $this->actingAs($this->cliente)->postJson(ATENDIMENTOS, $dados + ['consulta_lote_id' => $lote->id])
        ->assertUnprocessable()->assertJsonValidationErrors('consulta_lote_id');
    $this->withHeader('Accept', 'application/json')->post(ATENDIMENTOS, $dados + ['anexo' => UploadedFile::fake()->create('teste.html', 2, 'text/html')])
        ->assertUnprocessable()->assertJsonValidationErrors('anexo');
    foreach ([
        UploadedFile::fake()->create('grande.pdf', 10241, 'application/pdf'),
        UploadedFile::fake()->create('pagina.html', 2, 'application/pdf'),
    ] as $arquivo) {
        $this->post(ATENDIMENTOS, $dados + ['anexo' => $arquivo])->assertUnprocessable()->assertJsonValidationErrors('anexo');
    }
    Mail::assertNothingQueued();
});

it('monta a fila de Hoje com quem espera há mais tempo em cima e registra quem resolveu', function () {
    $this->travelTo(\Carbon\CarbonImmutable::parse('2026-12-27 13:12:00', 'UTC'));
    $dados = ['categoria' => 'problema_tecnico', 'mensagem' => 'Não chegou.'];
    $antigo = $this->actingAs($this->cliente)->postJson(ATENDIMENTOS, $dados + ['assunto' => 'Antigo'])->json('id');
    $this->travel(2)->hours();
    $novo = $this->postJson(ATENDIMENTOS, $dados + ['assunto' => 'Novo'])->assertJsonPath('tipo', 'Problema')->json('id');
    $this->travel(1)->hours();
    // Escrever de novo não zera a espera.
    $this->postJson(ATENDIMENTOS.'/'.$antigo.'/respostas', ['mensagem' => 'Alguém?'])->assertOk();

    $this->actingAs($this->admin)->get('/app/admin')->assertOk()->assertSee('2 Atendimentos')->assertSee('Responder');
    $this->getJson('/app/admin/atendimentos?esperando=1')->assertOk()->assertJsonPath('total', 2)
        ->assertJsonPath('itens.0.id', $antigo)->assertJsonPath('itens.0.espera', 'Esperando há 3 h')
        ->assertJsonPath('itens.1.espera', 'Esperando há 1 h');
    $this->postJson('/app/admin/atendimentos/'.$antigo.'/respostas', ['mensagem' => 'Vendo.'])
        ->assertJsonPath('aberto', 'hoje às 10:12');
    $this->getJson('/app/admin/atendimentos?esperando=1')->assertJsonPath('total', 1)->assertJsonPath('itens.0.id', $novo);
    $this->postJson('/app/admin/atendimentos/'.$novo.'/resolver')
        ->assertJsonPath('resolvido_por', $this->admin->name)->assertJsonPath('resolvido_em', 'hoje às 13:12');
    $this->actingAs($this->cliente)->getJson(ATENDIMENTOS.'/'.$novo)->assertJsonPath('resolvido_por', 'Suporte OficialData');
});

it('lista todos os atendimentos no admin com situação, busca e o mais antigo esperando em cima', function () {
    $this->travelTo(\Carbon\CarbonImmutable::parse('2026-12-27 13:00:00', 'UTC'));
    $this->cliente->forceFill(['name' => 'Marina', 'sobrenome' => 'Costa', 'email' => 'marina@exemplo.test'])->save();
    $dados = ['categoria' => 'duvida', 'mensagem' => 'Oi.'];
    $antigo = $this->actingAs($this->cliente)->postJson(ATENDIMENTOS, $dados + ['assunto' => 'Matrícula Antiga'])->json('id');
    $this->travel(1)->hours();
    $novo = $this->postJson(ATENDIMENTOS, $dados + ['assunto' => 'Certidão Nova'])->json('id');
    $resolvido = $this->postJson(ATENDIMENTOS, $dados + ['assunto' => 'Já Resolvido'])->json('id');
    $this->postJson(ATENDIMENTOS.'/'.$resolvido.'/resolver')->assertOk();
    $tela = route('app.admin.atendimentos.index', [], false);

    $this->get($tela)->assertForbidden();
    $this->actingAs($this->admin)->get('/app/admin')->assertSee($tela.'?situacao=todos', false);
    $this->get($tela)->assertOk()->assertSeeInOrder(['Em Andamento', 'Respondemos', 'Resolvido', 'Todos'])
        ->assertSeeInOrder(['Matrícula Antiga', 'Certidão Nova'])->assertDontSee('Já Resolvido');
    $this->get($tela.'?situacao=todos')->assertSeeInOrder(['Matrícula Antiga', 'Certidão Nova', 'Já Resolvido']);
    $this->get($tela.'?situacao=resolvido')->assertSee('Já Resolvido')->assertDontSee('Matrícula Antiga');

    foreach (['Certidão', 'nº '.$novo, '#'.$novo] as $busca) {
        $this->get($tela.'?q='.urlencode($busca))->assertSee('Certidão Nova')->assertDontSee('Matrícula Antiga');
    }
    foreach (['Marina Costa', 'marina@exemplo'] as $busca) {
        $this->get($tela.'?q='.urlencode($busca))->assertSee('Matrícula Antiga')->assertSee('Certidão Nova');
    }
    $this->get($tela.'?q=%25')->assertSee('Nenhum atendimento encontrado');
    expect($antigo)->toBeLessThan($novo);
});

it('apaga os anexos e o texto do Suporte quando a conta é anonimizada', function (string $caminho) {
    $abrir = fn (User $quem) => $this->actingAs($quem)->withHeader('Accept', 'application/json')->post(ATENDIMENTOS, [
        'categoria' => 'duvida', 'assunto' => 'Anexo', 'mensagem' => 'Segue.',
        'anexo' => UploadedFile::fake()->create('rg.pdf', 5, 'application/pdf'),
    ])->assertCreated();
    $abrir($this->cliente);
    $outro = User::factory()->create();
    $abrir($outro);
    [$dele, $doOutro] = \App\Models\SuporteMensagem::orderBy('id')->pluck('anexo')->all();
    Storage::disk('local')->assertExists([$dele, $doOutro]);
    $antes = \App\Models\SuporteAtendimento::orderBy('id')->first()->only('categoria', 'status', 'created_at', 'updated_at');

    if ($caminho === 'admin') {
        app(\App\Services\Admin\AdminAcaoService::class)->anonimizarUsuario($this->admin, $this->cliente, 'Pedido do titular.');
    } else {
        $this->cliente->forceFill(['deletion_requested_at' => now()->subDay()])->save();
        $this->artisan('lgpd:processar-exclusoes --force')->assertExitCode(0);
    }

    Storage::disk('local')->assertMissing($dele);
    Storage::disk('local')->assertExists($doOutro);
    expect(\App\Models\SuporteMensagem::orderBy('id')->pluck('anexo')->all())->toBe([null, $doOutro])
        ->and(\App\Models\SuporteMensagem::orderBy('id')->value('anexo_nome'))->toBeNull()
        ->and(\App\Models\SuporteAtendimento::orderBy('id')->pluck('assunto')->all())->toBe(['Removido a Pedido do Titular', 'Anexo'])
        ->and(\App\Models\SuporteMensagem::orderBy('id')->pluck('texto')->all())->toBe(['Removido a Pedido do Titular', 'Segue.'])
        ->and(\App\Models\SuporteAtendimento::orderBy('id')->first()->only('categoria', 'status', 'created_at', 'updated_at'))->toEqual($antes);
})->with(['admin', 'comando']);
