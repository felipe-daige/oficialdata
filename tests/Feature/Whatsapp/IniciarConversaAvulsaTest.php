<?php

// tests/Feature/Whatsapp/IniciarConversaAvulsaTest.php
//
// `POST /app/whatsapp/iniciar` — a primeira mensagem para um número que não é lead de ninguém.
// O caminho que já existia (`/lead/{id}/iniciar`) exige um cadastro de lead; este cobre o pedido
// real: "quero falar com alguém que nunca conversou comigo e não está salvo".
use App\Models\ContatoMarketing;
use App\Models\User;
use App\Models\WhatsappAgente;
use App\Models\WhatsappConversa;
use App\Models\WhatsappMensagem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

beforeEach(function () {
    config([
        'services.evolution.base_url' => 'http://evolution-api:8080',
        'services.evolution.instance' => 'Instancia Teste',
        'services.evolution.api_key' => 'chave-de-teste',
    ]);

    $this->marketing = User::factory()->create(['perfil' => User::PERFIL_MARKETING, 'is_admin' => false]);
});

// Underivável do telefone de propósito (mesmo motivo do IniciarConversaLeadTest): só passa quem
// grava o `key.remoteJid` que a origem devolveu, nunca um jid remontado a partir do número.
const JID_AVULSO = '447722119900364@lid';

/** Os dois passos do caminho feliz: o número existe, e o envio é confirmado. */
function origemAceita(string $jid = JID_AVULSO, string $id = 'MSG-A1'): void
{
    Http::fake([
        '*/chat/whatsappNumbers/*' => Http::response([
            ['jid' => '5531988887777@s.whatsapp.net', 'exists' => true, 'number' => '5531988887777'],
        ], 200),
        '*/message/sendText/*' => Http::response(['key' => ['remoteJid' => $jid, 'id' => $id]], 200),
    ]);
}

it('abre conversa com um número que nunca falou com a gente', function () {
    origemAceita();

    actingAs($this->marketing)
        ->postJson('/app/whatsapp/iniciar', [
            'telefone' => '(31) 98888-7777',
            'corpo' => 'Oi, aqui é a equipe OficialData.',
        ])
        ->assertOk();

    $conversa = WhatsappConversa::first();

    expect($conversa)->not->toBeNull();
    expect($conversa->remote_jid)->toBe(JID_AVULSO);
    expect($conversa->telefone_e164)->toBe('31988887777');
    expect($conversa->atribuido_a)->toBe($this->marketing->id);
    expect((int) $conversa->nao_lidas)->toBe(0);

    $mensagem = WhatsappMensagem::first();
    expect($mensagem->corpo)->toBe('Oi, aqui é a equipe OficialData.');
    expect($mensagem->remote_message_id)->toBe('MSG-A1');
    expect($mensagem->enviada_por)->toBe($this->marketing->id);
});

it('devolve o id da conversa para o painel abrir', function () {
    origemAceita();

    $resposta = actingAs($this->marketing)
        ->postJson('/app/whatsapp/iniciar', ['telefone' => '31988887777', 'corpo' => 'Oi'])
        ->assertOk();

    expect($resposta->json('conversa_id'))->toBe(WhatsappConversa::first()->id);
});

it('guarda o nome digitado como apelido do contato', function () {
    // É o "salvar contato" possível: a agenda do aparelho não tem API de escrita (Baileys não
    // expõe), então o nome que o agente digita vira `apelido`, que é a fonte número 1 do
    // `WhatsappConversa::rotulo()` e aparece na lista, na thread e na busca.
    origemAceita();

    actingAs($this->marketing)
        ->postJson('/app/whatsapp/iniciar', [
            'telefone' => '31988887777',
            'corpo' => 'Oi',
            'apelido' => 'Beatriz da Padaria',
        ])
        ->assertOk();

    expect(WhatsappConversa::first()->apelido)->toBe('Beatriz da Padaria');
});

