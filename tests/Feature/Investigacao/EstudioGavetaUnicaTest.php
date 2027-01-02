<?php

use App\Models\FranquiaConsumoRegistro;
use App\Models\Investigacao;
use App\Models\PrivCpfCadastro;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Investigacao\BuscaCpfPorNomeFonte;
use App\Services\Consultas\ProviderResolver;
use App\Services\Provedores\MensalidadeProvedorService;
use App\Services\Rfb\ParticipacaoSocietaria;
use App\Services\SaldoService;
use App\Services\Telegram\SkynetService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/*
 * Gaveta única de Adicionar do Estúdio (23/12/2026). Decisão do Felipe: o CPF inteiro busca nome e
 * nascimento sozinho só quando a busca não toca o saldo (identidade já conhecida ou cota do dia).
 * Fora disso, a tela mostra o preço e espera o clique. Nada aqui chama fonte paga de verdade.
 */

uses(RefreshDatabase::class);

const GAVETA_PREVIA = '/app/investigacao/estudio/alvos/previa';
const GAVETA_ALVOS = '/app/investigacao/estudio/alvos';
const GAVETA_NOVO = '/app/investigacao/estudio/novo';
const GAVETA_MOTIVO = 'Localização patrimonial para cumprimento de sentença';

beforeEach(function () {
    Cache::flush();
    Http::preventStrayRequests();
    config()->set('telegram.ponte.ativa', true);
    config()->set('telegram.skynet.comandos.cpf', true);
    config()->set('telegram.skynet.precos.cpf', 1.00);
    config()->set('advocacia.precos.investigativa_cpf', 1.00);
    config()->set('advocacia.preco_gratuito_por_categoria.investigacao', 1.00);
    // A ponte nunca é chamada nesta suíte: quem buscar de verdade derruba o teste.
    app()->instance(SkynetService::class, Mockery::mock(SkynetService::class, fn ($m) => $m->shouldNotReceive('consultar')));
});

function gavetaAdmin(float $saldo = 10.0): User
{
    return User::factory()->create(['is_admin' => true, 'credits' => $saldo]);
}

/** A busca de CPF pelo nome com a origem trocada por dois homônimos fixos. */
function gavetaNomeMock(): void
{
    $catalogo = Mockery::mock(CatalogoFontesAvulsas::class)->makePartial();
    $catalogo->shouldReceive('precoDe')->with('busca_cpf_por_nome', [], Mockery::any())->andReturn(1.0);
    $catalogo->shouldReceive('chavesDisponiveis')->andReturn(['busca_cpf_por_nome']);
    app()->instance(CatalogoFontesAvulsas::class, $catalogo);
    $fonte = Mockery::mock(BuscaCpfPorNomeFonte::class)->makePartial();
    $fonte->shouldReceive('pronta')->andReturn(true);
    $registry = Mockery::mock(FonteRegistry::class);
    $registry->shouldReceive('get')->with('busca_cpf_por_nome')->andReturn($fonte);
    $registry->shouldReceive('indisponivel')->with('busca_cpf_por_nome')->andReturn(false);
    app()->instance(FonteRegistry::class, $registry);
    $mensalidades = Mockery::mock(MensalidadeProvedorService::class);
    $mensalidades->shouldReceive('bloqueado')->with('skynet')->andReturn(false);
    app()->instance(MensalidadeProvedorService::class, $mensalidades);
    $rfb = Mockery::mock(ParticipacaoSocietaria::class);
    $rfb->shouldReceive('disponivel')->andReturn(false);
    app()->instance(ParticipacaoSocietaria::class, $rfb);
    $provider = Mockery::mock(ConsultaProvider::class);
    $provider->shouldReceive('consultar')->once()->andReturn(new RespostaProvider('sucesso', 200, ['estruturado' => [
        'total' => 2, 'candidatos' => [
            ['cpf' => '52998224725', 'nome' => 'JOAO DA SILVA', 'nascimento' => '10/05/1980', 'sexo' => 'M'],
            ['cpf' => '11144477735', 'nome' => 'JOAO DA SILVA', 'nascimento' => '12/08/1990', 'sexo' => 'M'],
        ],
    ]]));
    $resolver = Mockery::mock(ProviderResolver::class);
    $resolver->shouldReceive('resolver')->with('skynet')->andReturn($provider);
    app()->instance(ProviderResolver::class, $resolver);
}

