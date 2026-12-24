<?php

use App\Models\Cliente;
use App\Models\Participante;
use App\Models\Processo;
use App\Models\ProcessoPasta;
use App\Models\User;
use App\Services\Consultas\Fontes\Advocacia\TjalEsajSegundoGrauFonte;
use App\Services\Consultas\Persistencia\PersistenciaProcessos;
use App\Services\Investigacao\AcervoInvestigativo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

uses(RefreshDatabase::class);

const CARTEIRA_PESSOAS = '/app/processos/studio/carteira';

/**
 * Carteira com o mesmo CPF como cliente e como participante, uma empresa, um cliente sem
 * documento, dois processos sem pessoa (um deles ligado a cadastro de outra conta) e um excluído.
 */
beforeEach(function () {
    Http::preventStrayRequests();
    $this->admin = User::factory()->create(['is_admin' => true]);
    $this->actingAs($this->admin);
    $id = $this->admin->id;
    $this->outra = User::factory()->create();
    $this->ana = Cliente::create(['user_id' => $id, 'tipo_pessoa' => 'PF', 'nome' => 'Ana Ribeiro', 'documento' => '52998224725']);
    // O participante nasce depois do cliente: o gatilho de identidade só consolida no sentido contrário.
    $this->anaParte = Participante::create(['user_id' => $id, 'cliente_id' => $this->ana->id,
        'documento' => '529.982.247-25', 'razao_social' => 'ANA RIBEIRO', 'tipo_documento' => 'PF']);
    $this->vale = Participante::create(['user_id' => $id, 'cliente_id' => $this->ana->id,
        'documento' => '11222333000181', 'razao_social' => 'VALE SUL LTDA', 'tipo_documento' => 'PJ']);
    $this->parceiro = Cliente::create(['user_id' => $id, 'tipo_pessoa' => 'PJ', 'razao_social' => 'Escritório Parceiro', 'documento' => '1234']);
    $this->externo = Cliente::create(['user_id' => $this->outra->id, 'tipo_pessoa' => 'PF', 'nome' => 'Cliente externo', 'documento' => '11144477735']);
    // A carteira de antes da ficha automática: os processos nascem sem os eventos do modelo.
    $novo = fn (int $n, array $dados = []) => Processo::withoutEvents(fn () => Processo::create(['user_id' => $id,
        'numero_cnj' => sprintf('%07d8920268260001', $n), 'tribunal' => '8.26'] + $dados));
    $this->processos = [
        $novo(1, ['cliente_id' => $this->ana->id, 'monitorado' => true]),
        $novo(2, ['cliente_id' => $this->ana->id]),
        $novo(3, ['participante_id' => $this->anaParte->id]),
        // O participante vence o cliente, como no acervo por cliente.
        $novo(4, ['participante_id' => $this->vale->id, 'cliente_id' => $this->ana->id]),
        $novo(5, ['participante_id' => $this->vale->id, 'monitorado' => true]),
        $novo(6, ['cliente_id' => $this->parceiro->id]),
        $novo(7),
        $novo(8, ['cliente_id' => $this->externo->id]),
    ];
    $novo(9, ['cliente_id' => $this->ana->id, 'excluido_em' => now()]);
    ProcessoPasta::create(['user_id' => $id, 'nome' => 'Processos Marcello'])->processos()->attach($this->processos[0]);
});

/** A ficha que o cadastro já criou na conta para o documento. */
function fichaDaCarteira(int $conta, string $documento): int
{
    return DB::table('pessoas')->where(['user_id' => $conta, 'documento' => $documento])->sole()->id;
}

/** Os cadastros criam a ficha ao serem gravados: apaga para provar que o código em teste a cria. */
function apagarFichasDaCarteira(): void
{
    DB::table('pessoas')->delete();
}

