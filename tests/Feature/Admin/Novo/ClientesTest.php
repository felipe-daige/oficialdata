<?php

use App\Models\Account;
use App\Models\AccountSubscription;
use App\Models\ConsultaLote;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

function clientesAdmin(): User
{
    return User::factory()->create(['is_admin' => true, 'name' => 'Operador', 'email' => 'operador@exemplo.com']);
}

/** @return array{0: User, 1: Account} */
function clientesConta(string $nome, array $dono = []): array
{
    $usuario = User::factory()->create(['name' => 'Dono de '.$nome] + $dono);
    $conta = Account::create(['owner_user_id' => $usuario->id, 'nome' => $nome]);

    return [$usuario, $conta];
}

function clientesPlano(string $codigo, int $centavos): SubscriptionPlan
{
    return SubscriptionPlan::create([
        'codigo' => $codigo, 'nome' => ucfirst($codigo), 'preco_mensal_centavos' => $centavos, 'preco_anual_centavos' => $centavos * 12,
    ]);
}

function clientesAssinatura(User $dono, SubscriptionPlan $plano, array $extra = []): AccountSubscription
{
    return AccountSubscription::create(array_merge([
        'user_id' => $dono->id, 'subscription_plan_id' => $plano->id, 'status' => AccountSubscription::STATUS_ATIVA,
        'ciclo' => 'mensal', 'iniciada_em' => now()->subDay(), 'renova_em' => now()->addMonth(),
    ], $extra));
}

/** Texto visível de um elemento pelo id, com os espaços colapsados. */
function clientesTexto(string $html, string $tag, string $id): string
{
    preg_match('/<'.$tag.'\b[^>]*id="'.preg_quote($id, '/').'".*?<\/'.$tag.'>/s', $html, $trecho);

    return trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($trecho[0] ?? ''))));
}

it('visitante vai para o login e quem não é admin recebe 403', function () {
    $this->get('/app/admin/clientes')->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create(['is_admin' => false]))->get('/app/admin/clientes')->assertForbidden();
});

it('lista as contas com link para a ficha nova', function () {
    [$dona] = clientesConta('Escritório Aurora', ['credits' => 125.5]);
    [$outro] = clientesConta('Imobiliária Boreal');

    expect(route('app.admin.clientes'))->toBe(url('/app/admin/clientes'));

    $this->actingAs(clientesAdmin())->get('/app/admin/clientes')
        ->assertOk()
        ->assertSee('Escritório Aurora')
        ->assertSee('Imobiliária Boreal')
        ->assertSee('href="'.url('/app/admin/clientes/'.$dona->id).'"', false)
        ->assertSee('href="'.url('/app/admin/clientes/'.$outro->id).'"', false)
        ->assertSee('Abrir ficha')
        ->assertSee("R$\u{A0}125,50")
        ->assertSee('href="'.route('app.admin.clientes', ['gaveta' => 'criar-conta']).'"', false)
        ->assertSee('Criar conta')
        ->assertSeeInOrder(['Todas', 'Pagantes', 'Em trial', 'Gratuito', 'API liberada', 'Bloqueadas', 'Com acordo'])
        ->assertSee('Últimos 7 dias')
        ->assertSee('De onde vieram');
});

it('filtro API liberada mostra só contas com API', function () {
    [, $comApi] = clientesConta('Conta Integradora');
    clientesConta('Conta Sem Integração');
    $comApi->forceFill(['api_liberada_em' => now()->subDay()])->save();

    $html = $this->actingAs(clientesAdmin())->get('/app/admin/clientes?segmento=api')
        ->assertOk()
        ->assertSee('Conta Integradora')
        ->assertSee('<span class="chip ok">API</span>', false)
        ->assertDontSee('Conta Sem Integração')
        ->getContent();

    // O chip ativo é o da API, com a contagem dele.
    expect($html)->toMatch('/<a\b[^>]*aria-current="true"[^>]*>\s*API liberada\s*<b>1<\/b>/s');
});

