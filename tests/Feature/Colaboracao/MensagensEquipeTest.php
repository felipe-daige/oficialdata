<?php

use App\Models\AccountMember;
use App\Models\ColaboracaoAssunto;
use App\Models\User;
use App\Services\Arquivos\ArquivoUsuarioService;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(SubscriptionPlanSeeder::class);
    [$this->dono, $this->colega, $this->membro] = contaComColaborador(['tarefas' => true]);
    $this->terceiro = User::factory()->create(['name' => 'Terceiro']);
    AccountMember::create(['account_id' => $this->membro->account_id, 'user_id' => $this->terceiro->id, 'papel' => 'operador', 'permissoes' => ['tarefas' => true], 'entrou_em' => now()]);
});

it('abre lista e canal geral sem criar assuntos nem marcar leitura no prefetch', function () {
    $this->actingAs($this->dono)->get('/app/mensagens')->assertOk()->assertSee('Mensagens')->assertSee('msg-busca');
    $this->actingAs($this->dono)->get('/app/mensagens?pessoa='.$this->colega->id.'&abrir=0')->assertOk()->assertSee('data-aberta="0"', false)->assertSee('Conversas pendentes');
    $this->getJson('/app/mensagens/dados')->assertOk()->assertJsonPath('contatos.0.nome', 'Geral da equipe')->assertJsonCount(3, 'contatos');
    expect(ColaboracaoAssunto::count())->toBe(0);
    $this->postJson('/app/mensagens', ['texto' => 'Olá equipe'])->assertCreated();
    $this->actingAs($this->colega)->withHeaders(['X-SPA-Prefetch' => '1', 'X-Mensagens-Leitura' => '1'])->getJson('/app/mensagens/dados')->assertOk();
    $this->assertDatabaseHas('colaboracao_avisos', ['user_id' => $this->colega->id, 'lido_em' => null]);
});

it('envia ao geral com autoria pessoal e avisos para membros ativos', function () {
    $this->actingAs($this->colega)->postJson('/app/mensagens', ['texto' => 'Reunião às 14h'])->assertCreated();
    $a = ColaboracaoAssunto::firstOrFail();
    expect($a->chat_chave)->toBe('geral')->and($a->registros()->first()->autor_id)->toBe($this->colega->id);
    $this->assertDatabaseHas('colaboracao_avisos', ['assunto_id' => $a->id, 'user_id' => $this->dono->id]);
    $this->assertDatabaseHas('colaboracao_avisos', ['assunto_id' => $a->id, 'user_id' => $this->terceiro->id]);
    $this->actingAs($this->terceiro)->getJson('/app/mensagens/dados')->assertJsonPath('registros.0.texto', 'Reunião às 14h')->assertJsonPath('contatos.0.nao_lidas', 1);
    $this->actingAs($this->terceiro)->withHeaders(['X-Mensagens-Leitura' => '1'])->getJson('/app/mensagens/dados')->assertJsonPath('contatos.0.nao_lidas', 0);
});

it('reutiliza o mesmo canal individual nas duas direções sem avisar terceiros', function () {
    $this->actingAs($this->colega)->postJson('/app/mensagens', ['pessoa' => $this->terceiro->id, 'texto' => 'Privado entre colegas'])->assertCreated();
    $this->actingAs($this->terceiro)->postJson('/app/mensagens', ['pessoa' => $this->colega->id, 'texto' => 'Resposta privada'])->assertCreated();
    expect(ColaboracaoAssunto::count())->toBe(1)->and(DB::table('colaboracao_avisos')->where('user_id', $this->dono->id)->count())->toBe(0);
    $this->actingAs($this->terceiro)->getJson('/app/mensagens/dados?pessoa='.$this->colega->id)->assertJsonCount(2, 'registros');
    $a = ColaboracaoAssunto::firstOrFail();
    $this->actingAs($this->dono)->get('/app/tarefas/'.$a->id)->assertNotFound();
    $this->getJson('/app/tarefas/resumo')->assertJsonPath('nao_lidos', 0);
    $this->get('/app/tarefas?aba=conversas')->assertDontSee('Privado entre colegas');
    $this->getJson('/app/mensagens/dados?pessoa='.$this->colega->id)->assertJsonCount(0, 'registros')->assertDontSee('Privado entre colegas');
    $this->postJson('/app/tarefas/'.$a->id.'/comentarios', ['texto' => 'Invadir'])->assertNotFound();
});

