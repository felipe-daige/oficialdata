<?php

use App\Models\AccountMember;
use App\Models\ApiToken;
use App\Models\User;
use App\Services\Accounts\AccountService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/** A tela que emite: `/app/apis/tokens`. Só o dono, e o segredo aparece uma vez. */
function donoDaConta(): array
{
    $owner = User::factory()->create(['empresa' => 'Escritório']);
    assinarPlanoTeste($owner);
    $conta = app(AccountService::class)->ensureForOwner($owner)->account;
    liberarApiTeste($owner);
    $conta->refresh();

    return [$owner, $conta];
}

it('mostra o token em claro UMA vez e nunca mais', function () {
    [$owner] = donoDaConta();

    $this->actingAs($owner)
        ->post('/app/apis/tokens', [
            'nome' => 'ERP',
            'escopos' => ['consultas:pesquisa-previa-bens'],
        ])
        ->assertRedirect(route('app.apis.tokens'));

    $texto = session('api_token_novo')['texto'];
    // Prefixo do scanner de segredo e NADA de `{id}|` na frente — o corpo sozinho autentica
    // pelo ramo de hash do `findToken()`, e o id da linha não viaja dentro da credencial.
    expect($texto)->toStartWith(config('sanctum.token_prefix'))
        ->and($texto)->not->toContain('|');

    // A tela seguinte mostra o segredo (veio no flash)...
    $this->actingAs($owner)->get('/app/apis/tokens')->assertOk()->assertSee($texto);

    // ...e a próxima já não tem como mostrar: o flash morreu e o banco só guarda o hash.
    $this->actingAs($owner)->get('/app/apis/tokens')->assertOk()->assertDontSee($texto);
});

it('lista o token mascarado, nunca o inteiro', function () {
    [$owner] = donoDaConta();

    $this->actingAs($owner)->post('/app/apis/tokens', [
        'nome' => 'ERP',
        'escopos' => ['consultas:pesquisa-previa-bens'],
    ]);
    $texto = session('api_token_novo')['texto'];

    $token = ApiToken::firstOrFail();

    // A primeira tela depois de emitir ainda traz o flash; a lista é conferida na seguinte.
    $this->actingAs($owner)->get('/app/apis/tokens');

    $this->actingAs($owner)->get('/app/apis/tokens')
        ->assertOk()
        ->assertSee($token->prefixo)
        ->assertSee($token->ultimos4)
        ->assertDontSee($texto);
});

it('o token da lista só tem o botão de copiar, sem mostrar', function () {
    [$owner] = donoDaConta();

    $this->actingAs($owner)->post('/app/apis/tokens', [
        'nome' => 'ERP',
        'escopos' => ['consultas:pesquisa-previa-bens'],
    ]);
    $this->actingAs($owner)->get('/app/apis/tokens');

    // Sem "Mostrar" desde 2026-10-16: copiar manda o texto direto para a área de transferência.
    $this->actingAs($owner)->get('/app/apis/tokens')
        ->assertOk()
        ->assertSee('data-revelavel-acao="copiar"', false)
        ->assertDontSee('data-revelavel-acao="mostrar"', false)
        ->assertDontSee('Mostrar e copiar pedem');
});

/*
|--------------------------------------------------------------------------
| Ver de novo (2026-10-15) — docs/plataforma/api/tela-tokens.md
|--------------------------------------------------------------------------
|
| O texto só chega por POST com senha. No HTML ele aparece uma única vez: no modal de emissão.
*/

it('o texto do token só vem no HTML no flash da emissão', function () {
    [$owner] = donoDaConta();

    $this->actingAs($owner)->post('/app/apis/tokens', [
        'nome' => 'ERP',
        'escopos' => ['consultas:pesquisa-previa-bens'],
    ]);
    $texto = session('api_token_novo')['texto'];

    $this->actingAs($owner)->get('/app/apis/tokens')
        ->assertOk()
        ->assertSee('id="modal-token-criado"', false)
        ->assertSee($texto);

    $html = $this->actingAs($owner)->get('/app/apis/tokens')->assertOk()->getContent();

    expect($html)->not->toContain($texto)
        ->and($html)->not->toContain('id="modal-token-criado"')
        ->and($html)->toContain(route('app.apis.tokens.revelar', ApiToken::firstOrFail()->id));
});

