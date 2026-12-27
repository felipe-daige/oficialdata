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
        'credits' => 4242.42,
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

it('badge de trial ativo aparece na ficha do lead — perdido na deduplicação, restaurado no componente', function () {
    // `trial_used`/`trial_expires_at` estão em `MarketingClientesService::COLUNAS` (dado vivo),
    // mas o card de identidade (`<x-marketing.painel-lead>`) nunca chegou a desenhar trial —
    // ficou pra trás quando `cliente.blade.php` foi deduplicado contra o componente. Mesma
    // condição e texto de antes da dedup (`git show 95b6554^:...cliente.blade.php`).
    $this->cliente->update([
        'trial_used' => true,
        'trial_expires_at' => now()->addDays(5),
    ]);

    actingAs($this->marketing)
        ->get('/app/marketing')
        ->assertOk()
        // Mesmo formatador que a view usa (`HoraBr::de`), e não `->format()` cru: perto da
        // virada UTC/São Paulo os dois podem imprimir dias diferentes.
        // Capitalizado: o design system proíbe `uppercase` em badge, e o texto vai como frase
        // normal — era `em teste até` enquanto o badge ainda era caixa alta.
        ->assertSee('Em teste até '.\App\Support\HoraBr::de($this->cliente->trial_expires_at, 'd/m/Y'));
});

it('admin herda o acesso ao painel', function () {
    actingAs($this->admin)->get('/app/marketing')->assertOk();
});