it('não permite editar nem enviar por endpoints legados do chat', function () {
    $this->actingAs($this->colega)->postJson('/app/mensagens', ['pessoa' => $this->terceiro->id, 'texto' => 'Primeira'])->assertCreated();
    $a = ColaboracaoAssunto::firstOrFail();
    $this->actingAs($this->colega)->patchJson('/app/tarefas/'.$a->id, ['titulo' => 'Alterado', 'prioridade' => 'normal', 'versao' => $a->registros()->max('id')])->assertForbidden();
    $this->actingAs($this->colega)->postJson('/app/tarefas/'.$a->id.'/comentarios', ['texto' => 'Menção externa', 'mencoes' => [$this->dono->id]])->assertForbidden();
    $this->actingAs($this->colega)->get('/app/tarefas/'.$a->id)->assertRedirect('/app/mensagens?pessoa='.$this->terceiro->id.'&abrir=1');
});

it('recusa conta alheia bloqueado removido e alvo próprio', function () {
    $outro = User::factory()->create();
    foreach ([$outro->id, $this->dono->id] as $id) {
        $this->actingAs($this->dono)->postJson('/app/mensagens', ['pessoa' => $id, 'texto' => 'Teste'])->assertNotFound();
    }
    $this->colega->update(['bloqueado_em' => now()]);
    $this->getJson('/app/mensagens/dados?pessoa='.$this->colega->id)->assertNotFound();
    $this->membro->delete();
    $this->postJson('/app/mensagens', ['pessoa' => $this->colega->id, 'texto' => 'Teste'])->assertNotFound();
});

it('revogação do módulo impede ler enviar e baixar', function () {
    $this->actingAs($this->dono)->postJson('/app/mensagens', ['pessoa' => $this->colega->id, 'texto' => 'Antes'])->assertCreated();
    $this->membro->update(['permissoes' => ['tarefas' => false]]);
    $this->actingAs($this->colega)->getJson('/app/mensagens/dados')->assertForbidden();
    $this->actingAs($this->colega)->postJson('/app/mensagens', ['texto' => 'Não permitido'])->assertForbidden();
});

it('acesso de leitura vê geral mas não envia', function () {
    $this->actingAs($this->dono)->postJson('/app/mensagens', ['texto' => 'Aviso'])->assertCreated();
    $this->membro->update(['papel' => 'leitura']);
    $this->actingAs($this->colega)->get('/app/mensagens')->assertOk()->assertSee('Seu acesso permite ler')->assertDontSee('data-msg-form', false);
    $this->actingAs($this->colega)->getJson('/app/mensagens/dados')->assertOk()->assertJsonPath('registros.0.texto', 'Aviso');
    $this->actingAs($this->colega)->postJson('/app/mensagens', ['texto' => 'Tentativa'])->assertForbidden();
});

it('anexo individual só baixa pelos participantes e fica fora da central compartilhada contando na quota', function () {
    Storage::fake('local');
    $this->actingAs($this->colega)->post('/app/mensagens', ['pessoa' => $this->terceiro->id, 'texto' => 'Documento privado', 'anexos' => [UploadedFile::fake()->createWithContent('segredo.pdf', "%PDF-1.4\n".str_repeat('x', 10240))]], ['Accept' => 'application/json'])->assertCreated();
    $a = ColaboracaoAssunto::firstOrFail();
    $r = $a->registros()->firstOrFail();
    $path = $r->dados['anexos'][0];
    expect($path)->toContain('/mensagens-privadas/');
    $url = '/app/tarefas/'.$a->id.'/anexos/'.$r->id.'/0';
    $this->actingAs($this->colega)->get($url)->assertDownload('segredo.pdf');
    $this->actingAs($this->terceiro)->get($url)->assertDownload('segredo.pdf');
    $this->actingAs($this->dono)->get($url)->assertNotFound();
    $service = app(ArquivoUsuarioService::class);
    expect($service->listar($this->dono)->pluck('path')->contains($path))->toBeFalse();
    expect($service->resumo($this->dono)['usado_bytes'])->toBeGreaterThanOrEqual(10 * 1024);
    $id = rtrim(strtr(base64_encode($path), '+/', '-_'), '=');
    $this->get('/app/arquivos/'.$id.'/download')->assertNotFound();
});

