<?php

// tests/Feature/Marketing/PainelMarketingTest.php
use App\Models\ContatoMarketing;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->marketing = User::factory()->create(['perfil' => User::PERFIL_MARKETING, 'is_admin' => false]);
    $this->admin = User::factory()->create(['is_admin' => true]);
    $this->cliente = User::factory()->create([
        'is_admin' => false,
        'name' => 'Joana',
        'sobrenome' => 'Prado',
        'telefone' => '67981625058',
        'credits' => 250,
    ]);
});

it('cliente comum não entra no painel de marketing', function () {
    actingAs($this->cliente)->get('/app/marketing')->assertForbidden();
});

it('visitante é mandado para o login', function () {
    $this->get('/app/marketing')->assertRedirect(route('login'));
});

it('perfil marketing abre o painel e vê o cliente novo', function () {
    actingAs($this->marketing)
        ->get('/app/marketing')
        ->assertOk()
        ->assertSee('Joana');
});

it('admin herda o acesso ao painel', function () {
    actingAs($this->admin)->get('/app/marketing')->assertOk();
});

it('painel não expõe saldo do cliente', function () {
    // O saldo do cliente é R$ 250,00 e não pode sair na tela. A palavra "Saldo" sozinha não
    // serve de asserção: ela existe na sidebar, apontando para a carteira de quem está logado.
    actingAs($this->marketing)->get('/app/marketing')->assertOk()->assertDontSee('250,00');
});

it('a projeção do serviço não carrega saldo nem documento do cliente', function () {
    // A fronteira de dados é a projeção, não a Blade: view que só esconde a coluna continua
    // trazendo o dado, e a próxima tela copiada dessa esquece de esconder.
    $linha = app(\App\Services\Marketing\MarketingClientesService::class)->cliente($this->cliente->id);

    foreach (['credits', 'cpf', 'cnpj', 'is_admin', 'bloqueado_em'] as $proibido) {
        expect(property_exists($linha, $proibido))->toBeFalse("coluna {$proibido} vazou para o marketing");
    }

    expect($linha->email)->toBe($this->cliente->email);
});

it('funcionário não aparece na lista de clientes', function () {
    actingAs($this->marketing)
        ->get('/app/marketing')
        ->assertOk()
        ->assertDontSee($this->admin->email)
        ->assertDontSee($this->marketing->email);
});

it('ficha do cliente traz o link do WhatsApp com o telefone canônico', function () {
    actingAs($this->marketing)
        ->get("/app/marketing/ficha/{$this->cliente->id}")
        ->assertOk()
        ->assertSee("/app/whatsapp?lead={$this->cliente->id}", false);
});

it('ficha de um operador responde 404 para marketing', function () {
    actingAs($this->marketing)
        ->get("/app/marketing/ficha/{$this->admin->id}")
        ->assertNotFound();
});

it('registra contato e ele passa a constar no histórico', function () {
    actingAs($this->marketing)
        ->post("/app/marketing/ficha/{$this->cliente->id}/contatos", [
            'canal' => 'whatsapp',
            'resultado' => 'respondeu',
            'anotacao' => 'Quer ver a consulta de processos.',
        ])
        ->assertRedirect("/app/marketing/ficha/{$this->cliente->id}")
        ->assertSessionHas('status');

    $contato = ContatoMarketing::doCliente($this->cliente->id)->firstOrFail();
    expect($contato->autor_id)->toBe($this->marketing->id)
        ->and($contato->canal)->toBe('whatsapp')
        ->and($contato->contatado_em)->not->toBeNull();
});

it('recusa canal e resultado fora da lista', function () {
    actingAs($this->marketing)
        ->post("/app/marketing/ficha/{$this->cliente->id}/contatos", [
            'canal' => 'pombo',
            'resultado' => 'talvez',
        ])
        ->assertSessionHasErrors(['canal', 'resultado']);
});

