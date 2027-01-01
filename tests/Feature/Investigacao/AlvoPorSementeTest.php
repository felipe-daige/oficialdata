<?php

use App\Models\BemEncontrado;
use App\Models\Cliente;
use App\Models\Investigacao;
use App\Models\User;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Telegram\SkynetService;
use App\Support\Bem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Mockery\MockInterface;

uses(RefreshDatabase::class);

beforeEach(function () {
    Cache::flush();
    config()->set('telegram.ponte.ativa', true);
    config()->set('telegram.skynet.comandos.email', true);
    config()->set('telegram.skynet.comandos.telefone', true);
    config()->set('telegram.skynet.comandos.placa', true);
});

const FINALIDADE_SEMENTE = 'Localização patrimonial para cumprimento de sentença';

function usuarioSemente(float $saldo = 10.00): User
{
    return User::factory()->create(['is_admin' => true, 'credits' => $saldo]);
}

function fixtureSkynet(string $arquivo): string
{
    return file_get_contents(base_path('tests/Fixtures/Skynet/'.$arquivo));
}

function fakeSkynet(string $fixture, int $vezes = 1): void
{
    $texto = fixtureSkynet($fixture);

    app()->instance(SkynetService::class, Mockery::mock(SkynetService::class, function (MockInterface $mock) use ($texto, $vezes) {
        $mock->shouldReceive('consultar')->times($vezes)->andReturn([
            'comando' => 'x', 'argumento' => 'x', 'respondeu' => true, 'texto' => $texto, 'respostas' => [],
        ]);
    }));
}

function abrirPorSemente(User $user, string $tipo, string $semente): Investigacao
{
    $resposta = test()->actingAs($user)->postJson('/app/investigacao', [
        'alvo_tipo' => $tipo,
        'semente' => $semente,
        'finalidade' => FINALIDADE_SEMENTE,
    ])->assertOk();

    return Investigacao::findOrFail($resposta->json('id'));
}

// ── Abertura ────────────────────────────────────────────────────────────────

/**
 * 🔴 CPF colado na porta NÃO abre diligência de linha telefônica.
 *
 * `669.996.722-08` tem os mesmos 11 dígitos de `(66) 99967-2208`. A tela lia a pontuação do CPF
 * como separador de telefone, oferecia "descobrir de quem é este telefone" logo abaixo do erro
 * que recusava o CPF, e o servidor abria mesmo — `/telefone` só contava dígitos. A guarda é a
 * pontuação: ponto e barra são de documento, e nenhum telefone se escreve com eles.
 */
it('recusa documento pontuado na porta do telefone', function () {
    $user = usuarioSemente();

    test()->actingAs($user)->postJson('/app/investigacao', [
        'alvo_tipo' => Investigacao::ALVO_TELEFONE,
        'semente' => '669.996.722-08',
        'finalidade' => FINALIDADE_SEMENTE,
    ])->assertStatus(422)->assertJsonPath('campo', 'semente');

    expect(Investigacao::doUsuario($user->id)->count())->toBe(0);
});

it('abre diligência por e-mail, telefone e placa sem documento, consulta ou cadastro', function (string $tipo, string $entrada, string $guardado) {
    $user = usuarioSemente();

    $investigacao = abrirPorSemente($user, $tipo, $entrada);

    expect($investigacao->alvo_documento)->toBeNull()
        ->and($investigacao->alvo_tipo)->toBe($tipo)
        ->and($investigacao->alvoEhSemente())->toBeTrue()
        ->and($investigacao->alvoTemDocumento())->toBeFalse()
        // 🔴 Guardada NORMALIZADA: é o que impede `ABC-1234` e `abc1234` de abrirem dois quadros
        // do mesmo carro, e o que garante que o argumento saia no formato que o bot aceita.
        ->and($investigacao->sementeDoAlvo())->toBe($guardado)
        ->and($investigacao->finalidadeDeclarada())->toBe(FINALIDADE_SEMENTE)
        ->and(Cliente::count())->toBe(0);
})->with([
    'e-mail' => [Investigacao::ALVO_EMAIL, ' Felipe@Exemplo.COM ', 'felipe@exemplo.com'],
    'telefone' => [Investigacao::ALVO_TELEFONE, '+55 (67) 99999-9999', '67999999999'],
    'placa' => [Investigacao::ALVO_PLACA, 'oou-3291', 'OOU3291'],
]);