it('vincula lead, cliente e participante pelo telefone, sem ninguém apontar', function () {
    origemAceita();

    $lead = User::factory()->create([
        'is_admin' => false,
        'perfil' => User::PERFIL_CLIENTE,
        'name' => 'Beatriz',
        'sobrenome' => 'Nunes',
        'telefone' => '31988887777',
    ]);

    actingAs($this->marketing)
        ->postJson('/app/whatsapp/iniciar', ['telefone' => '(31) 98888-7777', 'corpo' => 'Oi'])
        ->assertOk();

    expect(WhatsappConversa::first()->lead_user_id)->toBe($lead->id);
});

it('registra a abordagem no marketing quando o número é de um lead', function () {
    origemAceita();

    $lead = User::factory()->create([
        'is_admin' => false,
        'perfil' => User::PERFIL_CLIENTE,
        'telefone' => '31988887777',
    ]);

    actingAs($this->marketing)
        ->postJson('/app/whatsapp/iniciar', ['telefone' => '31988887777', 'corpo' => 'Oi'])
        ->assertOk();

    $contato = ContatoMarketing::first();
    expect($contato->user_id)->toBe($lead->id);
    expect($contato->canal)->toBe('whatsapp');
    expect($contato->resultado)->toBe('pendente');
    expect($contato->autor_id)->toBe($this->marketing->id);
});

it('não registra abordagem quando o número não é de lead nenhum', function () {
    // `contatos_marketing.user_id` é FK obrigatória para `users`: número solto não tem onde
    // pendurar, e inventar um cadastro para registrar o contato encheria a base de leads falsos.
    origemAceita();

    actingAs($this->marketing)
        ->postJson('/app/whatsapp/iniciar', ['telefone' => '31988887777', 'corpo' => 'Oi'])
        ->assertOk();

    expect(ContatoMarketing::count())->toBe(0);
    expect(WhatsappConversa::count())->toBe(1);
});

it('nunca abre uma segunda conversa para o mesmo número', function () {
    // A unique `(instance, remote_jid)` já garante isto no banco; aqui o que se prova é que o
    // caminho chega lá sem estourar — e, desde a guarda de 2026-09-24, sem reenviar (a contagem
    // de mensagens é o teste logo abaixo).
    origemAceita();

    actingAs($this->marketing)->postJson('/app/whatsapp/iniciar', ['telefone' => '31988887777', 'corpo' => 'Primeira']);
    actingAs($this->marketing)->postJson('/app/whatsapp/iniciar', ['telefone' => '(31) 98888-7777', 'corpo' => 'Segunda']);

    expect(WhatsappConversa::count())->toBe(1);
});

it('recusa antes de enviar quando o número não tem WhatsApp', function () {
    // A checagem é de LEITURA e não gasta envio. Sem ela a recusa só apareceria depois, como
    // erro genérico de envio — e o agente não saberia que o problema é o número.
    Http::fake([
        '*/chat/whatsappNumbers/*' => Http::response([
            ['jid' => '5531988887777@s.whatsapp.net', 'exists' => false, 'number' => '5531988887777'],
        ], 200),
    ]);

    actingAs($this->marketing)
        ->postJson('/app/whatsapp/iniciar', ['telefone' => '31988887777', 'corpo' => 'Oi'])
        ->assertStatus(422)
        ->assertJsonPath('errors.telefone.0', 'Este número não tem WhatsApp.');

    Http::assertNotSent(fn ($request) => str_contains($request->url(), '/message/sendText/'));
    expect(WhatsappConversa::count())->toBe(0);
});

it('envia assim mesmo quando a checagem de número falha', function () {
    // 🔴 Fail-open de propósito: a checagem é conveniência, não autoridade. Origem fora do ar
    // bloquearia todo primeiro contato por uma consulta que nem precisava existir — e o envio, se
    // for recusado de verdade, agora erra alto por conta própria.
    Http::fake([
        '*/chat/whatsappNumbers/*' => Http::response(['error' => 'unavailable'], 500),
        '*/message/sendText/*' => Http::response(['key' => ['remoteJid' => JID_AVULSO, 'id' => 'MSG-A1']], 200),
    ]);

    actingAs($this->marketing)
        ->postJson('/app/whatsapp/iniciar', ['telefone' => '31988887777', 'corpo' => 'Oi'])
        ->assertOk();

    expect(WhatsappConversa::count())->toBe(1);
});

