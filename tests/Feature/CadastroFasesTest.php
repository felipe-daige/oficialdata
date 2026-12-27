<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Cadastro em fases (/cadastro), 2026-08-16.
 *
 * Cobre o que o wizard mudou no CONTRATO do signup, não a pintura da tela: quais campos passaram
 * a ser condicionais por persona, o vocabulário novo (persona 'outro', volume, objetivo) e o
 * destino pós-cadastro — que agora sai de whitelist e é a única coisa aqui capaz de virar
 * open redirect se alguém trocar o mapa por input do cliente.
 */
function cadastroPayload(array $overrides = []): array
{
    return array_merge([
        'nome' => 'Joana',
        'sobrenome' => 'Prado',
        'email' => 'joana@escritorio.com.br',
        'telefone' => '67991234567',
        'senha' => 'Xk9382mZqp01',
        'senha_confirmation' => 'Xk9382mZqp01',
        'perfil_conta' => 'empresa',
        'empresa' => 'Prado Servicos Ltda',
        'documento' => '11222333000181',
        'volume_consultas_mes' => 'ate-10',
        'objetivo_inicial' => 'regularidade-propria',
        'terms_aceitos' => '1',
    ], $overrides);
}

function postCadastro(array $payload)
{
    return test()->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->postJson('/cadastro', $payload);
}

// ----------------------------------------------------------------- rota e tela

it('serve o cadastro em duas etapas com os campos novos', function () {
    $html = $this->get('/cadastro')->assertOk()->getContent();

    expect($html)->toContain('data-fase="1"')->toContain('data-fase="2"')->not->toContain('data-fase="3"');
    expect($html)->toContain('name="form_versao" value="2"');
    // `intencao` + `objetivo_inicial` voltaram em 2026-11-05 como os dois níveis da etapa 2
    // (cartão e subtipo). `volume_consultas_mes`, `sobrenome` e `cargo` seguem fora.
    foreach (['nome', 'email', 'telefone', 'senha', 'senha_confirmation', 'cpf', 'documento', 'sem_cnpj', 'oab_numero', 'oab_uf', 'origem_cadastro', 'origem_utm', 'perfil_conta', 'intencao', 'objetivo_inicial', 'terms_aceitos'] as $campo) {
        expect($html)->toContain('name="'.$campo.'"');
    }
    foreach (['sobrenome', 'cargo', 'volume_consultas_mes'] as $campo) {
        expect($html)->not->toContain('name="'.$campo.'"');
    }
    expect($html)->not->toContain('id="mobile-menu-btn"');
});

it('oferece advogado antes de contador nos chips de area', function () {
    $html = $this->get('/cadastro')->assertOk()->getContent();

    expect(strpos($html, 'value="advogado"'))->toBeLessThan(strpos($html, 'value="contador"'));
});

it('carrega a captura de origem na landing e no cadastro', function () {
    expect($this->get('/cadastro')->getContent())->toContain("sessionStorage.setItem('od_origem'");
    expect($this->get('/')->getContent())->toContain("sessionStorage.setItem('od_origem'");
});

it('mantem /criar-conta funcionando com 301 e preserva a persona da landing', function () {
    $this->get('/criar-conta?persona=advogado')
        ->assertStatus(301)
        ->assertRedirect('/cadastro?persona=advogado');
});

// ----------------------------------------------------------------- persona 'outro'

it('aceita persona outro e guarda a area digitada', function () {
    postCadastro(cadastroPayload([
        'perfil_conta' => 'outro',
        'persona_outro' => 'Seguradora',
        'objetivo_inicial' => 'consulta-avulsa',
        // faturamento não é pedido fora de empresa/contador
        'faturamento' => null,
    ]))->assertOk();

    $user = User::where('email', 'joana@escritorio.com.br')->firstOrFail();

    expect($user->persona)->toBe('outro');
    expect($user->persona_outro)->toBe('Seguradora');
    // 'outro' não é visão de navegação: fica sem preferência e cai no default da sidebar.
    expect($user->dashboard_prefs)->toBeNull();
});

it('exige a area quando a persona e outro', function () {
    postCadastro(cadastroPayload([
        'perfil_conta' => 'outro',
        'objetivo_inicial' => 'consulta-avulsa',
    ]))->assertStatus(422)->assertJsonPath('errors.persona_outro.0', 'Diga em qual área você atua.');
});

it('descarta a area digitada quando a persona nao e outro', function () {
    postCadastro(cadastroPayload(['persona_outro' => 'Seguradora']))->assertOk();

    expect(User::where('email', 'joana@escritorio.com.br')->firstOrFail()->persona_outro)->toBeNull();
});