it('recusa semente malformada antes de gastar consulta do plano', function () {
    $user = usuarioSemente();

    $this->actingAs($user)
        ->postJson('/app/investigacao', [
            'alvo_tipo' => Investigacao::ALVO_PLACA,
            'semente' => 'CARRO DO JOAO',
            'finalidade' => FINALIDADE_SEMENTE,
        ])
        ->assertStatus(422)
        ->assertJsonPath('campo', 'semente');

    expect(Investigacao::count())->toBe(0);
});

/**
 * 🔴 Vale para as TRÊS, inclusive a placa: o que ela devolve é o CPF e o nome de quem é dono do
 * carro — dado pessoal por qualquer leitura.
 */
it('exige finalidade na abertura de qualquer semente', function (string $tipo, string $entrada) {
    $user = usuarioSemente();

    $this->actingAs($user)
        ->postJson('/app/investigacao', ['alvo_tipo' => $tipo, 'semente' => $entrada, 'finalidade' => 'curta'])
        ->assertStatus(422)
        ->assertJsonPath('campo', 'finalidade');

    expect(Investigacao::count())->toBe(0);
})->with([
    'e-mail' => [Investigacao::ALVO_EMAIL, 'felipe@exemplo.com'],
    'telefone' => [Investigacao::ALVO_TELEFONE, '67999999999'],
    'placa' => [Investigacao::ALVO_PLACA, 'OOU3291'],
]);

it('reabre o mesmo quadro para a mesma semente, em qualquer grafia', function () {
    $user = usuarioSemente();

    $primeira = abrirPorSemente($user, Investigacao::ALVO_PLACA, 'OOU3291');
    $segunda = abrirPorSemente($user, Investigacao::ALVO_PLACA, 'oou-3291');

    expect($segunda->id)->toBe($primeira->id)
        ->and(Investigacao::count())->toBe(1);
});

// ── Resolução ───────────────────────────────────────────────────────────────

/**
 * A placa nomeia UM proprietário no registro do Detran: candidato único é conclusão, não palpite.
 * O fixture traz proprietário e possuidor com o MESMO documento — um candidato, dois papéis.
 */
it('placa promove o proprietário único e vira diligência com documento', function () {
    $user = usuarioSemente();
    $investigacao = abrirPorSemente($user, Investigacao::ALVO_PLACA, 'OOU3291');
    fakeSkynet('placa.txt');

    $this->actingAs($user)
        ->postJson('/app/investigacao/'.$investigacao->id.'/alvo/resolver', ['idempotency_key' => str_repeat('a', 20)])
        ->assertOk()
        ->assertJsonCount(1, 'candidatos')
        ->assertJsonPath('candidatos.0.documento', '08502818813')
        ->assertJsonPath('candidatos.0.papel', 'Proprietário e possuidor')
        ->assertJsonPath('definido.documento', '08502818813')
        // O que veio junto e não é candidato: é com isto que o usuário reconhece o carro do caso.
        ->assertJsonPath('contexto.marca_modelo', 'I/M.BENZ C180')
        ->assertJsonPath('contexto.emissao_ultimo_crv', '21/02/2024');

    $investigacao->refresh();

    expect($investigacao->alvo_tipo)->toBe(Investigacao::ALVO_DOCUMENTO)
        ->and($investigacao->alvo_documento)->toBe('08502818813')
        // 🔴 A semente SOBREVIVE à promoção: ela é a proveniência do caso, não a chave dele.
        ->and($investigacao->sementeDoAlvo())->toBe('OOU3291')
        // O título passa a ser a pessoa; `Placa OOU-3291` deixaria a lista falando de carro.
        ->and($investigacao->nome)->toBe('HELENA MIEKO UKA RENNO FERREIRA');
});

it('telefone promove o titular único e devolve o endereço da linha no contexto', function () {
    $user = usuarioSemente();
    $investigacao = abrirPorSemente($user, Investigacao::ALVO_TELEFONE, '67999999999');
    fakeSkynet('telefone.txt');

    $this->actingAs($user)
        ->postJson('/app/investigacao/'.$investigacao->id.'/alvo/resolver', ['idempotency_key' => str_repeat('b', 20)])
        ->assertOk()
        ->assertJsonPath('candidatos.0.documento', '11144477735')
        ->assertJsonPath('definido.documento', '11144477735')
        ->assertJsonPath('contexto.municipio', 'CAMPO GRANDE')
        ->assertJsonPath('contexto.cep', '79000000');

    expect($investigacao->refresh()->alvo_documento)->toBe('11144477735');
});