it('mostra o preço e não busca sozinho quando a cota não cobre, e o servidor recusa debitar sem clique', function () {
    $user = gavetaAdmin();
    $this->actingAs($user)->postJson(GAVETA_PREVIA, ['valor' => '529.982.247-25'])->assertOk()
        ->assertJsonPath('tipo', 'cpf')->assertJsonPath('existente', null)
        ->assertJsonPath('identidade.disponivel', true)->assertJsonPath('identidade.automatica', false)
        ->assertJsonPath('identidade.preco', 1)->assertJsonPath('identidade.conhecida', false);

    // A busca automática da gaveta vai com `preco_confirmado: 0`: se a cota não cobrir, nada sai do saldo.
    $this->postJson('/app/investigacao/identidade', [
        'documento' => '52998224725', 'finalidade' => GAVETA_MOTIVO,
        'idempotency_key' => 'gaveta-automatica-sem-cota', 'preco_confirmado' => 0,
    ])->assertUnprocessable()->assertJsonValidationErrors('preco_confirmado');

    expect((float) $user->fresh()->credits)->toBe(10.0)
        ->and(SaldoTransacao::count())->toBe(0)
        ->and(FranquiaConsumoRegistro::count())->toBe(0);
});

it('busca sozinho de graça quando a identidade já é conhecida ou quando a cota do dia cobre', function () {
    $user = gavetaAdmin();
    PrivCpfCadastro::create(['cpf' => '52998224725', 'nome' => 'LUCIA ELIZABETE DEVECCHI', 'birthdate' => '1959-04-10']);
    $this->actingAs($user)->postJson(GAVETA_PREVIA, ['valor' => '52998224725'])->assertOk()
        ->assertJsonPath('identidade.automatica', true)->assertJsonPath('identidade.conhecida', true)
        ->assertJsonPath('identidade.preco', 0);

    $plano = usuarioNoPlano('corporativo');
    $plano->forceFill(['is_admin' => true, 'credits' => 30.0])->save();
    $this->actingAs($plano->fresh())->postJson(GAVETA_PREVIA, ['valor' => '11144477735'])->assertOk()
        ->assertJsonPath('identidade.automatica', true)->assertJsonPath('identidade.conhecida', false)
        ->assertJsonPath('identidade.preco', 0);

    expect(SaldoTransacao::count())->toBe(0)->and(FranquiaConsumoRegistro::count())->toBe(0);
});

it('sem a ponte ou sem o produto liberado, não oferece a busca nem o botão', function () {
    config()->set('telegram.skynet.comandos.cpf', false);
    $this->actingAs(gavetaAdmin())->postJson(GAVETA_PREVIA, ['valor' => '52998224725'])->assertOk()
        ->assertJsonPath('identidade', ['disponivel' => false]);
});

it('oferece a busca pelo CPF a quem não é admin, como faz pelo nome, com a Busca de Bens fechada', function () {
    config(['busca_bens.publica' => false, 'consulta_alvo.publico' => true,
        'support.comercial_whatsapp_url' => 'https://wa.me/5500012345678']);
    $user = User::factory()->create(['is_admin' => false, 'perfil' => User::PERFIL_ESTUDIO, 'credits' => 10.0]);
    $conta = app(AccountService::class)->ensureForOwner($user)->account;
    $buscar = fn (string $chave) => $this->postJson('/app/investigacao/identidade', [
        'documento' => '52998224725', 'finalidade' => GAVETA_MOTIVO, 'idempotency_key' => $chave, 'preco_confirmado' => 0,
    ]);

    // Conta sem a liberação: o bloco pede acesso, e a rota recusa sem cobrar.
    $restrita = $this->actingAs($user)->postJson(GAVETA_PREVIA, ['valor' => '52998224725'])->assertOk()
        ->assertJsonPath('identidade.disponivel', false)->assertJsonPath('identidade.estado', 'restrita')->json('identidade');
    expect($restrita['pedir_acesso_url'])->toStartWith('https://wa.me/');
    $buscar('gaveta-conta-restrita')->assertStatus(503);

    // Conta liberada: o preço aparece e a busca chega à conferência de preço, sem parar no 403.
    $conta->forceFill(['fontes_sensiveis_liberadas' => ['investigativa_cpf' => ['em' => now()->toIso8601String(), 'por' => null]]])->save();
    $this->actingAs($user->fresh())->postJson(GAVETA_PREVIA, ['valor' => '52998224725'])->assertOk()
        ->assertJsonPath('identidade.disponivel', true)->assertJsonPath('identidade.automatica', false);
    $buscar('gaveta-conta-liberada')->assertUnprocessable()->assertJsonValidationErrors('preco_confirmado');

    expect((float) $user->fresh()->credits)->toBe(10.0)->and(SaldoTransacao::count())->toBe(0);
});

