<?php

use App\Models\Cliente;
use App\Models\IdentidadeDeclarada;
use App\Models\Investigacao;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Services\Investigacao\FichaCadastralPublica;
use App\Services\Investigacao\GrafoService;
use App\Services\Rfb\ParticipacaoSocietaria;
use App\Services\Telegram\SkynetService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Mockery\MockInterface;

uses(RefreshDatabase::class);

beforeEach(function () {
    Cache::flush();
    config()->set('telegram.ponte.ativa', true);
    config()->set('telegram.skynet.comandos.nome', true);
    config()->set('telegram.skynet.precos.nome', 1.00);

    // Origem pública fora do ar por padrão: quem quer provar a ficha declara o payload.
    app()->instance(FichaCadastralPublica::class, new class extends FichaCadastralPublica
    {
        public function __construct() {}

        public function consultar(string $cnpj): array
        {
            return ['status' => 'indisponivel', 'cnpj' => $cnpj, 'dados' => [], 'consultado_em' => null, 'do_cache' => false];
        }
    });
});

function usuarioPorNome(float $saldo = 10.00): User
{
    return User::factory()->create(['is_admin' => true, 'credits' => $saldo]);
}

const FINALIDADE_NOME = 'Localização patrimonial para cumprimento de sentença';

/** Substitui só a leitura do snapshot RFB — nenhum teste depende do banco de 2,8 GB. */
function fakeEmpresasPorRazaoSocial(array $resultado): void
{
    app()->instance(ParticipacaoSocietaria::class, new class($resultado) extends ParticipacaoSocietaria
    {
        public function __construct(private readonly array $resultado) {}

        public function disponivel(): bool
        {
            return true;
        }

        public function buscarEmpresasPorRazaoSocial(string $razaoSocial, int $limite = 25): array
        {
            return $this->resultado;
        }
    });
}

// ── Abertura ────────────────────────────────────────────────────────────────

it('abre diligência de PESSOA só com o nome, sem documento e sem cadastrar ninguém', function () {
    $user = usuarioPorNome();

    $resposta = $this->actingAs($user)
        ->postJson('/app/investigacao', [
            'alvo_tipo' => Investigacao::ALVO_NOME,
            'nome' => 'LUCIA ELIZABETE DEVECCHI',
            'finalidade' => FINALIDADE_NOME,
        ])
        ->assertOk()
        // Sem documento não há cadastro possível, e a tela precisa saber disso na hora.
        ->assertJsonPath('cliente', null)
        ->assertJsonPath('cliente_motivo', 'so_nome');

    $investigacao = Investigacao::findOrFail($resposta->json('id'));

    expect($investigacao->alvo_documento)->toBeNull()
        ->and($investigacao->alvo_tipo)->toBe('nome')
        ->and($investigacao->alvoEhNome())->toBeTrue()
        ->and($investigacao->alvoTemDocumento())->toBeFalse()
        ->and($investigacao->alvoTipoPessoa())->toBe('PF')
        ->and($investigacao->finalidadeDeclarada())->toBe(FINALIDADE_NOME)
        ->and(Cliente::count())->toBe(0);
});

/**
 * 🔴 Pessoa exige finalidade JÁ na abertura, e a régua aqui é diferente da do CPF: lá ela guarda o
 * cadastro, aqui guarda a BUSCA. O único passo seguinte de um alvo só-nome de pessoa é pesquisar
 * dado pessoal a partir de dado pessoal.
 */