/**
 * 🔴 **O e-mail NUNCA promove, nem com um candidato só.** Não é cautela de praxe: no smoke de
 * 2026-08-27 um endereço pessoal conhecido devolveu uma pessoa que não é a titular dele. A origem
 * devolve ASSOCIAÇÃO, não titularidade — promover faria a máquina apontar um CPF que ninguém
 * apontou, e o quadro inteiro passaria a ser montado em cima dele.
 */
it('e-mail devolve lista e não promove ninguém sozinho', function () {
    $user = usuarioSemente();
    $investigacao = abrirPorSemente($user, Investigacao::ALVO_EMAIL, 'felipe@exemplo.com');
    fakeSkynet('email.txt');

    $this->actingAs($user)
        ->postJson('/app/investigacao/'.$investigacao->id.'/alvo/resolver', ['idempotency_key' => str_repeat('c', 20)])
        ->assertOk()
        ->assertJsonCount(2, 'candidatos')
        ->assertJsonPath('definido', null)
        // A ressalva viaja no PAYLOAD, junto do dado — nunca só na tela.
        ->assertJsonPath('aviso', fn ($aviso) => str_contains((string) $aviso, 'não declara COMO'));

    $investigacao->refresh();

    expect($investigacao->alvo_tipo)->toBe(Investigacao::ALVO_EMAIL)
        ->and($investigacao->alvo_documento)->toBeNull();
});

it('e-mail com um só candidato continua sem promover', function () {
    $user = usuarioSemente();
    $investigacao = abrirPorSemente($user, Investigacao::ALVO_EMAIL, 'felipe@exemplo.com');

    $texto = "🔍 CONSULTA DE E-MAIL 🔍\n\n• RESULTADO: 1\n\n• NOME: PESSOA TESTE UM\n"
        ."• CPF/CNPJ: 22255588846\n• SEXO: MASCULINO\n• NASCIMENTO: 05/09/1951\n";

    app()->instance(SkynetService::class, Mockery::mock(SkynetService::class, function (MockInterface $mock) use ($texto) {
        $mock->shouldReceive('consultar')->once()->andReturn([
            'comando' => 'email', 'argumento' => 'felipe@exemplo.com', 'respondeu' => true,
            'texto' => $texto, 'respostas' => [],
        ]);
    }));

    $this->actingAs($user)
        ->postJson('/app/investigacao/'.$investigacao->id.'/alvo/resolver', ['idempotency_key' => str_repeat('d', 20)])
        ->assertOk()
        ->assertJsonCount(1, 'candidatos')
        ->assertJsonPath('definido', null);

    expect($investigacao->refresh()->alvo_documento)->toBeNull();
});

/**
 * ⚠️ Leasing, alienação fiduciária e consórcio põem o banco como proprietário e quem dirige como
 * possuidor. Escolher um dos dois pela máquina apontaria o alvo errado — e o errado é justamente
 * quem o investigador procura.
 */
it('placa com proprietário diferente do possuidor devolve dois candidatos e não promove', function () {
    $user = usuarioSemente();
    $investigacao = abrirPorSemente($user, Investigacao::ALVO_PLACA, 'OOU3291');

    $texto = str_replace(
        "• POSSUIDOR\n\n• CPF/CNPJ: 08502818813\n• NOME: HELENA MIEKO UKA RENNO FERREIRA",
        "• POSSUIDOR\n\n• CPF/CNPJ: 11144477735\n• NOME: PESSOA TESTE TELEFONE",
        fixtureSkynet('placa.txt'),
    );

    expect($texto)->toContain('11144477735');

    app()->instance(SkynetService::class, Mockery::mock(SkynetService::class, function (MockInterface $mock) use ($texto) {
        $mock->shouldReceive('consultar')->once()->andReturn([
            'comando' => 'placa', 'argumento' => 'OOU3291', 'respondeu' => true,
            'texto' => $texto, 'respostas' => [],
        ]);
    }));

    $this->actingAs($user)
        ->postJson('/app/investigacao/'.$investigacao->id.'/alvo/resolver', ['idempotency_key' => str_repeat('e', 20)])
        ->assertOk()
        ->assertJsonCount(2, 'candidatos')
        ->assertJsonPath('candidatos.0.papel', 'Proprietário')
        ->assertJsonPath('candidatos.1.papel', 'Possuidor')
        ->assertJsonPath('definido', null);

    expect($investigacao->refresh()->alvo_documento)->toBeNull();
});

/**
 * 🔴 O carro que a placa revelou é PATRIMÔNIO do dono, e a busca já foi paga.
 *
 * Até 2026-10-24 a resolução guardava a resposta só no cache de idempotência (10 min) e o veículo
 * nunca virava `BemEncontrado`: a investigação #99 achou o dono da placa e `/app/bens` não sabia
 * do carro nem da pessoa. Buscar pelo nome ou pela placa no acervo não achava nada.
 */