it('reconhece a ficha que já está na conta, sem olhar a conta dos outros', function () {
    $user = gavetaAdmin();
    $outro = gavetaAdmin();
    DB::table('pessoas')->insert(['user_id' => $outro->id, 'documento' => '11144477735', 'nome' => 'Outra Conta']);
    $id = DB::table('pessoas')->insertGetId(['user_id' => $user->id, 'documento' => '52998224725', 'nome' => 'Marina Teles']);
    $caso = DB::table('investigacoes')->insertGetId(['user_id' => $user->id, 'nome' => 'Caso Marina']);
    DB::table('investigacao_pessoa')->insert(['user_id' => $user->id, 'investigacao_id' => $caso, 'pessoa_id' => $id]);

    $this->actingAs($user)->postJson(GAVETA_PREVIA, ['valor' => '529.982.247-25'])->assertOk()
        ->assertJsonPath('existente', ['id' => $id, 'nome' => 'Marina Teles', 'documento' => '52998224725', 'casos' => 1])
        ->assertJsonMissingPath('identidade');
    $this->postJson(GAVETA_PREVIA, ['valor' => '11144477735'])->assertOk()->assertJsonPath('existente', null);
});

it('mostra os sócios da ficha pública na prévia do CNPJ, com o CPF mascarado e sem gravar nada', function () {
    config()->set('consultas.providers.minhareceita.base_url', 'https://minhareceita.org');
    Http::fake(['https://minhareceita.org/11222333000181' => Http::response([
        'cnpj' => '11222333000181', 'razao_social' => 'ATLAS COMERCIO LTDA', 'situacao_cadastral' => 'ATIVA', 'qsa' => [
            ['nome_socio' => 'ANA SOUZA', 'cnpj_cpf_do_socio' => '***123456**', 'identificador_de_socio' => 2,
                'qualificacao_socio' => 'Sócio-Administrador'],
            ['nome_socio' => 'OUTRA EMPRESA LTDA', 'cnpj_cpf_do_socio' => '04.252.011/0001-10', 'identificador_de_socio' => 1,
                'qualificacao_socio' => 'Sócio'],
            ['nome_socio' => 'JOHN SMITH', 'cnpj_cpf_do_socio' => '', 'identificador_de_socio' => 3, 'qualificacao_socio' => ''],
            ['nome_socio' => '', 'cnpj_cpf_do_socio' => '***999999**', 'identificador_de_socio' => 2],
        ],
    ])]);
    $user = gavetaAdmin();

    $socios = [
        ['nome' => 'ANA SOUZA', 'qualificacao' => 'Sócio-Administrador', 'tipo' => 'PF', 'documento' => '***123456**'],
        ['nome' => 'OUTRA EMPRESA LTDA', 'qualificacao' => 'Sócio', 'tipo' => 'PJ', 'documento' => '04252011000110'],
        ['nome' => 'JOHN SMITH', 'qualificacao' => null, 'tipo' => 'estrangeiro', 'documento' => null],
    ];
    $this->actingAs($user)->postJson(GAVETA_PREVIA, ['valor' => '11.222.333/0001-81'])->assertOk()
        ->assertJsonPath('empresa.razao_social', 'ATLAS COMERCIO LTDA')
        ->assertJsonPath('socios', ['total' => 3, 'itens' => $socios]);
    // A segunda prévia lê o cache de 12 h: a ficha pública não é buscada de novo.
    $this->postJson(GAVETA_PREVIA, ['valor' => '11222333000181'])->assertOk()->assertJsonPath('socios.total', 3);
    Http::assertSentCount(1);
    expect(DB::table('pessoas')->count())->toBe(0)
        ->and(DB::table('pessoa_origens')->count())->toBe(0)
        ->and(SaldoTransacao::count())->toBe(0);
});

it('sem a ficha pública, a prévia do CNPJ não inventa sócios', function () {
    config()->set('consultas.providers.minhareceita.base_url', 'https://minhareceita.org');
    Http::fake(['https://minhareceita.org/*' => Http::response([], 503)]);

    $this->actingAs(gavetaAdmin())->postJson(GAVETA_PREVIA, ['valor' => '11222333000181'])->assertOk()
        ->assertJsonPath('empresa', null)->assertJsonPath('socios', null);
});