it('pagina histórico sem perder mensagens e não marca como lidas as antigas não carregadas', function () {
    $this->actingAs($this->dono)->postJson('/app/mensagens', ['texto' => 'Inicial'])->assertCreated();
    $a = ColaboracaoAssunto::firstOrFail();
    for ($i = 1; $i <= 55; $i++) {
        $r = $a->registros()->create(['autor_id' => $this->dono->id, 'tipo' => 'comentario', 'texto' => 'Mensagem '.$i]);
        DB::table('colaboracao_avisos')->insert(['assunto_id' => $a->id, 'registro_id' => $r->id, 'user_id' => $this->colega->id, 'created_at' => now(), 'updated_at' => now()]);
    }
    $r = $this->actingAs($this->colega)->withHeaders(['X-Mensagens-Leitura' => '1'])->getJson('/app/mensagens/dados')->assertJsonCount(50, 'registros')->assertJsonPath('mais', true);
    expect(DB::table('colaboracao_avisos')->where('user_id', $this->colega->id)->whereNull('lido_em')->count())->toBe(6);
    $this->actingAs($this->colega)->getJson('/app/mensagens/dados?antes='.$r->json('registros.0.id'))->assertJsonCount(6, 'registros')->assertJsonPath('mais', false);
    $inicio = $a->registros()->min('id');
    $novas = $this->actingAs($this->colega)->getJson('/app/mensagens/dados?depois='.$inicio)->assertJsonCount(50, 'registros')->assertJsonPath('mais', true);
    $this->actingAs($this->colega)->getJson('/app/mensagens/dados?depois='.$novas->json('registros.49.id'))->assertJsonCount(5, 'registros')->assertJsonPath('mais', false);
});

it('novo membro vê geral existente e valida texto arquivos e pessoa', function () {
    $this->actingAs($this->dono)->postJson('/app/mensagens', ['texto' => 'Bem-vindos'])->assertCreated();
    $novo = User::factory()->create();
    AccountMember::create(['account_id' => $this->membro->account_id, 'user_id' => $novo->id, 'papel' => 'operador', 'permissoes' => ['tarefas' => true]]);
    $this->actingAs($novo)->getJson('/app/mensagens/dados')->assertJsonPath('registros.0.texto', 'Bem-vindos');
    $this->postJson('/app/mensagens', ['texto' => '  '])->assertUnprocessable();
    $this->postJson('/app/mensagens', ['texto' => str_repeat('a', 10001)])->assertUnprocessable();
    $this->postJson('/app/mensagens', ['pessoa' => 'inválida', 'texto' => 'oi'])->assertUnprocessable();
});

it('membro removido perde histórico da conta anterior e deixa de receber avisos do geral', function () {
    $this->actingAs($this->dono)->postJson('/app/mensagens', ['texto' => 'Geral anterior'])->assertCreated();
    $geral = ColaboracaoAssunto::firstOrFail();
    $this->actingAs($this->dono)->postJson('/app/mensagens', ['pessoa' => $this->colega->id, 'texto' => 'Individual anterior'])->assertCreated();
    $privado = ColaboracaoAssunto::latest('id')->firstOrFail();
    $this->membro->delete();
    $this->actingAs($this->colega)->get('/app/tarefas/'.$geral->id)->assertNotFound();
    $this->actingAs($this->colega)->get('/app/tarefas/'.$privado->id)->assertNotFound();
    $this->actingAs($this->colega)->getJson('/app/mensagens/dados')->assertJsonCount(0, 'registros');
    $this->actingAs($this->dono)->postJson('/app/mensagens', ['texto' => 'Depois da saída'])->assertCreated();
    $ultimo = $geral->registros()->latest('id')->firstOrFail();
    $this->assertDatabaseMissing('colaboracao_avisos', ['registro_id' => $ultimo->id, 'user_id' => $this->colega->id]);
});