it('placa promovida grava o carro no acervo de bens do dono', function () {
    $user = usuarioSemente();
    $investigacao = abrirPorSemente($user, Investigacao::ALVO_PLACA, 'OOU3291');
    fakeSkynet('placa.txt');

    $this->actingAs($user)
        ->postJson('/app/investigacao/'.$investigacao->id.'/alvo/resolver', ['idempotency_key' => str_repeat('p', 20)])
        ->assertOk()
        ->assertJsonPath('definido.documento', '08502818813');

    $investigacao->refresh();
    $bens = BemEncontrado::where('alvo_documento', '08502818813')->get();

    expect($bens)->toHaveCount(1);

    $bem = $bens->first();

    expect($bem->user_id)->toBe($user->id)
        ->and($bem->alvo_tipo)->toBe(BemEncontrado::ALVO_CLIENTE)
        ->and($bem->cliente_id)->toBe($investigacao->alvo_cliente_id)
        ->and($bem->tipo)->toBe(Bem::TIPO_VEICULO)
        ->and($bem->identificador)->toBe('OOU3291')
        ->and($bem->vinculo)->toBe(Bem::VINCULO_PROPRIETARIO)
        ->and($bem->confianca)->toBe(Bem::CONFIANCA_REGISTRO_OFICIAL)
        ->and($bem->fonte)->toBe('confirmacao_veicular')
        ->and($bem->consultado_em)->not->toBeNull()
        // Tudo o que a origem devolveu sobre o carro, não só o resumo que a tela da resolução mostra.
        ->and($bem->detalhes['chassi'] ?? null)->toBe('WDDWF4AW8GR102466')
        ->and($bem->detalhes['ano_fabricacao'] ?? null)->toBe('2015')
        ->and($bem->detalhes['proprietario_documento'] ?? null)->toBe('08502818813');

    $this->actingAs($user)
        ->get('/app/bens')
        ->assertOk()
        ->assertSee('HELENA MIEKO UKA RENNO FERREIRA')
        ->assertSee('OOU3291');
});

/**
 * Leasing e alienação fiduciária: o usuário escolhe o POSSUIDOR. Ele não é dono nem ex-dono — é
 * quem está com o carro, que o vocabulário de veículo da casa chama de detentor (o mesmo da
 * associação manual de placa e do canvas). O proprietário que não foi escolhido não ganha linha.
 */
it('escolha manual do possuidor grava o carro como detentor e só no alvo escolhido', function () {
    $user = usuarioSemente();
    $investigacao = abrirPorSemente($user, Investigacao::ALVO_PLACA, 'OOU3291');

    $texto = str_replace(
        "• POSSUIDOR\n\n• CPF/CNPJ: 08502818813\n• NOME: HELENA MIEKO UKA RENNO FERREIRA",
        "• POSSUIDOR\n\n• CPF/CNPJ: 11144477735\n• NOME: PESSOA TESTE TELEFONE",
        fixtureSkynet('placa.txt'),
    );

    app()->instance(SkynetService::class, Mockery::mock(SkynetService::class, function (MockInterface $mock) use ($texto) {
        $mock->shouldReceive('consultar')->once()->andReturn([
            'comando' => 'placa', 'argumento' => 'OOU3291', 'respondeu' => true,
            'texto' => $texto, 'respostas' => [],
        ]);
    }));

    $this->actingAs($user)
        ->postJson('/app/investigacao/'.$investigacao->id.'/alvo/resolver', ['idempotency_key' => str_repeat('q', 20)])
        ->assertOk()
        ->assertJsonPath('definido', null);

    expect(BemEncontrado::count())->toBe(0);

    $this->actingAs($user)
        ->postJson('/app/investigacao/'.$investigacao->id.'/alvo/definir', [
            'documento' => '11144477735',
            'nome' => 'PESSOA TESTE TELEFONE',
        ])
        ->assertOk();

    $bens = BemEncontrado::all();

    expect($bens)->toHaveCount(1)
        ->and($bens->first()->alvo_documento)->toBe('11144477735')
        ->and($bens->first()->identificador)->toBe('OOU3291')
        ->and($bens->first()->vinculo)->toBe(Bem::VINCULO_DETENTOR)
        ->and($bens->first()->confianca)->toBe(Bem::CONFIANCA_REGISTRO_OFICIAL);
});