it('agrupa por pessoa com o mesmo documento como cliente e participante numa entrada só', function () {
    $dados = $this->postJson(CARTEIRA_PESSOAS)->assertOk()->json();

    $ana = fichaDaCarteira($this->admin->id, '52998224725');
    $vale = fichaDaCarteira($this->admin->id, '11222333000181');

    expect($dados['people'])->toBe([
        ['key' => 'cliente:'.$this->ana->id, 'name' => 'Ana Ribeiro', 'doc' => '529.982.247-25', 'type' => 'PF',
            'total' => 3, 'tracked' => 1, 'profile' => $ana],
        ['key' => 'participante:'.$this->vale->id, 'name' => 'VALE SUL LTDA', 'doc' => '11.222.333/0001-81', 'type' => 'PJ',
            'total' => 2, 'tracked' => 1, 'profile' => $vale],
        ['key' => 'cliente:'.$this->parceiro->id, 'name' => 'Escritório Parceiro', 'doc' => null, 'type' => null,
            'total' => 1, 'tracked' => 0, 'profile' => null],
    ])->and($dados)->not->toHaveKey('person');
    Http::assertNothingSent();
});

it('conta Todos, Seguindo, Sem Pasta e Sem Pessoa na carteira inteira', function () {
    $this->postJson(CARTEIRA_PESSOAS)->assertOk()
        ->assertJsonPath('portfolio', ['total' => 8, 'tracked' => 2, 'loose' => 7, 'unlinked' => 2])
        ->assertJsonPath('folders.0.total', 1)->assertDontSee('Cliente externo')->assertDontSee('11144477735');
    // As contagens não mudam com o filtro de pessoa, só a lista.
    $this->postJson(CARTEIRA_PESSOAS, ['pessoa' => 'participante:'.$this->vale->id])->assertOk()
        ->assertJsonPath('total', 2)->assertJsonPath('portfolio.total', 8)->assertJsonPath('portfolio.unlinked', 2);
});

it('filtra por pessoa pelos dois cadastros do mesmo documento e por Sem Pessoa', function () {
    $ids = fn (array $filtro) => collect($this->postJson(CARTEIRA_PESSOAS, $filtro + ['meta' => false])->assertOk()
        ->assertJsonMissingPath('people')->json('cases'))->pluck('key')->sort()->values()->all();
    $p = collect($this->processos)->pluck('id');

    expect($ids(['pessoa' => 'cliente:'.$this->ana->id]))->toBe($p->only(0, 1, 2)->values()->all())
        ->and($ids(['pessoa' => 'participante:'.$this->anaParte->id]))->toBe($p->only(0, 1, 2)->values()->all())
        ->and($ids(['pessoa' => 'participante:'.$this->vale->id]))->toBe($p->only(3, 4)->values()->all())
        ->and($ids(['pessoa' => 'cliente:'.$this->parceiro->id]))->toBe([$p[5]])
        ->and($ids(['pessoa' => 'nenhuma']))->toBe($p->only(6, 7)->values()->all())
        // Combina com a pasta e com os demais filtros da carteira.
        ->and($ids(['pessoa' => 'cliente:'.$this->ana->id, 'pasta' => 0]))->toBe($p->only(1, 2)->values()->all());

    $this->postJson(CARTEIRA_PESSOAS, ['pessoa' => 'nenhuma'])->assertOk()->assertJsonPath('person', [
        'key' => 'nenhuma', 'name' => 'Sem Pessoa', 'doc' => null, 'type' => null, 'total' => 2, 'tracked' => 0, 'profile' => null,
    ]);
    $this->postJson(CARTEIRA_PESSOAS, ['pessoa' => 'participante:'.$this->anaParte->id])->assertOk()
        ->assertJsonPath('person.key', 'participante:'.$this->anaParte->id)->assertJsonPath('person.name', 'Ana Ribeiro')
        ->assertJsonPath('person.total', 3);
});

