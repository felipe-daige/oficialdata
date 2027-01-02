<?php

use App\Models\AdminActionLog;
use App\Models\Cliente;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Admin\AdminAcaoService;
use App\Services\Admin\ComercialParametroService;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Support\FonteSensivel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    ligarSkynetTeste();
    ligarRpaTeste();
    ligarRevendasTeste();
    config([
        'consulta_alvo.publico' => true,
        'support.comercial_whatsapp_url' => 'https://wa.me/5500012345678',
        'relatorios.liberado_para' => 'todos',
        'relatorios.conhecer.liberado_para' => 'admin',
        'consultas.sollos_ativo' => true,
        'consultas.providers.sollos.token' => 'teste',
    ]);
    $this->admin = User::factory()->create(['is_admin' => true]);
    $this->titular = User::factory()->create(['is_admin' => false, 'perfil' => User::PERFIL_ESTUDIO]);
    $this->conta = app(AccountService::class)->ensureForOwner($this->titular)->account;
});

it('publica a mesma oferta restrita nas leituras autenticadas e mantém a seleção fechada', function () {
    $base = '/app/investigacao/estudio';
    $this->actingAs($this->titular);
    $pessoa = DB::table('pessoas')->insertGetId([
        'user_id' => $this->titular->id, 'documento' => '52998224725', 'nome' => 'Teste',
    ]);
    foreach (["$base/consultas", "$base/consultas?modo=lista", "$base/consultas?modo=familias&tipo_pessoa=PF", "$base/catalogo/$pessoa"] as $rota) {
        $dados = $this->getJson($rota)->assertOk()->json();
        $itens = collect($dados['itens'] ?? $dados)->keyBy('chave');
        foreach (['serasa', 'quod_restritivo_acoes', 'credito_completo'] as $chave) {
            expect($itens->get($chave)['estado'] ?? null)->toBe('disponivel', "$rota / $chave");
        }
        foreach (['investigativa_cpf'] as $chave) {
            $oferta = $itens->get($chave);
            expect($oferta)->not->toBeNull("$rota / $chave")
                ->and($oferta['estado'])->toBe('restrita')
                ->and($oferta['estado_label'])->toBe('Restrita')
                ->and($oferta['valor'] ?? null)->toBeNull()
                ->and($oferta['cota'] ?? null)->toBeNull();
            parse_str(parse_url($oferta['pedir_acesso_url'], PHP_URL_QUERY), $mensagem);
            expect($mensagem['text'])->toBe("Olá! Quero pedir acesso à consulta {$oferta['nome']} no OficialData. Conta: {$this->titular->email}.");
        }
    }
    $atalhos = $this->getJson("$base/consultas?modo=atalhos")->assertOk()->json('itens');
    foreach (['busca_cpf_por_nome', 'titular_telefone', 'titular_email', 'confirmacao_veicular'] as $chave) {
        expect(collect($atalhos)->firstWhere('chave', $chave))->toMatchArray(['estado' => 'restrita', 'disponivel' => false]);
    }
    $this->getJson("$base/inicio")->assertOk()->assertJsonPath('atalhos.checagem.estado', 'restrita')
        ->assertJsonPath('atalhos.processos.valor', 3.9)->assertJsonMissingPath('atalhos.processos.estado');
    $this->get('/app/relatorios/historico?estudio=1')->assertOk()
        ->assertSee('data-consulta-fechada="checagem"', false)->assertSee('Ver Mais sobre Conhecer Pessoa');
    Http::assertNothingSent();
});