/** Semente sem resolução guardada (escolha manual direta) não inventa carro. */
it('definir alvo de placa sem resolução não grava bem', function () {
    $user = usuarioSemente();
    $investigacao = abrirPorSemente($user, Investigacao::ALVO_PLACA, 'OOU3291');

    $this->actingAs($user)
        ->postJson('/app/investigacao/'.$investigacao->id.'/alvo/definir', [
            'documento' => '11144477735',
            'nome' => 'PESSOA TESTE TELEFONE',
        ])
        ->assertOk();

    expect(BemEncontrado::count())->toBe(0);
});

/**
 * 🔴 `DOC. FATURADO` é o CNPJ da concessionária que emitiu a nota — no fixture, uma revenda de
 * Dourados. Oferecê-lo como alvo abriria diligência contra a loja que vendeu o carro.
 */
it('não oferece o documento faturado como candidato', function () {
    $user = usuarioSemente();
    $investigacao = abrirPorSemente($user, Investigacao::ALVO_PLACA, 'OOU3291');
    fakeSkynet('placa.txt');

    $resposta = $this->actingAs($user)
        ->postJson('/app/investigacao/'.$investigacao->id.'/alvo/resolver', ['idempotency_key' => str_repeat('f', 20)])
        ->assertOk();

    expect(collect($resposta->json('candidatos'))->pluck('documento'))->not->toContain('09039547000175');
});

// ── Dinheiro ────────────────────────────────────────────────────────────────

it('cobra o preço do catálogo e devolve o número que saiu do saldo', function () {
    $user = usuarioSemente(10.00);
    $investigacao = abrirPorSemente($user, Investigacao::ALVO_PLACA, 'OOU3291');
    fakeSkynet('placa.txt');

    $preco = app(CatalogoFontesAvulsas::class)->precoDe('confirmacao_veicular', [], $user->id);

    $this->actingAs($user)
        ->postJson('/app/investigacao/'.$investigacao->id.'/alvo/resolver', ['idempotency_key' => str_repeat('g', 20)])
        ->assertOk()
        // JSON não distingue `1` de `1.0`: a comparação é numérica, não de tipo.
        ->assertJsonPath('preco', fn ($valor) => (float) $valor === round($preco, 2));

    expect(round($user->refresh()->credits, 2))->toBe(round(10.00 - $preco, 2));
});

/**
 * 🔴 **Fonte grátis não pode virar "saldo insuficiente".** O preço destas buscas é do catálogo, e o
 * catálogo já devolve R$ 0,00 para fonte inclusa no plano — a intenção declarada é que elas possam
 * ficar de graça. Quem lesse a tabela do bot continuaria cobrando depois de o produto decidir não
 * cobrar mais; quem debitasse sem olhar o zero barraria a busca de quem tem saldo zerado.
 */
it('resolve de graça, sem débito, quando o catálogo devolve zero', function () {
    $user = usuarioSemente(0.00);
    $investigacao = abrirPorSemente($user, Investigacao::ALVO_PLACA, 'OOU3291');
    fakeSkynet('placa.txt');

    app()->instance(CatalogoFontesAvulsas::class, Mockery::mock(CatalogoFontesAvulsas::class, function (MockInterface $mock) {
        $mock->shouldReceive('precoDe')->andReturn(0.0);
    })->makePartial());

    $this->actingAs($user)
        ->postJson('/app/investigacao/'.$investigacao->id.'/alvo/resolver', ['idempotency_key' => str_repeat('h', 20)])
        ->assertOk()
        ->assertJsonPath('preco', 0)
        ->assertJsonPath('definido.documento', '08502818813');

    expect(round($user->refresh()->credits, 2))->toBe(0.00);
});

/**
 * A ponte é at-most-once: silêncio pode ter consumido a consulta do outro lado. O cliente não
 * assume esse risco — o valor volta e refazer é clique humano, nunca retry automático.
 */
it('estorna quando o bot não responde', function () {
    $user = usuarioSemente(10.00);
    $investigacao = abrirPorSemente($user, Investigacao::ALVO_PLACA, 'OOU3291');

    app()->instance(SkynetService::class, Mockery::mock(SkynetService::class, function (MockInterface $mock) {
        $mock->shouldReceive('consultar')->once()->andReturn([
            'comando' => 'placa', 'argumento' => 'OOU3291', 'respondeu' => false, 'texto' => '', 'respostas' => [],
        ]);
    }));

    $this->actingAs($user)
        ->postJson('/app/investigacao/'.$investigacao->id.'/alvo/resolver', ['idempotency_key' => str_repeat('i', 20)])
        ->assertStatus(503);

    expect(round($user->refresh()->credits, 2))->toBe(10.00);
});