it('recusa abrir diligência de pessoa sem finalidade e sem nome completo', function () {
    $user = usuarioPorNome();

    $this->actingAs($user)
        ->postJson('/app/investigacao', [
            'alvo_tipo' => Investigacao::ALVO_NOME,
            'nome' => 'LUCIA ELIZABETE DEVECCHI',
        ])
        ->assertStatus(422)
        ->assertJsonPath('campo', 'finalidade');

    // Uma palavra devolve meio país na origem e queima a chamada paga.
    $this->actingAs($user)
        ->postJson('/app/investigacao', [
            'alvo_tipo' => Investigacao::ALVO_NOME,
            'nome' => 'LUCIA',
            'finalidade' => FINALIDADE_NOME,
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors('nome');

    expect(Investigacao::count())->toBe(0);
});

it('abre diligência de EMPRESA só com a razão social, sem pedir finalidade', function () {
    $user = usuarioPorNome();

    $resposta = $this->actingAs($user)
        ->postJson('/app/investigacao', [
            'alvo_tipo' => Investigacao::ALVO_RAZAO_SOCIAL,
            'nome' => 'GMX CAPITAL PARTICIPACOES E INVESTIMENTOS LTDA',
        ])
        ->assertOk()
        ->assertJsonPath('cliente_motivo', 'so_nome');

    // PJ não é titular de dado pessoal, e a busca dela é leitura de base pública local.
    $investigacao = Investigacao::findOrFail($resposta->json('id'));

    expect($investigacao->alvo_tipo)->toBe('razao_social')
        ->and($investigacao->alvoTipoPessoa())->toBe('PJ')
        ->and($investigacao->finalidadeDeclarada())->toBeNull();
});

it('reabre a mesma diligência de nome em vez de duplicar o quadro', function () {
    $user = usuarioPorNome();

    $payload = [
        'alvo_tipo' => Investigacao::ALVO_NOME,
        'nome' => 'LUCIA ELIZABETE DEVECCHI',
        'finalidade' => FINALIDADE_NOME,
    ];

    $primeira = $this->actingAs($user)->postJson('/app/investigacao', $payload)->json('id');
    // Grafia diferente, mesma pessoa: a chave é o nome CANÔNICO.
    $segunda = $this->actingAs($user)
        ->postJson('/app/investigacao', ['nome' => 'lúcia elizabete devecchi'] + $payload)
        ->json('id');

    expect($segunda)->toBe($primeira)
        ->and(Investigacao::count())->toBe(1);
});

// ── O quadro ────────────────────────────────────────────────────────────────

it('desenha uma raiz provisória e nada mais, sem consultar origem nenhuma', function () {
    $user = usuarioPorNome();

    $investigacao = Investigacao::create([
        'user_id' => $user->id,
        'nome' => 'LUCIA ELIZABETE DEVECCHI',
        'alvo_tipo' => Investigacao::ALVO_NOME,
        'alvo_documento' => null,
        'alvo_nome' => 'LUCIA ELIZABETE DEVECCHI',
        'alvo_nome_canonico' => 'LUCIA ELIZABETE DEVECCHI',
        'finalidade_lgpd' => FINALIDADE_NOME,
    ]);

    $grafo = $this->actingAs($user)
        ->getJson('/app/investigacao/'.$investigacao->id.'/grafo')
        ->assertOk()
        ->json();

    expect($grafo['nos'])->toHaveCount(1)
        ->and($grafo['arestas'])->toBe([])
        ->and($grafo['nos'][0]['estado'])->toBe(GrafoService::NO_INCOMPLETO)
        ->and($grafo['nos'][0]['documento'])->toBeNull()
        // Distingue do nó mascarado, que TEM seis dígitos publicados pela Receita.
        ->and($grafo['nos'][0]['mascara'])->toBeNull()
        ->and($grafo['nos'][0]['so_nome'])->toBeTrue()
        ->and($grafo['nos'][0]['raiz_provisoria'])->toBeTrue()
        ->and($grafo['nos'][0]['rotulo'])->toBe('LUCIA ELIZABETE DEVECCHI');
});

// ── Descobrir o documento ───────────────────────────────────────────────────

function investigacaoSoNome(User $user, string $tipo = Investigacao::ALVO_NOME, ?string $finalidade = FINALIDADE_NOME): Investigacao
{
    return Investigacao::create([
        'user_id' => $user->id,
        'nome' => $tipo === Investigacao::ALVO_NOME ? 'LUCIA ELIZABETE DEVECCHI' : 'GMX CAPITAL PARTICIPACOES LTDA',
        'alvo_tipo' => $tipo,
        'alvo_documento' => null,
        'alvo_nome' => $tipo === Investigacao::ALVO_NOME ? 'LUCIA ELIZABETE DEVECCHI' : 'GMX CAPITAL PARTICIPACOES LTDA',
        'alvo_nome_canonico' => $tipo === Investigacao::ALVO_NOME ? 'LUCIA ELIZABETE DEVECCHI' : 'GMX CAPITAL PARTICIPACOES LTDA',
        'finalidade_lgpd' => $finalidade,
    ]);
}

// ── A tela ──────────────────────────────────────────────────────────────────

/**
 * 🔴 Sem documento a tela TEM de abrir — é o estado normal de quem chegou só com o nome.
 *
 * Em 2026-08-26 `/app/investigacao/13` devolveu 500 logo depois de a diligência ser aberta pelo
 * nome: `GrafoService::documentoFormatado()` exigia `string` e recebeu o `alvo_documento` NULO que
 * o próprio modelo documenta como legítimo. O quadro (`/grafo`) já sabia desenhar a raiz
 * provisória; quem quebrava era o cabeçalho da página que a mostra.
 */
it('abre o quadro e a lista de uma diligência que ainda não tem documento', function () {
    $user = usuarioPorNome();
    $investigacao = investigacaoSoNome($user);

    $this->actingAs($user)
        ->get('/app/investigacao/'.$investigacao->id)
        ->assertOk()
        ->assertSee('LUCIA ELIZABETE DEVECCHI', false);

    $this->actingAs($user)
        ->get('/app/investigacao')
        ->assertOk()
        ->assertSee('LUCIA ELIZABETE DEVECCHI', false);
});

/** Empresa só com razão social é o mesmo estado, pela outra porta. */
it('abre o quadro de uma diligência de empresa que ainda não tem CNPJ', function () {
    $user = usuarioPorNome();
    $investigacao = investigacaoSoNome($user, Investigacao::ALVO_RAZAO_SOCIAL, null);

    $this->actingAs($user)
        ->get('/app/investigacao/'.$investigacao->id)
        ->assertOk();
});

/**
 * 🔴 Candidato ÚNICO é promovido a alvo pela própria busca (2026-08-26).
 *
 * A versão anterior devolvia a lista e esperava um clique — inclusive quando a lista tinha um item
 * só. Perguntar "é este?" diante de uma opção sozinha não é conferência: é repetir a pergunta que
 * o usuário já respondeu ao mandar buscar aquele nome, e deixar o quadro parado no meio do caminho
 * com a busca já paga. Com mais de um resultado a pergunta volta a existir, porque aí ela carrega
 * decisão de verdade.
 */
it('busca CPF pelo nome sem máscara, cobra, e promove o candidato ÚNICO sozinho', function () {
    $user = usuarioPorNome();
    $investigacao = investigacaoSoNome($user);

    $texto = <<<'TXT'
• RESULTADO: 1
• NOME: LUCIA ELIZABETE DEVECCHI
• CPF: 52998224725
• SEXO: F
• NASCIMENTO: 10/04/1959
TXT;

    app()->instance(SkynetService::class, Mockery::mock(SkynetService::class, function (MockInterface $mock) use ($texto) {
        $mock->shouldReceive('consultar')->once()->andReturn([
            'comando' => 'nome', 'argumento' => 'LUCIA ELIZABETE DEVECCHI', 'respondeu' => true,
            'texto' => $texto, 'respostas' => [],
        ]);
    }));

    $this->actingAs($user)
        ->postJson('/app/investigacao/'.$investigacao->id.'/alvo/buscar', [
            'idempotency_key' => str_repeat('a', 20),
        ])
        ->assertOk()
        ->assertJsonPath('tipo_pessoa', 'PF')
        // Preço da tabela do comprador: no Gratuito, a categoria investigação (R$ 9,90 desde 06/10/2026).
        ->assertJsonPath('preco', app(\App\Services\Advocacia\CatalogoFontesAvulsas::class)->precoDe('busca_cpf_por_nome', [], $user->id))
        ->assertJsonCount(1, 'candidatos')
        ->assertJsonPath('candidatos.0.documento', '52998224725')
        ->assertJsonPath('candidatos.0.nascimento', '10/04/1959')
        // 🔴 `10/04/1959` tem dia ≠ mês DE PROPÓSITO: o front escolhe pelo ISO, e um parse pt-BR
        // no navegador (`new Date('10/04/1959')`) leria ABRIL como dia. A conversão fica no
        // servidor, por `DataBr`, que é o único caminho de data pt-BR do projeto.
        ->assertJsonPath('candidatos.0.nascimento_iso', '1959-04-10')
        // Um só resultado: o alvo já volta definido, com o mesmo payload de `/alvo/definir`.
        ->assertJsonPath('definido.documento', '52998224725')
        ->assertJsonPath('definido.cliente.criado', true);

    $investigacao->refresh();

    expect((float) $user->fresh()->credits)->toBe(round(10.0 - app(\App\Services\Advocacia\CatalogoFontesAvulsas::class)->precoDe('busca_cpf_por_nome', [], $user->id), 2))
        ->and(SaldoTransacao::where('type', 'consulta_lote')->count())->toBe(1)
        // A promoção NÃO é uma segunda cobrança: a busca paga uma vez e conclui.
        ->and(SaldoTransacao::count())->toBe(1)
        ->and($investigacao->alvo_tipo)->toBe('documento')
        ->and($investigacao->alvo_documento)->toBe('52998224725')
        // A data veio de graça junto do CPF e é o que a `cadastro_pf` exige depois.
        ->and(app(\App\Services\PrivCpfDataService::class)->identidadeConhecida('52998224725')['birthdate'] ?? null)
        ->toBe('1959-04-10')
        ->and(Cliente::where('user_id', $user->id)->where('documento', '52998224725')->exists())->toBeTrue();
});

/** Homônimo é o caso em que a pergunta carrega decisão: a busca lista e não escolhe por ninguém. */
it('devolve a escolha ao usuário quando o nome tem homônimos', function () {
    $user = usuarioPorNome();
    $investigacao = investigacaoSoNome($user);

    $texto = <<<'TXT'
• RESULTADO: 2
• NOME: LUCIA ELIZABETE DEVECCHI
• CPF: 52998224725
• SEXO: F
• NASCIMENTO: 10/04/1959

• NOME: LUCIA ELIZABETE DEVECCHI
• CPF: 11144477735
• SEXO: F
• NASCIMENTO: 22/11/1974
TXT;

    app()->instance(SkynetService::class, Mockery::mock(SkynetService::class, function (MockInterface $mock) use ($texto) {
        $mock->shouldReceive('consultar')->once()->andReturn([
            'comando' => 'nome', 'argumento' => 'LUCIA ELIZABETE DEVECCHI', 'respondeu' => true,
            'texto' => $texto, 'respostas' => [],
        ]);
    }));

    $this->actingAs($user)
        ->postJson('/app/investigacao/'.$investigacao->id.'/alvo/buscar', [
            'idempotency_key' => str_repeat('c', 20),
        ])
        ->assertOk()
        ->assertJsonCount(2, 'candidatos')
        ->assertJsonPath('definido', null);

    expect(IdentidadeDeclarada::count())->toBe(0)
        ->and($investigacao->fresh()->alvo_documento)->toBeNull()
        ->and(Cliente::count())->toBe(0);
});

it('exige finalidade declarada antes de buscar a pessoa pelo nome', function () {
    $user = usuarioPorNome();
    $investigacao = investigacaoSoNome($user, Investigacao::ALVO_NOME, null);

    $this->actingAs($user)
        ->postJson('/app/investigacao/'.$investigacao->id.'/alvo/buscar', [
            'idempotency_key' => str_repeat('b', 20),
        ])
        ->assertStatus(422);

    expect((float) $user->fresh()->credits)->toBe(10.0);
});

it('busca a empresa no dump local de graça e declara a cobertura parcial', function () {
    $user = usuarioPorNome();
    $investigacao = investigacaoSoNome($user, Investigacao::ALVO_RAZAO_SOCIAL, null);

    fakeEmpresasPorRazaoSocial([
        'status' => 'encontrado',
        'competencia' => '2026-07',
        'empresas' => [['cnpj' => '27353405000160', 'razao_social' => 'GMX CAPITAL PARTICIPACOES LTDA']],
    ]);

    $this->actingAs($user)
        ->postJson('/app/investigacao/'.$investigacao->id.'/alvo/buscar', [])
        ->assertOk()
        ->assertJsonPath('tipo_pessoa', 'PJ')
        ->assertJsonPath('preco', 0)
        ->assertJsonPath('candidatos.0.documento', '27353405000160')
        ->assertJsonPath('candidatos.0.documento_formatado', '27.353.405/0001-60')
        // ⚠️ "nada consta" aqui não quer dizer que a empresa não existe: o arquivo de sócios só
        // conhece quem é sócia de outra. Calar isso faria a tela mentir.
        ->assertJsonPath('aviso', fn (?string $aviso) => is_string($aviso) && str_contains($aviso, 'participam do'))
        // Uma empresa só: a mesma regra do CPF vale aqui, e de graça.
        ->assertJsonPath('definido.documento', '27353405000160');

    expect((float) $user->fresh()->credits)->toBe(10.0)
        ->and(SaldoTransacao::count())->toBe(0)
        ->and($investigacao->fresh()->alvo_documento)->toBe('27353405000160');
});

/** Duas razões sociais iguais existem; a base não desempata, e a tela pergunta. */
it('lista as empresas homônimas em vez de escolher uma', function () {
    $user = usuarioPorNome();
    $investigacao = investigacaoSoNome($user, Investigacao::ALVO_RAZAO_SOCIAL, null);

    fakeEmpresasPorRazaoSocial([
        'status' => 'encontrado',
        'competencia' => '2026-07',
        'empresas' => [
            ['cnpj' => '27353405000160', 'razao_social' => 'GMX CAPITAL PARTICIPACOES LTDA'],
            ['cnpj' => '11222333000181', 'razao_social' => 'GMX CAPITAL PARTICIPACOES LTDA'],
        ],
    ]);

    $this->actingAs($user)
        ->postJson('/app/investigacao/'.$investigacao->id.'/alvo/buscar', [])
        ->assertOk()
        ->assertJsonCount(2, 'candidatos')
        ->assertJsonPath('definido', null);

    expect($investigacao->fresh()->alvo_documento)->toBeNull();
});

// ── Definir o alvo ──────────────────────────────────────────────────────────

it('promove a raiz ao CPF escolhido e guarda o alvo como Cliente', function () {
    $user = usuarioPorNome();
    $investigacao = investigacaoSoNome($user);

    $resposta = $this->actingAs($user)
        ->postJson('/app/investigacao/'.$investigacao->id.'/alvo/definir', [
            'documento' => '529.982.247-25',
            'nome' => 'LUCIA ELIZABETE DEVECCHI',
            'nascimento' => '1959-04-10',
        ])
        ->assertOk()
        ->assertJsonPath('documento', '52998224725')
        ->assertJsonPath('cliente_motivo', null)
        ->assertJsonPath('cliente.criado', true)
        ->json();

    $investigacao->refresh();
    $cliente = Cliente::where('user_id', $user->id)->where('documento', '52998224725')->firstOrFail();

    expect($investigacao->alvo_tipo)->toBe('documento')
        ->and($investigacao->alvo_documento)->toBe('52998224725')
        ->and($investigacao->alvoTemDocumento())->toBeTrue()
        // Com documento no lugar, o nome canônico deixa de ser a chave da linha: mantê-lo faria
        // uma segunda abertura pelo mesmo nome cair NESTE quadro.
        ->and($investigacao->alvo_nome_canonico)->toBeNull()
        ->and((int) $investigacao->alvo_cliente_id)->toBe($cliente->id)
        ->and($cliente->tipo_pessoa)->toBe('PF')
        ->and($cliente->origem_ref['lgpd']['finalidade'] ?? null)->toBe(FINALIDADE_NOME)
        ->and($resposta['no_id_novo'])->toBe(app(GrafoService::class)->idPessoa('52998224725'))
        ->and(app(\App\Services\PrivCpfDataService::class)->identidadeConhecida('52998224725')['birthdate'] ?? null)
        ->toBe('1959-04-10');
});

it('recusa documento do tipo errado para o alvo procurado', function () {
    $user = usuarioPorNome();

    $pessoa = investigacaoSoNome($user);
    $this->actingAs($user)
        ->postJson('/app/investigacao/'.$pessoa->id.'/alvo/definir', ['documento' => '27353405000160'])
        ->assertStatus(422);

    $empresa = investigacaoSoNome($user, Investigacao::ALVO_RAZAO_SOCIAL, null);
    $this->actingAs($user)
        ->postJson('/app/investigacao/'.$empresa->id.'/alvo/definir', ['documento' => '52998224725'])
        ->assertStatus(422);

    expect($pessoa->fresh()->alvo_documento)->toBeNull()
        ->and($empresa->fresh()->alvo_documento)->toBeNull()
        ->and(Cliente::count())->toBe(0);
});

/**
 * 🔴 A promoção anda em UM sentido. O quadro inteiro — layout, notas, vínculos manuais, consultas
 * pagas — foi montado em cima daquele alvo; trocá-lo por baixo transformaria o trabalho salvo em
 * legenda de outra pessoa.
 */
it('não reaponta investigação que já tem documento', function () {
    $user = usuarioPorNome();

    $investigacao = Investigacao::create([
        'user_id' => $user->id,
        'nome' => 'Lucia',
        'alvo_tipo' => Investigacao::ALVO_DOCUMENTO,
        'alvo_documento' => '08403652178',
    ]);

    $this->actingAs($user)
        ->postJson('/app/investigacao/'.$investigacao->id.'/alvo/definir', ['documento' => '52998224725'])
        ->assertStatus(422);

    $this->actingAs($user)
        ->postJson('/app/investigacao/'.$investigacao->id.'/alvo/buscar', [
            'idempotency_key' => str_repeat('c', 20),
        ])
        ->assertStatus(422);

    expect($investigacao->fresh()->alvo_documento)->toBe('08403652178');
});

it('recusa investigação alheia e respeita o gate quando o produto está fechado', function () {
    $dono = usuarioPorNome();
    $investigacao = investigacaoSoNome($dono);
    $outro = usuarioPorNome();

    $this->actingAs($outro)
        ->postJson('/app/investigacao/'.$investigacao->id.'/alvo/definir', ['documento' => '52998224725'])
        ->assertStatus(404);

    // O rollout é configuração operacional; não herdar a abertura do ambiente.
    config()->set('busca_bens.publica', false);

    $this->actingAs(User::factory()->create(['is_admin' => false]))
        ->postJson('/app/investigacao/'.$investigacao->id.'/alvo/buscar', [
            'idempotency_key' => str_repeat('d', 20),
        ])
        ->assertStatus(403);
});

// ── A porta: linha inline + modal ───────────────────────────────────────────

/**
 * 🔴 A escolha mora no MODAL, e a linha inline não cresce.
 *
 * A primeira versão era um bloco de ~150 px que aparecia e sumia a cada tecla que cruzava o limiar
 * de duas palavras, e crescia de novo ao escolher "pessoa" — empurrando prévia e lista para baixo
 * no meio da digitação. É o mesmo defeito que já obrigou o esqueleto da prévia a nascer com 140 ms
 * de atraso e o menu do usuário da sidebar a virar popover.
 */
it('convida numa linha e leva a escolha para o modal', function () {
    $user = usuarioPorNome();
    $html = $this->actingAs($user)
        ->get('/app/investigacao')
        ->assertOk()
        ->getContent();

    expect($html)
        // Desde 2026-10-25 o convite virou a LINHA DE STATUS sob o campo: altura mínima fixa,
        // diz o que acontece e quanto custa, e não abre nada sozinha.
        ->toContain('<p id="inv-status" class="invl-status" data-tom="neutro" aria-live="polite">')
        ->toContain('aria-describedby="inv-status"')
        ->not->toContain('<div id="inv-por-nome"')
        // A decisão inteira mudou-se para o modal.
        ->toContain('id="modal-alvo-por-nome"')
        ->toContain('data-alvo-nome-tipo="nome"')
        ->toContain('data-alvo-nome-tipo="razao_social"')
        ->toContain('data-alvo-nome-finalidade')
        ->toContain('data-alvo-nome-confirmar')
        // A seleção e a recusa são peças visuais próprias — o erro antigo era uma linha de 11px.
        ->toContain('invl-modal-nome-opcao-check')
        ->toContain('data-alvo-nome-erro-texto')
        ->toContain('Revise os dados para continuar')
        // Depois de fechar para corrigir nome/documento, a mensagem continua em bloco junto da
        // porta — não volta a ser a linha vermelha pequena que originou esta regressão.
        ->toContain('id="inv-erro" class="invl-erro invl-erro-abertura" role="alert"')
        // ⚠️ O aviso de cobertura parcial viaja com a opção de empresa: sem ele, "nada consta"
        // seria lido como "esta empresa não existe".
        ->toContain('participam do quadro societário')
        // O botão nasce travado: sem escolher pessoa ou empresa não há o que abrir.
        ->toContain('data-alvo-nome-confirmar disabled')
        // ⚠️ Preço e gate viajam no dataset: o JS escreve o rótulo do botão com o número que vai
        // sair do saldo e desiste da busca sem ir à rede quando a origem está fora.
        ->toContain('data-alvo-nome-busca-preco="'.number_format(app(\App\Services\Advocacia\CatalogoFontesAvulsas::class)->precoDe('busca_cpf_por_nome', [], $user->id), 2, '.', '').'"')
        ->toContain('data-alvo-nome-busca-ativa="1"')
        // Onde os homônimos aparecem — dentro do modal, sem entrar no quadro para decidir.
        ->toContain('data-alvo-nome-candidatos');

    // A regra da máscara é exceção: só aparece no status quando alguém digita uma.
    expect($html)->not->toContain('<p id="inv-ajuda-mascara"');

    $js = file_get_contents(public_path('js/investigacao.js'));

    expect($js)
        ->toContain('Máscara da Receita. Informe o nome civil completo ao lado')
        // 🔴 O modal abre por CLIQUE. Abrir sozinho enquanto a pessoa digita interromperia alguém
        // que ainda não pediu nada — a busca na carteira só reescreve o status.
        ->toContain('achadosNaContaAtual(achadosNaConta);')
        ->toContain('Ninguém com esse nome na sua carteira. Para pessoa, descobrimos o CPF pelo nome (')
        ->not->toContain('atualizarPorNome(termo, achadosNaConta); abrirModalNome();')
        // Escape registrado uma vez, no sinal do SPA, e guardado pela visibilidade — não num
        // ciclo de abre/fecha, que vaza quando a navegação troca a tela com o modal aberto.
        ->toContain('}, { signal: sinal });')
        ->not->toContain("document.removeEventListener('keydown', escapeModalNome);")
        // 🔴 Nome digitado + "Abrir canvas" abre o MODAL, não um erro. A frase antiga mandava
        // "informe um CPF completo" — pedia justamente o que o usuário disse não ter.
        ->toContain('if (podeAbrirPorNome(entrada)) {')
        ->not->toContain('Informe um nome da sua carteira, um CPF completo, um CPF mascarado ou um CNPJ.')
        // Régua única: a linha inline e o botão precisam concordar sobre o que é "abrível por
        // nome", senão o erro contradiz a oferta logo abaixo dele.
        ->toContain('function podeAbrirPorNome(texto) {')
        // 🔴 Confirmar ABRE E BUSCA no mesmo clique: sem o encadeamento, o usuário cai no canvas
        // diante de um botão pedindo a busca que ele acabou de pedir.
        ->toContain("await postJson('/app/investigacao/' + quadro.id + '/alvo/buscar',")
        // Resultado único não vira lista de um item: o servidor já promoveu o alvo.
        ->toContain('if (busca.definido) {')
        // A chave de idempotência zera a cada abertura — reaproveitá-la traria do cache o
        // resultado do nome ANTERIOR, e o quadro abriria com o CPF de outra pessoa.
        ->toContain('chaveBuscaNome = null;')
        // 🔴 O modal não fecha no meio da chamada paga: fechar ali ou atiraria o usuário para
        // outra tela depois de ele mandar cancelar, ou faria o R$ 1,00 comprar uma tela que
        // ninguém viu. A bandeira cai em `finally`, senão o primeiro erro tranca o modal.
        ->toContain('if (buscaEmVooNome) {')
        ->toContain('buscaEmVooNome = false;')
        // Se a recusa aponta para o dado que está ATRÁS do modal, o modal fecha e devolve foco ao
        // campo. Finalidade não entra nesta lista: seu textarea está dentro do próprio modal.
        ->toContain("['nome', 'documento', 'semente'].indexOf(e.campo) !== -1")
        ->toContain('devolverAoCampoDeAbertura(e.message);')
        ->toContain("campo.classList.add('invl-campo-erro');")
        // ⚠️ Base fora do ar não é "nada consta" — a origem nem chegou a ser lida.
        ->toContain("busca.status === 'base_indisponivel'");
});