it('aplica a chave do admin a uma fonte comum, libera a conta e volta ao padrão aberto', function () {
    $this->actingAs($this->admin)->post(route('app.admin.fontes.salvar', 'cndt'), ['ativo' => '1', 'restrita' => '1'])->assertRedirect();
    $this->assertDatabaseHas('comercial_parametros', ['chave' => 'fonte_restrita:cndt', 'valor' => '1']);
    expect(AdminActionLog::where('acao', 'fonte_restrita_editar')->sole()->detalhe)
        ->toMatchArray(['chave' => 'cndt', 'antes' => false, 'depois' => true]);
    expect(FonteSensivel::chavesDoEixo())->toContain('cndt');
    expect(app(ComercialParametroService::class)->orfaos())->not->toHaveKey('fonte_restrita:cndt');
    $this->get('/app/admin/fontes?estado=restrita&q=cndt')->assertOk()->assertSee('Restrita');
    $this->get(route('app.admin.cliente', $this->titular))->assertOk()
        ->assertSee('name="fontes[]" value="cndt"', false);

    $rota = '/app/investigacao/estudio/consultas?modo=familias&tipo_pessoa=PJ';
    $oferta = fn () => collect($this->getJson($rota)->assertOk()->json())->firstWhere('chave', 'cndt');
    expect($oferta()['estado'])->toBe('disponivel');

    $this->actingAs($this->titular);
    expect($oferta())->toMatchArray(['estado' => 'restrita', 'valor' => null, 'url' => null]);
    $base = '/app/investigacao/estudio';
    $pessoa = DB::table('pessoas')->insertGetId([
        'user_id' => $this->titular->id, 'documento' => '11222333000181', 'nome' => 'Teste',
    ]);
    foreach (["$base/consultas", "$base/consultas?modo=lista", "$base/catalogo/$pessoa"] as $vitrine) {
        $dados = $this->getJson($vitrine)->assertOk()->json();
        $item = collect($dados['itens'] ?? $dados)->firstWhere('chave', 'cndt');
        expect($item['estado'])->toBe('restrita')->and($item['valor'] ?? null)->toBeNull();
    }
    // As telas antigas são de quem não tem o perfil só do Estúdio.
    $this->titular->forceFill(['perfil' => User::PERFIL_CLIENTE])->save();
    $cliente = Cliente::create(['user_id' => $this->titular->id, 'tipo_pessoa' => 'PJ', 'documento' => '11222333000181', 'razao_social' => 'Teste']);
    $this->get('/app/consultas?fluxo=alvos&alvo=cliente:'.$cliente->id)->assertOk()
        ->assertSee('Pedir Acesso a '.App\Support\NomeFonte::de('cndt'));
    $this->postJson(route('app.consulta.nova.fontes.calcular-custo'), ['quantidade' => 1, 'fontes' => ['cndt']])
        ->assertUnprocessable()->assertJsonPath('error', 'Fontes indisponíveis: cndt');
    $this->postJson(route('app.consulta.nova.fontes.executar'), ['cliente_ids' => [$cliente->id], 'fontes' => ['cndt'], 'tab_id' => 'fontes-restritas'])
        ->assertUnprocessable()->assertJsonPath('error', 'Fontes indisponíveis para consulta avulsa: cndt');

    $this->titular->forceFill(['perfil' => User::PERFIL_ESTUDIO])->save();
    app(AdminAcaoService::class)->definirFontesSensiveis($this->admin, $this->titular, ['cndt'], 'Liberação de teste');
    expect($oferta()['estado'])->toBe('disponivel');
    $this->actingAs($this->admin)->post(route('app.admin.fontes.salvar', 'cndt'), ['ativo' => '1', 'restrita' => '0'])->assertRedirect();
    expect(FonteSensivel::chavesDoEixo())->not->toContain('cndt');
    $this->actingAs($this->titular);
    expect($oferta()['estado'])->toBe('disponivel');
    Http::assertNothingSent();
});

it('mostra a restrita como restrita a quem nunca depositou', function () {
    app(ComercialParametroService::class)->definirFonteRestrita('cndt', true, $this->admin->id);
    $this->titular->forceFill(['credits' => 150])->save();
    $this->actingAs($this->titular);
    $itens = collect($this->getJson('/app/investigacao/estudio/consultas')->assertOk()->json('itens'))->keyBy('chave');
    foreach (['cndt', 'investigativa_cpf'] as $chave) {
        expect($itens[$chave]['estado'])->toBe('restrita', $chave)->and($itens[$chave]['valor'] ?? null)->toBeNull();
    }
    expect(app(CatalogoFontesAvulsas::class)->chavesDisponiveis())->not->toContain('cndt');
});

it('não separa quem depositou de quem só recebeu saldo', function () {
    ligarRevendasTeste();
    ligarRpaTeste();
    $this->titular->forceFill(['credits' => 150])->save();
    $ler = fn () => $this->actingAs($this->titular->fresh())->getJson('/app/investigacao/estudio/consultas')->assertOk()->json('itens');
    $semDeposito = $ler();
    SaldoTransacao::create(['user_id' => $this->titular->id, 'amount' => 1, 'balance_after' => 151, 'type' => 'purchase', 'description' => 'Teste']);
    app()->forgetScopedInstances();

    expect(collect($semDeposito)->pluck('estado', 'chave')->all())->toBe(collect($ler())->pluck('estado', 'chave')->all())
        ->and(collect($semDeposito)->pluck('estado')->unique()->all())->toContain('disponivel')->not->toContain('deposito');
    Http::assertNothingSent();
});