// ----------------------------------------------------------------- faturamento saiu do cadastro

it('nao pede faturamento de ninguem, nem de empresa e contador', function () {
    postCadastro(cadastroPayload(['perfil_conta' => 'contador', 'objetivo_inicial' => 'regularidade-cliente']))
        ->assertOk();

    $user = User::where('email', 'joana@escritorio.com.br')->firstOrFail();

    expect($user->faturamento_anual)->toBeNull();
    // Persona que É visão de navegação entra com a sidebar já empacotada.
    expect($user->dashboard_prefs)->toBe(['visao' => 'contador']);
});

it('ignora o campo faturamento se um cliente antigo ainda mandar', function () {
    postCadastro(cadastroPayload(['faturamento' => 'ate-1m']))->assertOk();

    expect(User::where('email', 'joana@escritorio.com.br')->firstOrFail()->faturamento_anual)->toBeNull();
});

// ----------------------------------------------------------------- volume e objetivo

it('aceita cadastro v1 sem volume de consultas', function () {
    postCadastro(cadastroPayload(['volume_consultas_mes' => null]))->assertOk();
});

it('recusa objetivo inicial inventado', function () {
    postCadastro(cadastroPayload(['objetivo_inicial' => 'roubar-o-banco']))
        ->assertStatus(422)
        ->assertJsonValidationErrors('objetivo_inicial');
});

it('cargo deixou de ser obrigatorio', function () {
    postCadastro(cadastroPayload(['cargo' => null]))->assertOk();

    expect(User::where('email', 'joana@escritorio.com.br')->firstOrFail()->cargo)->toBeNull();
});

// ----------------------------------------------------------------- destino pós-cadastro

it('manda o titular para o destino do objetivo escolhido', function () {
    postCadastro(cadastroPayload([
        'perfil_conta' => 'advogado',
        'cpf' => '11144477735',
        'faturamento' => null,
        'objetivo_inicial' => 'monitorar-processo',
    ]))->assertOk()->assertJsonPath('redirect', '/app/processos');

    $user = User::where('email', 'joana@escritorio.com.br')->firstOrFail();
    expect($user->persona)->toBe('advogado')
        ->and($user->dashboard_prefs)->toBe(['visao' => 'advogado'])
        ->and($user->visaoNavegacao())->toBe('advogado');
});

it('so redireciona para caminho do proprio app (whitelist)', function () {
    // O cliente manda SLUG, nunca URL: qualquer tentativa de injetar destino morre na validação
    // do vocabulário, e o redirect segue saindo do config.
    postCadastro(cadastroPayload(['objetivo_inicial' => 'https://evil.example/app/dashboard']))
        ->assertStatus(422)
        ->assertJsonValidationErrors('objetivo_inicial');

    postCadastro(cadastroPayload())
        ->assertOk()
        ->assertJsonPath('redirect', config('cadastro.objetivos.empresa.regularidade-propria.destino'));
});

// ----------------------------------------------------------------- validação por fase

it('valida uma fase sem criar conta nem vazar dado', function () {
    $response = $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->postJson('/cadastro/validar-etapa', [
        'etapa' => 'dados',
        'nome' => 'Joana',
        'sobrenome' => 'Prado',
        'email' => 'nao-e-email',
        'telefone' => '67991234567',
    ]);

    $response->assertStatus(422)->assertJsonPath('ok', false);
    expect(array_keys($response->json()))->toBe(['ok', 'errors']);
    expect($response->json('errors'))->toHaveKey('email');
    // Conta pelo e-mail do payload, não pelo total da tabela: o banco de teste é compartilhado
    // entre sessões e um count() global falha por vizinho, não por regressão.
    expect(User::where('email', 'nao-e-email')->exists())->toBeFalse();
});

it('avisa na fase 2 que o e-mail ja tem conta, com a frase generica do POST final', function () {
    User::factory()->create(['email' => 'joana@escritorio.com.br']);

    $response = $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->postJson('/cadastro/validar-etapa', [
        'etapa' => 'dados',
        'nome' => 'Joana',
        'sobrenome' => 'Prado',
        'email' => 'joana@escritorio.com.br',
        'telefone' => '67991234567',
    ]);

    $response->assertStatus(422);
    // Anti-enumeração: a resposta não confirma que a conta existe.
    expect($response->json('errors.email'))->not->toContain('cadastrado');
    expect($response->json('errors.email'))->toContain('Não foi possível concluir o cadastro');
});

it('recusa etapa desconhecida na validacao parcial', function () {
    $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
        ->postJson('/cadastro/validar-etapa', ['etapa' => 'tudo'])
        ->assertStatus(422)
        ->assertJsonPath('ok', false);
});