/**
 * "Respondeu" não é "respondeu a busca": aviso de limite de plano e formato mudado voltam como
 * texto qualquer. Sem o portão, o usuário pagava para ver "nada encontrado" — resposta que a
 * origem nunca deu.
 */
it('estorna quando a origem responde fora do formato conhecido', function () {
    $user = usuarioSemente(10.00);
    $investigacao = abrirPorSemente($user, Investigacao::ALVO_PLACA, 'OOU3291');

    app()->instance(SkynetService::class, Mockery::mock(SkynetService::class, function (MockInterface $mock) {
        $mock->shouldReceive('consultar')->once()->andReturn([
            'comando' => 'placa', 'argumento' => 'OOU3291', 'respondeu' => true,
            'texto' => 'Seu plano atingiu o limite diário de consultas.', 'respostas' => [],
        ]);
    }));

    $this->actingAs($user)
        ->postJson('/app/investigacao/'.$investigacao->id.'/alvo/resolver', ['idempotency_key' => str_repeat('j', 20)])
        ->assertStatus(503);

    expect(round($user->refresh()->credits, 2))->toBe(10.00);
});

/** Mesma chave de idempotência não cobra duas vezes pela pergunta já respondida. */
it('não cobra de novo na repetição do mesmo pedido', function () {
    $user = usuarioSemente(10.00);
    $investigacao = abrirPorSemente($user, Investigacao::ALVO_EMAIL, 'felipe@exemplo.com');
    fakeSkynet('email.txt', 1);

    $chave = str_repeat('k', 20);

    $primeira = $this->actingAs($user)
        ->postJson('/app/investigacao/'.$investigacao->id.'/alvo/resolver', ['idempotency_key' => $chave])
        ->assertOk();

    $saldoApos = round($user->refresh()->credits, 2);

    $this->actingAs($user)
        ->postJson('/app/investigacao/'.$investigacao->id.'/alvo/resolver', ['idempotency_key' => $chave])
        ->assertOk()
        ->assertJsonPath('candidatos', $primeira->json('candidatos'));

    expect(round($user->refresh()->credits, 2))->toBe($saldoApos);
});

// ── Escolha manual ──────────────────────────────────────────────────────────

/**
 * 🔴 A semente não tem tipo de pessoa a casar, e é aí que ela difere do alvo só-nome: e-mail,
 * telefone e placa pertencem a empresa com a mesma naturalidade que a pessoa. Exigir CPF recusaria
 * o caminhão no nome da transportadora, que é metade da busca patrimonial.
 */
it('aceita CNPJ na escolha manual de uma semente', function () {
    $user = usuarioSemente();
    $investigacao = abrirPorSemente($user, Investigacao::ALVO_EMAIL, 'contato@exemplo.com');

    $this->actingAs($user)
        ->postJson('/app/investigacao/'.$investigacao->id.'/alvo/definir', [
            'documento' => '09039547000175',
            'nome' => 'REVENDA EXEMPLO LTDA',
        ])
        ->assertOk()
        ->assertJsonPath('documento', '09039547000175');

    expect($investigacao->refresh()->alvo_tipo)->toBe(Investigacao::ALVO_DOCUMENTO)
        ->and($investigacao->alvo_documento)->toBe('09039547000175');
});

it('recusa resolver quadro que já tem documento', function () {
    $user = usuarioSemente();
    $investigacao = Investigacao::create([
        'user_id' => $user->id, 'nome' => 'Alvo', 'alvo_tipo' => Investigacao::ALVO_DOCUMENTO,
        'alvo_documento' => '52998224725', 'finalidade_lgpd' => FINALIDADE_SEMENTE,
    ]);

    $this->actingAs($user)
        ->postJson('/app/investigacao/'.$investigacao->id.'/alvo/resolver', ['idempotency_key' => str_repeat('l', 20)])
        ->assertStatus(422);
});

// ── Quadro ──────────────────────────────────────────────────────────────────

/**
 * A raiz não é uma PESSOA: existe um identificador e ninguém. Desenhar nó de gente rotulado com a
 * placa faria o quadro afirmar que o carro é gente.
 */