it('recusa pessoa de outra conta e valor fora do formato', function () {
    $alheio = Participante::create(['user_id' => $this->outra->id, 'cliente_id' => $this->externo->id,
        'documento' => '11222333000181', 'razao_social' => 'VALE SUL LTDA', 'tipo_documento' => 'PJ']);

    foreach (['cliente:'.$this->externo->id, 'participante:'.$alheio->id, 'cliente:999999999'] as $valor) {
        $this->postJson(CARTEIRA_PESSOAS, ['pessoa' => $valor])->assertUnprocessable()->assertJsonValidationErrors('pessoa')
            ->assertDontSee('Cliente externo');
    }
    foreach (['doc:52998224725', 'cliente:0', 'cliente:1 or 1=1', 'Ana Ribeiro', 'cliente:12345678901234567890'] as $valor) {
        $this->postJson(CARTEIRA_PESSOAS, ['pessoa' => $valor])->assertUnprocessable()->assertJsonValidationErrors('pessoa');
    }
    $this->actingAs(User::factory()->create())->postJson(CARTEIRA_PESSOAS, ['pessoa' => 'nenhuma'])->assertForbidden();
});

it('usa o nome da ficha quando o cadastro não tem nome', function () {
    $semNome = Participante::create(['user_id' => $this->admin->id, 'cliente_id' => $this->ana->id, 'documento' => '33000167000101', 'razao_social' => '', 'tipo_documento' => 'PJ']);
    $ficha = fichaDaCarteira($this->admin->id, '33000167000101');
    DB::table('pessoas')->where('id', $ficha)->update(['nome' => 'BANCO AZUL S.A.']);
    Processo::create(['user_id' => $this->admin->id, 'numero_cnj' => '00000208920268260001', 'tribunal' => '8.26', 'participante_id' => $semNome->id]);

    $pessoa = collect($this->postJson(CARTEIRA_PESSOAS)->assertOk()->json('people'))->firstWhere('key', 'participante:'.$semNome->id);
    expect($pessoa['name'])->toBe('BANCO AZUL S.A.')->and($pessoa['profile'])->toBe($ficha);

    DB::table('pessoas')->where('id', $ficha)->update(['nome' => null]);
    expect(collect($this->postJson(CARTEIRA_PESSOAS)->assertOk()->json('people'))->firstWhere('key', 'participante:'.$semNome->id)['name'])
        ->toBe('Nome não informado');
});

it('aponta Abrir Ficha para a ficha da própria conta com o mesmo documento', function () {
    $ficha = fichaDaCarteira($this->admin->id, '52998224725');
    $vale = fichaDaCarteira($this->admin->id, '11222333000181');
    // O mesmo CNPJ em outra conta não pode ser a ficha apontada.
    DB::table('pessoas')->insert(['user_id' => $this->outra->id, 'documento' => '11222333000181', 'nome' => 'Outra conta']);

    $pessoas = collect($this->postJson(CARTEIRA_PESSOAS)->assertOk()->json('people'))->pluck('profile', 'key');
    expect($pessoas->all())->toBe([
        'cliente:'.$this->ana->id => $ficha, 'participante:'.$this->vale->id => $vale, 'cliente:'.$this->parceiro->id => null,
    ]);
    $this->postJson(CARTEIRA_PESSOAS, ['pessoa' => 'participante:'.$this->anaParte->id, 'meta' => false])->assertOk()
        ->assertJsonPath('person.profile', $ficha);
    $this->postJson(CARTEIRA_PESSOAS, ['pessoa' => 'participante:'.$this->vale->id, 'meta' => false])->assertOk()
        ->assertJsonPath('person.profile', $vale);

    // Sem a ficha própria, a de outra conta com o mesmo CNPJ não entra no lugar.
    DB::table('pessoas')->where('id', $vale)->delete();
    expect(DB::table('pessoas')->where(['user_id' => $this->outra->id, 'documento' => '11222333000181'])->exists())->toBeTrue();
    $this->postJson(CARTEIRA_PESSOAS, ['pessoa' => 'participante:'.$this->vale->id, 'meta' => false])->assertOk()
        ->assertJsonPath('person.profile', null);
    expect(collect($this->postJson(CARTEIRA_PESSOAS)->assertOk()->json('people'))->pluck('profile', 'key')->all())->toBe([
        'cliente:'.$this->ana->id => $ficha, 'participante:'.$this->vale->id => null, 'cliente:'.$this->parceiro->id => null,
    ]);
});