it('manda à ficha a categoria inteira, com a fora do ar pausada', function () {
    config(['consultas.fontes_pausadas' => ['cadastro_pf']]);
    $this->titular->forceFill(['credits' => 150])->save();
    $this->actingAs($this->titular);
    $pessoa = DB::table('pessoas')->insertGetId([
        'user_id' => $this->titular->id, 'documento' => '52998224725', 'nome' => 'Teste',
    ]);
    $ler = fn (string $parametros) => collect($this->getJson("/app/investigacao/estudio/catalogo/$pessoa$parametros")->assertOk()->json())->pluck('estado', 'chave');

    $abertas = $ler('');
    $inteiro = $ler('?fechadas=1');
    expect($abertas)->toHaveKey('cadastro_quod', 'disponivel')->not->toHaveKey('cadastro_pf')
        ->and($inteiro->all())->toMatchArray(['cadastro_quod' => 'disponivel', 'cadastro_pf' => 'indisponivel'])
        ->and($inteiro->only($abertas->keys())->all())->toBe($abertas->all())
        // As certidões por tipo são pedidas em tela própria.
        ->and($inteiro)->not->toHaveKey('registradores_certidao_onus');
    Http::assertNothingSent();
});

it('respeita pausa e preserva o estado do catálogo público após um override', function () {
    $catalogo = app(CatalogoFontesAvulsas::class);
    $antes = $catalogo->gruposParaStatus(['cndt']);
    app(ComercialParametroService::class)->definirFonteRestrita('cndt', true, $this->admin->id);
    expect($catalogo->gruposParaStatus(['cndt']))->toBe($antes);

    config(['consultas.fontes_pausadas' => ['cndt']]);
    $this->actingAs($this->titular);
    $item = collect($this->getJson('/app/investigacao/estudio/consultas')->assertOk()->json('itens'))->firstWhere('chave', 'cndt');
    expect($item['estado'])->toBe('indisponivel')
        ->and($item)->not->toHaveKey('pedir_acesso_url');
});

it('permite abrir um padrão do config, fecha a Serasa com o Crédito Completo e usa o suporte interno sem WhatsApp', function () {
    $this->actingAs($this->admin);
    $this->post(route('app.admin.fontes.salvar', 'investigativa_cpf'), ['ativo' => '1', 'restrita' => '0'])->assertRedirect();
    expect(FonteSensivel::chavesDoEixo())->not->toContain('investigativa_cpf')
        ->and(FonteSensivel::liberadaPara($this->titular, 'serasa'))->toBeTrue();
    // O admin fecha a venda sem deploy. O Crédito Completo e a Quod do Estúdio fecham junto.
    $this->post(route('app.admin.fontes.salvar', 'serasa'), ['ativo' => '1', 'restrita' => '1'])->assertRedirect();
    $this->actingAs($this->titular);
    app()->forgetInstance(App\Support\AccountContext::class);
    expect(FonteSensivel::liberada('serasa'))->toBeFalse()
        ->and(FonteSensivel::restrita(FonteSensivel::CREDITO_COMPLETO))->toBeTrue()
        ->and(FonteSensivel::visivelNoEstudio('quod_restritivo_acoes'))->toBeFalse();

    config(['support.comercial_whatsapp_url' => '']);
    expect(FonteSensivel::ofertaRestrita('Teste')['pedir_acesso_url'])->toBe('/app/investigacao/estudio#conta/suporte');
});

it('relê a decisão em outro escopo e conserva a fonte de um lote já autorizado', function () {
    expect(FonteSensivel::liberadaPara($this->titular, 'cndt'))->toBeTrue();
    [$loteId, $participanteId] = montarLoteParticipante();
    $lote = App\Models\ConsultaLote::findOrFail($loteId);
    $lote->update(['fontes_selecionadas' => ['cndt']]);

    // Uma segunda sessão grava no banco enquanto o worker ainda está no escopo anterior.
    DB::table('comercial_parametros')->insert([
        'chave' => 'fonte_restrita:cndt', 'valor' => '1', 'created_at' => now(), 'updated_at' => now(),
    ]);
    app()->forgetScopedInstances();

    expect(FonteSensivel::liberadaPara($this->titular, 'cndt'))->toBeFalse()
        ->and(FonteSensivel::liberadaPara(null, 'cndt'))->toBeTrue();
    $job = app(App\Services\Consultas\RetryConsultaService::class)
        ->montarJob($lote, 'participante', $participanteId, ['cndt'], precosVenda: ['cndt' => 1.0], retesteDePendencia: true);
    expect($job->somenteFontes)->toBe(['cndt'])->and($job->precosVenda)->toBe(['cndt' => 1.0]);
    Http::assertNothingSent();
});