it('filtro Bloqueadas e Com acordo funcionam', function () {
    clientesConta('Conta Travada', ['bloqueado_em' => now()->subHour()]);
    [$negociada] = clientesConta('Conta Negociada');
    clientesConta('Conta Comum');
    $personalizado = clientesPlano('personalizado', 0);
    clientesAssinatura($negociada, $personalizado, ['acordo_personalizado' => ['rotulo' => 'Acordo Piloto']]);
    // Acordo que venceu: ExpirarPlanosPersonalizados cancela a assinatura e o JSON fica.
    [$encerrada] = clientesConta('Conta Acordo Encerrado');
    clientesAssinatura($encerrada, $personalizado, [
        'status' => AccountSubscription::STATUS_CANCELADA,
        'acordo_personalizado' => ['rotulo' => 'Acordo Antigo', 'termina_em' => now()->subMonths(3)->toIso8601String()],
    ]);
    $admin = clientesAdmin();

    $this->actingAs($admin)->get('/app/admin/clientes?segmento=bloqueadas')
        ->assertOk()
        ->assertSee('Conta Travada')
        ->assertSee('<span class="chip rs">Bloqueada</span>', false)
        ->assertDontSee('Conta Negociada')
        ->assertDontSee('Conta Comum');

    $this->actingAs($admin)->get('/app/admin/clientes?segmento=acordo')
        ->assertOk()
        ->assertSee('Conta Negociada')
        ->assertDontSee('Conta Acordo Encerrado')
        ->assertDontSee('Conta Travada')
        ->assertDontSee('Conta Comum');

    $this->actingAs($admin)->get('/app/admin/clientes?segmento=gratuito')
        ->assertOk()
        ->assertSee('Conta Acordo Encerrado');
});

it('filtros Pagantes, Em trial e Gratuito seguem a assinatura e o trial do dono', function () {
    [$pagante] = clientesConta('Conta Pagante');
    clientesAssinatura($pagante, clientesPlano('escritorio', 29700));
    [$cortesia] = clientesConta('Conta Plano Zero');
    clientesAssinatura($cortesia, clientesPlano('cortesia', 0));
    // O plano personalizado custa zero: quem paga é a mensalidade gravada no acordo.
    $personalizado = clientesPlano('personalizado', 0);
    [$acordoPago] = clientesConta('Conta Acordo Pago');
    clientesAssinatura($acordoPago, $personalizado, ['acordo_personalizado' => ['mensalidade_centavos' => 50900]]);
    [$acordoCortesia] = clientesConta('Conta Acordo Cortesia');
    clientesAssinatura($acordoCortesia, $personalizado, ['acordo_personalizado' => ['mensalidade_centavos' => null, 'modo_consultas' => 'cortesia']]);
    clientesConta('Conta Em Teste', ['trial_used' => true, 'trial_expires_at' => now()->addDays(2)]);
    clientesConta('Conta Teste Vencido', ['trial_used' => true, 'trial_expires_at' => now()->subDay()]);
    $admin = clientesAdmin();

    $this->actingAs($admin)->get('/app/admin/clientes?segmento=pagantes')->assertOk()
        ->assertSee('Conta Pagante')
        ->assertSee('<span class="chip az">Escritorio</span>', false)
        ->assertSee('Conta Acordo Pago')
        ->assertDontSee('Conta Acordo Cortesia')
        ->assertDontSee('Conta Plano Zero')->assertDontSee('Conta Em Teste')->assertDontSee('Conta Teste Vencido');

    $this->actingAs($admin)->get('/app/admin/clientes?segmento=trial')->assertOk()
        ->assertSee('Conta Em Teste')
        ->assertSee('<span class="chip at">Trial</span>', false)
        ->assertDontSee('<span class="chip az">', false) // no trial o chip é "Trial", não o plano emprestado
        ->assertDontSee('Conta Pagante')->assertDontSee('Conta Teste Vencido');

    $this->actingAs($admin)->get('/app/admin/clientes?segmento=gratuito')->assertOk()
        ->assertSee('Conta Teste Vencido')
        ->assertDontSee('Conta Pagante')->assertDontSee('Conta Plano Zero')->assertDontSee('Conta Em Teste');
});