it('a tela do Estúdio traz o último motivo e o contador, sem o formulário antigo de Novo Caso', function () {
    $html = $this->actingAs(gavetaAdmin())->get('/app/investigacao/estudio')->assertOk()->getContent();

    expect($html)->toContain('id="motivo-atalhos-dados"')
        ->toContain('js/finalidade-contador.js')
        ->toContain('<meta name="finalidade-min"')
        ->not->toContain('estudio-comecar.js')
        ->not->toContain('id="newCase"');
});

it('protege a prévia como o resto do Estúdio', function () {
    $this->actingAs(User::factory()->create())->postJson(GAVETA_PREVIA, ['valor' => '52998224725'])->assertForbidden();
});

it('o homônimo escolhido entra com o nome completo e o nascimento da busca, nunca com o que a tela mandar', function () {
    gavetaNomeMock();
    $user = gavetaAdmin();
    app(SaldoService::class)->add($user, 10);
    $this->actingAs($user)->postJson(GAVETA_PREVIA, ['valor' => 'João da Silva'])->assertOk()
        ->assertJsonPath('tipo', 'nome')->assertJsonPath('busca.disponivel', true)->assertJsonPath('busca.preco', 1);
    $token = $this->postJson('/app/consultas/alvos/descobrir-nome', [
        'nome' => 'João da Silva', 'finalidade' => GAVETA_MOTIVO, 'preco_confirmado' => 1, 'idempotencia' => (string) Str::uuid(),
    ])->assertOk()->assertJsonCount(2, 'candidatos')->json('selecao_token');

    $this->postJson(GAVETA_ALVOS, ['valor' => '52998224725', 'tipo' => 'cpf', 'nome' => 'João', 'selecao_token' => $token])
        ->assertCreated();
    $this->assertDatabaseHas('pessoas', ['user_id' => $user->id, 'documento' => '52998224725', 'nome' => 'JOAO DA SILVA']);
    $this->assertDatabaseHas('priv_cpf_cadastro', ['cpf' => '52998224725', 'birthdate' => '1980-05-10']);

    // CPF fora da busca e token de outra conta não passam.
    $this->postJson(GAVETA_ALVOS, ['valor' => '39053344705', 'tipo' => 'cpf', 'selecao_token' => $token])
        ->assertUnprocessable()->assertJsonValidationErrors('selecao_token');
    $this->actingAs(gavetaAdmin())->postJson(GAVETA_ALVOS, ['valor' => '11144477735', 'tipo' => 'cpf', 'selecao_token' => $token])
        ->assertUnprocessable()->assertJsonValidationErrors('selecao_token');
    expect(DB::table('pessoas')->where('documento', '11144477735')->exists())->toBeFalse()
        ->and(app(SaldoService::class)->getBalance($user->fresh()))->toBe(19.0);
});

it('o nascimento digitado só preenche o perfil que ainda não tem data', function () {
    $this->actingAs(gavetaAdmin());
    $this->postJson(GAVETA_ALVOS, ['valor' => '52998224725', 'nascimento' => '31/02/1980'])
        ->assertUnprocessable()->assertJsonValidationErrors('nascimento');
    $this->postJson(GAVETA_ALVOS, ['valor' => '52998224725', 'nome' => 'Ana Lima', 'nascimento' => '22/07/1988'])->assertCreated();
    $this->assertDatabaseHas('priv_cpf_cadastro', ['cpf' => '52998224725', 'birthdate' => '1988-07-22']);

    PrivCpfCadastro::create(['cpf' => '11144477735', 'nome' => 'BRUNO COSTA', 'birthdate' => '1970-01-02']);
    $this->postJson(GAVETA_ALVOS, ['valor' => '11144477735', 'nascimento' => '22/07/1988'])->assertCreated();
    $this->assertDatabaseHas('priv_cpf_cadastro', ['cpf' => '11144477735', 'birthdate' => '1970-01-02']);
});

