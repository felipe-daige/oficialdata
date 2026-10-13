<?php

// tests/Feature/Whatsapp/IniciarConversaLeadTest.php
use App\Models\ContatoMarketing;
use App\Models\User;
use App\Models\WhatsappConversa;
use App\Models\WhatsappMensagem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

beforeEach(function () {
    // `base_url` explícito: sem ele o `Http::baseUrl('')` do EvolutionWhatsappService monta uma
    // URL relativa e o `Http::fake` não casa padrão nenhum.
    config([
        'services.evolution.base_url' => 'http://evolution-api:8080',
        'services.evolution.instance' => 'Instancia Teste',
        'services.evolution.api_key' => 'chave-de-teste',
    ]);

    $this->marketing = User::factory()->create(['perfil' => User::PERFIL_MARKETING, 'is_admin' => false]);

    $this->lead = User::factory()->create([
        'is_admin' => false,
        'perfil' => User::PERFIL_CLIENTE,
        'name' => 'Joana',
        'sobrenome' => 'Prado',
        'telefone' => '(67) 99123-4567',
    ]);
});

// 🔴 Underivável de propósito: o telefone canônico do lead é `67991234567`, e
// `"55{$telefone}@s.whatsapp.net"` monta EXATAMENTE `5567991234567@s.whatsapp.net` — um jid
// default nesse formato deixava a asserção "a conversa é chaveada pelo jid do PROVEDOR" incapaz
// de falhar até para um controller que monta o jid na marra em vez de usar o que a Evolution
// devolveu. `@lid` nunca é derivável do telefone (é o identificador que o WhatsApp usa quando o
// contato não expõe número), então só passa quem realmente leu `key.remoteJid` da resposta.
const JID_EVOLUTION_PADRAO = '211478523690147@lid';

/** A Evolution responde com o jid que ELA normalizou — é ele que vira `remote_jid`. */
function respostaEvolution(string $jid = JID_EVOLUTION_PADRAO, string $id = 'MSG-1'): void
{
    Http::fake([
        '*/message/sendText/*' => Http::response(['key' => ['remoteJid' => $jid, 'id' => $id]], 200),
    ]);
}

it('envia a primeira mensagem, cria a conversa e registra o contato', function () {
    respostaEvolution();

    actingAs($this->marketing)
        ->post("/app/whatsapp/lead/{$this->lead->id}/iniciar", ['corpo' => 'Oi Joana, aqui é a equipe OficialData.'])
        ->assertRedirect();

    $conversa = WhatsappConversa::first();

    expect($conversa)->not->toBeNull();
    // A prova real do contrato: o `remote_jid` é EXATAMENTE o que a origem devolveu, não algo
    // remontado localmente a partir do telefone — os dois nunca poderiam coincidir aqui.
    expect($conversa->remote_jid)->toBe(JID_EVOLUTION_PADRAO);
    expect($conversa->lead_user_id)->toBe($this->lead->id);
    expect($conversa->telefone_e164)->toBe('67991234567');
    expect($conversa->atribuido_a)->toBe($this->marketing->id);
    expect((int) $conversa->nao_lidas)->toBe(0);

    $mensagem = WhatsappMensagem::first();
    expect($mensagem->corpo)->toBe('Oi Joana, aqui é a equipe OficialData.');
    expect($mensagem->direcao)->toBe('enviada');
    expect((bool) $mensagem->from_me)->toBeTrue();
    expect($mensagem->enviada_por)->toBe($this->marketing->id);

    $contato = ContatoMarketing::first();
    expect($contato->user_id)->toBe($this->lead->id);
    expect($contato->canal)->toBe('whatsapp');
    expect($contato->resultado)->toBe('pendente');
    expect($contato->autor_id)->toBe($this->marketing->id);
    expect($contato->proximo_contato_em)->toBeNull();

    // Http::assertSent: ninguém checava o que de fato saiu para o provedor — só o que voltou.
    // O `number` tem de ser o telefone do lead COM código do país: este teste afirmava
    // `67991234567` (o canônico cru) e passava, porque era exatamente o que o código fazia — e a
    // Evolution devolvia 400 `exists:false` em cima disso. Ver `EvolutionWhatsappService::destino()`
    // e `tests/Feature/Whatsapp/DestinoEnvioTest.php`.
    Http::assertSent(function (\Illuminate\Http\Client\Request $request) {
        if (! str_contains($request->url(), '/message/sendText/')) {
            return false;
        }

        return ($request['number'] ?? null) === '5567991234567';
    });
});

