<?php

// tests/Feature/Whatsapp/BuscaContatosTest.php
//
// `GET /app/whatsapp/contatos?q=` — achar com quem falar sem sair da aba. Três fontes, porque
// nenhuma sozinha cobre o caso real: a conversa já existente (o comum), a agenda do aparelho
// (número salvo que nunca escreveu para cá) e a base (lead que se cadastrou no site e ainda não
// tem nem conversa nem contato salvo — exatamente quem se quer abordar).
use App\Models\Cliente;
use App\Models\User;
use App\Models\WhatsappAgente;
use App\Models\WhatsappConversa;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

beforeEach(function () {
    config([
        'services.evolution.base_url' => 'http://evolution-api:8080',
        'services.evolution.instance' => 'Instancia Teste',
        'services.evolution.api_key' => 'chave-de-teste',
    ]);

    // `contatosBrutos()` cacheia a agenda por 5 min — sem limpar, um teste herda a agenda do outro.
    Cache::flush();

    $this->marketing = User::factory()->create(['perfil' => User::PERFIL_MARKETING, 'is_admin' => false]);
});

/** A agenda como a Evolution devolve em `POST /chat/findContacts`. */
function agendaFake(array $contatos): void
{
    Http::fake(['*/chat/findContacts/*' => Http::response($contatos, 200)]);
}

it('acha quem já tem conversa, com o id para abrir direto', function () {
    agendaFake([]);

    $conversa = WhatsappConversa::create([
        'instance' => 'Instancia Teste',
        'remote_jid' => '5511987654321@s.whatsapp.net',
        'telefone_e164' => '11987654321',
        'nome_perfil' => 'Joana Prado',
        'canal' => 'comercial',
        'status' => 'aberta',
        'nao_lidas' => 0,
    ]);

    $contatos = actingAs($this->marketing)
        ->getJson('/app/whatsapp/contatos?q=joana')
        ->assertOk()
        ->json('contatos');

    expect($contatos)->toHaveCount(1);
    expect($contatos[0]['nome'])->toBe('Joana Prado');
    expect($contatos[0]['conversa_id'])->toBe($conversa->id);
    expect($contatos[0]['origem'])->toBe('conversa');
});

it('acha pelo apelido escrito à mão, não só pelo nome do perfil', function () {
    // O apelido é a única identificação possível de um contato `@lid`, e é justamente quem some
    // de uma busca que olhe apenas `nome_perfil`.
    agendaFake([]);

    WhatsappConversa::create([
        'instance' => 'Instancia Teste',
        'remote_jid' => '281251671978230@lid',
        'apelido' => 'Contador do Mercado',
        'canal' => 'comercial',
        'status' => 'aberta',
        'nao_lidas' => 0,
    ]);

    $contatos = actingAs($this->marketing)
        ->getJson('/app/whatsapp/contatos?q=mercado')
        ->assertOk()
        ->json('contatos');

    expect($contatos)->toHaveCount(1);
    expect($contatos[0]['nome'])->toBe('Contador do Mercado');
});

it('acha contato da agenda do aparelho que nunca escreveu para cá', function () {
    // É o caso do pedido: "não consigo disparar para um contato que não tenha conversa".
    agendaFake([
        ['remoteJid' => '5567999844366@s.whatsapp.net', 'pushName' => 'Marcos Contabilidade'],
    ]);

    $contatos = actingAs($this->marketing)
        ->getJson('/app/whatsapp/contatos?q=marcos')
        ->assertOk()
        ->json('contatos');

    expect($contatos)->toHaveCount(1);
    expect($contatos[0]['nome'])->toBe('Marcos Contabilidade');
    expect($contatos[0]['telefone'])->toBe('67999844366');
    expect($contatos[0]['origem'])->toBe('agenda');
    expect($contatos[0]['conversa_id'])->toBeNull();
});

it('não oferece contato da agenda sem telefone utilizável', function () {
    // Registro `@lid` da agenda não traz número (57 dos 1.391 medidos em 2026-09-22): oferecê-lo
    // como destino de uma primeira mensagem seria um clique que só pode falhar.
    agendaFake([
        ['remoteJid' => '281251671978230@lid', 'pushName' => 'Marcos Sem Numero'],
    ]);

    $contatos = actingAs($this->marketing)
        ->getJson('/app/whatsapp/contatos?q=marcos')
        ->assertOk()
        ->json('contatos');

    expect($contatos)->toBe([]);
});

it('acha lead do marketing que não tem conversa nem contato salvo', function () {
    agendaFake([]);

    $lead = User::factory()->create([
        'is_admin' => false,
        'perfil' => User::PERFIL_CLIENTE,
        'name' => 'Beatriz',
        'sobrenome' => 'Nunes',
        'telefone' => '(31) 98888-7777',
    ]);

    $contatos = actingAs($this->marketing)
        ->getJson('/app/whatsapp/contatos?q=beatriz')
        ->assertOk()
        ->json('contatos');

    expect($contatos)->toHaveCount(1);
    expect($contatos[0]['nome'])->toBe('Beatriz Nunes');
    expect($contatos[0]['telefone'])->toBe('31988887777');
    expect($contatos[0]['origem'])->toBe('lead');
    expect($contatos[0]['lead_id'])->toBe($lead->id);
});