it('confirma leitura de mensagens já carregadas sem buscar de novo o histórico nem marcar outra conversa', function () {
    $this->actingAs($this->dono)->postJson('/app/mensagens', ['texto' => 'Geral'])->assertCreated();
    $geral = ColaboracaoAssunto::firstOrFail();
    $idGeral = $geral->registros()->max('id');
    $this->actingAs($this->dono)->postJson('/app/mensagens', ['pessoa' => $this->colega->id, 'texto' => 'Individual'])->assertCreated();
    $privado = ColaboracaoAssunto::latest('id')->firstOrFail();
    $idPrivado = $privado->registros()->max('id');
    $this->actingAs($this->colega)->getJson('/app/mensagens/dados')->assertJsonPath('contatos.0.nao_lidas', 1);
    $url = '/app/mensagens/dados?'.http_build_query(['depois' => $idGeral, 'lidos' => [$idGeral, $idPrivado]]);
    $this->actingAs($this->colega)->withHeaders(['X-Mensagens-Leitura' => '1'])->getJson($url)->assertOk()
        ->assertJsonCount(0, 'registros')->assertJsonPath('contatos.0.nao_lidas', 0);
    $this->assertDatabaseHas('colaboracao_avisos', ['registro_id' => $idPrivado, 'user_id' => $this->colega->id, 'lido_em' => null]);
});

it('mede custo do envio e das atualizações em dados isolados', function () {
    $this->actingAs($this->dono);
    foreach (['envio', 'inicial', 'ocioso', 'compacto', 'compacto_leitura', 'envio_uuid'] as $cenario) {
        $cursorMedicao = str_starts_with($cenario, 'envio') ? 0 : ColaboracaoAssunto::first()->registros()->max('id');
        DB::flushQueryLog();
        DB::enableQueryLog();
        $inicio = hrtime(true);
        $resposta = str_starts_with($cenario, 'envio')
            ? $this->postJson('/app/mensagens', ['texto' => 'Medição isolada'] + ($cenario === 'envio_uuid' ? ['envio_id' => '42b3d59a-20f8-4902-8aab-43c48d2dbfd8'] : []))
            : $this->getJson('/app/mensagens/dados'.match ($cenario) {
                'ocioso' => '?depois='.$cursorMedicao,
                'compacto' => '?contatos=0&depois='.$cursorMedicao,
                'compacto_leitura' => '?contatos=0&depois='.$cursorMedicao.'&lidos[]='.$cursorMedicao.'&confirmar[]='.$cursorMedicao,
                default => '',
            }, $cenario === 'compacto_leitura' ? ['X-Mensagens-Leitura' => '1'] : []);
        $ms = (hrtime(true) - $inicio) / 1000000;
        $consultas = count(DB::getQueryLog());
        DB::disableQueryLog();
        $resposta->assertSuccessful();
        fwrite(STDERR, sprintf("CHAT %s: %.2f ms, %d consultas, %d bytes\n", $cenario, $ms, $consultas, strlen($resposta->getContent())));
    }
});

it('devolve confirmação completa e mantém autorização e leitura na resposta compacta', function () {
    $envio = $this->actingAs($this->dono)->postJson('/app/mensagens', ['pessoa' => $this->colega->id, 'texto' => '  <script>privado</script>  '])
        ->assertCreated()->assertJsonPath('registro.texto', '<script>privado</script>')->assertJsonPath('registro.propria', true);
    expect($envio->headers->get('Cache-Control'))->toContain('private', 'no-store');
    $id = $envio->json('id');
    expect($envio->json('registro.id'))->toBe($id);
    $resposta = $this->actingAs($this->colega)->getJson('/app/mensagens/dados?contatos=0&pessoa='.$this->dono->id)
        ->assertOk()->assertJsonCount(1, 'registros')->assertJsonMissingPath('contatos');
    expect($resposta->json('registros.0.texto'))->toBe($envio->json('registro.texto'));
    $this->assertDatabaseHas('colaboracao_avisos', ['registro_id' => $id, 'user_id' => $this->colega->id, 'lido_em' => null]);
    $this->actingAs($this->colega)->withHeaders(['X-Mensagens-Leitura' => '1'])->getJson('/app/mensagens/dados?contatos=0&pessoa='.$this->dono->id.'&depois='.$id.'&lidos[]='.$id)
        ->assertOk()->assertJsonCount(0, 'registros');
    expect(DB::table('colaboracao_avisos')->where('registro_id', $id)->value('lido_em'))->not->toBeNull();
    $this->actingAs($this->terceiro)->getJson('/app/mensagens/dados?contatos=0&pessoa='.$this->dono->id)->assertJsonCount(0, 'registros');
    $this->membro->update(['permissoes' => ['tarefas' => false]]);
    $this->actingAs($this->colega)->getJson('/app/mensagens/dados?contatos=0&pessoa='.$this->dono->id)->assertForbidden();
});