it('não deixa registrar contato em conta de operador', function () {
    actingAs($this->marketing)
        ->post("/app/marketing/ficha/{$this->admin->id}/contatos", [
            'canal' => 'email',
            'resultado' => 'pendente',
        ])
        ->assertNotFound();
});

it('filtro nunca contatados some com quem já foi abordado', function () {
    ContatoMarketing::create([
        'user_id' => $this->cliente->id,
        'autor_id' => $this->marketing->id,
        'canal' => 'whatsapp',
        'resultado' => 'respondeu',
        'contatado_em' => now(),
    ]);

    actingAs($this->marketing)
        ->get('/app/marketing?situacao=sem_contato')
        ->assertOk()
        ->assertDontSee($this->cliente->email);
});

it('colega não apaga registro de contato alheio, admin apaga', function () {
    $contato = ContatoMarketing::create([
        'user_id' => $this->cliente->id,
        'autor_id' => $this->admin->id,
        'canal' => 'email',
        'resultado' => 'pendente',
        'contatado_em' => now(),
    ]);

    actingAs($this->marketing)
        ->delete("/app/marketing/ficha/{$this->cliente->id}/contatos/{$contato->id}")
        ->assertForbidden();

    actingAs($this->admin)
        ->delete("/app/marketing/ficha/{$this->cliente->id}/contatos/{$contato->id}")
        ->assertRedirect("/app/marketing/ficha/{$this->cliente->id}");

    expect(ContatoMarketing::find($contato->id))->toBeNull();
});

it('marketing continua fora do console admin', function () {
    actingAs($this->marketing)->get('/app/admin/usuarios')->assertForbidden();
});

it('login do perfil marketing cai no painel de marketing', function () {
    expect(\App\Support\AccountContext::rotaInicialParaUsuario($this->marketing))
        ->toBe('/app/marketing');
});

it('admin promove e rebaixa o perfil de marketing', function () {
    actingAs($this->admin)
        ->post("/app/admin/usuarios/{$this->cliente->id}/marketing", ['motivo' => 'contratado'])
        ->assertRedirect("/app/admin/usuarios/{$this->cliente->id}");

    expect($this->cliente->fresh()->ehMarketing())->toBeTrue();

    actingAs($this->admin)
        ->post("/app/admin/usuarios/{$this->cliente->id}/marketing", ['motivo' => 'saiu da equipe']);

    expect($this->cliente->fresh()->ehMarketing())->toBeFalse();
});

it('não promove admin a marketing sem antes rebaixá-lo', function () {
    $outroAdmin = User::factory()->create(['is_admin' => true]);

    actingAs($this->admin)
        ->post("/app/admin/usuarios/{$outroAdmin->id}/marketing", ['motivo' => 'tentativa'])
        ->assertSessionHasErrors('motivo');

    expect($outroAdmin->fresh()->ehMarketing())->toBeFalse();
});

// ─────────────────────────── Fila de retorno ───────────────────────────

it('registro com atalho de retorno marca a data e o lead entra na fila do dia', function () {
    actingAs($this->marketing)
        ->post("/app/marketing/ficha/{$this->cliente->id}/contatos", [
            'canal' => 'whatsapp',
            'resultado' => 'pendente',
            'retorno_dias' => 1,
        ])
        ->assertRedirect("/app/marketing/ficha/{$this->cliente->id}");

    $contato = ContatoMarketing::where('user_id', $this->cliente->id)->firstOrFail();

    // 09h de São Paulo, e não a hora do clique: retorno marcado às 23h vence com a equipe fora.
    expect($contato->proximo_contato_em)->not->toBeNull()
        ->and($contato->proximo_contato_em->setTimezone(\App\Support\HoraBr::FUSO)->format('H:i'))->toBe('09:00');

    // Amanhã ainda não é hoje: a fila do dia não pode antecipar o combinado.
    actingAs($this->marketing)
        ->get('/app/marketing?dias=0&situacao=retorno_hoje')
        ->assertOk()
        ->assertDontSee($this->cliente->email);
});