it('não manda a boas-vindas duas vezes quando o botão é clicado de novo', function () {
    // 🔴 Bug de PRODUÇÃO, 2026-09-24 20:30:57 e 20:30:59: o lead 582 recebeu a mesma mensagem
    // duas vezes. Este teste existia e afirmava o CONTRÁRIO ("reusa a conversa e grava as duas
    // mensagens") — descrevia o que o código fazia, não o que devia fazer.
    //
    // ⚠️ Trava de botão no front NÃO resolveria: os dois POSTs vieram com 2s de intervalo e o
    // primeiro já tinha terminado (1,39s). Não foi clique duplo, foi clicar, esperar e clicar de
    // novo — nenhum mutex pega isso. A guarda é de ESTADO: quem já tem conversa já foi abordado,
    // e "iniciar" deixou de ser a operação certa.
    Http::fake([
        '*/message/sendText/*' => Http::sequence()
            ->push(['key' => ['remoteJid' => '5567991234567@s.whatsapp.net', 'id' => 'MSG-1']], 200)
            ->push(['key' => ['remoteJid' => '5567991234567@s.whatsapp.net', 'id' => 'MSG-2']], 200),
    ]);

    actingAs($this->marketing)->post("/app/whatsapp/lead/{$this->lead->id}/iniciar", ['corpo' => 'Primeira']);
    actingAs($this->marketing)->post("/app/whatsapp/lead/{$this->lead->id}/iniciar", ['corpo' => 'Segunda']);

    expect(WhatsappConversa::count())->toBe(1);
    expect(WhatsappMensagem::count())->toBe(1);
    expect(WhatsappMensagem::first()->corpo)->toBe('Primeira');
    expect(ContatoMarketing::count())->toBe(1);

    // Uma chamada só à origem: a segunda nem chega a gastar envio.
    Http::assertSentCount(1);
});

it('a segunda tentativa leva para a conversa, avisando que já foi abordado', function () {
    // Recusar em silêncio deixaria a pessoa sem saber se mandou ou não, e clicando de novo. O
    // destino certo é a thread, onde ela vê a mensagem que já saiu.
    respostaEvolution();

    actingAs($this->marketing)->post("/app/whatsapp/lead/{$this->lead->id}/iniciar", ['corpo' => 'Primeira']);

    $conversa = WhatsappConversa::first();

    actingAs($this->marketing)
        ->post("/app/whatsapp/lead/{$this->lead->id}/iniciar", ['corpo' => 'Segunda'])
        ->assertRedirect(route('app.whatsapp.index', ['conversa' => $conversa->id]))
        ->assertSessionHas('aviso');
});

it('não rouba o dono de uma conversa que outro agente já assumiu', function () {
    // A conversa já existe, atribuída a OUTRO agente (A). Um segundo agente (B) manda a
    // "primeira mensagem" do painel de lead pra essa mesma pessoa — o claim implícito
    // (`?: $ator->id`) não pode sobrescrever quem já é dono.
    $agenteA = User::factory()->create(['perfil' => User::PERFIL_MARKETING, 'is_admin' => false]);
    $agenteB = User::factory()->create(['perfil' => User::PERFIL_MARKETING, 'is_admin' => false]);

    $conversa = WhatsappConversa::create([
        'instance' => 'Instancia Teste',
        'remote_jid' => JID_EVOLUTION_PADRAO,
        'telefone_e164' => '67991234567',
        'lead_user_id' => $this->lead->id,
        'canal' => 'comercial',
        'status' => 'aberta',
        'nao_lidas' => 0,
        'atribuido_a' => $agenteA->id,
    ]);

    respostaEvolution();

    actingAs($agenteB)->post("/app/whatsapp/lead/{$this->lead->id}/iniciar", ['corpo' => 'Oi de novo']);

    expect($conversa->fresh()->atribuido_a)->toBe($agenteA->id);
});

it('preserva `nao_lidas` de uma conversa existente ao reusar', function () {
    // Mesma classe de bug do incidente de 2026-09-22 (memory
    // feedback_worker_e_container_recreate): objeto recém-instanciado sem o campo explícito
    // grava NULL numa coluna NOT NULL. Aqui a conversa NÃO é nova — `nao_lidas` tem valor
    // real (mensagens não lidas de antes) e não pode ser zerado por este envio.
    WhatsappConversa::create([
        'instance' => 'Instancia Teste',
        'remote_jid' => JID_EVOLUTION_PADRAO,
        'telefone_e164' => '67991234567',
        'lead_user_id' => $this->lead->id,
        'canal' => 'comercial',
        'status' => 'aberta',
        'nao_lidas' => 7,
        'atribuido_a' => $this->marketing->id,
    ]);

    respostaEvolution();

    actingAs($this->marketing)->post("/app/whatsapp/lead/{$this->lead->id}/iniciar", ['corpo' => 'Oi de novo']);

    expect((int) WhatsappConversa::first()->nao_lidas)->toBe(7);
});

it('não persiste nada quando o envio não é confirmado pela origem', function () {
    // Sem `key.remoteJid` não há como saber em que conversa a mensagem caiu — gravar um jid
    // montado por nós criaria uma conversa órfã que o webhook jamais casaria.
    Http::fake(['*/message/sendText/*' => Http::response(['status' => 'error'], 500)]);

    actingAs($this->marketing)
        ->post("/app/whatsapp/lead/{$this->lead->id}/iniciar", ['corpo' => 'Oi'])
        ->assertSessionHasErrors('corpo');

    expect(WhatsappConversa::count())->toBe(0);
    expect(WhatsappMensagem::count())->toBe(0);
    expect(ContatoMarketing::count())->toBe(0);
});