it('cada chip leva a contagem do seu recorte', function () {
    [, $api] = clientesConta('Conta A');
    $api->forceFill(['api_liberada_em' => now()])->save();
    clientesConta('Conta B', ['bloqueado_em' => now()]);
    clientesConta('Conta C');
    $admin = clientesAdmin(); // a conta do próprio admin nasce no primeiro acesso e entra na lista

    $html = $this->actingAs($admin)->get('/app/admin/clientes')->assertOk()->getContent();
    $chips = clientesTexto($html, 'nav', 'clientes-filtros');

    expect($chips)->toBe('Todas 4 Pagantes 0 Em trial 0 Gratuito 4 API liberada 1 Bloqueadas 1 Com acordo 0')
        ->and($html)->toMatch('/<a\b[^>]*aria-current="true"[^>]*>\s*Todas\s*<b>4<\/b>/s');
});

it('a linha diz a última atividade pela sessão da equipe ou pelo último lote', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-24 10:00', 'America/Sao_Paulo'));
    [$hoje] = clientesConta('Conta Ativa Hoje');
    [$lotes] = clientesConta('Conta Do Lote');
    [, $equipe] = clientesConta('Conta Da Equipe');
    clientesConta('Conta Parada');
    $membro = User::factory()->create();
    \App\Models\AccountMember::create(['account_id' => $equipe->id, 'user_id' => $membro->id, 'papel' => \App\Models\AccountMember::PAPEL_OPERADOR]);

    $sessao = fn (User $u, CarbonImmutable $quando) => DB::table('sessions')->insert([
        'id' => 'sessao-'.$u->id, 'user_id' => $u->id, 'payload' => '', 'last_activity' => $quando->getTimestamp(),
    ]);
    $sessao($hoje, CarbonImmutable::parse('2026-12-24 00:30', 'America/Sao_Paulo'));
    // 23:30 de 23/12 em São Paulo já é 24/12 em UTC: tem de sair "ontem".
    $sessao($membro, CarbonImmutable::parse('2026-12-23 23:30', 'America/Sao_Paulo'));
    $lote = ConsultaLote::create([
        'user_id' => $lotes->id, 'status' => 'concluido', 'total_participantes' => 1,
        'creditos_cobrados' => 0, 'tab_id' => 'atividade', 'fontes_selecionadas' => ['cadastro'],
    ]);
    $lote->forceFill(['created_at' => CarbonImmutable::parse('2026-12-21 12:00', 'America/Sao_Paulo')->utc()])->saveQuietly();

    $html = $this->actingAs(clientesAdmin())->get('/app/admin/clientes')->assertOk()->getContent();
    $texto = trim(preg_replace('/\s+/u', ' ', str_replace("\u{A0}", ' ', html_entity_decode(strip_tags($html)))));

    expect($texto)->toContain('Conta Ativa Hoje Gratuito · saldo R$ 0,00 · ativo hoje')
        ->toContain('Conta Da Equipe Gratuito · saldo R$ 0,00 · ativo ontem')
        ->toContain('Conta Do Lote Gratuito · saldo R$ 0,00 · ativo há 3 dias')
        ->toContain('Conta Parada Gratuito · saldo R$ 0,00 · sem atividade registrada');
});

it('busca por CPF pontuado acha a conta', function () {
    [$dono] = clientesConta('Conta do CPF', ['cpf' => '52998224725']);
    clientesConta('Conta de Outro CPF', ['cpf' => '11144477735']);

    // Uma conta só: a busca abre a ficha dela (a outra não casou).
    $this->actingAs(clientesAdmin())->get('/app/admin/clientes?q='.urlencode('529.982.247-25'))
        ->assertRedirect(route('app.admin.cliente', $dono));
});

it('busca por CNPJ pontuado acha a conta', function () {
    [$dono] = clientesConta('Conta do CNPJ', ['cnpj' => '11222333000181']);
    clientesConta('Conta Sem CNPJ');

    $this->actingAs(clientesAdmin())->get('/app/admin/clientes?q='.urlencode('11.222.333/0001-81'))
        ->assertRedirect(route('app.admin.cliente', $dono));
});