it('retorno vencido cai na fila de atrasados', function () {
    ContatoMarketing::create([
        'user_id' => $this->cliente->id,
        'autor_id' => $this->marketing->id,
        'canal' => 'whatsapp',
        'resultado' => 'pendente',
        'contatado_em' => now()->subDays(5),
        'proximo_contato_em' => now()->subDays(2),
    ]);

    actingAs($this->marketing)
        ->get('/app/marketing?dias=0&situacao=atrasado')
        ->assertOk()
        ->assertSee($this->cliente->email);
});

it('lead encerrado não guarda retorno', function () {
    // "Virou cliente" e "não tem interesse" saem da fila: um retorno pendurado ali reapareceria
    // como trabalho a fazer para sempre.
    actingAs($this->marketing)
        ->post("/app/marketing/ficha/{$this->cliente->id}/contatos", [
            'canal' => 'telefone',
            'resultado' => 'convertido',
            'retorno_dias' => 7,
        ]);

    expect(ContatoMarketing::where('user_id', $this->cliente->id)->firstOrFail()->proximo_contato_em)->toBeNull();

    actingAs($this->marketing)
        ->get('/app/marketing?dias=0&situacao=atrasado')
        ->assertOk()
        ->assertDontSee($this->cliente->email);
});

it('a data digitada do contato é lida no fuso de São Paulo', function () {
    // O `datetime-local` entrega a hora do relógio de quem digitou. Sem o fuso explícito, "falei
    // às 20h" virava 20h UTC — 17h na tela do colega, três horas antes da conversa.
    $ontemLocal = \Illuminate\Support\Carbon::now(\App\Support\HoraBr::FUSO)->subDay()->setTime(20, 0);

    actingAs($this->marketing)
        ->post("/app/marketing/ficha/{$this->cliente->id}/contatos", [
            'canal' => 'telefone',
            'resultado' => 'respondeu',
            'contatado_em' => $ontemLocal->format('Y-m-d\TH:i'),
        ]);

    $contato = ContatoMarketing::where('user_id', $this->cliente->id)->firstOrFail();

    expect($contato->contatado_em->setTimezone(\App\Support\HoraBr::FUSO)->format('d/m H:i'))
        ->toBe($ontemLocal->format('d/m H:i'));
});

it('registro feito na lista volta para a lista com o mesmo filtro', function () {
    // Quem trabalha a fila registra dez seguidos; ser jogado numa ficha a cada anotação é o
    // atrito que mantinha o histórico vazio.
    actingAs($this->marketing)
        ->post("/app/marketing/ficha/{$this->cliente->id}/contatos", [
            'canal' => 'whatsapp',
            'resultado' => 'sem_resposta',
            'origem' => 'lista',
            'situacao' => 'sem_contato',
            'dias' => 7,
        ])
        ->assertRedirect('/app/marketing?situacao=sem_contato&dias=7');
});

it('a volta para a lista não aceita destino forjado no formulário', function () {
    actingAs($this->marketing)
        ->post("/app/marketing/ficha/{$this->cliente->id}/contatos", [
            'canal' => 'whatsapp',
            'resultado' => 'pendente',
            'origem' => 'https://exemplo-invasor.test/roubo',
        ])
        ->assertRedirect("/app/marketing/ficha/{$this->cliente->id}");
});

it('data de contato no futuro é recusada', function () {
    actingAs($this->marketing)
        ->post("/app/marketing/ficha/{$this->cliente->id}/contatos", [
            'canal' => 'telefone',
            'resultado' => 'respondeu',
            'contatado_em' => \Illuminate\Support\Carbon::now(\App\Support\HoraBr::FUSO)->addDays(2)->format('Y-m-d\TH:i'),
        ])
        ->assertSessionHasErrors('contatado_em');

    expect(ContatoMarketing::where('user_id', $this->cliente->id)->count())->toBe(0);
});