it('recusa lead sem telefone em forma brasileira e não chama a origem', function () {
    Http::fake();

    $semTelefone = User::factory()->create([
        'is_admin' => false,
        'perfil' => User::PERFIL_CLIENTE,
        'telefone' => '123',
    ]);

    actingAs($this->marketing)
        ->post("/app/whatsapp/lead/{$semTelefone->id}/iniciar", ['corpo' => 'Oi'])
        ->assertSessionHasErrors('corpo');

    Http::assertNothingSent();
    expect(WhatsappConversa::count())->toBe(0);
});

it('recusa lead com telefone vazio e não chama a origem', function () {
    // `RegraTelefoneBr::validate()` retorna cedo em `blank($value)` sem falhar — ela só valida
    // formato, a obrigatoriedade é do `required` do formulário. Aqui não há formulário: o
    // telefone vem do cadastro, e `TelefoneBr::canonico('')` continua vazio, que a regra
    // deixaria passar sem o check explícito. Sem ele o vazio chegava até
    // `EvolutionWhatsappService::enviarTexto('')` — chamada paga na Evolution. `''` porque
    // `telefone` é `NOT NULL` no schema — `null` estoura a constraint antes de a rota rodar.
    Http::fake();

    $semTelefone = User::factory()->create([
        'is_admin' => false,
        'perfil' => User::PERFIL_CLIENTE,
        'telefone' => '',
    ]);

    actingAs($this->marketing)
        ->post("/app/whatsapp/lead/{$semTelefone->id}/iniciar", ['corpo' => 'Oi'])
        ->assertSessionHasErrors('corpo');

    Http::assertNothingSent();
    expect(WhatsappConversa::count())->toBe(0);
});

it('agente de whatsapp sem perfil de marketing não abre conversa com lead', function () {
    // `EnsureWhatsappAcesso` é mais largo que `EnsureMarketing`: cobre override por
    // `whatsapp_agentes`. Quem não pode ver a ficha do lead não pode abordá-lo.
    Http::fake();

    $agente = User::factory()->create(['is_admin' => false, 'perfil' => User::PERFIL_CLIENTE]);
    \App\Models\WhatsappAgente::create(['user_id' => $agente->id, 'ativo' => true]);

    actingAs($agente)
        ->post("/app/whatsapp/lead/{$this->lead->id}/iniciar", ['corpo' => 'Oi'])
        ->assertForbidden();

    Http::assertNothingSent();
});

it('responde 404 para lead que o marketing não pode ver', function () {
    Http::fake();

    $operador = User::factory()->create(['is_admin' => true]);

    actingAs($this->marketing)
        ->post("/app/whatsapp/lead/{$operador->id}/iniciar", ['corpo' => 'Oi'])
        ->assertNotFound();
});

it('colaborador que não é dono da conta continua sendo o ATOR — abordagem e registro ficam nele, não no dono', function () {
    // `ResolveAccountContext` troca `Auth::user()` pelo DONO fora das rotas pessoais (whatsapp
    // não é uma delas) para compatibilizar código legado que usa `users.id` como tenant key. Se
    // `iniciarComLead()` regredisse de `$this->ator()` para `Auth::user()`, o gate interno
    // (`podeAcessarMarketing()`) recusaria com 403 — o DONO tem perfil cliente, não marketing —, e
    // NENHUM outro teste da suíte pegaria isso: todo `User::factory()` de marketing usado alhures
    // é dono da própria conta (ator === dono por construção do `EnsureEmpresaPropriaExists`).
    $dono = User::factory()->create(['is_admin' => false, 'perfil' => User::PERFIL_CLIENTE]);
    $membership = app(\App\Services\Accounts\AccountService::class)->ensureForOwner($dono);

    $agente = User::factory()->create(['is_admin' => false, 'perfil' => User::PERFIL_MARKETING]);
    \App\Models\AccountMember::create([
        'account_id' => $membership->account_id,
        'user_id' => $agente->id,
        'papel' => \App\Models\AccountMember::PAPEL_OPERADOR,
        'permissoes' => \App\Models\AccountMember::permissoesPadrao(\App\Models\AccountMember::PAPEL_OPERADOR),
        'entrou_em' => now(),
    ]);

    respostaEvolution();

    actingAs($agente)
        ->post("/app/whatsapp/lead/{$this->lead->id}/iniciar", ['corpo' => 'Oi Joana'])
        ->assertRedirect();

    $conversa = WhatsappConversa::first();
    expect($conversa)->not->toBeNull();
    expect($conversa->atribuido_a)->toBe($agente->id);

    $mensagem = WhatsappMensagem::first();
    expect($mensagem->enviada_por)->toBe($agente->id);

    $contato = ContatoMarketing::first();
    expect($contato->autor_id)->toBe($agente->id);
});
