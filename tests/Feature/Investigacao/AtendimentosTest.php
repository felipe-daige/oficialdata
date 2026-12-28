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

    $this->actingAs($this->admin)->get('/app/admin?fila=atendimentos')->assertOk()->assertSee('Atendimentos');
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