it('painel não expõe saldo do cliente', function () {
    // O saldo do cliente é R$ 4.242,42. `250,00` era um valor fraco pra este guard: `credits` é
    // `float` no cast do model, então um vazamento cru imprimiria "250" (sem vírgula/centavos), e
    // a asserção nunca teria pego isso — passaria mesmo com o dado vazando. "4242" não tem essa
    // saída: aparece igual em `4242.42`, `4242,42` ou `R$ 4.242,42` cru. A palavra "Saldo" sozinha
    // também não serve: ela existe na sidebar, apontando para a carteira de quem está logado.
    actingAs($this->marketing)->get('/app/marketing')->assertOk()->assertDontSee('4242');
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

it('gate de remover é do ATOR, não do dono da conta — colaborador apaga o próprio, não o alheio', function () {
    // Este é o teste que faltava: `destroy()` autorizava por `$request->user()`, que
    // `ResolveAccountContext` troca pelo DONO em toda rota `/app/marketing/*` (não está na lista
    // de rotas pessoais). Com ator === dono (todo `User::factory()` "solto" é dono da própria
    // conta via `EnsureEmpresaPropriaExists`), o bug ficava invisível — só aparece com um
    // colaborador de verdade, montado do mesmo jeito que
    // `IniciarConversaLeadTest::"colaborador que não é dono..."`.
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

    $colega = User::factory()->create(['is_admin' => false, 'perfil' => User::PERFIL_MARKETING]);

    $doAgente = ContatoMarketing::create([
        'user_id' => $this->cliente->id,
        'autor_id' => $agente->id,
        'canal' => 'whatsapp',
        'resultado' => 'pendente',
        'contatado_em' => now(),
    ]);

    $doColega = ContatoMarketing::create([
        'user_id' => $this->cliente->id,
        'autor_id' => $colega->id,
        'canal' => 'whatsapp',
        'resultado' => 'pendente',
        'contatado_em' => now(),
    ]);

    // O ATOR (não o dono, que tem perfil cliente e nunca poderia apagar nada aqui) remove o
    // próprio registro.
    actingAs($agente)
        ->delete("/app/marketing/ficha/{$this->cliente->id}/contatos/{$doAgente->id}")
        ->assertRedirect("/app/marketing/ficha/{$this->cliente->id}");

    expect(ContatoMarketing::find($doAgente->id))->toBeNull();

    // O mesmo ator não remove o registro de outra pessoa.
    actingAs($agente)
        ->delete("/app/marketing/ficha/{$this->cliente->id}/contatos/{$doColega->id}")
        ->assertForbidden();

    expect(ContatoMarketing::find($doColega->id))->not->toBeNull();
});

it('store grava o ator, não o dono — e o mesmo colaborador depois apaga o próprio registro', function () {
    // Fecha o par com o teste acima: antes desta correção `store()` gravava `$request->user()`,
    // que o `ResolveAccountContext` troca pelo DONO fora das rotas pessoais — o colaborador que
    // digitou o contato nunca via o botão "Remover" na própria anotação, porque `destroy()`
    // autoriza pelo ATOR. Ponta a ponta: mesmo colaborador registra e apaga.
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

    actingAs($agente)
        ->post("/app/marketing/ficha/{$this->cliente->id}/contatos", [
            'canal' => 'whatsapp',
            'resultado' => 'pendente',
        ])
        ->assertRedirect("/app/marketing/ficha/{$this->cliente->id}");

    $contato = ContatoMarketing::doCliente($this->cliente->id)->firstOrFail();

    expect((int) $contato->autor_id)->toBe($agente->id)
        ->and((int) $contato->autor_id)->not->toBe($dono->id);

    actingAs($agente)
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
        ->assertRedirect(route('app.admin.cliente', $this->cliente->id));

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

it('{agente} assina com o nome de quem ABORDA, não do dono da conta', function () {
    // Mesma armadilha do gate de remover: `/app/marketing/*` não é rota pessoal, então o
    // `ResolveAccountContext` troca o `$request->user()` pelo DONO. Um colaborador assinaria a
    // mensagem com o nome de outra pessoa — e ela sai para o cliente assim.
    $dono = User::factory()->create([
        'is_admin' => false,
        'perfil' => User::PERFIL_CLIENTE,
        'name' => 'Dono',
        'sobrenome' => 'DaConta',
    ]);
    $membership = app(\App\Services\Accounts\AccountService::class)->ensureForOwner($dono);

    $agente = User::factory()->create([
        'is_admin' => false,
        'perfil' => User::PERFIL_MARKETING,
        'name' => 'Felipe',
        'sobrenome' => 'Daige',
    ]);
    \App\Models\AccountMember::create([
        'account_id' => $membership->account_id,
        'user_id' => $agente->id,
        'papel' => \App\Models\AccountMember::PAPEL_OPERADOR,
        'permissoes' => \App\Models\AccountMember::permissoesPadrao(\App\Models\AccountMember::PAPEL_OPERADOR),
        'entrou_em' => now(),
    ]);

    // Pelo rascunho do WhatsApp, que é onde o texto do modelo aparece de verdade: a ficha não
    // renderiza mais a mensagem (o bloco com o textarea saiu quando ela virou componente), e
    // chamar o service direto no teste não passaria pelo middleware — logo não exercitaria a
    // troca de usuário que é justamente o que este teste guarda.
    $html = actingAs($agente)
        ->get("/app/whatsapp?lead={$this->cliente->id}&modelo=demonstracao")
        ->assertOk()
        ->getContent();

    // A boas-vindas fala como a Clara desde 18/11/2026; {agente} segue nos outros modelos.
    expect($html)->toContain('Aqui é Felipe, do OficialData. Consigo te mostrar');
    expect($html)->not->toContain('Aqui é Dono, do OficialData');
});

it('a boas-vindas nunca é descartada por falta de dado do cadastro', function () {
    // Modelo com placeholder vazio é DESCARTADO inteiro, e a boas-vindas é o `$modelos[0]` — o
    // texto que o rascunho do WhatsApp abre por padrão. Se alguém puser `{perfil}`/`{objetivo}`
    // nela, quem se cadastrou sem responder o questionário passa a receber outra mensagem, em
    // silêncio. Este teste é o guarda dessa regra, com um cadastro cru de propósito.
    $cru = User::factory()->create([
        'is_admin' => false,
        'perfil' => User::PERFIL_CLIENTE,
        'name' => 'Isaac',
        'sobrenome' => '',
        'empresa' => null,
        'persona' => null,
        'objetivo_inicial' => null,
    ]);

    $modelos = app(\App\Services\Marketing\MensagensMarketing::class)
        ->paraCliente(app(\App\Services\Marketing\MarketingClientesService::class)->cliente($cru->id));

    expect($modelos)->not->toBeEmpty();
    expect($modelos[0]['slug'])->toBe('boas-vindas');
    expect($modelos[0]['texto'])->toContain('Olá, Isaac!');
    // 🔴 A asserção é a INVARIANTE, não a frase: nenhum placeholder sobra cru no texto que a tela
    // abre. Afirmar "rotina de consultas" amarrava o teste à redação e quebrava a cada ajuste de
    // copy — e era exatamente a redação estreita que saiu em 2026-11-09.
    expect($modelos[0]['texto'])->not->toContain('{');
});

/**
 * O primeiro contato é da VERTICAL declarada, e a ordem de `config('marketing.modelos')` é o
 * fallback: específico primeiro, genérico depois. Quem não declarou vertical cai no genérico
 * (coberto pelo teste acima, com cadastro cru).
 */
it('o modelo que a tela abre é o da vertical declarada no cadastro', function () {
    $esperado = [
        'advogado' => 'boas-vindas-advogado',
        'imobiliaria' => 'boas-vindas-imobiliaria',
        'contador' => 'boas-vindas-contador',
        'empresa' => 'boas-vindas',
        'outro' => 'boas-vindas',
    ];

    foreach ($esperado as $persona => $slug) {
        $lead = User::factory()->create([
            'is_admin' => false,
            'perfil' => User::PERFIL_CLIENTE,
            'name' => 'Isaac',
            'sobrenome' => '',
            'persona' => $persona,
            'objetivo_inicial' => null,
        ]);

        $modelos = app(\App\Services\Marketing\MensagensMarketing::class)
            ->paraCliente(app(\App\Services\Marketing\MarketingClientesService::class)->cliente($lead->id));

        expect($modelos[0]['slug'])->toBe($slug, "persona {$persona}");
        expect($modelos[0]['texto'])->toContain('Olá, Isaac!')->not->toContain('{');
    }
});

it('nenhum primeiro contato pergunta só por consulta', function () {
    // 🔴 O catálogo é maior que consulta: processo, prazo, vigilância, matrícula, bens, SPED, API.
    // Até 2026-11-09 os seis modelos perguntavam só "qual consulta".
    foreach ((array) config('marketing.modelos') as $modelo) {
        if (! str_starts_with($modelo['slug'], 'boas-vindas')) {
            continue;
        }

        expect($modelo['texto'])
            ->not->toContain('rotina de consultas')
            ->and(preg_match('/processo|matrícula|imóvel|bens|SPED|nota|prazo/i', $modelo['texto']))
            ->toBe(1, "modelo {$modelo['slug']} não cita nada além de consulta");
    }
});
