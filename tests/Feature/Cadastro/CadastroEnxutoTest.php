<?php

use App\Models\Cliente;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    Cache::flush();
    // Receita "fora do ar" por padrão: o cadastro nunca pode depender dela. Um único fake com
    // closure (o primeiro `Http::fake` casa primeiro, então um segundo nunca valeria): o teste
    // que precisa de resposta a põe em `$GLOBALS['receitaEnxuto']`.
    $GLOBALS['receitaEnxuto'] = null;
    Http::fake(fn () => $GLOBALS['receitaEnxuto'] !== null
        ? Http::response($GLOBALS['receitaEnxuto'], 200)
        : Http::response([], 503));
});

// Nome próprio: helper Pest é GLOBAL e `cadastroPayload` já existe no CadastroFasesTest.
function payloadEnxuto(array $overrides = []): array
{
    return array_merge([
        'form_versao' => '2',
        'nome' => 'Joana Prado Lima',
        'email' => 'joana.enxuto@escritorio.com.br',
        'telefone' => '67991234567',
        'senha' => 'Xk9382mZqp01',
        'senha_confirmation' => 'Xk9382mZqp01',
        'cpf' => '11144477735',
        'documento' => '11222333000181',
        'perfil_conta' => 'advogado',
        'oab_numero' => '12345',
        'oab_uf' => 'MS',
        'origem_cadastro' => 'instagram',
        'origem_utm' => json_encode(['utm_source' => 'instagram', 'utm_campaign' => 'setembro']),
        'terms_aceitos' => '1',
    ], $overrides);
}

function postEnxuto(array $payload)
{
    return test()->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->postJson('/cadastro', $payload);
}

it('cria a conta so com os campos do formulario novo', function () {
    postEnxuto(payloadEnxuto())->assertOk()->assertJsonPath('success', true);

    $user = User::where('email', 'joana.enxuto@escritorio.com.br')->firstOrFail();

    expect($user->name)->toBe('Joana');
    expect($user->sobrenome)->toBe('Prado Lima');
    expect($user->cpf)->toBe('11144477735');
    expect($user->oab_numero)->toBe('12345');
    expect($user->oab_uf)->toBe('MS');
    expect($user->persona)->toBe('advogado');
    expect($user->origem_cadastro)->toBe('instagram');
    expect($user->origem_utm)->toBe(['utm_source' => 'instagram', 'utm_campaign' => 'setembro']);
    expect($user->objetivo_inicial)->toBeNull();
    expect($user->volume_consultas_mes)->toBeNull();
    expect($user->cargo)->toBeNull();
});

it('exige cpf e origem no formulario novo', function () {
    postEnxuto(payloadEnxuto(['cpf' => '', 'origem_cadastro' => '']))
        ->assertStatus(422)
        ->assertJsonValidationErrors(['cpf', 'origem_cadastro']);
});

it('recusa origem fora do vocabulario', function () {
    postEnxuto(payloadEnxuto(['origem_cadastro' => 'tiktok-hack']))
        ->assertStatus(422)
        ->assertJsonValidationErrors(['origem_cadastro']);
});

it('recusa nome de uma palavra so no formulario novo', function () {
    postEnxuto(payloadEnxuto(['nome' => 'Joana']))
        ->assertStatus(422)
        ->assertJsonPath('errors.nome.0', 'Informe nome e sobrenome.');
});

it('exige a UF quando a OAB vem preenchida e recusa OAB mal formada', function () {
    postEnxuto(payloadEnxuto(['oab_uf' => '']))->assertStatus(422)->assertJsonValidationErrors(['oab_uf']);
    postEnxuto(payloadEnxuto(['oab_numero' => 'abc']))->assertStatus(422)->assertJsonValidationErrors(['oab_numero']);
    postEnxuto(payloadEnxuto(['oab_uf' => 'XX']))->assertStatus(422)->assertJsonValidationErrors(['oab_uf']);
});

it('normaliza a OAB (pontos fora, letra maiuscula)', function () {
    postEnxuto(payloadEnxuto(['oab_numero' => '12.345-a', 'oab_uf' => 'ms']))->assertOk();

    $user = User::where('email', 'joana.enxuto@escritorio.com.br')->firstOrFail();
    expect($user->oab_numero)->toBe('12345A');
    expect($user->oab_uf)->toBe('MS');
});