it('desenha uma raiz provisória de semente, sem consultar nem cobrar', function () {
    $user = usuarioSemente();
    $investigacao = abrirPorSemente($user, Investigacao::ALVO_PLACA, 'OOU3291');

    $this->actingAs($user)
        ->getJson('/app/investigacao/'.$investigacao->id.'/grafo')
        ->assertOk()
        ->assertJsonCount(1, 'nos')
        ->assertJsonPath('nos.0.rotulo', 'OOU3291')
        ->assertJsonPath('nos.0.raiz_provisoria', true)
        ->assertJsonPath('nos.0.semente.tipo', 'placa')
        ->assertJsonPath('nos.0.documento', null)
        ->assertJsonPath('arestas', [])
        ->assertJsonPath('semente.tipo', 'placa')
        ->assertJsonPath('semente.promove_sozinha', true);

    expect(round($user->refresh()->credits, 2))->toBe(10.00);
});

/**
 * 🔴 Placa registrada em nome de EMPRESA não vira alvo sozinha.
 *
 * Locadora, frota e financeira aparecem no registro do Detran no lugar de quem usa o carro.
 * Promover abriria a rede inteira da locadora em cima de uma pergunta que era sobre uma pessoa.
 */
it('placa com dono empresa devolve o candidato com aviso e não promove', function () {
    $user = usuarioSemente();
    $investigacao = abrirPorSemente($user, Investigacao::ALVO_PLACA, 'OOU3291');

    $texto = str_replace('08502818813', '11222333000181', fixtureSkynet('placa.txt'));

    app()->instance(SkynetService::class, Mockery::mock(SkynetService::class, function (MockInterface $mock) use ($texto) {
        $mock->shouldReceive('consultar')->once()->andReturn([
            'comando' => 'placa', 'argumento' => 'OOU3291', 'respondeu' => true,
            'texto' => $texto, 'respostas' => [],
        ]);
    }));

    $resposta = $this->actingAs($user)
        ->postJson('/app/investigacao/'.$investigacao->id.'/alvo/resolver', ['idempotency_key' => str_repeat('p', 20)])
        ->assertOk()
        ->assertJsonCount(1, 'candidatos')
        ->assertJsonPath('candidatos.0.tipo_pessoa', 'PJ')
        ->assertJsonPath('definido', null);

    expect($resposta->json('aviso'))->toContain('empresa')
        ->and($investigacao->refresh()->alvo_documento)->toBeNull();
});

/**
 * O identificador que abriu o caso continua no quadro depois da promoção — é a resposta a "por
 * que esta pessoa". A linha sai da placa para o dono, nunca do dono para a placa.
 */
it('mantém a placa no quadro como ponto de partida depois da promoção', function () {
    $user = usuarioSemente();
    $investigacao = abrirPorSemente($user, Investigacao::ALVO_PLACA, 'OOU3291');
    fakeSkynet('placa.txt');

    $this->actingAs($user)
        ->postJson('/app/investigacao/'.$investigacao->id.'/alvo/resolver', ['idempotency_key' => str_repeat('q', 20)])
        ->assertOk()
        ->assertJsonPath('definido.documento', '08502818813');

    $investigacao->refresh();
    expect($investigacao->tipoDaSemente())->toBe(Investigacao::ALVO_PLACA)
        ->and($investigacao->rotuloDaSemente())->toBe('Placa');

    $grafo = $this->actingAs($user)->getJson('/app/investigacao/'.$investigacao->id.'/grafo')->assertOk();

    $partida = collect($grafo->json('nos'))->first(fn ($no) => ! empty($no['ponto_de_partida']));
    // Desde 2026-10-24 a promoção grava o carro como bem do dono, então o ponto de partida é o
    // CARD do veículo (placa no título, modelo no subtítulo), não um nó "Placa" sem dados.
    expect($partida)->not->toBeNull()
        ->and($partida['ponto_de_partida']['tipo'])->toBe('placa')
        ->and($partida['bem']['placa'] ?? null)->toBe('OOU-3291')
        ->and($partida['rotulo'])->toBe('OOU-3291')
        ->and($partida['sub'])->toBe('I/M.BENZ C180 · 2016');

    $aresta = collect($grafo->json('arestas'))->first(fn ($a) => $a['de'] === $partida['id']);
    expect($aresta)->not->toBeNull()
        ->and($aresta['para'])->toBe('pf_08502818813')
        ->and($aresta['vinculo'])->toBe('dono_pela_placa')
        ->and($aresta['confianca'])->toBe('REGISTRO_OFICIAL');
});