it('checa o cpf do responsavel na fase da empresa quando a persona e advogado', function () {
    $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
        ->postJson('/cadastro/validar-etapa', [
            'etapa' => 'empresa',
            'perfil_conta' => 'advogado',
            'empresa' => 'Prado Advogados',
            'documento' => '11222333000181',
            'volume_consultas_mes' => 'ate-10',
        ])
        ->assertStatus(422)
        ->assertJsonPath('errors.cpf', 'Informe o CPF do responsável, ele é o solicitante das certidões judiciais.');
});

it('aplica rate limit na validacao de fase (anti-enumeracao)', function () {
    $payload = ['etapa' => 'dados', 'nome' => 'A', 'sobrenome' => 'B', 'email' => 'a@b.com.br', 'telefone' => '67991234567'];

    for ($i = 0; $i < 20; $i++) {
        $this->postJson('/cadastro/validar-etapa', $payload);
    }

    $this->postJson('/cadastro/validar-etapa', $payload)->assertStatus(429);
});

// ----------------------------------------------------------------- rota antiga

it('nao aceita mais POST na rota antiga do cadastro', function () {
    // A página pré-2026-08-16 não tem os campos que passaram a ser obrigatórios e manda faixas
    // de faturamento que a validação nova rejeita: aceitar aquele envio devolvia um 422 sobre
    // campos que não existem no DOM dela. Sem a rota, o navegador cai em 405 e ela recarrega.
    $this->post('/criar-conta', cadastroPayload())->assertStatus(405);
});

// ----------------------------------------------------------------- trilha da anonimização

it('nao guarda o dado pessoal apagado na trilha da anonimizacao', function () {
    $admin = App\Models\User::factory()->create(['is_admin' => true]);
    $alvo = App\Models\User::factory()->create([
        'email' => 'titular@example.com',
        'cpf' => '11144477735',
        'telefone' => '67991234567',
        'oab_numero' => '12345',
        'oab_uf' => 'MS',
        'origem_utm' => ['utm_source' => 'google'],
    ]);

    app(App\Services\Admin\AdminAcaoService::class)->anonimizarUsuario($admin, $alvo, 'pedido do titular');

    $log = App\Models\AdminActionLog::where('target_user_id', $alvo->id)
        ->where('acao', 'usuario_anonimizar')
        ->firstOrFail();

    expect($alvo->fresh()->cpf)->toBeNull();
    expect($alvo->fresh()->oab_numero)->toBeNull();
    expect($alvo->fresh()->oab_uf)->toBeNull();
    expect($alvo->fresh()->origem_utm)->toBeNull();
    // O log prova que o campo tinha valor, sem repetir o valor em outra tabela.
    expect($log->detalhe['antes']['cpf'])->toBe('[preenchido]');
    expect($log->detalhe['antes']['email'])->toBe('[preenchido]');
    expect($log->detalhe['antes']['telefone'])->toBe('[preenchido]');
    expect($log->detalhe['antes']['oab_numero'])->toBe('[preenchido]');
    expect(json_encode($log->detalhe))->not->toContain('11144477735');
    expect(json_encode($log->detalhe))->not->toContain('titular@example.com');
    expect(json_encode($log->detalhe))->not->toContain('12345');
});

// ----------------------------------------------------------------- funil e painel

it('conta a etapa alcancada sem guardar identificador nenhum', function () {
    $this->post('/cadastro/etapa', ['etapa' => 3, 'perfil_conta' => 'advogado'])->assertNoContent();
    $this->post('/cadastro/etapa', ['etapa' => 3, 'perfil_conta' => 'advogado'])->assertNoContent();

    $linha = App\Models\SignupFunilDia::where('etapa', 3)->where('persona', 'advogado')->firstOrFail();

    expect($linha->total)->toBe(2);
    // A tabela não tem onde guardar quem passou por ali — é o que permite contar sem consentimento.
    expect(array_keys($linha->getAttributes()))
        ->not->toContain('ip')->not->toContain('user_agent')->not->toContain('session_id');
});

it('ignora etapa fora da faixa sem estourar erro no visitante', function () {
    $this->post('/cadastro/etapa', ['etapa' => 99, 'perfil_conta' => 'empresa'])->assertNoContent();

    expect(App\Models\SignupFunilDia::where('etapa', 99)->exists())->toBeFalse();
});