it('repetição do envio confirmado não duplica registro avisos ou anexos', function () {
    Storage::fake('local');
    $id = 'a21d278a-4af4-4e08-8463-34e8fbf31234';
    $enviar = fn () => $this->actingAs($this->colega)->post('/app/mensagens', [
        'pessoa' => $this->terceiro->id, 'texto' => 'Mesmo envio', 'envio_id' => $id,
        'anexos' => [UploadedFile::fake()->createWithContent('repetido.pdf', "%PDF-1.4\n")],
    ], ['Accept' => 'application/json'])->assertCreated();
    $primeiro = $enviar();
    $segundo = $enviar();
    expect($segundo->json('registro'))->toBe($primeiro->json('registro'));
    expect(ColaboracaoAssunto::first()->registros()->count())->toBe(1);
    expect(DB::table('colaboracao_avisos')->count())->toBe(1);
    expect(Storage::disk('local')->allFiles())->toHaveCount(1);
    $this->actingAs($this->terceiro)->postJson('/app/mensagens', ['pessoa' => $this->colega->id, 'texto' => 'Outro autor', 'envio_id' => $id])->assertCreated();
    expect(ColaboracaoAssunto::first()->registros()->count())->toBe(2);
});

it('confirma leitura só dos envios próprios no canal autorizado', function () {
    $envio = $this->actingAs($this->dono)->postJson('/app/mensagens', ['pessoa' => $this->colega->id, 'texto' => 'Confirmar leitura']);
    $id = $envio->json('id');
    $url = '/app/mensagens/dados?contatos=0&pessoa='.$this->colega->id.'&depois='.$id.'&confirmar[]='.$id;
    $this->actingAs($this->dono)->getJson($url)->assertJsonPath('confirmacoes.0.lida', false);
    $this->actingAs($this->colega)->withHeaders(['X-SPA-Prefetch' => '1', 'X-Mensagens-Leitura' => '1'])->getJson('/app/mensagens/dados?pessoa='.$this->dono->id)->assertOk();
    $this->flushHeaders();
    $this->actingAs($this->dono)->getJson($url)->assertJsonPath('confirmacoes.0.lida', false);
    $this->actingAs($this->colega)->withHeaders(['X-Mensagens-Leitura' => '1'])->getJson('/app/mensagens/dados?pessoa='.$this->dono->id)->assertOk();
    $this->flushHeaders();
    $this->actingAs($this->dono)->getJson($url)->assertJsonPath('confirmacoes.0.lida', true);
    $this->actingAs($this->terceiro)->getJson($url)->assertJsonCount(0, 'confirmacoes');
    $this->actingAs($this->dono)->getJson('/app/mensagens/dados?contatos=0&confirmar[]='.$id)->assertJsonCount(0, 'confirmacoes');
});

it('atualiza canais ainda vazios a partir do cursor zero e recebe a primeira mensagem', function () {
    foreach (['', '?pessoa='.$this->colega->id] as $destino) {
        $this->actingAs($this->dono)->getJson('/app/mensagens/dados'.$destino)->assertOk()->assertJsonCount(0, 'registros');
        $this->actingAs($this->dono)->getJson('/app/mensagens/dados?contatos=0&depois=0'.($destino ? '&pessoa='.$this->colega->id : ''))
            ->assertOk()->assertJsonCount(0, 'registros');
    }
    expect(ColaboracaoAssunto::count())->toBe(0);
    $this->actingAs($this->colega)->postJson('/app/mensagens', ['pessoa' => $this->dono->id, 'texto' => 'Primeira conversa'])->assertCreated();
    $this->actingAs($this->dono)->getJson('/app/mensagens/dados?contatos=0&depois=0&pessoa='.$this->colega->id)
        ->assertOk()->assertJsonCount(1, 'registros')->assertJsonPath('registros.0.texto', 'Primeira conversa');
    $this->actingAs($this->dono)->getJson('/app/mensagens/dados?contatos=0&depois=-1')->assertUnprocessable();
});