it('avisa que token antigo, só com hash, não pode ser mostrado', function () {
    [$owner] = donoDaConta();

    $this->actingAs($owner)->post('/app/apis/tokens', [
        'nome' => 'Antigo',
        'escopos' => ['consultas:pesquisa-previa-bens'],
    ]);
    ApiToken::query()->update(['token_cifrado' => null]);

    $this->actingAs($owner)->get('/app/apis/tokens')
        ->assertOk()
        ->assertSee('guardamos só o hash', false);
});

it('reabre o modal de novo token quando a emissão volta com erro', function () {
    [$owner] = donoDaConta();

    $this->actingAs($owner)->from('/app/apis/tokens')->post('/app/apis/tokens', ['nome' => '', 'escopos' => []]);

    $this->actingAs($owner)->get('/app/apis/tokens')
        ->assertOk()
        ->assertSee('id="modal-novo-token" data-trava-scroll', false)
        ->assertSee('data-tk-abrir="1"', false);
});

it('recusa colaborador que não é dono, na leitura e na emissão', function () {
    [$owner, $conta] = donoDaConta();

    $membro = User::factory()->create();
    AccountMember::create([
        'account_id' => $conta->id,
        'user_id' => $membro->id,
        'papel' => AccountMember::PAPEL_ADMIN,
        'entrou_em' => now(),
    ]);

    $this->actingAs($membro)->get('/app/apis/tokens')->assertForbidden();

    $this->actingAs($membro)->post('/app/apis/tokens', [
        'nome' => 'atalho',
        'escopos' => ['consultas:pesquisa-previa-bens'],
    ])->assertForbidden();

    expect(ApiToken::count())->toBe(0);
});

it('recusa toda gestão da API à conta ainda não liberada à mão', function () {
    $owner = User::factory()->create();
    $conta = app(AccountService::class)->ensureForOwner($owner)->account;

    $this->actingAs($owner)->get('/app/apis/tokens')->assertForbidden();
    $this->actingAs($owner)->post('/app/apis/tokens', [
        'nome' => 'atalho',
        'escopos' => ['consultas:pesquisa-previa-bens'],
    ])->assertForbidden();
    $this->actingAs($owner)->post('/app/apis/webhook', [
        'webhook_url' => 'https://erp.exemplo.com/webhook',
    ])->assertForbidden();

    expect(ApiToken::count())->toBe(0)
        ->and($conta->fresh()->webhook_url)->toBeNull();
});

it('Gratuito liberado à mão vê o atalho de tokens; sem liberação, o pedido de acesso', function () {
    $semLiberacao = User::factory()->create();
    app(AccountService::class)->ensureForOwner($semLiberacao);

    $this->actingAs($semLiberacao)->get('/app/apis')
        ->assertOk()
        ->assertSee('Pedir acesso à API', false)
        ->assertDontSee('data-api-token-cta', false);

    $liberado = User::factory()->create();
    app(AccountService::class)->ensureForOwner($liberado);
    liberarApiTeste($liberado);

    $this->actingAs($liberado)->get('/app/apis')
        ->assertOk()
        ->assertSee('data-api-token-cta', false)
        ->assertDontSee('Pedir acesso à API', false);
});

it('cancelar não bloqueia; retirar a liberação bloqueia a gestão sem apagar token', function () {
    [$owner, $conta] = donoDaConta();

    $this->actingAs($owner)->post('/app/apis/tokens', [
        'nome' => 'ERP',
        'escopos' => ['consultas:pesquisa-previa-bens'],
    ]);
    $token = ApiToken::firstOrFail();

    $owner->subscription()->update(['status' => App\Models\AccountSubscription::STATUS_CANCELADA]);
    $owner->unsetRelation('subscription');
    $this->actingAs($owner)->get('/app/apis/tokens')->assertOk();

    $conta->forceFill(['api_liberada_em' => null])->save();
    $this->actingAs($owner)->get('/app/apis/tokens')->assertForbidden();
    $this->actingAs($owner)->delete('/app/apis/tokens/'.$token->id)->assertForbidden();

    expect(ApiToken::find($token->id))->not->toBeNull();
});

it('recusa emissão sem escopo escolhido', function () {
    [$owner] = donoDaConta();

    $this->actingAs($owner)
        ->post('/app/apis/tokens', ['nome' => 'sem escopo'])
        ->assertSessionHasErrors('escopos');

    expect(ApiToken::count())->toBe(0);
});