it('usa a razao social da Receita quando a empresa nao vem', function () {
    $GLOBALS['receitaEnxuto'] = [
        'cnpj' => '11222333000181',
        'razao_social' => 'PRADO ADVOGADOS ASSOCIADOS',
        'descricao_situacao_cadastral' => 'ATIVA',
        'situacao_cadastral' => 2,
        'cnae_fiscal' => 6911701,
    ];

    // Fluxo real: a tela consulta a ficha ao sair do campo CNPJ, e o POST só lê o cache dela.
    test()->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
        ->postJson('/cadastro/consultar-documento', ['documento' => '11222333000181'])
        ->assertOk()
        ->assertJsonPath('razao_social', 'PRADO ADVOGADOS ASSOCIADOS');

    postEnxuto(payloadEnxuto())->assertOk();

    $user = User::where('email', 'joana.enxuto@escritorio.com.br')->firstOrFail();
    expect($user->empresa)->toBe('PRADO ADVOGADOS ASSOCIADOS');
    expect(Cliente::where('user_id', $user->id)->where('is_empresa_propria', true)->value('razao_social'))
        ->toBe('PRADO ADVOGADOS ASSOCIADOS');
});

it('cai no nome completo quando a Receita esta fora do ar', function () {
    postEnxuto(payloadEnxuto())->assertOk();

    expect(User::where('email', 'joana.enxuto@escritorio.com.br')->value('empresa'))->toBe('Joana Prado Lima');
});

it('nunca chama a Receita no POST: sem ficha em cache usa o nome completo', function () {
    // A Receita responderia — mas o submit não pode esperar por ela (timeout de 20s). Quem
    // consulta é a tela, ao sair do campo; o POST só lê o que ficou no cache.
    $GLOBALS['receitaEnxuto'] = [
        'cnpj' => '11222333000181',
        'razao_social' => 'PRADO ADVOGADOS ASSOCIADOS',
        'descricao_situacao_cadastral' => 'ATIVA',
        'situacao_cadastral' => 2,
    ];

    postEnxuto(payloadEnxuto())->assertOk();

    expect(User::where('email', 'joana.enxuto@escritorio.com.br')->value('empresa'))->toBe('Joana Prado Lima');
    Http::assertNotSent(fn ($request) => str_contains($request->url(), '11222333000181'));
});

it('e-mail repetido recusa antes de qualquer consulta a Receita', function () {
    User::factory()->create(['email' => 'joana.enxuto@escritorio.com.br']);

    postEnxuto(payloadEnxuto())->assertStatus(422)->assertJsonValidationErrors(['email']);

    Http::assertNotSent(fn ($request) => str_contains($request->url(), '11222333000181'));
});

it('funil grava persona neutra quando a etapa chega antes do chip', function () {
    test()->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
        ->post('/cadastro/etapa', ['etapa' => 1])->assertNoContent();
    test()->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
        ->post('/cadastro/etapa', ['etapa' => 2, 'perfil_conta' => ''])->assertNoContent();
    test()->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
        ->post('/cadastro/etapa', ['etapa' => 2, 'perfil_conta' => 'advogado'])->assertNoContent();

    $linhas = App\Models\SignupFunilDia::query()->orderBy('etapa')->orderBy('persona')
        ->get(['etapa', 'persona', 'total'])
        ->map(fn ($l) => $l->etapa.':'.$l->persona.':'.$l->total)->all();

    expect($linhas)->toBe(['1:nao_informado:1', '2:advogado:1', '2:nao_informado:1']);
});

it('painel do cadastro mostra a persona neutra como Nao informado', function () {
    App\Models\SignupFunilDia::registrar(1, 'nao_informado');
    $admin = User::factory()->create(['is_admin' => true]);

    $this->actingAs($admin)->get(route('app.admin.sistema', ['gaveta' => 'cadastro']))->assertOk()->assertSee('Não Informado');
});

it('sem CNPJ usa o CPF como documento e o nome como empresa', function () {
    postEnxuto(payloadEnxuto(['documento' => '', 'sem_cnpj' => '1']))->assertOk();

    $user = User::where('email', 'joana.enxuto@escritorio.com.br')->firstOrFail();
    expect($user->cnpj)->toBe('11144477735');
    expect($user->empresa)->toBe('Joana Prado Lima');
    expect(Cliente::where('user_id', $user->id)->where('is_empresa_propria', true)->value('tipo_pessoa'))->toBe('PF');
});

it('exige CNPJ quando a caixa sem CNPJ nao foi marcada', function () {
    postEnxuto(payloadEnxuto(['documento' => '']))->assertStatus(422)->assertJsonValidationErrors(['documento']);
});

it('manda para o primeiro objetivo da persona quando nao ha objetivo', function () {
    $esperado = collect(config('cadastro.objetivos.advogado'))->first()['destino'];

    postEnxuto(payloadEnxuto())->assertOk()->assertJsonPath('redirect', $esperado);
});