it('mantém o telefone no quadro como indício depois da promoção', function () {
    $user = usuarioSemente();
    $investigacao = abrirPorSemente($user, Investigacao::ALVO_TELEFONE, '67999999999');
    fakeSkynet('telefone.txt');

    $this->actingAs($user)
        ->postJson('/app/investigacao/'.$investigacao->id.'/alvo/resolver', ['idempotency_key' => str_repeat('r', 20)])
        ->assertOk()
        ->assertJsonPath('definido.documento', '11144477735');

    $grafo = $this->actingAs($user)->getJson('/app/investigacao/'.$investigacao->id.'/grafo')->assertOk();

    $aresta = collect($grafo->json('arestas'))
        ->first(fn ($a) => $a['vinculo'] === 'titular_da_linha' && $a['para'] === 'pf_11144477735');
    expect($aresta)->not->toBeNull()
        ->and($aresta['confianca'])->toBe('INDICIO')
        ->and(str_starts_with($aresta['de'], 'info_telefone_'))->toBeTrue();
});

// ── Tela de abertura ────────────────────────────────────────────────────────

/**
 * Todas as portas à vista, com preço. Até 2026-09-25 o campo dizia só "Nome, CPF, CNPJ ou
 * ***123456**" e nenhuma investigação foi aberta por telefone, placa ou e-mail.
 */
it('mostra na abertura todas as portas de entrada, com o preço das pagas', function () {
    $user = usuarioSemente();

    $this->actingAs($user)->get('/app/investigacao')
        ->assertOk()
        ->assertSee('CPF, CNPJ ou nome na sua carteira', false)
        ->assertSee('role="radiogroup"', false)
        ->assertSee('data-inv-porta="documento"', false)
        ->assertSee('data-inv-porta="nome"', false)
        ->assertSee('data-inv-porta="telefone"', false)
        ->assertSee('data-inv-porta="placa"', false)
        ->assertSee('data-inv-porta="email"', false)
        ->assertSee('data-inv-porta="mascara"', false);
});

/**
 * Desde 2026-10-25 a porta desligada TRANCA em vez de sumir (padrão de Consultas): some, e quem
 * procura a entrada não sabe que ela existe nem por que não está ali.
 */
it('tranca, sem esconder, a porta da semente cuja busca está desligada', function () {
    config()->set('telegram.skynet.comandos.placa', false);

    $html = $this->actingAs(usuarioSemente())->get('/app/investigacao')
        ->assertOk()
        ->getContent();

    expect($html)
        ->toMatch('/data-inv-porta="placa"\s+aria-checked="false" tabindex="-1"\s+data-bloqueada="1" aria-disabled="true"/')
        ->toMatch('/invl-porta-preco">\s+Pausada/')
        ->not->toMatch('/data-inv-porta="telefone"\s+aria-checked="false" tabindex="-1"\s+data-bloqueada/');
});

/**
 * 🔴 O defeito que deixou o fluxo morto: a tela mandava `nome` (e não `semente`) e chamava
 * `/alvo/buscar`, que recusa semente. O backend estava pronto e nunca recebeu um pedido válido.
 */
it('a tela abre a semente pelo campo certo e resolve pela rota da semente', function () {
    $js = (string) file_get_contents(public_path('js/investigacao.js'));

    expect($js)
        ->toContain('{ alvo_tipo: tipoPorNome, semente: sementeAtual.valor, finalidade: finalidade }')
        ->toMatch("~'/alvo/resolver', \{\s*idempotency_key: chaveBuscaNome, preco_confirmado: precoDe\(tipoPorNome\).preco,?\s*\}~")
        // O canvas também: a raiz provisória de semente resolve pela rota dela.
        ->toContain("(no.semente ? '/alvo/resolver' : '/alvo/buscar')")
        // "Abrir canvas" reconhece a semente antes do teste de documento.
        ->toContain('if (!mascarado && detectarSemente(entrada)) {')
        // "Comece por" troca a entrada do campo ali mesmo (padrão de Consultas); pagar continua
        // exigindo o botão, que abre a confirmação com preço e finalidade.
        ->toContain('function escolherPorta(porta) {')
        ->toContain('selecionarModo(chave, false);')
        ->not->toContain('abrirModalNome(chavePorta);')
        // O formato decide (§1.3): a seleção acompanha o que foi reconhecido.
        ->toContain('if (tipo && tipo !== modo) {')
        ->toContain('selecionarModo(tipo, true);')
        // E o botão diz o preço quando o clique leva a cobrar.
        ->toContain("var verbo = { telefone: 'Descobrir titular', placa: 'Descobrir dono', email: 'Buscar pelo e-mail' }[tipo];");
});

it('o modal tem entrada própria para quem começa por uma porta', function () {
    $this->actingAs(usuarioSemente())->get('/app/investigacao')
        ->assertOk()
        ->assertSee('data-alvo-entrada-bloco', false)
        ->assertSee('id="inv-modal-entrada"', false);
});