it('opcao cadastrada pelo admin sobrepoe o padrao do codigo na validacao', function () {
    App\Models\CadastroOpcao::create([
        'tipo' => 'objetivo', 'persona' => 'empresa', 'slug' => 'auditar-fornecedor',
        'label' => 'Auditar um fornecedor', 'destino' => '/app/consultas?kit=fiscal-compliance',
    ]);
    app(App\Services\Cadastro\CadastroOpcoesService::class)->esquecer();

    // Objetivo saiu da tela no cadastro enxuto (2026-09-28); segue valendo para cliente v1.
    postCadastro(cadastroPayload(['objetivo_inicial' => 'auditar-fornecedor']))
        ->assertOk()
        ->assertJsonPath('redirect', '/app/consultas?kit=fiscal-compliance');

    // A lista da persona passou a ser só a do admin: o slug do config não vale mais.
    postCadastro(cadastroPayload(['email' => 'outra@escritorio.com.br', 'objetivo_inicial' => 'regularidade-propria']))
        ->assertStatus(422)
        ->assertJsonValidationErrors('objetivo_inicial');
});

it('recusa destino de objetivo fora do proprio app no painel', function () {
    $admin = App\Models\User::factory()->create(['is_admin' => true]);

    $this->actingAs($admin)->post('/app/admin/cadastro/opcoes', [
        'tipo' => 'objetivo', 'persona' => 'empresa', 'slug' => 'sequestro',
        'label' => 'Ir para fora', 'destino' => 'https://evil.example/app/x',
    ])->assertSessionHasErrors('destino');

    expect(App\Models\CadastroOpcao::where('slug', 'sequestro')->exists())->toBeFalse();
});

it('abre o painel do cadastro com o funil e as opcoes', function () {
    $admin = App\Models\User::factory()->create(['is_admin' => true]);
    App\Models\SignupFunilDia::registrar(1, 'empresa');
    App\Models\SignupFunilDia::registrar(4, 'empresa');

    $this->actingAs($admin)->get(route('app.admin.sistema', ['gaveta' => 'cadastro']))
        ->assertOk()
        ->assertSee('data-gaveta-aberta="cadastro"', false)
        ->assertSee('Funil')
        ->assertSee('Importar padrão para edição', false);
});

it('importa o padrao do codigo para a tabela e passa a valer o que esta no painel', function () {
    $admin = App\Models\User::factory()->create(['is_admin' => true]);

    $this->actingAs($admin)->post('/app/admin/cadastro/importar-padrao')->assertRedirect();

    expect(App\Models\CadastroOpcao::where('tipo', 'persona')->count())->toBe(count(config('cadastro.personas')));
    expect(App\Models\CadastroOpcao::where('tipo', 'objetivo')->where('persona', 'advogado')->count())
        ->toBe(count(config('cadastro.objetivos.advogado')));
    // Importar não muda o que o visitante vê: a tabela nasce igual ao código.
    // Sai da sessão do admin antes: quem está logado é redirecionado no /cadastro.
    auth()->logout();
    $this->get('/cadastro')->assertOk()->assertSee('Sou advogado(a) / escritório', false);
});

it('desativar opcao tira da tela publica sem apagar o rotulo de quem ja respondeu', function () {
    $admin = App\Models\User::factory()->create(['is_admin' => true]);
    $opcao = App\Models\CadastroOpcao::create([
        'tipo' => 'persona', 'slug' => 'cartorio', 'label' => 'Sou cartório',
    ]);
    // Persona só aparece com pelo menos um objetivo ativo — senão a etapa 5 fica sem opção.
    App\Models\CadastroOpcao::create([
        'tipo' => 'objetivo', 'persona' => 'cartorio', 'slug' => 'consulta-avulsa',
        'label' => 'Consultar CPF ou CNPJ', 'destino' => '/app/consultas',
    ]);
    app(App\Services\Cadastro\CadastroOpcoesService::class)->esquecer();

    $this->get('/cadastro')->assertSee('Sou cartório', false);

    $this->actingAs($admin)->delete("/app/admin/cadastro/opcoes/{$opcao->id}")->assertRedirect();

    expect($opcao->fresh()->ativo)->toBeFalse();
    $this->get('/cadastro')->assertDontSee('Sou cartório', false);
});

// ----------------------------------------------------------------- achados do code review

it('desativar a ultima opcao de um tipo esvazia a lista em vez de ressuscitar o codigo', function () {
    $admin = App\Models\User::factory()->create(['is_admin' => true]);
    $this->actingAs($admin)->post('/app/admin/cadastro/importar-padrao');

    App\Models\CadastroOpcao::where('tipo', 'volume')->update(['ativo' => false]);
    app(App\Services\Cadastro\CadastroOpcoesService::class)->esquecer();

    // Antes, a lista vazia era lida como "o admin não mexeu nisso" e as faixas do config voltavam.
    expect(app(App\Services\Cadastro\CadastroOpcoesService::class)->volumes())->toBe([]);
});