/** Uma consulta ao TJAL que acha um processo novo para o alvo. */
function gravarProcessoDaConsulta(int $conta, array $alvo, string $numero = '07000020020258020001'): void
{
    $raw = ['data' => [['processos' => [['processo' => Processo::formatarNumero($numero), 'ultimas_movimentacoes' => [
        ['data' => '11/02/2026', 'movimento' => 'Distribuído por sorteio'],
    ]]]]]];
    app(PersistenciaProcessos::class)->gravar(new TjalEsajSegundoGrauFonte, $raw, $conta, ...$alvo);
}

it('cria a ficha uma vez quando a consulta grava processo com cliente ou participante', function () {
    apagarFichasDaCarteira();
    gravarProcessoDaConsulta($this->admin->id, ['clienteId' => $this->ana->id]);
    gravarProcessoDaConsulta($this->admin->id, ['clienteId' => $this->ana->id]);
    gravarProcessoDaConsulta($this->admin->id, ['participanteId' => $this->vale->id], '07000030020258020001');

    $fichas = DB::table('pessoas')->where('user_id', $this->admin->id)->orderBy('documento')->get(['id', 'documento', 'nome']);
    expect($fichas->map(fn ($f) => [$f->documento, $f->nome])->all())
        ->toBe([['11222333000181', 'VALE SUL LTDA'], ['52998224725', 'Ana Ribeiro']]);
    $origens = DB::table('pessoa_origens')->where(['user_id' => $this->admin->id, 'tipo' => 'processo'])->get();
    expect($origens)->toHaveCount(2)
        ->and($origens->pluck('fonte')->unique()->all())->toBe([(new TjalEsajSegundoGrauFonte)->chave()])
        ->and($origens->pluck('papel')->unique()->all())->toBe(['parte']);
    // A carteira aponta Abrir Ficha para a ficha criada.
    $ana = collect($this->postJson(CARTEIRA_PESSOAS)->assertOk()->json('people'))->firstWhere('key', 'cliente:'.$this->ana->id);
    expect($ana['profile'])->toBe($fichas->firstWhere('documento', '52998224725')->id);
});

it('não troca o nome de ficha que já tem nome', function () {
    DB::table('pessoas')->where('id', fichaDaCarteira($this->admin->id, '52998224725'))->update(['nome' => 'Ana R. Almeida']);

    gravarProcessoDaConsulta($this->admin->id, ['clienteId' => $this->ana->id]);

    expect(DB::table('pessoas')->where(['user_id' => $this->admin->id, 'documento' => '52998224725'])->pluck('nome')->all())->toBe(['Ana R. Almeida'])
        ->and(DB::table('pessoa_origens')->where(['user_id' => $this->admin->id, 'tipo' => 'processo'])->count())->toBe(1);
});

it('documento inválido não cria ficha e falha no registro não derruba o processo', function () {
    $fichas = DB::table('pessoas')->count();
    gravarProcessoDaConsulta($this->admin->id, ['clienteId' => $this->parceiro->id]);
    expect(Processo::where(['user_id' => $this->admin->id, 'numero_cnj' => '07000020020258020001'])->value('cliente_id'))->toBe($this->parceiro->id)
        ->and(DB::table('pessoas')->count())->toBe($fichas);

    // Sem a tabela de origens o registro falha no banco; a transação da suíte desfaz a troca.
    Log::spy();
    DB::statement('alter table pessoa_origens rename to pessoa_origens_fora');
    gravarProcessoDaConsulta($this->admin->id, ['clienteId' => $this->ana->id], '07000030020258020001');

    expect(Processo::where(['user_id' => $this->admin->id, 'numero_cnj' => '07000030020258020001'])->value('cliente_id'))->toBe($this->ana->id);
    Log::shouldHaveReceived('warning')->withArgs(fn ($mensagem) => $mensagem === 'processos.ficha.nao_registrada')->once();
});