it('acha pelo telefone digitado, mesmo escrito com máscara', function () {
    agendaFake([]);

    User::factory()->create([
        'is_admin' => false,
        'perfil' => User::PERFIL_CLIENTE,
        'name' => 'Beatriz',
        'sobrenome' => 'Nunes',
        'telefone' => '31988887777',
    ]);

    $contatos = actingAs($this->marketing)
        ->getJson('/app/whatsapp/contatos?q='.urlencode('(31) 98888-7777'))
        ->assertOk()
        ->json('contatos');

    expect($contatos)->toHaveCount(1);
    expect($contatos[0]['nome'])->toBe('Beatriz Nunes');
});

it('junta num contato só quem aparece nas três fontes', function () {
    // Mesma pessoa: conversa aberta, número salvo na agenda e cadastro de lead. Três linhas na
    // lista fariam o agente escolher entre destinos idênticos sem saber a diferença.
    agendaFake([
        ['remoteJid' => '5531988887777@s.whatsapp.net', 'pushName' => 'Bia da Contabilidade'],
    ]);

    $lead = User::factory()->create([
        'is_admin' => false,
        'perfil' => User::PERFIL_CLIENTE,
        'name' => 'Beatriz',
        'sobrenome' => 'Nunes',
        'telefone' => '31988887777',
    ]);

    $conversa = WhatsappConversa::create([
        'instance' => 'Instancia Teste',
        'remote_jid' => '5531988887777@s.whatsapp.net',
        'telefone_e164' => '31988887777',
        'nome_perfil' => 'Beatriz Nunes',
        'canal' => 'comercial',
        'status' => 'aberta',
        'nao_lidas' => 0,
    ]);

    $contatos = actingAs($this->marketing)
        ->getJson('/app/whatsapp/contatos?q=31988887777')
        ->assertOk()
        ->json('contatos');

    expect($contatos)->toHaveCount(1);
    // A conversa vence: é o destino que preserva o histórico. O lead vem junto na mesma linha —
    // é o que permite a ficha abrir do lado sem uma segunda busca.
    expect($contatos[0]['origem'])->toBe('conversa');
    expect($contatos[0]['conversa_id'])->toBe($conversa->id);
    expect($contatos[0]['lead_id'])->toBe($lead->id);
});

it('acha cliente cadastrado na base pelo telefone', function () {
    agendaFake([]);

    $dono = User::factory()->create(['is_admin' => false, 'perfil' => User::PERFIL_CLIENTE]);

    Cliente::create([
        'user_id' => $dono->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '00000000000191',
        'razao_social' => 'Padaria Santa Rita LTDA',
        'telefone' => '(11) 3265-4789',
    ]);

    $contatos = actingAs($this->marketing)
        ->getJson('/app/whatsapp/contatos?q=santa rita')
        ->assertOk()
        ->json('contatos');

    expect($contatos)->toHaveCount(1);
    expect($contatos[0]['nome'])->toBe('Padaria Santa Rita LTDA');
    expect($contatos[0]['telefone'])->toBe('1132654789');
    expect($contatos[0]['origem'])->toBe('cliente');
});

it('agente sem marketing vê conversa e agenda, nunca a base', function () {
    // 🔴 Mesma fronteira do painel de lead na thread: `EnsureWhatsappAcesso` libera o inbox por
    // `whatsapp_agentes`, e quem não passa em `podeAcessarMarketing()` não pode LER a base de
    // leads e clientes — muito menos varrê-la por busca.
    agendaFake([
        ['remoteJid' => '5567999844366@s.whatsapp.net', 'pushName' => 'Marcos da Agenda'],
    ]);

    $agente = User::factory()->create(['is_admin' => false, 'perfil' => User::PERFIL_CLIENTE]);
    WhatsappAgente::create(['user_id' => $agente->id, 'ativo' => true]);

    User::factory()->create([
        'is_admin' => false,
        'perfil' => User::PERFIL_CLIENTE,
        'name' => 'Marcos',
        'sobrenome' => 'Lead',
        'telefone' => '(31) 98888-7777',
    ]);

    $contatos = actingAs($agente)
        ->getJson('/app/whatsapp/contatos?q=marcos')
        ->assertOk()
        ->json('contatos');

    expect($contatos)->toHaveCount(1);
    expect($contatos[0]['origem'])->toBe('agenda');
});

it('busca curta demais não devolve nada e não chama a origem', function () {
    // A agenda são ~1.400 registros e o modal dispara a cada tecla: uma letra devolveria a agenda
    // inteira e gastaria uma chamada por caractere.
    Http::fake();

    actingAs($this->marketing)
        ->getJson('/app/whatsapp/contatos?q=m')
        ->assertOk()
        ->assertExactJson(['contatos' => []]);

    Http::assertNothingSent();
});

it('não passa de 20 resultados', function () {
    $agenda = [];
    for ($i = 0; $i < 40; $i++) {
        $agenda[] = [
            'remoteJid' => '55119'.str_pad((string) (10000000 + $i), 8, '0', STR_PAD_LEFT).'@s.whatsapp.net',
            'pushName' => 'Contato Teste '.$i,
        ];
    }
    agendaFake($agenda);

    $contatos = actingAs($this->marketing)
        ->getJson('/app/whatsapp/contatos?q=contato teste')
        ->assertOk()
        ->json('contatos');

    expect($contatos)->toHaveCount(20);
});

it('quem não tem acesso ao inbox não busca contato nenhum', function () {
    Http::fake();

    $qualquer = User::factory()->create(['is_admin' => false, 'perfil' => User::PERFIL_CLIENTE]);

    actingAs($qualquer)->getJson('/app/whatsapp/contatos?q=joana')->assertForbidden();

    Http::assertNothingSent();
});