it('editar uma opcao desativada nao a republica sozinha', function () {
    $admin = App\Models\User::factory()->create(['is_admin' => true]);
    $opcao = App\Models\CadastroOpcao::create([
        'tipo' => 'volume', 'slug' => 'ate-10', 'label' => 'Até 10', 'ativo' => false,
    ]);

    $this->actingAs($admin)->put("/app/admin/cadastro/opcoes/{$opcao->id}", [
        'tipo' => 'volume', 'slug' => 'ate-10', 'label' => 'Até 10 por mês',
    ])->assertRedirect();

    expect($opcao->fresh()->ativo)->toBeFalse();
});

it('persona sem objetivo nao vai para a tela, e o painel avisa', function () {
    $admin = App\Models\User::factory()->create(['is_admin' => true]);
    $this->actingAs($admin)->post('/app/admin/cadastro/importar-padrao');
    App\Models\CadastroOpcao::create(['tipo' => 'persona', 'slug' => 'cartorio', 'label' => 'Sou cartório']);
    app(App\Services\Cadastro\CadastroOpcoesService::class)->esquecer();

    // Oferecer a persona levaria o visitante a uma etapa 5 sem nenhuma opção — e o
    // `objetivo_inicial` é obrigatório, então ele não conseguiria criar conta de jeito nenhum.
    $this->actingAs($admin)->get(route('app.admin.sistema', ['gaveta' => 'cadastro']))->assertOk()->assertSee('Perfis fora do ar');

    auth()->logout();
    $this->get('/cadastro')->assertOk()->assertDontSee('Sou cartório', false);
});

it('recusa slug maior do que a coluna que vai guarda-lo', function () {
    $admin = App\Models\User::factory()->create(['is_admin' => true]);

    // users.persona é varchar(20): slug de 21 chars virava 500 no POST do visitante.
    $this->actingAs($admin)->post('/app/admin/cadastro/opcoes', [
        'tipo' => 'persona', 'slug' => str_repeat('a', 21), 'label' => 'Longa demais',
    ])->assertSessionHasErrors('slug');

    // objetivo_inicial é varchar(40) e aceita mais.
    $this->actingAs($admin)->post('/app/admin/cadastro/opcoes', [
        'tipo' => 'objetivo', 'persona' => 'empresa', 'slug' => str_repeat('b', 40),
        'label' => 'Cabe', 'destino' => '/app/consultas',
    ])->assertSessionHasNoErrors();
});

it('conta criada no funil ignora membro convidado e usuario criado pelo admin', function () {
    $admin = App\Models\User::factory()->create(['is_admin' => true]);
    App\Models\User::factory()->create(['objetivo_inicial' => null]); // convidado/admin
    App\Models\User::factory()->create(['objetivo_inicial' => 'regularidade-propria']); // veio do cadastro

    $resposta = $this->actingAs($admin)->get(route('app.admin.sistema', ['gaveta' => 'cadastro']));

    $resposta->assertOk();
    expect($resposta->viewData('cadastro')['contasCriadas'])->toBe(1);
});

it('avisa quando a regra do faturamento aponta para perfil que nao existe mais', function () {
    $admin = App\Models\User::factory()->create(['is_admin' => true]);
    $this->actingAs($admin)->post('/app/admin/cadastro/importar-padrao');
    // Renomear o perfil no painel fazia o faturamento parar de ser pedido, sem erro nenhum.
    App\Models\CadastroOpcao::where('tipo', 'persona')->where('slug', 'contador')->update(['slug' => 'contabilidade']);
    App\Models\CadastroOpcao::where('tipo', 'objetivo')->where('persona', 'contador')->update(['persona' => 'contabilidade']);
    app(App\Services\Cadastro\CadastroOpcoesService::class)->esquecer();

    $this->actingAs($admin)->get(route('app.admin.sistema', ['gaveta' => 'cadastro']))->assertOk()->assertSee('Faturamento sem dono');
});

it('o blade nao sombreia o servico de opcoes', function () {
    // Regressão: um `@foreach(... => $opcoes)` reescrevia `$opcoes` (o CadastroOpcoesService do
    // topo da view) com um array — inerte até a primeira chamada ao serviço depois do loop.
    expect(file_get_contents(resource_path('views/landing_page/auth/criar-conta.blade.php')))
        ->not->toContain('=> $opcoes)');

    $this->get('/cadastro')->assertOk();
});