it('cria a ficha quando o vínculo vem da tela, da OAB ou do monitoramento por número', function () {
    $origens = fn () => DB::table('pessoa_origens')->where(['user_id' => $this->admin->id, 'tipo' => 'processo'])
        ->orderBy('id')->get(['referencia', 'papel'])->map(fn ($o) => [(int) $o->referencia, $o->papel])->all();
    apagarFichasDaCarteira();

    // Vínculo manual na tela: o processo sem pessoa passa a ser da Ana.
    $this->processos[6]->update(['cliente_id' => $this->ana->id]);
    // Processo criado já ligado (carteira da OAB, monitorar por número).
    $novo = Processo::create(['user_id' => $this->admin->id, 'numero_cnj' => '00000308920268260001', 'tribunal' => '8.26',
        'participante_id' => $this->vale->id, 'fonte_chave' => 'tjsp_esaj_primeiro_grau']);
    // Salvar de novo sem trocar o vínculo não registra outra vez; documento inválido não cria ficha.
    $this->processos[6]->update(['classe' => 'Execução']);
    $this->processos[7]->update(['cliente_id' => $this->parceiro->id]);

    expect($origens())->toBe([[$this->processos[6]->id, 'parte'], [$novo->id, 'parte']])
        ->and(DB::table('pessoas')->where('user_id', $this->admin->id)->orderBy('documento')->pluck('documento')->all())
        ->toBe(['11222333000181', '52998224725'])
        ->and(DB::table('pessoa_origens')->where('referencia', (string) $novo->id)->value('fonte'))->toBe('tjsp_esaj_primeiro_grau');
});

it('preenche as fichas da carteira que já existia, sem repetir e sem tocar outra conta', function () {
    $this->processos[3]->update(['polos' => ['reqdo' => 'Vale Sul Ltda Advogado: Fulano de Tal', 'reqte' => 'Banco Azul S.A.']]);
    Processo::withoutEvents(fn () => Processo::create(['user_id' => $this->outra->id, 'numero_cnj' => '00000108920268260001',
        'tribunal' => '8.26', 'cliente_id' => $this->externo->id]));
    // Carteira de antes das fichas.
    apagarFichasDaCarteira();
    $acervo = app(AcervoInvestigativo::class);

    expect($acervo->preencherFichasDaCarteira($this->admin->id))->toBe(5)
        ->and($acervo->preencherFichasDaCarteira($this->admin->id))->toBe(5);

    $fichas = DB::table('pessoas')->where('user_id', $this->admin->id)->pluck('id', 'documento');
    expect($fichas->keys()->map(fn ($d) => (string) $d)->all())->toEqualCanonicalizing(['11222333000181', '52998224725'])
        ->and(DB::table('pessoas')->where('user_id', $this->outra->id)->count())->toBe(0);
    // O participante vence o cliente; processo excluído e cadastro de outra conta não entram.
    $origens = DB::table('pessoa_origens')->where(['user_id' => $this->admin->id, 'tipo' => 'processo'])
        ->orderByRaw('referencia::bigint')->get(['pessoa_id', 'referencia', 'papel']);
    $p = collect($this->processos)->pluck('id');
    expect($origens->map(fn ($o) => [(int) $o->referencia, $o->pessoa_id, $o->papel])->all())->toBe([
        [$p[0], $fichas['52998224725'], 'parte'], [$p[1], $fichas['52998224725'], 'parte'],
        [$p[2], $fichas['52998224725'], 'parte'], [$p[3], $fichas['11222333000181'], 'requerido'],
        [$p[4], $fichas['11222333000181'], 'parte'],
    ]);
    expect(collect($this->postJson(CARTEIRA_PESSOAS)->assertOk()->json('people'))->pluck('profile', 'key')->all())->toBe([
        'cliente:'.$this->ana->id => $fichas['52998224725'], 'participante:'.$this->vale->id => $fichas['11222333000181'],
        'cliente:'.$this->parceiro->id => null,
    ]);
});