it('busca pelo nome ou e-mail de alguém da equipe acha a conta dele', function () {
    [$donoEquipe, $equipe] = clientesConta('Escritório Com Equipe');
    clientesConta('Escritório Sem Ninguém');
    $membro = User::factory()->create(['name' => 'Ricardo', 'sobrenome' => 'Assistente', 'email' => 'ricardo.assistente@exemplo.com']);
    \App\Models\AccountMember::create(['account_id' => $equipe->id, 'user_id' => $membro->id, 'papel' => \App\Models\AccountMember::PAPEL_OPERADOR]);
    $admin = clientesAdmin();

    // Só a conta da equipe casa (e o membro não é "pessoa sem conta"): a busca abre a ficha do dono.
    foreach (['ricardo.assistente', 'Assistente'] as $termo) {
        $this->actingAs($admin)->get('/app/admin/clientes?q='.urlencode($termo))
            ->assertRedirect(route('app.admin.cliente', $donoEquipe));
    }

    // Num recorte, a mesma busca mostra a lista com a conta da equipe e o chip Todas com 1.
    $html = $this->actingAs($admin)->get('/app/admin/clientes?segmento=gratuito&q=Assistente')->assertOk()
        ->assertSee('Escritório Com Equipe')
        ->assertDontSee('Escritório Sem Ninguém')
        ->assertDontSee('Pessoas sem conta')
        ->getContent();
    expect(clientesTexto($html, 'nav', 'clientes-filtros'))->toStartWith('Todas 1 ');
});

it('busca com uma conta só abre a ficha do dono', function () {
    [$dono] = clientesConta('Escritório Único');
    clientesConta('Imobiliária Vizinha');

    $this->actingAs(clientesAdmin())->get('/app/admin/clientes?q='.urlencode('Único'))
        ->assertRedirect(route('app.admin.cliente', $dono));
});

it('busca com uma conta só numa página além da primeira não quebra', function () {
    clientesConta('Escritório Único');
    clientesConta('Imobiliária Vizinha');

    // total() é 1 mas a página 2 vem vazia: não há ficha para abrir, a lista responde normalmente.
    $this->actingAs(clientesAdmin())->get('/app/admin/clientes?page=2&q='.urlencode('Único'))
        ->assertOk();
});

it('busca segue na lista com recorte, com mais de uma conta ou com pessoa sem conta', function () {
    clientesConta('Escritório Único');
    $admin = clientesAdmin();

    // Com recorte escolhido, o admin pediu a lista.
    $this->actingAs($admin)->get('/app/admin/clientes?segmento=gratuito&q='.urlencode('Único'))->assertOk();

    // Duas contas: a lista decide.
    clientesConta('Escritório Duplo');
    $this->actingAs($admin)->get('/app/admin/clientes?q=Escritório')->assertOk()
        ->assertSee('Escritório Único')->assertSee('Escritório Duplo');

    // Uma conta e uma pessoa sem conta: as duas aparecem.
    User::factory()->create(['name' => 'Único', 'sobrenome' => 'Sem Conta']);
    $this->actingAs($admin)->get('/app/admin/clientes?q='.urlencode('Único'))->assertOk()
        ->assertSee('Escritório Único')->assertSee('Pessoas sem conta')->assertSee('Único Sem Conta');
});

it('busca longa é cortada em 120 caracteres', function () {
    $html = $this->actingAs(clientesAdmin())->get('/app/admin/clientes?q='.str_repeat('a', 200))->assertOk()->getContent();

    expect($html)->toContain('value="'.str_repeat('a', 120).'"')
        ->and($html)->not->toContain(str_repeat('a', 121));
});

it('busca mostra pessoas sem conta num bloco à parte, só quando há busca', function () {
    $semConta = User::factory()->create(['name' => 'Joana Sem Conta', 'email' => 'joana.semconta@exemplo.com']);
    $admin = clientesAdmin();

    $this->actingAs($admin)->get('/app/admin/clientes')->assertOk()
        ->assertDontSee('Pessoas sem conta')
        ->assertDontSee('Joana Sem Conta');

    $this->actingAs($admin)->get('/app/admin/clientes?q=semconta')->assertOk()
        ->assertSee('Pessoas sem conta')
        ->assertSee('Joana Sem Conta')
        ->assertSee('href="'.url('/app/admin/clientes/'.$semConta->id).'"', false);
});

it('a tela tem busca própria que leva q e o cabeçalho mostra o termo buscado', function () {
    $html = $this->actingAs(clientesAdmin())->get('/app/admin/clientes?q=Aurora')->assertOk()->getContent();

    expect($html)->toMatch('/<form\b[^>]*class="adm-busca-tela"[^>]*action="'.preg_quote(url('/app/admin/clientes'), '/').'"/s')
        ->and(substr_count($html, 'name="q"'))->toBe(2)
        ->and(substr_count($html, 'value="Aurora"'))->toBe(2);
});