it('revoga pela tela', function () {
    [$owner] = donoDaConta();

    $this->actingAs($owner)->post('/app/apis/tokens', [
        'nome' => 'ERP',
        'escopos' => ['consultas:pesquisa-previa-bens'],
    ]);

    $token = ApiToken::firstOrFail();

    $this->actingAs($owner)
        ->delete('/app/apis/tokens/'.$token->id)
        ->assertRedirect(route('app.apis.tokens'));

    expect(ApiToken::find($token->id))->toBeNull();
});

it('não deixa a rota da tela ser confundida com a doc de uma API chamada tokens', function () {
    [$owner] = donoDaConta();

    // `app/apis/{slug}` casa `[a-z0-9-]+`, e "tokens" casa. A ordem de registro é o que decide.
    //
    // ⚠️ A âncora é "Emitir token", não o `<h1>`: desde 2026-08-31 o título da tela é o da FAMÍLIA
    // ("Minha conta"), porque ela virou aba — quem nomeia a tela é a aba ativa. O que este teste
    // protege é o ROTEAMENTO, então ele precisa de um texto que só exista aqui e que não mude
    // quando a moldura mudar.
    $this->actingAs($owner)->get('/app/apis/tokens')
        ->assertOk()
        ->assertSee('Emitir token', false)
        ->assertSee('API e consumo', false);
});

/*
|--------------------------------------------------------------------------
| Só API com endpoint pode receber token (2026-08-31)
|--------------------------------------------------------------------------
|
| Antes, o catálogo devolvia tudo e a tela só avisava em letra pequena. O resultado era um token
| que autentica, passa no escopo e recebe 404 na primeira consulta — um defeito que só aparece
| depois de o cliente escrever o cliente HTTP dele.
*/

it('o catálogo da tela marca quais APIs podem ser escolhidas', function () {
    $emissiveis = app(App\Support\Api\EscoposApi::class)->emissiveis();

    // O card CONTINUA na lista: é ele que anuncia o que vem, e sumir com ele faria o integrador
    // achar que a fonte não existe.
    expect($emissiveis)->toHaveKey('consultas:certidao-tjmg-civel');
    expect($emissiveis['consultas:certidao-tjmg-civel']['disponivel'])->toBeFalse();

    expect($emissiveis['consultas:certidao-inteiro-teor']['disponivel'])->toBeTrue();
});

it('o servidor recusa escopo sem endpoint — o `disabled` da tela some com um F12', function () {
    [$owner] = donoDaConta();

    $r = $this->actingAs($owner)->post(route('app.apis.tokens.store'), [
        'nome' => 'Tentativa',
        'escopos' => ['consultas:certidao-tjmg-civel'],
    ]);

    $r->assertSessionHasErrors('escopos');
    expect(App\Models\ApiToken::count())->toBe(0);
});

it('a mensagem separa "ainda não abriu" de "não existe" — são ações diferentes', function () {
    [$owner] = donoDaConta();

    $this->actingAs($owner)->post(route('app.apis.tokens.store'), [
        'nome' => 'Tentativa',
        // Um de cada: o primeiro é só cedo demais (nada a corrigir, é esperar); o segundo é erro
        // de digitação ou catálogo que mudou.
        'escopos' => ['consultas:certidao-tjmg-civel', 'consultas:nao-existe'],
    ])->assertSessionHasErrors('escopos');

    $erro = session('errors')->first('escopos');

    expect($erro)->toContain('ainda não têm endpoint');
    expect($erro)->toContain('consultas:certidao-tjmg-civel');
    expect($erro)->toContain('não existem');
    expect($erro)->toContain('consultas:nao-existe');
});

it('emite normalmente para API que já tem endpoint', function () {
    [$owner] = donoDaConta();

    $this->actingAs($owner)->post(route('app.apis.tokens.store'), [
        'nome' => 'Parceiro',
        'escopos' => ['consultas:visualizacao-matricula', 'consultas:certidao-inteiro-teor'],
    ])->assertRedirect(route('app.apis.tokens'));

    expect(App\Models\ApiToken::count())->toBe(1);
});