it('o Novo Caso nasce com o nome da pessoa e reabre o mesmo caso em vez de duplicar', function () {
    $user = gavetaAdmin();
    $this->actingAs($user);
    $this->postJson(GAVETA_NOVO, ['documento' => '52998224725', 'nome_pessoa' => 'Marina Teles'])
        ->assertUnprocessable()->assertJsonValidationErrors('finalidade');

    $ficha = $this->postJson(GAVETA_ALVOS, ['valor' => '52998224725', 'nome' => 'Marina Teles'])->assertCreated()->json('id');
    $caso = $this->postJson(GAVETA_NOVO, ['documento' => '529.982.247-25', 'nome_pessoa' => 'Marina Teles', 'finalidade' => GAVETA_MOTIVO])
        ->assertOk()->assertJsonPath('reaberto', false)->json('id');
    $this->assertDatabaseHas('investigacoes', ['id' => $caso, 'nome' => 'Marina Teles', 'alvo_documento' => '52998224725']);
    $this->assertDatabaseHas('investigacao_pessoa', ['investigacao_id' => $caso, 'pessoa_id' => $ficha, 'raiz' => true]);

    $this->postJson(GAVETA_NOVO, ['documento' => '52998224725', 'finalidade' => GAVETA_MOTIVO])
        ->assertOk()->assertJsonPath('id', $caso)->assertJsonPath('reaberto', true);
    // Empresa não pede motivo e, sem nome digitado, o caso leva o nome que a ficha já tem.
    DB::table('pessoas')->insert(['user_id' => $user->id, 'documento' => '11222333000181', 'nome' => 'Atlas Comércio LTDA']);
    $empresa = $this->postJson(GAVETA_NOVO, ['documento' => '11222333000181'])->assertOk()->json('id');
    $this->assertDatabaseHas('investigacoes', ['id' => $empresa, 'nome' => 'Atlas Comércio LTDA']);
    expect(Investigacao::count())->toBe(2);
});

it('abre o caso por placa, telefone, e-mail ou nome e guarda o alvo ligado a ele', function (string $tipo, string $valor, string $nome, array $coluna) {
    $user = gavetaAdmin();
    $this->actingAs($user);
    $this->postJson(GAVETA_NOVO, ['tipo' => $tipo, 'valor' => $valor])->assertUnprocessable()->assertJsonValidationErrors('finalidade');

    $caso = $this->postJson(GAVETA_NOVO, ['tipo' => $tipo, 'valor' => $valor, 'finalidade' => GAVETA_MOTIVO, 'apelido' => 'Do contrato'])
        ->assertOk()->assertJsonPath('reaberto', false)->json('id');
    $this->assertDatabaseHas('investigacoes', ['id' => $caso, 'nome' => $nome, 'alvo_tipo' => $tipo, 'alvo_documento' => null] + $coluna);
    $this->assertDatabaseHas('alvos', ['user_id' => $user->id, 'tipo' => $tipo, 'investigacao_id' => $caso,
        'finalidade' => GAVETA_MOTIVO, 'apelido' => 'Do contrato']);
    $this->postJson(GAVETA_NOVO, ['tipo' => $tipo, 'valor' => $valor, 'finalidade' => GAVETA_MOTIVO])
        ->assertOk()->assertJsonPath('id', $caso)->assertJsonPath('reaberto', true);
    expect(DB::table('alvos')->count())->toBe(1)->and(SaldoTransacao::count())->toBe(0);
})->with([
    'placa' => ['placa', 'abc-1d23', 'Veículo ABC1D23', ['alvo_semente' => 'ABC1D23']],
    'telefone' => ['telefone', '(11) 91234-5678', 'Telefone (11) 91234-5678', ['alvo_semente' => '11912345678']],
    'e-mail' => ['email', 'Ana@Exemplo.com', 'E-mail ana@exemplo.com', ['alvo_semente' => 'ana@exemplo.com']],
    'nome' => ['nome', 'Ana  Maria Lima', 'Ana Maria Lima', ['alvo_nome' => 'Ana Maria Lima']],
]);

it('recusa o caso de alvo sem documento com dado inválido', function () {
    $this->actingAs(gavetaAdmin());
    $this->postJson(GAVETA_NOVO, ['tipo' => 'placa', 'valor' => 'abc', 'finalidade' => GAVETA_MOTIVO])
        ->assertUnprocessable()->assertJsonValidationErrors('valor');
    $this->postJson(GAVETA_NOVO, ['tipo' => 'nome', 'valor' => 'Ana', 'finalidade' => GAVETA_MOTIVO])
        ->assertUnprocessable()->assertJsonValidationErrors('valor');
    $this->postJson(GAVETA_NOVO, ['tipo' => 'cpf', 'valor' => '52998224725', 'finalidade' => GAVETA_MOTIVO])
        ->assertUnprocessable()->assertJsonValidationErrors('tipo');
    expect(Investigacao::count())->toBe(0)->and(DB::table('alvos')->count())->toBe(0);
});