it('pagina de 25 em 25 com página inteira', function () {
    foreach (range(1, 26) as $n) {
        clientesConta(sprintf('Conta Paginada %02d', $n));
    }

    $html = $this->actingAs(clientesAdmin())->get('/app/admin/clientes')->assertOk()
        ->assertSee('Página 1 de 2')
        ->assertSee('href="'.url('/app/admin/clientes').'?page=2"', false)
        ->getContent();

    expect(substr_count($html, 'Abrir ficha'))->toBe(25);
});

it('funil dos 7 dias conta cadastro, e-mail, primeira consulta e pagamento', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-24 15:00', 'America/Sao_Paulo'));
    // Janela: de 18/12 00:00 em São Paulo (03:00 UTC) até agora.
    $dentro = CarbonImmutable::parse('2026-12-18 03:30', 'UTC');
    $fora = CarbonImmutable::parse('2026-12-18 02:30', 'UTC'); // 17/12 23:30 em São Paulo

    $completo = User::factory()->create(['created_at' => $dentro, 'email_verified_at' => now(), 'origem_cadastro' => 'google']);
    $consultou = User::factory()->create(['created_at' => now()->subDay(), 'email_verified_at' => now(), 'origem_cadastro' => 'google']);
    $bonus = User::factory()->create(['created_at' => now()->subDays(2), 'email_verified_at' => now(), 'origem_cadastro' => 'indicacao']);
    User::factory()->create(['created_at' => now()->subHours(3), 'email_verified_at' => null, 'origem_cadastro' => null]);
    $antigo = User::factory()->create(['created_at' => $fora, 'email_verified_at' => now(), 'origem_cadastro' => 'google']);

    foreach ([$completo, $consultou, $antigo] as $usuario) {
        ConsultaLote::create([
            'user_id' => $usuario->id, 'status' => 'concluido', 'total_participantes' => 1,
            'creditos_cobrados' => 0, 'tab_id' => 'funil-'.$usuario->id, 'fontes_selecionadas' => ['cadastro'],
        ]);
    }
    $lancamento = fn (User $u, string $tipo, float $valor) => DB::table('credit_transactions')->insert([
        'user_id' => $u->id, 'amount' => $valor, 'balance_after' => $valor, 'type' => $tipo,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $lancamento($completo, 'purchase', 50);
    $lancamento($consultou, 'purchase', 0);
    $lancamento($bonus, 'manual_add', 30);
    $lancamento($antigo, 'purchase', 50);

    $admin = clientesAdmin(); // criado agora, mas conta interna: fora do funil e das origens

    $html = $this->actingAs($admin)->get('/app/admin/clientes')->assertOk()->getContent();

    expect(clientesTexto($html, 'section', 'clientes-funil'))
        ->toBe('Últimos 7 dias Criaram conta 4 Confirmaram e-mail 3 Fizeram a 1ª consulta 2 Pagaram 1')
        ->and(clientesTexto($html, 'section', 'clientes-origem'))
        ->toBe('De onde vieram Busca no Google 2 contas Indicação de alguém 1 conta Site 1 conta');
});

it('o menu marca Clientes como atual', function () {
    $html = $this->actingAs(clientesAdmin())->get('/app/admin/clientes')->assertOk()->getContent();

    expect(substr_count($html, 'aria-current="page"'))->toBe(2) // rail e faixa do celular
        ->and($html)->toMatch('/<a\b[^>]*href="'.preg_quote(url('/app/admin/clientes'), '/').'"[^>]*aria-current="page"[^>]*>(?:(?!<\/a>).)*Clientes/s')
        ->and($html)->not->toMatch('/<a\b[^>]*aria-current="page"[^>]*>(?:(?!<\/a>).)*Hoje/s')
        ->and($html)->toMatch('/<form\b[^>]*class="adm-busca"[^>]*action="'.preg_quote(url('/app/admin/clientes'), '/').'"/s')
        ->and($html)->not->toContain('—');
});

it('a navegação SPA do console antigo recebe sinal para recarregar a página inteira', function () {
    $this->actingAs(clientesAdmin())
        ->get('/app/admin/clientes', ['X-Requested-With' => 'XMLHttpRequest'])
        ->assertStatus(409);
});