it('persiste citação e recusa referência de outra conversa ou conta', function () {
    $original = $this->actingAs($this->dono)->postJson('/app/mensagens', ['texto' => 'Mensagem original'])->assertCreated()->json('id');
    $this->actingAs($this->colega)->postJson('/app/mensagens', ['texto' => 'Resposta', 'resposta_id' => $original])
        ->assertCreated()->assertJsonPath('registro.citacao.id', $original)->assertJsonPath('registro.citacao.texto', 'Mensagem original');
    $this->actingAs($this->colega)->getJson('/app/mensagens/dados')->assertJsonPath('registros.1.citacao.id', $original);
    $this->actingAs($this->colega)->postJson('/app/mensagens', ['pessoa' => $this->dono->id, 'texto' => 'Outro canal', 'resposta_id' => $original])->assertUnprocessable()->assertJsonValidationErrors('resposta_id');
    $this->actingAs($this->colega)->postJson('/app/mensagens', ['texto' => 'Inexistente', 'resposta_id' => 99999999])->assertUnprocessable();
    $outro = User::factory()->create();
    $this->actingAs($outro)->postJson('/app/mensagens', ['texto' => 'Outra conta', 'resposta_id' => $original])->assertUnprocessable();
});

it('busca no histórico completo pagina literalmente e localiza contexto sem marcar leitura', function () {
    $primeira = $this->actingAs($this->dono)->postJson('/app/mensagens', ['texto' => 'Agulha %_ <script>alert(1)</script>'])->assertCreated()->json('id');
    $assunto = ColaboracaoAssunto::firstOrFail();
    for ($i = 0; $i < 80; $i++) {
        $assunto->registros()->create(['autor_id' => $this->dono->id, 'tipo' => 'comentario', 'texto' => "Agulha número $i", 'dados' => []]);
    }
    $this->actingAs($this->colega)->getJson('/app/mensagens/dados')->assertJsonMissing(['id' => $primeira]);
    $pagina = $this->withHeaders(['X-Mensagens-Leitura' => '1'])->getJson('/app/mensagens/dados?busca=AGULHA')->assertOk()->assertJsonCount(20, 'registros')->assertJsonPath('mais', true);
    $proxima = $this->actingAs($this->colega)->getJson('/app/mensagens/dados?busca=agulha&antes='.$pagina->json('registros.19.id'))->assertOk()->assertJsonCount(20, 'registros');
    expect(array_intersect(array_column($pagina->json('registros'), 'id'), array_column($proxima->json('registros'), 'id')))->toBe([]);
    $this->actingAs($this->colega)->getJson('/app/mensagens/dados?busca='.urlencode('%_'))->assertJsonCount(1, 'registros')->assertJsonPath('registros.0.id', $primeira);
    $this->actingAs($this->colega)->getJson('/app/mensagens/dados?busca=')->assertJsonCount(0, 'registros');
    $this->actingAs($this->colega)->getJson('/app/mensagens/dados?busca=inexistente')->assertJsonCount(0, 'registros');
    $this->actingAs($this->colega)->getJson('/app/mensagens/dados?localizar='.$primeira)->assertOk()->assertJsonPath('alvo', $primeira)->assertJsonCount(26, 'registros')->assertJsonPath('registros.0.id', $primeira);
    $this->assertDatabaseHas('colaboracao_avisos', ['registro_id' => $primeira, 'user_id' => $this->colega->id, 'lido_em' => null]);
    $this->actingAs($this->colega)->getJson('/app/mensagens/dados?pessoa='.$this->dono->id.'&busca=Agulha')->assertJsonCount(0, 'registros');
    $this->actingAs($this->colega)->getJson('/app/mensagens/dados?pessoa='.$this->dono->id.'&localizar='.$primeira)->assertNotFound();
    $outro = User::factory()->create();
    $this->actingAs($outro)->getJson('/app/mensagens/dados?busca=Agulha')->assertOk()->assertJsonCount(0, 'registros');
    $this->actingAs($outro)->getJson('/app/mensagens/dados?localizar='.$primeira)->assertNotFound();
    $this->membro->update(['permissoes' => ['tarefas' => false]]);
    $this->actingAs($this->colega)->getJson('/app/mensagens/dados?busca=Agulha')->assertForbidden();
    $this->actingAs($this->colega)->getJson('/app/mensagens/dados?localizar='.$primeira)->assertForbidden();
});