it('avisa do caso aberto do mesmo alvo sem bloquear, ignora o arquivado e nunca mostra outra conta', function () {
    $user = gavetaAdmin();
    $outro = gavetaAdmin();
    foreach (['52998224725' => ['documento', null], 'BRA2E19' => ['placa', 'BRA2E19']] as $valor => [$tipo, $semente]) {
        DB::table('investigacoes')->insert(['user_id' => $outro->id, 'nome' => 'Alheio', 'alvo_tipo' => $tipo,
            'alvo_documento' => $semente ? null : $valor, 'alvo_semente' => $semente]);
    }
    DB::table('pessoas')->insert(['user_id' => $user->id, 'documento' => '52998224725', 'nome' => 'Marina Teles Andrade']);
    $this->actingAs($user)->postJson(GAVETA_PREVIA, ['valor' => '529.982.247-25'])->assertOk()->assertJsonMissingPath('caso_aberto');
    $this->postJson(GAVETA_PREVIA, ['valor' => 'BRA-2E19'])->assertOk()->assertJsonMissingPath('caso_aberto');

    $caso = $this->postJson(GAVETA_NOVO, ['documento' => '52998224725', 'finalidade' => GAVETA_MOTIVO])->assertOk()->json('id');
    $lote = App\Models\ConsultaLote::create(['user_id' => $user->id, 'status' => 'concluido', 'total_participantes' => 1,
        'fontes_selecionadas' => ['cadastro_quod']]);
    App\Models\ConsultaResultado::create(['consulta_lote_id' => $lote->id, 'alvo_documento' => '52998224725', 'status' => 'sucesso',
        'consultado_em' => now(), 'resultado_dados' => ['cadastro_quod' => ['registros' => [
            ['tipo' => 'Endereço', 'contato' => 'Rua das Acácias, 210, Campinas/SP', 'visto_em' => '10/12/2026'],
        ]]]]);
    $this->postJson(GAVETA_PREVIA, ['valor' => '529.982.247-25'])->assertOk()
        ->assertJsonPath('caso_aberto.id', $caso)->assertJsonPath('caso_aberto.nome', 'Marina Teles Andrade')
        ->assertJsonPath('caso_aberto.pessoa', 'Marina Teles Andrade')
        ->assertJsonPath('caso_aberto.ultimo_achado.rotulo', 'Endereço Mais Recente')
        ->assertJsonPath('caso_aberto.ultimo_achado.valor', 'Rua das Acácias, 210, Campinas/SP');

    // Criar Mesmo Assim: nunca bloqueia, e o aviso passa a apontar o caso mais novo.
    $segundo = $this->postJson(GAVETA_NOVO, ['documento' => '52998224725', 'finalidade' => GAVETA_MOTIVO, 'repetido' => true])
        ->assertOk()->assertJsonPath('reaberto', false)->json('id');
    expect($segundo)->not->toBe($caso);
    $this->postJson(GAVETA_PREVIA, ['valor' => '52998224725'])->assertJsonPath('caso_aberto.id', $segundo);

    // Arquivado não conta: nem no aviso, nem para reabrir.
    foreach ([$caso, $segundo] as $id) {
        $this->patchJson("/app/investigacao/estudio/caso/$id", ['arquivado' => true])->assertOk();
    }
    $this->postJson(GAVETA_PREVIA, ['valor' => '52998224725'])->assertOk()->assertJsonMissingPath('caso_aberto');
    $terceiro = $this->postJson(GAVETA_NOVO, ['documento' => '52998224725', 'finalidade' => GAVETA_MOTIVO])
        ->assertOk()->assertJsonPath('reaberto', false)->json('id');
    expect($terceiro)->not->toBeIn([$caso, $segundo]);

    foreach ([['BRA-2E19', null], ['(11) 91234-5678', 'telefone']] as [$valor, $tipo]) {
        $id = $this->postJson(GAVETA_NOVO, ['tipo' => $tipo ?? 'placa', 'valor' => $valor, 'finalidade' => GAVETA_MOTIVO])->assertOk()->json('id');
        $this->postJson(GAVETA_PREVIA, ['valor' => $valor, 'tipo' => $tipo])->assertOk()->assertJsonPath('caso_aberto.id', $id)
            ->assertJsonPath('caso_aberto.pessoa', null)->assertJsonPath('caso_aberto.ultimo_achado', null);
    }
    expect(Investigacao::where('user_id', $outro->id)->count())->toBe(2);
});