it('recusa telefone sem forma brasileira sem chamar a origem', function () {
    Http::fake();

    actingAs($this->marketing)
        ->postJson('/app/whatsapp/iniciar', ['telefone' => '123', 'corpo' => 'Oi'])
        ->assertStatus(422);

    Http::assertNothingSent();
    expect(WhatsappConversa::count())->toBe(0);
});

it('não grava nada quando o envio é recusado', function () {
    Http::fake([
        '*/chat/whatsappNumbers/*' => Http::response([['exists' => true, 'number' => '5531988887777']], 200),
        '*/message/sendText/*' => Http::response(['status' => 400, 'error' => 'Bad Request'], 400),
    ]);

    actingAs($this->marketing)
        ->postJson('/app/whatsapp/iniciar', ['telefone' => '31988887777', 'corpo' => 'Oi'])
        ->assertStatus(422);

    expect(WhatsappConversa::count())->toBe(0);
    expect(WhatsappMensagem::count())->toBe(0);
});

it('agente do inbox sem marketing pode abrir conversa com um número', function () {
    // Diferente do `/lead/{id}/iniciar`: ali o gate existe porque a rota LÊ a ficha do lead. Aqui
    // o destino é um número que o próprio agente já tinha em mãos — abordar é o trabalho dele.
    origemAceita();

    $agente = User::factory()->create(['is_admin' => false, 'perfil' => User::PERFIL_CLIENTE]);
    WhatsappAgente::create(['user_id' => $agente->id, 'ativo' => true]);

    actingAs($agente)
        ->postJson('/app/whatsapp/iniciar', ['telefone' => '31988887777', 'corpo' => 'Oi'])
        ->assertOk();

    expect(WhatsappConversa::first()->atribuido_a)->toBe($agente->id);
});

it('quem não tem acesso ao inbox não inicia conversa', function () {
    Http::fake();

    $qualquer = User::factory()->create(['is_admin' => false, 'perfil' => User::PERFIL_CLIENTE]);

    actingAs($qualquer)
        ->postJson('/app/whatsapp/iniciar', ['telefone' => '31988887777', 'corpo' => 'Oi'])
        ->assertForbidden();

    Http::assertNothingSent();
});

it('não manda a mesma boas-vindas duas vezes para o mesmo número', function () {
    // Irmão do bug do rascunho de lead (2026-09-24): clicar de novo no modal não pode virar uma
    // segunda mensagem idêntica. Aqui a conversa já existe — o destino é abri-la, não abordar de
    // novo alguém que já foi abordado.
    Http::fake([
        '*/chat/whatsappNumbers/*' => Http::response([['exists' => true, 'number' => '5531988887777']], 200),
        '*/message/sendText/*' => Http::sequence()
            ->push(['key' => ['remoteJid' => JID_AVULSO, 'id' => 'MSG-A1']], 200)
            ->push(['key' => ['remoteJid' => JID_AVULSO, 'id' => 'MSG-A2']], 200),
    ]);

    actingAs($this->marketing)->postJson('/app/whatsapp/iniciar', ['telefone' => '31988887777', 'corpo' => 'Primeira']);
    $segunda = actingAs($this->marketing)->postJson('/app/whatsapp/iniciar', ['telefone' => '31988887777', 'corpo' => 'Segunda']);

    expect(WhatsappConversa::count())->toBe(1);
    expect(WhatsappMensagem::count())->toBe(1);
    expect(WhatsappMensagem::first()->corpo)->toBe('Primeira');

    // Abre a conversa que já existe em vez de errar: quem clicou queria falar com essa pessoa.
    $segunda->assertOk();
    expect($segunda->json('conversa_id'))->toBe(WhatsappConversa::first()->id);
    expect($segunda->json('ja_existia'))->toBeTrue();
});