// ---------------------------------------------------------------------------------------------
// Validade — o campo deixou de ser `<input type="date">` em 2026-08-31
// ---------------------------------------------------------------------------------------------
//
// 🔴 O motivo é do NAVEGADOR, não de gosto: o Chrome monta o formato do date picker pela língua da
// interface dele e ignora o `lang="pt-BR"` do documento (medido nos dois lugares — no `<html>` e no
// próprio input). Num navegador em inglês o campo pedia `mm/dd/yyyy` a um brasileiro, e quem
// digitasse "03/09" querendo 3 de setembro emitia um token que morre em 9 de março.

it('lê a validade em DD/MM/AAAA — o dia é o dia, não o mês', function () {
    [$owner] = donoDaConta();

    // 03/09 é 3 de SETEMBRO. Lido como `m/d/Y` viraria 9 de março — data no passado, que o
    // `after:today` recusaria: o bug se disfarçaria de "data inválida" em vez de aparecer.
    $alvo = now()->addMonths(2)->startOfMonth()->addDays(2);

    $this->actingAs($owner)->post(route('app.apis.tokens.store'), [
        'nome' => 'Com prazo',
        'escopos' => ['consultas:pesquisa-previa-bens'],
        'expira_em' => $alvo->format('d/m/Y'),
    ])->assertRedirect(route('app.apis.tokens'));

    $token = ApiToken::firstOrFail();

    expect($token->expires_at->format('d/m/Y'))->toBe($alvo->format('d/m/Y'));
});

it('continua aceitando ISO — cliente, curl e teste antigos não pararam', function () {
    [$owner] = donoDaConta();

    $alvo = now()->addDays(45);

    $this->actingAs($owner)->post(route('app.apis.tokens.store'), [
        'nome' => 'ISO',
        'escopos' => ['consultas:pesquisa-previa-bens'],
        'expira_em' => $alvo->toDateString(),
    ])->assertRedirect(route('app.apis.tokens'));

    expect(ApiToken::firstOrFail()->expires_at->format('Y-m-d'))->toBe($alvo->toDateString());
});

it('recusa data ilegível em vez de emitir SEM prazo', function () {
    [$owner] = donoDaConta();

    // O silêncio é o perigo: normalizar para `null` daria um token ETERNO a quem pediu prazo, e a
    // tela diria "criado" sem nenhuma pista de que a validade sumiu.
    $this->actingAs($owner)->post(route('app.apis.tokens.store'), [
        'nome' => 'Lixo',
        'escopos' => ['consultas:pesquisa-previa-bens'],
        'expira_em' => 'amanhã de manhã',
    ])->assertSessionHasErrors('expira_em');

    expect(ApiToken::count())->toBe(0);
});

it('emite sem prazo quando o campo vem vazio', function () {
    [$owner] = donoDaConta();

    $this->actingAs($owner)->post(route('app.apis.tokens.store'), [
        'nome' => 'Sem prazo',
        'escopos' => ['consultas:pesquisa-previa-bens'],
        'expira_em' => '',
    ])->assertRedirect(route('app.apis.tokens'));

    expect(ApiToken::firstOrFail()->expires_at)->toBeNull();
});

it('a tela pede DD/MM/AAAA e não deixa o navegador escolher o formato', function () {
    [$owner] = donoDaConta();

    $html = $this->actingAs($owner)->get(route('app.apis.tokens'))->assertOk()->getContent();

    expect($html)->toContain('placeholder="DD/MM/AAAA"');
    // Se alguém "consertar" o campo de volta para o picker nativo, o formato volta a ser o do
    // navegador e o bug ressuscita calado.
    expect($html)->not->toContain('name="expira_em" id="expira_em" type="date"');
    expect($html)->not->toContain('type="date" name="expira_em"');
});

it('lista as APIs em construção sem oferecer checkbox para elas', function () {
    [$owner] = donoDaConta();

    $html = $this->actingAs($owner)->get(route('app.apis.tokens'))->assertOk()->getContent();

    // Continuam VISÍVEIS — é o card que anuncia o que vem.
    expect($html)->toContain('consultas:certidao-tjmg-civel');

    // Mas sem controle: checkbox desabilitado é ruído, e some com um F12 de qualquer jeito (quem
    // recusa de verdade é o servidor, coberto pelo teste do `disabled` acima).
    expect($html)->not->toContain('value="consultas:certidao-tjmg-civel"');
});