it('descarta utm forjado sem derrubar o cadastro', function () {
    postEnxuto(payloadEnxuto(['origem_utm' => '{"hack":"x"']))->assertOk();

    expect(User::where('email', 'joana.enxuto@escritorio.com.br')->value('origem_utm'))->toBeNull();
});

it('continua aceitando o formulario antigo (aba aberta durante o deploy)', function () {
    postEnxuto([
        'nome' => 'Joana',
        'sobrenome' => 'Prado',
        'email' => 'joana.v1@escritorio.com.br',
        'telefone' => '67991234567',
        'senha' => 'Xk9382mZqp01',
        'senha_confirmation' => 'Xk9382mZqp01',
        'perfil_conta' => 'empresa',
        'empresa' => 'Prado Servicos Ltda',
        'documento' => '11222333000181',
        'volume_consultas_mes' => 'ate-10',
        'objetivo_inicial' => 'regularidade-propria',
        'terms_aceitos' => '1',
    ])->assertOk();

    $user = User::where('email', 'joana.v1@escritorio.com.br')->firstOrFail();
    expect($user->sobrenome)->toBe('Prado');
    expect($user->origem_cadastro)->toBeNull();
    expect($user->objetivo_inicial)->toBe('regularidade-propria');
});

it('valida a etapa conta com nome completo e senha juntos', function () {
    $resposta = test()->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->postJson('/cadastro/validar-etapa', [
        'etapa' => 'conta',
        'nome' => 'Joana',
        'email' => 'nao-e-email',
        'telefone' => '67991234567',
        'senha' => 'curta',
        'senha_confirmation' => 'curta',
    ]);

    $resposta->assertStatus(422);
    expect(array_keys($resposta->json('errors')))->toEqualCanonicalizing(['nome', 'email', 'senha']);
});

it('valida a etapa perfil exigindo cpf e origem', function () {
    test()->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->postJson('/cadastro/validar-etapa', [
        'etapa' => 'perfil',
        'documento' => '11222333000181',
    ])->assertStatus(422)->assertJsonStructure(['errors' => ['cpf', 'origem_cadastro']]);
});

it('conta criada pelo formulario novo entra no funil do painel', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    User::factory()->create(['objetivo_inicial' => null, 'origem_cadastro' => null]); // convidado
    User::factory()->create(['objetivo_inicial' => null, 'origem_cadastro' => 'google']); // v2
    User::factory()->create(['objetivo_inicial' => 'regularidade-propria']); // v1

    expect($this->actingAs($admin)->get(route('app.admin.sistema', ['gaveta' => 'cadastro']))->assertOk()->viewData('cadastro')['contasCriadas'])->toBe(2);
});

it('mostra origem e OAB na ficha do usuario no admin', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $alvo = User::factory()->create([
        'origem_cadastro' => 'instagram',
        'origem_utm' => ['utm_source' => 'instagram', 'utm_campaign' => 'setembro'],
        'oab_numero' => '12345',
        'oab_uf' => 'MS',
    ]);

    $this->actingAs($admin)->get(route('app.admin.cliente', $alvo))
        ->assertOk()
        ->assertSee('Como conheceu')
        ->assertSee('Instagram')
        ->assertSee('setembro')
        ->assertSee('12345/MS');
});

// ───── "Como nos conheceu?" inclui assistente de IA (2026-11-05) ─────
// Canal novo de descoberta: quem chega por resposta de ChatGPT/Gemini/Claude não é busca no
// Google nem indicação, e cair em "Outro" apaga justamente o canal que se quer medir.

it('aceita a pesquisa em IA como canal de descoberta', function () {
    postEnxuto(payloadEnxuto(['origem_cadastro' => 'ia']))->assertOk()->assertJsonPath('success', true);

    expect(User::where('email', 'joana.enxuto@escritorio.com.br')->firstOrFail()->origem_cadastro)->toBe('ia');
});

it('oferece a IA na lista de "Como nos conheceu?" do cadastro', function () {
    $rotulo = config('cadastro.origens.ia');

    expect($rotulo)->toBeString()->not->toBeEmpty();
    test()->get('/cadastro')->assertOk()->assertSee('value="ia"', false)->assertSee($rotulo, false);
});

it('traduz o canal de IA na ficha do usuario no admin', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $alvo = User::factory()->create(['origem_cadastro' => 'ia']);
    $rotulo = config('cadastro.origens.ia');

    // Sem a guarda o assertSee(null) passaria vazio — asserção que não pode falhar.
    expect($rotulo)->toBeString()->not->toBeEmpty();
    test()->actingAs($admin)->get(route('app.admin.cliente', $alvo))->assertOk()->assertSee($rotulo, false);
});
